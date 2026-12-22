<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UpperReachesController;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\UpperReaches;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

class ManualResourceSaveCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-resource-admin']);
        DB::table('configuration')->insert([
            ['setting' => 'per_page_limit', 'value' => '50'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-resource-cookie'],
        ]);
        DB::table('zjmf_finance_api')->insert(['id' => 73, 'name' => 'Synthetic supplier']);
        DB::table('upper_reaches_res')->insert([
            'id' => 41, 'pid' => 73, 'in_ip' => '192.0.2.41', 'username' => 'previous-user',
            'password' => 'previous-fixture-secret', 'control_mode' => 'not_support',
            'paid_time' => 1700000000, 'total' => '24.56', 'mark' => 'Previous remark',
        ]);
        DB::table('upper_reaches_ip')->insert(['resid' => 41, 'ip' => '192.0.2.51']);

        // Exercise the real route, admin.check, save action, active_log and jsonrule.
        $controller = (new \ReflectionClass(UpperReachesController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $controller->lang = get_system_langs();
        $this->app->instance(UpperReachesController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_creating_a_resource_with_an_unselected_expiry_stores_zero(): void
    {
        $response = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/upper/addupperpost',
            array_replace($this->payload(), ['paid_time' => null]))
            ->assertOk()->assertJsonPath('status', 200);
        $resource = DB::table('upper_reaches_res')->find($response->json('id'));
        $this->assertSame(0, $resource->paid_time);
        $this->assertTrue(is_numeric($resource->total));
        $this->assertEquals(12.34, $resource->total);
        $this->assertResourceLog($resource->id);
    }

    public static function nullableNumbers(): array
    {
        $cases = [
            'null' => [['paid_time' => null, 'total' => null], false, 0, 0],
            'empty strings' => [['paid_time' => '', 'total' => ''], false, 0, 0],
            'omitted' => [[], true, 0, 0],
            'numeric zero' => [['paid_time' => 0, 'total' => 0], false, 0, 0],
            'string zero' => [['paid_time' => '0', 'total' => '0'], false, 0, 0],
            'seconds and decimal' => [['paid_time' => 1795737600, 'total' => '12.34'], false, 1795737600, 12.34],
        ];
        $data = [];
        foreach (['add', 'edit'] as $action) {
            foreach ($cases as $label => $case) {
                $data[$action.' '.$label] = [$action, ...$case];
            }
        }
        return $data;
    }

    #[DataProvider('nullableNumbers')]
    public function test_nullable_numeric_fields_store_numbers_in_both_save_actions(
        string $action, array $values, bool $omit, int $expectedTime, int|float $expectedTotal
    ): void {
        $payload = array_replace($this->payload(), $values);
        if ($omit) {
            unset($payload['paid_time'], $payload['total']);
        }
        $response = $this->save($action, $payload)->assertOk()->assertJsonPath('status', 200);
        $id = $action === 'add' ? $response->json('id') : 41;
        $resource = DB::table('upper_reaches_res')->find($id);
        $this->assertSame($expectedTime, $resource->paid_time);
        // SQLite accepts '' in a decimal column; assert its value as well as success.
        $this->assertTrue(is_numeric($resource->total), 'Resource cost must be numeric.');
        $this->assertEquals($expectedTotal, $resource->total);
        $this->assertSame(1, DB::table('activity_log')->count());
    }

    public static function controlModes(): array
    {
        $data = [];
        foreach (['add', 'edit'] as $action) {
            foreach (['not_support', 'ipmi', 'dcim_client'] as $mode) {
                $data[$action.' '.$mode] = [$action, $mode];
            }
        }
        return $data;
    }

    #[DataProvider('controlModes')]
    public function test_all_supported_control_modes_save_without_contacting_the_control_endpoint(string $action, string $mode): void
    {
        $payload = $this->payloadForMode($mode);
        $response = $this->save($action, $payload)->assertOk()->assertJsonPath('status', 200);
        $id = $action === 'add' ? $response->json('id') : 41;
        $resource = DB::table('upper_reaches_res')->find($id);
        $this->assertSame($mode, $resource->control_mode);
        $this->assertSame(73, $resource->pid);
        $this->assertSame('192.0.2.42', $resource->in_ip);
        $this->assertSame($payload['username'], $resource->username);
        $this->assertTrue(CredentialCipher::isEncrypted($resource->password));
        $this->assertSame($payload['password'], CredentialCipher::decrypt($resource->password, 'manual'));
        if ($mode === 'ipmi') {
            $this->assertSame('192.0.2.99', $resource->ipmi);
            $this->assertSame('2.0', $resource->ipmi_version);
            $this->assertSame($payload['root'], $resource->root);
            $this->assertSame($payload['pwd'], $resource->pwd);
        } elseif ($mode === 'dcim_client') {
            $this->assertSame('https://dcim.example.invalid', $resource->dcim_client_url);
            $this->assertSame(25, $resource->dcim_client_id);
            $this->assertSame($payload['root'], $resource->root);
        }
        $this->assertSame(1, DB::table('activity_log')->count());
    }

    public static function saveActions(): array
    {
        return ['add' => ['add'], 'edit' => ['edit']];
    }

    #[DataProvider('saveActions')]
    public function test_dcim_client_accepts_an_ip_username_without_a_server_id(string $action): void
    {
        $payload = $this->payloadForMode('dcim_client');
        $payload['root'] = '192.0.2.100';
        unset($payload['dcim_client_id']);
        $response = $this->save($action, $payload)->assertOk()->assertJsonPath('status', 200);
        $resource = DB::table('upper_reaches_res')->find($action === 'add' ? $response->json('id') : 41);
        $this->assertSame(0, $resource->dcim_client_id);
        $this->assertSame('192.0.2.100', $resource->root);
    }

    public function test_creation_stores_each_additional_ip(): void
    {
        $payload = array_replace($this->payload(), ['ip' => ['192.0.2.52', '192.0.2.53']]);
        $response = $this->save('add', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($payload['ip'], $this->additionalIps($response->json('id')));
        $this->assertSame(['192.0.2.51'], $this->additionalIps(41));
    }

    public function test_editing_replaces_and_clears_additional_ips(): void
    {
        $payload = array_replace($this->payload(), ['ip' => ['192.0.2.52', '192.0.2.53']]);
        $this->save('edit', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($payload['ip'], $this->additionalIps(41));
        $payload['ip'] = [];
        $this->save('edit', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([], $this->additionalIps(41));
    }

    #[DataProvider('saveActions')]
    public function test_omitted_ip_and_optional_text_fields_use_empty_defaults(string $action): void
    {
        $payload = $this->payload();
        unset($payload['ip'], $payload['mark'], $payload['pz']);
        $response = $this->save($action, $payload)->assertOk()->assertJsonPath('status', 200);
        $id = $action === 'add' ? $response->json('id') : 41;
        $resource = DB::table('upper_reaches_res')->find($id);
        $this->assertSame('', $resource->mark);
        $this->assertSame('', $resource->pz);
        $this->assertSame([], $this->additionalIps($id));
    }

    public function test_editing_a_missing_resource_returns_a_business_error_without_writes(): void
    {
        $before = $this->snapshot();
        $this->save('edit', $this->payload() + ['id' => 999])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '没有此资源配置');
        $this->assertSame($before, $this->snapshot());
    }

    public static function invalidInputs(): array
    {
        $cases = [
            'invalid main IP' => ['in_ip' => 'invalid-ip'],
            'missing supplier' => ['pid' => ''],
            'unsupported control mode' => ['control_mode' => 'ovh'],
        ];
        $data = [];
        foreach (['add', 'edit'] as $action) {
            foreach ($cases as $label => $values) {
                $data[$action.' '.$label] = [$action, $values];
            }
        }
        return $data;
    }

    #[DataProvider('invalidInputs')]
    public function test_validation_failures_do_not_write_resource_ips_hosts_or_logs(string $action, array $values): void
    {
        $before = $this->snapshot();
        $this->save($action, array_replace($this->payload(), $values))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('saveActions')]
    public function test_duplicate_main_ips_are_rejected_after_whitespace_is_trimmed(string $action): void
    {
        DB::table('upper_reaches_res')->insert(['id' => 50, 'in_ip' => '192.0.2.50']);
        $before = $this->snapshot();
        $this->save($action, array_replace($this->payload(), ['in_ip' => ' 192.0.2.50 ']))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('saveActions')]
    public function test_save_requires_an_admin_session_and_does_not_trust_input_identity(string $action): void
    {
        $before = $this->snapshot();
        $this->postJson($this->saveUrl($action), $this->payload() + ['id' => 41, 'admin_id' => 1, 'uid' => 1])
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_editing_a_bound_resource_syncs_the_host_account_and_ips(): void
    {
        DB::table('host')->insert(['id' => 77, 'dedicatedip' => '192.0.2.41',
            'assignedips' => '192.0.2.51', 'username' => 'previous-user',
            'password' => cmf_encrypt('previous-fixture-secret')]);
        DB::table('upper_reaches_res')->where('id', 41)->update(['hid' => 77]);
        $payload = array_replace($this->payload(), ['ip' => ['192.0.2.52', '192.0.2.53']]);
        $this->save('edit', $payload)->assertOk()->assertJsonPath('status', 200);
        $host = DB::table('host')->find(77);
        $this->assertSame($payload['in_ip'], $host->dedicatedip);
        $this->assertSame('192.0.2.52,192.0.2.53', $host->assignedips);
        $this->assertSame($payload['username'], $host->username);
        $this->assertTrue(CredentialCipher::isEncrypted($host->password));
        $this->assertSame($payload['password'], CredentialCipher::decrypt($host->password, 'host'));
        $this->assertSame($payload['password'], cmf_decrypt($host->password));
        $payload['ip'] = [];
        $this->save('edit', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('', DB::table('host')->where('id', 77)->value('assignedips'));
    }

    public function test_admin_resource_list_and_edit_form_display_legacy_and_current_passwords(): void
    {
        $this->createProductEditTables(['clients', 'products']);
        $resourceId = $this->save('add', $this->payload())->assertOk()->assertJsonPath('status', 200)->json('id');
        $this->app['session']->flush();
        $path = '/admin/upper/editupperpage?id='.$resourceId;
        $this->getJson($path)->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('res.password');
        $this->getJson('/admin/upper/upperindex?type=all')
            ->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');

        $this->withSession(['ADMIN_ID' => 1]);
        foreach ([41 => 'previous-fixture-secret', $resourceId => $this->payload()['password']] as $id => $password) {
            $this->getJson('/admin/upper/editupperpage?id='.$id)
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('res.password', $password);
            foreach (['type=all', 'page=1&limit=10'] as $query) {
                $this->getJson('/admin/upper/upperindex?id='.$id.'&'.$query)
                    ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.0.password', $password);
            }
        }
    }

    public static function storedResourcePasswordFormats(): iterable
    {
        yield 'legacy plaintext' => [false];
        yield 'manual ciphertext' => [true];
    }

    #[DataProvider('storedResourcePasswordFormats')]
    public function test_allocating_a_resource_writes_the_plain_password_with_the_host_purpose(bool $encrypted): void
    {
        $this->createProductEditTables(['products']);
        DB::table('products')->insert(['id' => 17, 'api_type' => 'manual']);
        DB::table('host')->insert(['id' => 77, 'productid' => 17]);
        $plain = 'previous-fixture-secret';
        $stored = $encrypted ? CredentialCipher::encrypt($plain, 'manual') : $plain;
        DB::table('upper_reaches_res')->where('id', 41)->update(['password' => $stored]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/upper/allotupper', ['id' => 41, 'hid' => 77])
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('upper_reaches_res', ['id' => 41, 'hid' => 77, 'password' => $stored]);
        $this->assertDatabaseHas('host', ['id' => 77, 'dedicatedip' => '192.0.2.41', 'username' => 'previous-user']);
        $this->assertSame($plain, CredentialCipher::decrypt(DB::table('host')->where('id', 77)->value('password'), 'host'));
    }

    public function test_manual_dcim_reinstall_status_encrypts_both_password_copies(): void
    {
        DB::table('host')->insert(['id' => 77]);
        $response = ['status' => 'success', 'data' => [], 'sales' => ['osusername' => 'new-user', 'ospassword' => 'Synthetic<&密码']];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->with(
            'https://dcim.example.invalid/index.php?a=api&id=25',
            ['func' => 'getReinstallList', 'api_user' => 'fixture-control-user', 'api_pass' => 'fixture-control-pass'],
            30, 'POST', [],
        )->andReturn($response);

        $result = (new UpperReaches())->dcimClientReinstallStatus([
            'hid' => 77, 'id' => 41, 'dcim_client_id' => 25, 'dcim_client_url' => 'https://dcim.example.invalid',
            'root' => 'fixture-control-user', 'pwd' => 'fixture-control-pass',
        ]);

        $this->assertSame(['status' => 200, 'data' => []], $result);
        $this->assertDatabaseHas('host', ['id' => 77, 'username' => 'new-user']);
        $this->assertDatabaseHas('upper_reaches_res', ['id' => 41, 'username' => 'new-user']);
        $this->assertSame($response['sales']['ospassword'], CredentialCipher::decrypt(DB::table('host')->where('id', 77)->value('password'), 'host'));
        $this->assertSame($response['sales']['ospassword'], CredentialCipher::decrypt(DB::table('upper_reaches_res')->where('id', 41)->value('password'), 'manual'));
    }

    private function save(string $action, array $payload): TestResponse
    {
        if ($action === 'edit') {
            $payload += ['id' => 41];
        }
        $response = $this->withSession(['ADMIN_ID' => 1])->postJson($this->saveUrl($action), $payload);
        if ($response->json('status') === 200) {
            $this->assertResourceLog($action === 'edit' ? $payload['id'] : $response->json('id'));
        }
        return $response;
    }

    private function assertResourceLog(int $resourceId): void
    {
        $description = DB::table('activity_log')->orderByDesc('id')->value('description');
        $this->assertNotNull($description);
        $this->assertNotSame('', trim($description));
        $this->assertStringContainsString('资源配置#'.$resourceId, $description);
        foreach (['synthetic-resource-secret', 'previous-fixture-secret', 'synthetic-control-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $description);
        }
    }

    private function saveUrl(string $action): string
    {
        return '/admin/upper/'.($action === 'add' ? 'addupperpost' : 'editupperpost');
    }

    private function additionalIps(int $resourceId): array
    {
        return DB::table('upper_reaches_ip')->where('resid', $resourceId)->orderBy('id')->pluck('ip')->all();
    }

    private function snapshot(): array
    {
        $rows = [];
        foreach (['upper_reaches_res', 'upper_reaches_ip', 'host', 'activity_log'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $rows;
    }

    private function payload(): array
    {
        return [
            'in_ip' => '192.0.2.42', 'username' => 'synthetic-resource-user',
            'password' => 'synthetic-resource-secret', 'pid' => 73,
            'control_mode' => 'not_support', 'pz' => '', 'mark' => '', 'ip' => [],
            'paid_time' => 1795737600, 'total' => '12.34',
        ];
    }

    private function payloadForMode(string $mode): array
    {
        $payload = array_replace($this->payload(), ['control_mode' => $mode]);
        if ($mode === 'ipmi') {
            $payload += ['ipmi_version' => '2.0', 'ipmi' => '192.0.2.99',
                'root' => 'synthetic-control-user', 'pwd' => 'synthetic-control-secret'];
        } elseif ($mode === 'dcim_client') {
            $payload += ['dcim_client_url' => 'https://dcim.example.invalid', 'dcim_client_id' => 25,
                'root' => 'synthetic-control-user', 'pwd' => 'synthetic-control-secret'];
        }
        return $payload;
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->integer('is_resource')->default(0);
            $table->string('type')->default('manual');
            $table->string('contact_way')->default('');
            $table->string('des')->default('');
        });
        Schema::create('upper_reaches_res', function (Blueprint $table) {
            $table->increments('id');
            foreach (['pid', 'hid', 'create_time', 'update_time', 'paid_time', 'dcim_client_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ip', 'in_ip', 'ipmi', 'root', 'pwd', 'username', 'password', 'pz', 'mark',
                'power_status', 'dcim_client_url'] as $field) {
                $table->text($field)->default('');
            }
            $table->string('control_mode')->default('ipmi');
            $table->string('ipmi_version')->default('1.5');
            $table->decimal('total', 12, 2)->default(0);
        });
        Schema::create('upper_reaches_ip', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('resid');
            $table->string('ip');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['uid', 'productid', 'nextduedate'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('domainstatus')->default('Pending');
            foreach (['dedicatedip', 'assignedips', 'username', 'password'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
