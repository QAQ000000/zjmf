<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminExchangeTokenTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role_user', 'zjmf_finance_api']);
        Schema::create('option', static fn (Blueprint $table) => $table->id());
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
    }

    public function test_token_validation_rejects_absent_empty_and_non_string_values(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson('/admin/agent/checktoken')->assertOk()->assertJsonPath('status', 400);

        $this->withSession(['ADMIN_ID' => 1]);
        foreach ([
            'resource_token' => '/admin/agent/checktoken',
            'market_token' => '/admin/app_store/check_token',
        ] as $key => $route) {
            foreach (['', '?token=', '?token%5B%5D=sample'] as $query) {
                $this->getJson($route.$query)->assertOk()->assertJsonPath('status', 400)
                    ->assertJsonMissingPath('license')->assertJsonMissingPath('jwt');
            }

            Cache::put($key, '', 300);
            $this->getJson($route.'?token=')->assertOk()->assertJsonPath('status', 400);
            Cache::put($key, 123, 300);
            $this->getJson($route.'?token=123')->assertOk()->assertJsonPath('status', 400);
        }
    }

    public function test_market_token_is_retained_validated_and_expires(): void
    {
        DB::table('configuration')->insert(['setting' => 'system_license', 'value' => 'fixture-license']);
        $this->withSession(['ADMIN_ID' => 1]);

        $token = $this->issue('/admin/app_store/set_token', 'market_url');
        $this->assertSame($token, Cache::get('market_token'));
        $this->assertSame($token, $this->issue('/admin/app_store/set_token', 'market_url'));
        $this->getJson('/admin/app_store/check_token?token='.rawurlencode($token))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('license', 'fixture-license');
        $this->getJson('/admin/app_store/check_token?token=other')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('license');

        $this->travel(301)->seconds();
        $this->getJson('/admin/app_store/check_token?token='.rawurlencode($token))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('license');
    }

    public function test_resource_token_is_retained_and_only_matches_the_issued_value(): void
    {
        $endpoint = 'https://pool.example.test';
        config(['zjmf.resource_pool_url' => $endpoint]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 6, 'username' => 'fixture-agent', 'password' => aesPasswordEncode('fixture-password'),
            'type' => 'zjmf_api', 'is_resource' => 1, 'is_using' => 1, 'hostname' => $endpoint,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with($endpoint.'/resource_login', [
                'username' => 'fixture-agent', 'password' => 'fixture-password', 'type' => 'agent',
            ], 30, 'POST', [])->andReturn(['status' => 200, 'jwt' => 'fixture-upstream-jwt']);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        $token = $this->issue('/admin/agent/token', 'resource_url');
        $this->assertSame($token, Cache::get('resource_token'));
        $this->assertSame($token, $this->issue('/admin/agent/token', 'resource_url'));
        session()->forget('ADMIN_ID');

        $this->getJson('/admin/agent/checktoken?token=other')->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/admin/agent/checktoken?token='.rawurlencode($token))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('jwt', 'fixture-upstream-jwt');
        $this->travel(301)->seconds();
        $this->getJson('/admin/agent/checktoken?token='.rawurlencode($token))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('jwt');
    }

    public function test_legacy_debug_sign_in_is_retired_without_creating_tokens(): void
    {
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        foreach (['GET', 'HEAD', 'POST'] as $method) {
            $this->json($method, '/admin/config_general/debugmodel', ['shd_debug_model' => 1])
                ->assertNotFound();
        }
        $this->assertNull(Cache::get('shd_debug_model_password'));
        $this->assertNull(Cache::get('shd_debug_model'));
    }

    private function issue(string $route, string $field): string
    {
        $url = $this->postJson($route)->assertOk()->assertJsonPath('status', 200)->json($field);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        $this->assertNotEmpty($query['token']);

        return $query['token'];
    }
}
