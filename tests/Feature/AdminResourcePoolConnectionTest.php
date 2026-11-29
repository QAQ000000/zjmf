<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class AdminResourcePoolConnectionTest extends TestCase
{
    use ProductEditDatabase;

    private const ENDPOINT = 'https://pool.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role_user', 'zjmf_finance_api']);
        Schema::create('option', static fn (Blueprint $table) => $table->id());
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        Http::preventStrayRequests();
    }

    public function test_an_unconfigured_or_insecure_resource_pool_cannot_be_enabled(): void
    {
        foreach (['', 'http://pool.example.test', 'https://user@pool.example.test', 'https://pool.example.test/?redirect=other'] as $url) {
            config(['zjmf.resource_pool_url' => $url]);
            $this->postJson('/admin/agent/resourceinfo', ['username' => 'agent', 'password' => 'test-secret'])
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertSame(0, DB::table('zjmf_finance_api')->count());
        }

        config(['zjmf.resource_pool_url' => self::ENDPOINT]);
        $this->postJson('/admin/agent/resourceinfo', ['username' => 'agent', 'password' => 'test-secret'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('zjmf_finance_api', ['hostname' => self::ENDPOINT, 'is_resource' => 1]);
    }

    public function test_registration_failure_does_not_report_success_or_save_connection_details(): void
    {
        $this->resourceAccount();
        Http::fake([
            self::ENDPOINT.'/resource_login' => Http::response(['status' => 200, 'jwt' => 'fixture-token']),
            self::ENDPOINT.'/cart/all' => Http::response(['status' => 200, 'data' => ['count' => 3]]),
            self::ENDPOINT.'/resource/agentinfo' => Http::response(['status' => 403, 'msg' => 'Registration rejected']),
        ]);
        $this->postJson('/admin/agent/linktoresource')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('data.status', 0)
            ->assertJsonPath('data.desc', 'Registration rejected');
        $this->assertDatabaseHas('zjmf_finance_api', ['id' => 6, 'status' => 0, 'product_num' => 9]);
        $this->assertFalse(Cache::has('zjmf_finance_jwt_6'));
        Http::assertSentCount(3);
    }

    public function test_successful_registration_confirms_the_connection_after_the_remote_accepts(): void
    {
        $this->resourceAccount();
        Http::fake([
            self::ENDPOINT.'/resource_login' => Http::response(['status' => 200, 'jwt' => 'fixture-token']),
            self::ENDPOINT.'/cart/all' => Http::response(['status' => 200, 'data' => ['count' => 3]]),
            self::ENDPOINT.'/resource/agentinfo' => Http::response(['status' => '200']),
        ]);
        $this->postJson('/admin/agent/linktoresource')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.status', 1);
        $this->assertDatabaseHas('zjmf_finance_api', ['id' => 6, 'status' => 1, 'product_num' => 3]);
    }

    public function test_a_changed_or_insecure_saved_endpoint_never_receives_credentials(): void
    {
        $this->resourceAccount('http://pool.example.test');
        Http::fake();
        $this->postJson('/admin/agent/linktoresource')->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(400, zjmfCurl(6, '/cart/all')['status']);
        $this->assertSame(400, zjmfCurlHasFile(6, '/resource/example')['status']);
        $this->assertSame(400, zjmfApiLogin(6, 'http://pool.example.test/resource_login', [])['status']);
        Http::assertNothingSent();
    }

    private function resourceAccount(string $hostname = self::ENDPOINT): void
    {
        config(['zjmf.resource_pool_url' => self::ENDPOINT]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 6, 'username' => 'agent', 'password' => aesPasswordEncode('test-secret'),
            'type' => 'zjmf_api', 'is_resource' => 1, 'is_using' => 1,
            'hostname' => $hostname, 'status' => 0, 'product_num' => 9,
        ]);
    }
}
