<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ApiController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ApiAccessBoundaryTest extends TestCase
{
    private const ORIGIN = 'https://integration.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('options', static fn (Blueprint $table) => $table->id());
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('api', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('password');
            $table->text('ip');
            $table->integer('create_time')->default(0);
            $table->boolean('is_auto')->default(false);
        });
    }

    public static function statelessEndpoints(): array
    {
        return [
            'api' => ['/api/host_server', 'POST'],
            'openapi' => ['/openapi/user', 'GET'],
            'v1' => ['/v1/user', 'GET'],
        ];
    }

    #[DataProvider('statelessEndpoints')]
    public function test_stateless_routes_accept_explicit_authorization_cross_origin_without_credentials(string $path, string $method): void
    {
        $this->options($path, [], [
            'Origin' => self::ORIGIN,
            'Access-Control-Request-Method' => $method,
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeaderMissing('Access-Control-Allow-Credentials')
            ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type');

        $this->json($method, $path, [], ['Origin' => self::ORIGIN])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->json($method, $path)->assertOk()->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function test_api_web_session_routes_remain_same_origin_including_preflight(): void
    {
        $this->getJson('/api/upgrade/version', ['Origin' => self::ORIGIN])->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
        $this->options('/api/upgrade/version', [], [
            'Origin' => self::ORIGIN,
            'Access-Control-Request-Method' => 'GET',
        ])->assertNoContent()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->getJson('/api/upgrade/version', ['Origin' => url('/')])->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', url('/'))
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_failed_legacy_api_auth_is_limited_across_routes_and_expires(): void
    {
        DB::table('api')->insert(['username' => 'fixture-peer', 'password' => md5('fixture-secret'), 'ip' => '', 'is_auto' => true]);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson('/api/host_server', [], $this->basic('fixture-peer', 'wrong'))
                ->assertOk()->assertJsonPath('msg', '账号或密码错误');
        }
        DB::enableQueryLog();
        $this->postJson('/api/host/free', [], $this->basic('fixture-peer', 'fixture-secret'))
            ->assertStatus(429)->assertJsonPath('status', 429)->assertHeader('Retry-After');
        $this->assertEmpty(DB::getQueryLog());
        DB::disableQueryLog();

        $this->travel(61)->seconds();
        $this->postJson('/api/host_server', ['id' => 0], $this->basic('fixture-peer', 'fixture-secret'))
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
    }

    public function test_admin_creates_hashed_api_credentials_and_authorized_requests_keep_their_ip_contract(): void
    {
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('user_status');
        });
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->app->instance(ApiController::class, (new \ReflectionClass(ApiController::class))->newInstanceWithoutConstructor());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/api', [
            'username' => 'manual-peer',
            'password' => 'fixture:password',
            'ip' => '127.0.0.1',
        ])->assertOk()->assertJsonPath('status', 200);

        $stored = DB::table('api')->where('username', 'manual-peer')->value('password');
        $this->assertSame('argon2id', password_get_info($stored)['algoName']);
        $this->assertTrue(password_verify('fixture:password', $stored));

        $credentials = $this->basic('manual-peer', 'fixture:password');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.17'])
            ->postJson('/api/host_server', ['id' => 0], $credentials)
            ->assertOk()->assertJsonPath('msg', '当前IP不允许访问');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson('/api/host_server', ['id' => 0], $credentials)
            ->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
    }

    private function basic(string $username, string $password): array
    {
        return ['Authorization' => 'Basic '.base64_encode($username.':'.$password)];
    }
}
