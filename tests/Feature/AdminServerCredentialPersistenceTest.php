<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigServersController;
use App\Http\Controllers\Admin\DcimCloudController;
use App\Http\Controllers\Admin\DcimController;
use App\Models\Host;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Servers\ServerAccessHash;
use App\Services\Servers\ServerPassword;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Controller;
use think\Request;

final class AdminServerCredentialPersistenceTest extends TestCase
{
    use ProductEditDatabase;

    private const USERNAME = 'synthetic-connection-user';

    private const HOSTNAME = '127.0.0.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables([
            'servers', 'server_groups', 'dcim_servers', 'api', 'configuration', 'user', 'activity_log', 'admin_log',
        ]);
        (require database_path('migrations/2026_12_22_000001_prepare_server_credentials.php'))->up();
        (require database_path('migrations/2026_12_23_000001_expand_server_accesshash.php'))->up();
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        // DCIM add/edit finds this local API and returns before any remote request.
        DB::table('api')->insert(['ip' => self::HOSTNAME, 'is_auto' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
        $this->bindController(ConfigServersController::class, [
            'Configserver_admin_addServersPost' => 'Added server %d',
            'Configserver_admin_editServersPost' => 'Edited server %d %s',
        ]);
        foreach ([DcimController::class, DcimCloudController::class] as $controller) {
            $this->bindController($controller, [
                'Dcim_admin_addServer' => 'Added server %d',
                'Dcim_admin_editServer' => 'Edited server %d %s',
            ]);
        }
    }

    public static function serverTypes(): iterable
    {
        foreach (['normal', 'dcim', 'dcimcloud'] as $type) {
            yield $type => [$type];
        }
    }

    #[DataProvider('serverTypes')]
    public function test_create_and_update_keep_the_server_password_contract(string $type): void
    {
        $original = 'synthetic&amp;+server';
        $expected = $type === 'normal' ? $original : 'synthetic&+server';
        $payload = $this->payload('Synthetic Server');
        $this->postJson($this->endpoint($type), $payload + ['password' => $original])
            ->assertOk()->assertJsonPath('status', 200);
        $server = DB::table('servers')->sole();
        $this->assertSame($type, $server->server_type);
        $this->assertStoredPassword($expected, $server->password);
        $this->assertConnectionReader($type, $server->id, $expected);
        $this->assertLog(false, [$original, $expected, $server->password]);

        $legacy = aesPasswordEncode($expected);
        DB::table('servers')->where('id', $server->id)->update(['password' => $legacy]);
        $this->assertConnectionReader($type, $server->id, $expected);
        $payload['id'] = $server->id;
        $this->edit($type, $payload + ['password' => $original]);
        $firstWrite = $this->stored($server->id);
        $this->assertStoredPassword($expected, $firstWrite);
        $this->assertLog(false, [$original, $expected, $legacy, $firstWrite]);

        $this->edit($type, $payload + ['password' => $original]);
        $secondWrite = $this->stored($server->id);
        $this->assertNotSame($firstWrite, $secondWrite);
        $this->assertStoredPassword($expected, $secondWrite);
        $this->assertLog(false, [$original, $expected, $firstWrite, $secondWrite]);

        $this->edit($type, $payload + ['password' => '0']);
        $replacement = $this->stored($server->id);
        $this->assertStoredPassword('0', $replacement);
        $this->assertLog(true, [$expected, $secondWrite, $replacement]);
        $payload['name'] = 'Renamed Server';
        $this->edit($type, $payload);
        $this->assertSame($replacement, $this->stored($server->id));
        $this->assertLog(false, [$replacement]);

        $this->edit($type, $payload + ['password' => '']);
        $this->assertSame(in_array($type, ['normal', 'dcimcloud'], true) ? $replacement : '', $this->stored($server->id));
        $this->assertLog($type === 'dcim', [$replacement]);
    }

    #[DataProvider('serverTypes')]
    public function test_empty_and_long_passwords_fit_the_server_storage_contract(string $type): void
    {
        $this->postJson($this->endpoint($type), $this->payload('Blank Server') + ['password' => ''])
            ->assertOk()->assertJsonPath('status', 200);
        $blank = DB::table('servers')->sole();
        $this->assertSame('', $blank->password);
        $this->assertConnectionReader($type, $blank->id, '');

        $long = str_repeat('合成口令', 18);
        $this->postJson($this->endpoint($type), $this->payload('Long Server') + ['password' => $long])
            ->assertOk()->assertJsonPath('status', 200);
        $stored = DB::table('servers')->where('name', 'Long Server')->value('password');
        $this->assertGreaterThan(256, strlen($stored));
        $this->assertStoredPassword($long, $stored);
    }

    public function test_overlong_ciphertext_is_rejected_before_writing_server_or_audit_records(): void
    {
        $tooLong = str_repeat('x', 2048);
        $this->postJson($this->endpoint('dcim'), $this->payload('Oversized Server') + ['password' => $tooLong])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', ServerPassword::INVALID);
        $this->assertSame(0, DB::table('servers')->count());
        $this->assertSame(0, DB::table('server_groups')->count());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_normal_access_hash_change_logs_only_a_marker(): void
    {
        $payload = $this->payload('Synthetic Server');
        $oldHash = 'synthetic-old-access-credential';
        $newHash = 'synthetic-new-access-credential';
        $this->postJson($this->endpoint('normal'), $payload + ['accesshash' => $oldHash])
            ->assertOk()->assertJsonPath('status', 200);
        $server = DB::table('servers')->sole();
        $this->assertTrue(CredentialCipher::isEncrypted($server->accesshash));
        $this->assertSame($oldHash, ServerAccessHash::decode($server->accesshash));
        $payload['id'] = $server->id;
        foreach ([[], ['accesshash' => '']] as $input) {
            $this->edit('normal', array_replace($payload, $input, ['name' => 'Renamed Server']));
            $this->assertSame($server->accesshash, DB::table('servers')->value('accesshash'));
        }
        $this->edit('normal', $payload + ['accesshash' => $oldHash]);
        $this->assertStringNotContainsString('访问散列值有修改', DB::table('activity_log')->latest('id')->value('description'));
        $this->edit('normal', $payload + ['accesshash' => $newHash]);
        $stored = DB::table('servers')->value('accesshash');
        $this->assertTrue(CredentialCipher::isEncrypted($stored));
        $this->assertSame($newHash, ServerAccessHash::decode($stored));
        $this->assertStringContainsString('访问散列值有修改', DB::table('activity_log')->latest('id')->value('description'));
        $this->assertLog(false, [$oldHash, $newHash, $stored, $server->accesshash]);
        $this->assertConnectionReader('normal', $server->id, '');
    }

    public function test_module_connection_test_receives_the_original_access_key(): void
    {
        $dir = sys_get_temp_dir().'/accesshash-'.bin2hex(random_bytes(8));
        $module = 'synthetic'.bin2hex(random_bytes(6));
        $path = $dir.'/servers/'.$module;
        mkdir($path, 0700, true);
        config(['zjmf.paths.plugins' => $dir]);
        try {
            file_put_contents($path.'/'.$module.'.php', '<?php function '.$module.'_TestLink($params) { return $params["accesshash"] === "synthetic-token" ? "ok" : "failed"; }');
            $id = DB::table('servers')->insertGetId(['type' => $module, 'server_type' => 'normal',
                'accesshash' => ServerAccessHash::encrypt('synthetic-token')]);
            $this->postJson('/admin/server_test_link/'.$id)->assertOk()->assertJsonPath('data.server_status', 1);
        } finally {
            (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($dir);
        }
    }

    public function test_normal_module_provision_parameters_keep_the_decoded_server_credential(): void
    {
        $this->createProductEditTables([
            'clients', 'host', 'products', 'customfields', 'customfieldsvalues',
            'host_config_options', 'product_config_options', 'product_config_options_sub',
        ]);
        DB::table('products')->insert(['id' => 10]);
        DB::table('servers')->insert(['id' => 11, 'server_type' => 'normal', 'username' => self::USERNAME]);
        DB::table('host')->insert(['id' => 12, 'productid' => 10, 'serverid' => 11]);
        $password = 'synthetic&provision+secret';
        foreach ([aesPasswordEncode($password), CredentialCipher::encrypt($password, 'server'), ''] as $value) {
            $hash = $value === '' ? '' : 'synthetic-access-credential';
            $storedHash = CredentialCipher::isEncrypted($value) ? ServerAccessHash::encrypt($hash) : $hash;
            DB::table('servers')->where('id', 11)->update(['password' => $value, 'accesshash' => $storedHash]);
            $parameters = (new Host)->getProvisionParams(12);
            $this->assertSame($value === '' ? '' : $password, $parameters['server_password']);
            $this->assertSame(self::USERNAME, $parameters['server_username']);
            $this->assertSame($hash, $parameters['accesshash']);
        }
    }

    private function assertConnectionReader(string $type, int $id, string $expected): void
    {
        $url = 'https://'.self::HOSTNAME.':8443';
        if ($type === 'normal') {
            $response = $this->getJson('/admin/edit_servers/'.$id)->assertOk();
            $this->assertArrayNotHasKey('password', $response->json('server'));
            $this->assertArrayNotHasKey('accesshash', $response->json('server'));
        } elseif ($type === 'dcim') {
            $this->getJson($this->endpoint($type).'/'.$id)->assertOk()->assertJsonPath('data.password', $expected);
            $driver = new Dcim($id);
            $this->assertSame($url, $driver->url);
            $this->assertSame(self::USERNAME, $driver->username);
            $this->assertSame($expected, $driver->password);
        } else {
            $this->getJson($this->endpoint($type).'/'.$id)->assertOk()->assertJsonPath('data.password', $expected);
            $cloud = new DcimCloud($id);
            $this->assertSame([
                'url' => $url.'/index.php?path=token',
                'data' => ['username' => self::USERNAME, 'password' => $expected],
            ], $cloud->loginRequest());
        }
    }

    private function assertStoredPassword(string $expected, string $stored): void
    {
        $this->assertTrue(CredentialCipher::isEncrypted($stored));
        $this->assertLessThanOrEqual(2048, strlen($stored));
        $this->assertSame($expected, CredentialCipher::decrypt($stored, 'server'));
    }

    private function assertLog(bool $changed, array $secrets): void
    {
        $log = DB::table('activity_log')->latest('id')->value('description');
        $this->assertSame($changed, str_contains($log, '密码有修改'));
        foreach (array_unique($secrets) as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    private function stored(int $id): string
    {
        return DB::table('servers')->where('id', $id)->value('password');
    }

    private function payload(string $name): array
    {
        return [
            'name' => $name, 'hostname' => self::HOSTNAME, 'username' => self::USERNAME,
            'ip_address' => self::HOSTNAME, 'secure' => 1, 'disabled' => 0, 'port' => 8443,
            'type' => 'synthetic_module', 'account_type' => 'agent',
        ];
    }

    private function endpoint(string $type): string
    {
        return $type === 'normal' ? '/admin/servers_add_post' : '/admin/'.$type.'/server';
    }

    private function edit(string $type, array $payload): void
    {
        $response = $type === 'normal' ? $this->postJson('/admin/edit_servers_post', $payload) : $this->putJson($this->endpoint($type), $payload);
        $response->assertOk()->assertJsonPath('status', 200);
    }

    private function bindController(string $class, array $messages): void
    {
        $controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(Controller::class, 'request'))->setValue($controller, new Request);
        $controller->lang = $messages;
        $this->app->instance($class, $controller);
    }
}
