<?php

namespace Tests\Feature;

use App\Services\Cart\CartCredentials;
use App\Services\Security\ServerCredentialMigration;
use App\Services\Servers\ServerAccessHash;
use App\Support\Credentials\CredentialCipher;
use App\Support\Credentials\CredentialKey;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class ServerCredentialMigrationTest extends TestCase
{
    private const PLAIN = 'synthetic-主机<&>Credential';

    public function test_site_key_is_independent_persistent_restricted_and_never_regenerated_on_read(): void
    {
        $original = storage_path();
        $dir = sys_get_temp_dir().'/zjmf-credentials-'.bin2hex(random_bytes(10));
        mkdir($dir, 0700);
        $this->app->useStoragePath($dir);
        config(['zjmf.credential_key' => '']);
        try {
            CredentialKey::initialize();
            $file = $dir.'/zjmf-credentials.key';
            $this->assertSame(0600, fileperms($file) & 0777);
            $this->assertSame(32, strlen(CredentialKey::read()));
            $value = cmf_encrypt(self::PLAIN);
            CredentialKey::initialize();
            $this->assertSame(self::PLAIN, cmf_decrypt($value));
            unlink($file);
            $this->expectException(RuntimeException::class);
            cmf_encrypt(self::PLAIN);
        } finally {
            $this->assertFileDoesNotExist($dir.'/zjmf-credentials.key');
            $this->app->useStoragePath($original);
            File::deleteDirectory($dir);
        }
    }

    public function test_context_binding_randomization_and_legacy_compatibility(): void
    {
        $first = cmf_encrypt(self::PLAIN);
        $this->assertNotSame($first, cmf_encrypt(self::PLAIN));
        $this->assertSame(self::PLAIN, cmf_decrypt($first));
        $this->assertSame('', cmf_encrypt(''));
        $this->assertSame(self::PLAIN, cmf_decrypt(cmf_encrypt(self::PLAIN, config('zjmf.aes.key'))));
        $this->assertSame(self::PLAIN, aesPasswordDecode(aesPasswordEncode(self::PLAIN)));
        $this->expectException(DecryptException::class);
        aesPasswordDecode($first);
    }

    public function test_invalid_trailing_bytes_are_rejected(): void
    {
        $value = cmf_encrypt(self::PLAIN);
        $this->expectException(DecryptException::class);
        cmf_decrypt($value.'!');
    }

    public function test_damaged_ciphertext_is_rejected(): void
    {
        $value = cmf_encrypt(self::PLAIN);
        $this->expectException(DecryptException::class);
        cmf_decrypt(substr($value, 0, -12));
    }

    public function test_upgrade_round_trips_legacy_data_and_does_not_rewrite_logs_or_jobs(): void
    {
        $this->fixtures();
        $legacy = cmf_encrypt(self::PLAIN, config('zjmf.aes.key'));
        $notes = "产品名称：合成产品\r\nIP地址：192.0.2.1\r\n附加IP：\r\n主机名：fixture\r\n用户名：root\r\n密码：".self::PLAIN."\r\n操作系统：Linux\r\n端口：22\r\nID：9";
        $cart = json_encode(['products' => [['pid' => 2, 'password' => self::PLAIN]]], JSON_THROW_ON_ERROR);
        $push = json_encode(['password' => self::PLAIN, 'id' => 9], JSON_THROW_ON_ERROR);
        DB::table('host')->insert(['password' => $legacy, 'notes' => $notes]);
        DB::table('servers')->insert(['password' => aesPasswordEncode(self::PLAIN)]);
        DB::table('upper_reaches_res')->insert(['password' => self::PLAIN]);
        DB::table('cart_session')->insert(['uid' => 6, 'cart_data' => $cart]);
        DB::table('zjmf_pushhost')->insert(['post_data' => $push]);
        DB::table('email_log')->insert(['message' => '密码：'.self::PLAIN]);
        DB::table('jobs')->insert(['payload' => $push]);
        $this->assertSame(0, Artisan::call('zjmf:server-credentials'));
        $output = Artisan::output();
        $preview = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(6, array_sum($preview['changes']));
        $this->assertSame(['email_log' => 1, 'jobs' => 1], $preview['review']);
        $this->assertStringNotContainsString('synthetic-', $output);
        $this->assertSame(1, Artisan::call('zjmf:server-credentials', ['--apply' => true]));
        $this->assertSame($legacy, DB::table('host')->value('password'));
        $this->assertSame($notes, DB::table('host')->value('notes'));
        $run = app(ServerCredentialMigration::class);
        $this->assertSame($preview['changes'], $run->run(true)['changes']);
        $current = DB::table('host')->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($current));
        $this->assertSame(self::PLAIN, cmf_decrypt($current));
        $this->assertSame(str_replace('密码：'.self::PLAIN."\r\n", '', $notes), DB::table('host')->value('notes'));
        $this->assertSame(self::PLAIN, aesPasswordDecode(DB::table('servers')->value('password')));
        $this->assertSame(self::PLAIN, CredentialCipher::decrypt(DB::table('upper_reaches_res')->value('password'), 'manual'));
        $this->assertSame(self::PLAIN, CartCredentials::decodeAccount(DB::table('cart_session')->value('cart_data'), 6)['products'][0]['password']);
        $this->assertSame($push, CredentialCipher::decrypt(DB::table('zjmf_pushhost')->value('post_data'), 'pushhost'));
        $this->assertSame('密码：'.self::PLAIN, DB::table('email_log')->value('message'));
        $this->assertSame($push, DB::table('jobs')->value('payload'));
        $again = $run->run(true);
        $this->assertSame(0, array_sum($again['changes']) + array_sum($again['unreadable']));
        $this->assertSame($current, DB::table('host')->value('password'));
    }

    public function test_unrecognized_rows_remain_untouched_and_report_failure_without_values(): void
    {
        $this->fixtures();
        DB::table('host')->insert(['password' => 'bad-legacy-fixture']);
        DB::table('servers')->insert(['password' => 'zcred:1:bad-fixture']);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '{broken']);
        $this->assertSame(1, Artisan::call('zjmf:server-credentials'));
        $this->assertStringNotContainsString('fixture', Artisan::output());
        $this->assertSame(3, array_sum(app(ServerCredentialMigration::class)->run(true)['unreadable']));
        $this->assertSame('bad-legacy-fixture', DB::table('host')->value('password'));
        $this->assertSame('zcred:1:bad-fixture', DB::table('servers')->value('password'));
        $this->assertSame('{broken', DB::table('cart_session')->value('cart_data'));
    }

    public function test_wrong_key_prevents_any_backfill_and_a_valid_key_can_resume(): void
    {
        $this->fixtures();
        $original = config('zjmf.credential_key');
        $legacy = cmf_encrypt(self::PLAIN, config('zjmf.aes.key'));
        DB::table('host')->insert(['password' => $legacy]);
        DB::table('servers')->insert(['password' => CredentialCipher::encrypt(self::PLAIN, 'server')]);
        config(['zjmf.credential_key' => 'base64:'.base64_encode(random_bytes(32))]);
        $migration = app(ServerCredentialMigration::class);
        $report = $migration->run(true);
        $this->assertFalse($report['applied']);
        $this->assertSame(1, $report['invalid_current']);
        $this->assertSame($legacy, DB::table('host')->value('password'));
        config(['zjmf.credential_key' => $original]);
        $this->assertSame(1, $migration->run(true)['changes']['host.password']);
        $this->assertSame(self::PLAIN, cmf_decrypt(DB::table('host')->value('password')));
    }

    public function test_access_hash_upgrade_preserves_settings_and_verifies_existing_ciphertexts(): void
    {
        $this->fixtures();
        Schema::table('servers', static function (Blueprint $table): void {
            $table->string('accesshash', 256)->default('');
            $table->string('server_type')->default('normal');
        });
        $plain = "  legacy\nkey  ";
        DB::table('servers')->insert(['accesshash' => $plain]);
        $mysql = DB::connection()->getDriverName() === 'mysql';
        if ($mysql) {
            $this->assertNull(ServerAccessHash::encrypt($plain));
        }
        $migration = require database_path('migrations/2026_12_23_000001_expand_server_accesshash.php');
        $migration->up();
        $migration->up();
        if ($mysql) {
            $this->assertSame('mediumtext', Schema::getColumnType('servers', 'accesshash'));
        }
        $long = str_repeat('测', 5000);
        DB::table('servers')->insert(['accesshash' => $long]);
        DB::table('servers')->insert(['accesshash' => '']);
        foreach (['dcim', 'dcimcloud'] as $type) {
            DB::table('servers')->insert(['server_type' => $type, 'accesshash' => 'user_prefix:fixture']);
        }
        $service = app(ServerCredentialMigration::class);
        $this->assertSame(2, $service->run(false)['changes']['servers.accesshash']);
        $this->assertSame($plain, DB::table('servers')->where('id', 1)->value('accesshash'));
        $this->assertSame(2, $service->run(true)['changes']['servers.accesshash']);
        $values = DB::table('servers')->orderBy('id')->pluck('accesshash')->all();
        $this->assertSame([$plain, $long, '', 'user_prefix:fixture', 'user_prefix:fixture'], array_map(ServerAccessHash::decode(...), $values));
        $this->assertTrue(CredentialCipher::isEncrypted($values[0]));
        $this->assertTrue(CredentialCipher::isEncrypted($values[1]));
        $this->assertSame(0, array_sum($service->run(true)['changes']));
        DB::table('servers')->where('id', 1)->update(['accesshash' => CredentialCipher::encrypt($plain, 'server')]);
        DB::table('servers')->where('id', 2)->update(['accesshash' => $long]);
        $report = $service->run(true);
        $this->assertFalse($report['applied']);
        $this->assertSame(1, $report['invalid_current']);
        $this->assertSame($long, DB::table('servers')->where('id', 2)->value('accesshash'));
    }

    private function fixtures(): void
    {
        $this->assertIsolatedTestDatabase();
        foreach (['host', 'servers', 'upper_reaches_res'] as $table) {
            Schema::create($table, static function (Blueprint $blueprint): void {
                $blueprint->id();
                $blueprint->string('password', 255)->default('');
                $blueprint->text('notes')->nullable();
            });
        }
        foreach (['cart_session' => 'cart_data', 'zjmf_pushhost' => 'post_data', 'email_log' => 'message', 'jobs' => 'payload'] as $table => $field) {
            Schema::create($table, static function (Blueprint $blueprint) use ($field): void {
                $blueprint->id();
                $blueprint->integer('uid')->default(0);
                $blueprint->text($field)->nullable();
            });
        }
        $migration = require database_path('migrations/2026_12_22_000001_prepare_server_credentials.php');
        $migration->up();
        $migration->up();
        if (DB::connection()->getDriverName() === 'mysql') {
            foreach (['host', 'servers', 'upper_reaches_res'] as $table) {
                $this->assertSame('varchar(2048)', Schema::getColumnType($table, 'password', true));
            }
            $this->assertSame('mediumtext', Schema::getColumnType('cart_session', 'cart_data'));
            $this->assertSame('mediumtext', Schema::getColumnType('zjmf_pushhost', 'post_data'));
        }
    }
}
