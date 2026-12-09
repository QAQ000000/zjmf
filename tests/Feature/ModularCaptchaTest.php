<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use App\Services\Captcha\CaptchaDriverRegistry;
use App\Services\Captcha\CaptchaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as OutboundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Request as ThinkRequest;

class ModularCaptchaTest extends TestCase
{
    private const EMAIL = 'allow_login_email_captcha';
    private const SETTINGS = '/admin/config_general/register_login_captcha';
    private const PAGE = '/admin/config_general/captcha_page';
    private const VALIDATE_URL = 'https://gcaptcha4.geetest.com/validate';
    private const SECRET = 'synthetic-geetest-key';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting')->unique();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email');
            $table->integer('status')->default(1);
        });
        Schema::create('contacts', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            foreach (['email', 'username', 'avatar', 'password'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
        });
        Schema::create('user', function (Blueprint $table) {
            $table->increments('id');
            $table->string('user_login');
            $table->integer('user_status')->default(1);
            $table->integer('is_sale')->default(0);
            $table->integer('only_mine')->default(0);
            $table->integer('all_sale')->default(0);
        });
        DB::table('user')->insert(['id' => 1, 'user_login' => 'modular-captcha-admin']);
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['user', 'usertype', 'description', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['uid', 'create_time', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        foreach (['is_captcha' => '1', self::EMAIL => '1', 'allow_login_email' => '1', 'captcha_length' => '4',
            'captcha_combination' => '1', 'cookie_clientarea_nmae' => 'modular-captcha-client'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }

        $controller = (new \ReflectionClass(ConfigGeneralController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(ConfigGeneralController::class, 'validate'))
            ->setValue($controller, new \app\admin\validate\ConfigGeneralValidate());
        $controller->lang = ['ConfigGen_admin_postGeneral' => 'Captcha settings: %s'];
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['code']);
        parent::tearDown();
    }

    public function test_image_contract_for_legacy_json_and_openapi_clients(): void
    {
        $this->get('/verify?name=' . self::EMAIL)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertMatchesRegularExpression('/^[2345678]{4}$/', $GLOBALS['code']);
        $image = $this->getJson('/verify?format=json&name=' . self::EMAIL)
            ->assertOk()->assertJsonPath('data.required', true)
            ->assertJsonPath('data.driver', 'image')->assertJsonPath('data.meta.mode', 'image')
            ->json('data.challenge.image');
        $this->assertPng($image, 'data:image/png;base64,');
        $this->assertTrue(captcha_check($GLOBALS['code'], self::EMAIL));
        $this->assertFalse(cmf_captcha_check($GLOBALS['code'], self::EMAIL));

        $data = $this->getJson('/openapi/captcha')->assertOk()->assertJsonPath('status', 200)->json('data');
        $this->assertPng($data['img'], 'data:png;base64,');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $data['idtoken']);
        $this->assertSame($GLOBALS['code'], Cache::get('code_' . $data['idtoken'])['code']);
    }

    public function test_openapi_challenge_is_bound_to_its_normalized_account_and_purpose(): void
    {
        updateConfiguration('allow_register_email_captcha', '1');
        $idtoken = $this->getJson('/openapi/captcha?' . http_build_query([
            'name' => self::EMAIL, 'account' => 'Case@example.test',
        ]))->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
        $proof = ['idtoken' => $idtoken, 'captcha' => $GLOBALS['code']];
        $captcha = app(CaptchaManager::class);

        $this->assertTrue($captcha->openApiError('allow_register_email_captcha', $proof, 'case@example.test')['require_captcha']);
        $this->assertTrue($captcha->openApiError(self::EMAIL, $proof, 'another@example.test')['require_captcha']);
        $this->assertNull($captcha->openApiError(self::EMAIL, $proof, 'case@example.test'));
        $this->assertTrue($captcha->openApiError(self::EMAIL, $proof, 'case@example.test')['require_captcha']);
    }

    public function test_legacy_parameterless_openapi_captcha_can_continue_the_same_code_delivery_flow(): void
    {
        $purpose = 'allow_login_code_captcha';
        updateConfiguration($purpose, '1');
        $idtoken = $this->getJson('/openapi/captcha')->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
        $proof = ['idtoken' => $idtoken, 'captcha' => $GLOBALS['code'], 'phone_code' => '+44'];
        $captcha = app(CaptchaManager::class);

        $this->assertNull($captcha->openApiError($purpose, $proof, '7012345678', 'send_code'));
        $this->assertTrue($captcha->openApiError($purpose, $proof, '7012345678', 'send_code')['require_captcha']);
        $this->assertTrue($captcha->openApiError($purpose, $proof, '7012345678')['require_captcha']);
        $proof['code'] = '351467';
        $this->assertNull($captcha->openApiError($purpose, array_replace($proof, ['code' => 351467]), '7012345678', 'code_sent'));
        $this->assertTrue($captcha->openApiError($purpose, array_replace($proof, ['code' => '789321']), '7012345678')['require_captcha']);
        $this->assertTrue($captcha->openApiError($purpose, $proof, '7012345679')['require_captcha']);
        $this->assertTrue($captcha->openApiError($purpose, $proof, '7012345678', 'send_code')['require_captcha']);
        $this->assertTrue($captcha->openApiError(self::EMAIL, $proof, '7012345678')['require_captcha']);
        $this->assertTrue($captcha->openApiError($purpose, array_replace($proof, ['phone_code' => '86']), '7012345678')['require_captcha']);
        $this->assertNull($captcha->openApiError($purpose, array_replace($proof, ['phone_code' => '44']), '7012345678'));
        $this->assertTrue($captcha->openApiError($purpose, $proof, '7012345678')['require_captcha']);
    }

    public function test_parallel_openapi_captcha_verification_consumes_a_shared_challenge_once(): void
    {
        $directory = sys_get_temp_dir() . '/zjmf-openapi-captcha-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        config(['cache.default' => 'captcha_parallel', 'cache.stores.captcha_parallel' => [
            'driver' => 'file', 'path' => $directory . '/cache', 'lock_path' => $directory . '/locks',
        ]]);
        $processes = [];
        try {
            $idtoken = $this->getJson('/openapi/captcha')->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
            $connection = DB::connection()->getConfig();
            foreach (['first', 'second'] as $name) {
                $processes[] = $process = new Process([
                    PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0',
                    base_path('tests/Fixtures/openapi_captcha_parallel.php'),
                    $directory, $idtoken, $GLOBALS['code'], $name,
                ], base_path(), [
                    'APP_ENV' => 'testing', 'ZJMF_TEST_MYSQL' => '1', 'DB_CONNECTION' => 'mysql',
                    'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
                    'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'],
                    'DB_PASSWORD' => $connection['password'], 'DB_PREFIX' => $connection['prefix'],
                    'DB_URL' => '', 'DB_SOCKET' => '',
                    'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
                    'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
                ]);
                $process->setTimeout(15)->start();
            }
            $deadline = microtime(true) + 5;
            while ((!is_file($directory . '/first') || !is_file($directory . '/second')) && microtime(true) < $deadline) {
                usleep(10_000);
            }
            $this->assertFileExists($directory . '/first');
            $this->assertFileExists($directory . '/second');
            touch($directory . '/release');
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $results[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }
            sort($results);
            $this->assertSame([false, true], $results);
            $this->assertFalse(Cache::has('code_' . $idtoken));
        } finally {
            foreach ($processes as $process) {
                $process->stop();
            }
            File::deleteDirectory($directory);
        }
    }

    public function test_image_driver_consumes_proof_even_when_the_legacy_helper_allows_reuse(): void
    {
        updateConfiguration('captcha_configuration', '{"reset":false}');
        $this->get('/verify?name=' . self::EMAIL)->assertHeader('Content-Type', 'image/png');
        $code = $GLOBALS['code'];
        $this->assertTrue(captcha_check($code, self::EMAIL));
        $this->assertTrue(captcha_check($code, self::EMAIL));

        $manager = app(CaptchaManager::class);
        $driver = $manager->driver();
        $input = Request::create('/', 'POST', ['captcha' => $code]);
        $config = $manager->config($driver);
        $this->assertTrue($driver->verify($input, self::EMAIL, $config));
        $this->assertFalse($driver->verify($input, self::EMAIL, $config));
    }

    public function test_two_image_challenges_for_the_same_purpose_are_independent(): void
    {
        $this->withCredentials();
        $endpoint = '/verify?format=json&name=' . self::EMAIL . '&captcha_instance=';
        $first = str_repeat('a', 32);
        $second = str_repeat('b', 32);
        $response = $this->getJson($endpoint . $first)->assertJsonPath('data.required', true);
        $firstCode = $GLOBALS['code'];
        $session = $response->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($session->getName(), $session->getValue());
        $this->getJson($endpoint . $second)->assertJsonPath('data.required', true);
        $secondCode = $GLOBALS['code'];
        $login = ['email' => 'missing@example.test', 'password' => 'fixture-password'];

        foreach ([$first => $firstCode, $second => $secondCode] as $instance => $code) {
            $input = $login + ['captcha_instance' => $instance, 'captcha' => $code];
            $this->postJson('/login_pass_email', $input)
                ->assertJsonPath('msg', '账号或密码错误')->assertJsonMissingPath('require_captcha');
            $this->postJson('/login_pass_email', $input)->assertJsonPath('require_captcha', true);
        }
    }

    public function test_geetest_settings_and_challenge_keep_the_key_private_and_allow_admin_image_fallback(): void
    {
        $this->activateGeetest();
        $this->save(['active_driver' => 'geetest', 'admin_fallback_image' => 1, CaptchaManager::ADMIN => 1,
            'driver_config' => ['captcha_key' => '', 'product' => 'bind']])->assertJsonPath('status', 200);
        $this->save(['active_driver' => 'geetest', 'driver_config' => ['captcha_key' => '********']])
            ->assertJsonPath('status', 200);

        $data = $this->withSession(['ADMIN_ID' => 1])->getJson(self::PAGE)->assertOk()
            ->assertJsonPath('data.active_driver', 'geetest')
            ->assertJsonPath('data.driver_configs.geetest.captcha_key', '********')
            ->assertJsonMissing(['captcha_key' => self::SECRET])->json('data');
        $drivers = array_column($data['drivers'], null, 'key');
        $this->assertSame(['captcha_length', 'captcha_combination'], array_column($drivers['image']['fields'], 'key'));
        $this->assertTrue(array_column($drivers['geetest']['fields'], null, 'key')['captcha_key']['secret']);
        $stored = DB::table('configuration')->where('setting', 'captcha_driver_config_geetest')->value('value');
        $this->assertStringNotContainsString(self::SECRET, $stored);
        $this->assertStringNotContainsString(self::SECRET, implode(' ', DB::table('activity_log')->pluck('description')->all()));

        $this->getJson('/verify?name=' . self::EMAIL)->assertOk()->assertExactJson([
            'status' => 200,
            'data' => [
                'required' => true, 'trigger_mode' => 'always', 'driver' => 'geetest',
                'meta' => app(CaptchaManager::class)->driver()->meta(),
                'challenge' => ['driver' => 'geetest', 'captcha_id' => 'test-public-id', 'product' => 'bind',
                    'script_url' => 'https://static.geetest.com/v4/gt4.js'],
            ],
        ]);
        $this->get('/admin/verify')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertTrue(cmf_captcha_check($GLOBALS['code'], CaptchaManager::ADMIN));
        $this->getJson('/admin/verify?format=json')->assertOk()->assertJsonPath('data.driver', 'image');
        $this->save(['driver_config' => ['api_server' => 'http://example.test']])->assertJsonPath('status', 400);
        $this->save(['driver_config' => ['api_server' => 'https://127.0.0.1']])->assertJsonPath('status', 400);
    }

    public function test_geetest_hmac_failure_timeout_and_replay_use_the_real_driver(): void
    {
        $this->activateGeetest();
        $manager = app(CaptchaManager::class);
        $driver = $manager->driver();
        $config = $manager->config($driver);
        $this->assertSame(self::SECRET, $config['captcha_key']);

        Http::preventStrayRequests();
        Http::fake([self::VALIDATE_URL . '*' => static fn (OutboundRequest $request) => match ($request['lot_number']) {
            'good-lot' => Http::response(['result' => 'success']),
            'bad-lot' => Http::response(['result' => 'fail']),
            'http-error' => Http::response(['result' => 'success'], 201),
            'unavailable' => throw new \Illuminate\Http\Client\ConnectionException('Timed out'),
        }]);

        $payload = ['lot_number' => 'good-lot', 'captcha_output' => 'test-output', 'pass_token' => 'test-token', 'gen_time' => '1700000000'];
        $req = Request::create('/', 'POST', ['captcha_payload' => json_encode($payload)]);
        $this->assertTrue($driver->verify($req, self::EMAIL, $config));
        $this->assertFalse($driver->verify($req, CaptchaManager::ADMIN, $config));
        Http::assertSentCount(1);
        Http::assertSent(fn (OutboundRequest $request) =>
            $request->url() === self::VALIDATE_URL . '?captcha_id=test-public-id'
            && $request->method() === 'POST'
            && $request->data() === $payload + ['sign_token' => hash_hmac('sha256', 'good-lot', self::SECRET)]);

        foreach (['bad-lot', 'http-error', 'unavailable'] as $lot) {
            $req = Request::create('/', 'POST', array_replace($payload, ['lot_number' => $lot]));
            $this->assertFalse($driver->verify($req, self::EMAIL, $config));
        }
        $req = Request::create('/', 'POST', ['captcha_payload' => ['lot_number' => 'bad-lot']]);
        $this->assertFalse($driver->verify($req, self::EMAIL, $config));
        $req = Request::create('/', 'POST', ['captcha_payload' => $payload]);
        $this->assertFalse($driver->verify($req, self::EMAIL, array_replace($config, ['api_server' => 'https://127.0.0.1'])));
    }

    public function test_threshold_tracks_real_login_failures_without_cookies_and_clears_after_verification(): void
    {
        $this->save(['trigger_mode' => 'threshold', 'threshold' => 2])->assertJsonPath('status', 200);
        $this->assertSame('1', configuration('login_error_switch'));
        $this->assertSame('2', configuration('login_error_max_num'));
        $query = '/verify?format=json&name=' . self::EMAIL;
        $input = ['email' => 'missing@example.test', 'password' => 'invalid-test-password'];

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withCredentials();
        $this->withCookie('login_error_log', '99')->getJson($query)->assertJsonPath('data.required', false);
        $this->postJson('/login_pass_email', $input)->assertJsonPath('status', 400)->assertJsonMissingPath('require_captcha');
        $this->postJson('/login_pass_email', $input)->assertJsonPath('require_captcha', true);
        $this->withCookie('login_error_log', '0')->getJson($query)->assertJsonPath('data.required', true);
        $this->postJson('/login_pass_email', $input)->assertJsonPath('require_captcha', true)
            ->assertJsonPath('msg', '图形验证码有误');

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])->getJson($query)
            ->assertJsonPath('data.required', false);
        $challenge = $this->getJson($query . '&account=missing%40example.test')->assertJsonPath('data.required', true);
        $cookie = $challenge->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $this->postJson('/login_pass_email', $input + ['captcha' => $GLOBALS['code']])
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '账号或密码错误')->assertJsonMissingPath('require_captcha');
        $this->getJson($query . '&account=missing%40example.test')->assertJsonPath('data.required', false);

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $manager = app(CaptchaManager::class);
        $this->getJson($query)->assertJsonPath('data.required', true);
        $manager->track(self::EMAIL, static fn () => ['status' => 200], $input['email']);
        $this->getJson($query)->assertJsonPath('data.required', false);
        $this->save(['trigger_mode' => 'off'])->assertJsonPath('status', 200);
        $this->assertSame('0', configuration('is_captcha'));
        $this->assertSame('0', configuration('login_error_switch'));
        $this->getJson($query)->assertJsonPath('data.required', false)->assertJsonPath('data.challenge', []);
    }

    public function test_legacy_settings_form_can_toggle_the_master_switch_with_the_extended_payload(): void
    {
        $data = $this->withSession(['ADMIN_ID' => 1])->getJson(self::PAGE)->json('data');
        $this->assertSame('always', $data['trigger_mode']);
        $this->save(array_replace($data, ['is_captcha' => 0]))->assertJsonPath('status', 200);
        $this->getJson(self::PAGE)->assertJsonPath('data.trigger_mode', 'off')->assertJsonPath('data.is_captcha', 0);

        $data = $this->getJson(self::PAGE)->json('data');
        $this->save(array_replace($data, ['is_captcha' => 1]))->assertJsonPath('status', 200);
        $this->get('/verify?name=' . self::EMAIL)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_installed_module_is_discovered_configured_and_used_via_routes(): void
    {
        $root = sys_get_temp_dir() . '/captcha-test-' . bin2hex(random_bytes(8));
        File::ensureDirectoryExists($root . '/fixture');
        File::ensureDirectoryExists($root . '/assets-only');
        try {
            $imageClass = app(CaptchaDriverRegistry::class)->get('image')::class;
            File::ensureDirectoryExists($root . '/image');
            File::put($root . '/image/driver.php', '<?php return ' . var_export($imageClass, true) . ';');
            File::put($root . '/fixture/driver.php', <<<'PHP'
                <?php
                return \Tests\Feature\FixtureCaptchaDriver::class;
                PHP);
            $this->app->instance(CaptchaDriverRegistry::class, new CaptchaDriverRegistry($root));

            $page = $this->withSession(['ADMIN_ID' => 1])->getJson(self::PAGE)->assertOk();
            $this->assertSame(['fixture', 'image'], array_column($page->json('data.drivers'), 'key'));
            $this->save(['active_driver' => 'fixture', 'trigger_mode' => 'always',
                'driver_config' => ['label' => 'fixture-label']])->assertJsonPath('status', 200);
            $this->getJson('/verify?format=json&name=' . self::EMAIL)->assertJsonPath('data.driver', 'fixture')
                ->assertJsonPath('data.challenge.label', 'fixture-label');
            $this->postJson('/login_pass_email', ['email' => 'missing@example.test', 'password' => 'test-password',
                'captcha' => 'wrong'])->assertJsonPath('require_captcha', true);
            $this->postJson('/login_pass_email', ['email' => 'missing@example.test', 'password' => 'test-password',
                'captcha' => 'fixture-label'])->assertJsonMissingPath('require_captcha')->assertJsonPath('status', 400);

            File::deleteDirectory($root . '/fixture');
            $this->app->instance(CaptchaDriverRegistry::class, new CaptchaDriverRegistry($root));
            $this->getJson('/verify?format=json&name=' . self::EMAIL)->assertJsonPath('data.driver', 'image');
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function save(array $data)
    {
        return $this->withSession(['ADMIN_ID' => 1])->postJson(self::SETTINGS, $data)->assertOk();
    }

    private function activateGeetest(): void
    {
        $this->save(['active_driver' => 'geetest', 'trigger_mode' => 'always',
            'driver_config' => ['captcha_id' => 'test-public-id', 'captcha_key' => self::SECRET]])
            ->assertJsonPath('status', 200);
    }

    private function assertPng(string $value, string $prefix): void
    {
        $this->assertStringStartsWith($prefix, $value);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", base64_decode(substr($value, strlen($prefix)), true));
    }
}

class FixtureCaptchaDriver implements \App\Services\Captcha\Contracts\CaptchaDriver
{
    public function key(): string
    {
        return 'fixture';
    }

    public function meta(): array
    {
        return ['title' => 'Fixture', 'description' => 'Test driver', 'version' => '1.0.0', 'mode' => 'widget'];
    }

    public function fields(): array
    {
        return [['key' => 'label', 'label' => 'Label', 'type' => 'text', 'default' => 'default',
            'required' => true, 'options' => [], 'rules' => ['string'], 'secret' => false]];
    }

    public function challenge(string $purpose, Request $request, array $config): array
    {
        return ['label' => $config['label']];
    }

    public function verify(Request $request, string $purpose, array $config): bool
    {
        return $request->input('captcha') === $config['label'];
    }
}
