<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\DcimController;
use App\Http\Controllers\OpenApi\HostController;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use think\Request as ThinkRequest;

class LegacyControllerAuthInitializationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createFixtures();
        LegacyHomeInitializationProbe::$initializations = 0;
        LegacyOpenApiInitializationProbe::$initializations = 0;
        config(['zjmf.jwt_key' => str_repeat('initialization-test', 2)]);

        // Keep the real constructors, initializers and auth middleware, replacing only
        // the final device action so no upstream or provisioning operation can run.
        Route::post('/__initialization/home/{id}/on', [LegacyHomeInitializationProbe::class, 'on'])
            ->middleware(['web', 'zjmf.check']);
        Route::put('/__initialization/openapi/{id}/on', [LegacyOpenApiInitializationProbe::class, 'on'])
            ->middleware(['web', 'zjmf.check']);
        $this->withoutExceptionHandling();
    }

    public function test_unauthenticated_input_cannot_reach_either_initializer(): void
    {
        DB::enableQueryLog();

        foreach (['post' => 'home', 'put' => 'openapi'] as $method => $area) {
            $this->{$method.'Json'}('/__initialization/'.$area.'/11/on', ['uid' => 7, 'is_api' => 1])
                ->assertOk()->assertJsonPath('status', 405);
        }

        $this->assertSame(0, LegacyHomeInitializationProbe::$initializations);
        $this->assertSame(0, LegacyOpenApiInitializationProbe::$initializations);
        $this->assertFalse(collect(DB::getQueryLog())->contains(
            fn (array $query) => str_contains($query['query'], '"host"')
                || str_contains($query['query'], '"clients"')
        ));
        $this->assertOnlySelectQueries();
    }

    public function test_home_initializer_uses_the_authenticated_identity_for_verification(): void
    {
        Cache::put('on_15500000007', 'synthetic-verification-code');
        Cache::put('on_synthetic@example.invalid', 'synthetic-verification-code');
        $originalHost = (array) DB::table('host')->find(11);
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'JWT '.$this->token())
            ->postJson('/__initialization/home/11/on', [
                'uid' => 99, 'is_api' => 1, 'code' => 'synthetic-verification-code',
            ])
            ->assertOk()->assertExactJson(['status' => 200, 'initialized_uid' => 7, 'initialized_is_api' => 0]);

        $this->assertSame(1, LegacyHomeInitializationProbe::$initializations);
        $this->assertCertificationWasReadForAuthenticatedUser();
        $this->assertSame($originalHost, (array) DB::table('host')->find(11));
        $this->assertOnlySelectQueries();
    }

    public function test_openapi_initializer_accepts_existing_verification_and_certification_without_device_actions(): void
    {
        Cache::put('verification_success8615500000007', true);
        $originalHost = (array) DB::table('host')->find(11);
        DB::enableQueryLog();

        $this->withHeader('Authorization', 'JWT '.$this->token())
            ->putJson('/__initialization/openapi/11/on', ['uid' => 99])
            ->assertOk()->assertExactJson(['status' => 200, 'initialized_uid' => 7]);

        $this->assertSame(1, LegacyOpenApiInitializationProbe::$initializations);
        $this->assertTrue(Cache::get('verification_success8615500000007'));
        $this->assertCertificationWasReadForAuthenticatedUser();
        $this->assertSame($originalHost, (array) DB::table('host')->find(11));
        $this->assertOnlySelectQueries();
    }

    public function test_pending_certification_cannot_use_another_clients_approval(): void
    {
        DB::table('certifi_person')->where('auth_user_id', 7)->update(['status' => 3]);
        DB::table('certifi_person')->insert(['auth_user_id' => 99, 'status' => 1]);
        $authorization = 'JWT '.$this->token();

        Cache::put('on_15500000007', 'synthetic-verification-code');
        $this->withHeader('Authorization', $authorization)
            ->postJson('/__initialization/home/11/on', [
                'uid' => 99, 'code' => 'synthetic-verification-code',
            ])
            ->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('DCIM_CHECK_CERTIFY_ERROR'));

        Cache::put('verification_success8615500000007', true);
        $this->withHeader('Authorization', $authorization)
            ->putJson('/__initialization/openapi/11/on', ['uid' => 99])
            ->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('DCIM_CHECK_CERTIFY_ERROR'));
    }

    private function token(): string
    {
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'initialization-test', 'is_api' => 0],
            'nbf' => time() - 10,
            'exp' => time() + 600,
            'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);

        return $token;
    }

    private function assertCertificationWasReadForAuthenticatedUser(): void
    {
        $queries = collect(DB::getQueryLog())->filter(
            fn (array $query) => str_contains($query['query'], '"certifi_person"')
        );
        $this->assertCount(1, $queries);
        $this->assertSame([7], array_values($queries->first()['bindings']));
    }

    private function assertOnlySelectQueries(): void
    {
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
        }
    }

    private function createFixtures(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        foreach ([
            'cookie_clientarea_nmae' => 'initialization_test_cookie',
            'main_tenance_mode' => '0',
            'home_ip_check' => '0',
            'second_verify_home' => '1',
            'second_verify_action_home' => 'on',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
            $table->integer('second_verify')->default(0);
            $table->string('phone_code')->default('');
            $table->string('phonenumber')->default('');
            $table->string('email')->default('');
        });
        DB::table('clients')->insert([
            'id' => 7, 'second_verify' => 1, 'phone_code' => '86',
            'phonenumber' => '15500000007', 'email' => 'synthetic@example.invalid',
        ]);
        DB::table('clients')->insert(['id' => 99]);
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('serverid');
        });
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 1, 'serverid' => 3]);
        Schema::create('products', fn (Blueprint $table) => $table->integer('id')->primary());
        DB::table('products')->insert(['id' => 1]);
        Schema::create('dcim_servers', function (Blueprint $table) {
            $table->integer('serverid');
            $table->string('is_certifi');
        });
        DB::table('dcim_servers')->insert(['serverid' => 3, 'is_certifi' => '{"on":1}']);
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        DB::table('certifi_person')->insert(['auth_user_id' => 7, 'status' => 1]);
    }
}

class LegacyHomeInitializationProbe extends DcimController
{
    public static int $initializations = 0;

    public function initialize()
    {
        self::$initializations++;
        parent::initialize();
    }

    public function on(ThinkRequest $request)
    {
        return response()->json([
            'status' => 200,
            'initialized_uid' => $this->request->uid,
            'initialized_is_api' => $this->request->is_api,
        ]);
    }
}

class LegacyOpenApiInitializationProbe extends HostController
{
    public static int $initializations = 0;

    public function initialize()
    {
        self::$initializations++;
        parent::initialize();
    }

    public function on()
    {
        return response()->json(['status' => 200, 'initialized_uid' => $this->request->uid]);
    }
}
