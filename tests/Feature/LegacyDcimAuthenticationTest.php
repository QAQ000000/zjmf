<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LegacyDcimAuthenticationTest extends TestCase
{
    private const ROUTE = '/api/host_server';
    private const PASSWORD = 'fixture:dcim-password';
    private const FIRST_IP = '192.0.2.15';
    private const SECOND_IP = '192.0.2.16';

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('api', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('password');
            $table->text('ip');
        });
        DB::table('api')->insert([
            ['username' => 'dcim', 'password' => md5(self::PASSWORD), 'ip' => self::FIRST_IP . ', ' . self::SECOND_IP],
            ['username' => 'other', 'password' => md5(self::PASSWORD), 'ip' => ''],
        ]);
        $this->withServerVariables(['REMOTE_ADDR' => self::FIRST_IP]);
    }

    public function test_legacy_md5_credentials_and_allowed_ip_contract(): void
    {
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
        $upgraded = DB::table('api')->where('username', 'dcim')->value('password');
        $this->assertSame('bcrypt', password_get_info($upgraded)['algoName']);
        $this->assertTrue(password_verify(self::PASSWORD, $upgraded));
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim', prefix: ''))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
        $this->assertSame($upgraded, DB::table('api')->where('username', 'dcim')->value('password'));
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.17'])
            ->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertOk()->assertJsonPath('msg', '当前IP不允许访问');
    }

    public function test_wrong_password_and_disallowed_ip_do_not_upgrade_legacy_hashes(): void
    {
        $stored = md5(self::PASSWORD);
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim', 'wrong'))
            ->assertOk()->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame($stored, DB::table('api')->where('username', 'dcim')->value('password'));
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.17'])
            ->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertOk()->assertJsonPath('msg', '当前IP不允许访问');
        $this->assertSame($stored, DB::table('api')->where('username', 'dcim')->value('password'));
    }

    public function test_failed_authentication_is_throttled_per_normalized_account_and_ip(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim', 'invalid'))
                ->assertOk()->assertJsonPath('msg', '账号或密码错误');
        }
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('DCIM', 'invalid'))
            ->assertStatus(429)->assertJsonPath('status', 429)->assertHeader('Retry-After');
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('other'))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
        $this->withServerVariables(['REMOTE_ADDR' => self::SECOND_IP])
            ->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => self::FIRST_IP])
            ->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
    }

    public function test_malformed_authentication_is_throttled_by_source_ip(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->postJson(self::ROUTE, ['id' => 0], ['Authorization' => 'Basic !'])
                ->assertOk()->assertJsonPath('msg', '参数错误');
        }
        $this->postJson(self::ROUTE, ['id' => 0], $this->credentials('dcim'))
            ->assertStatus(429)->assertJsonPath('status', 429)->assertHeader('Retry-After');
    }

    private function credentials(string $username, string $password = self::PASSWORD, string $prefix = 'Basic '): array
    {
        return ['Authorization' => $prefix . base64_encode($username . ':' . $password)];
    }
}
