<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminCaptchaSettingsTest extends TestCase
{
    private const SWITCHES = [
        'is_captcha',
        'allow_register_phone_captcha', 'allow_register_email_captcha',
        'allow_login_phone_captcha', 'allow_login_email_captcha',
        'allow_login_code_captcha', 'allow_login_id_captcha',
        'allow_phone_forgetpwd_captcha', 'allow_email_forgetpwd_captcha',
        'allow_resetpwd_captcha', 'allow_phone_bind_captcha', 'allow_email_bind_captcha',
        'allow_cancel_sms_captcha', 'allow_cancel_email_captcha',
        'allow_login_admin_captcha', 'allow_setpwd_captcha',
    ];

    private const CONFIG_KEYS = [
        'seKey', 'codeSet', 'expire', 'useZh', 'zhSet', 'useImgBg', 'fontSize',
        'useCurve', 'useNoise', 'imageH', 'imageW', 'length', 'fontttf', 'bg', 'reset',
    ];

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
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin']);

        foreach (array_merge(array_fill_keys(self::SWITCHES, '0'), [
            'captcha_length' => '4',
            'captcha_combination' => '1',
            'captcha_configuration' => '{}',
            'cookie_clientarea_nmae' => 'synthetic-clientarea',
        ]) as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        // Exercise the real routes, actions, helpers and DB writes without unrelated
        // legacy login hooks; admin.check still requires the synthetic admin session.
        $controller = (new \ReflectionClass(ConfigGeneralController::class))
            ->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(ConfigGeneralController::class, 'validate'))
            ->setValue($controller, new \app\admin\validate\ConfigGeneralValidate());
        $controller->lang = ['ConfigGen_admin_postGeneral' => 'Synthetic captcha settings: %s'];
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['code']);
        parent::tearDown();
    }

    public static function switchStates(): array
    {
        return [
            'master enabled with mixed per-action switches' => [1],
            'master disabled with opposite per-action switches' => [0],
        ];
    }

    #[DataProvider('switchStates')]
    public function test_captcha_settings_save_all_switches_and_complete_custom_configuration(
        int $masterEnabled
    ): void {
        $switches = [];
        foreach (self::SWITCHES as $index => $setting) {
            $switches[$setting] = ($index + $masterEnabled) % 2;
        }

        $payload = $switches + [
            'captcha_length' => '6',
            'captcha_combination' => '3',
            'se_key' => 'synthetic-captcha-key',
            'code_set' => 'ACDEFG123456',
            'expire' => 901,
            'use_zh' => false,
            'zh_set' => '测试验证码',
            'use_img_bg' => false,
            'font_size' => 20,
            'use_curve' => false,
            'use_noise' => false,
            'image_h' => 42,
            'image_w' => 160,
            'length' => 6,
            'fontttf' => '',
            'bg' => [0, 64, 255],
            'reset' => false,
        ];
        $expectedConfig = [
            'seKey' => 'synthetic-captcha-key',
            'codeSet' => 'ACDEFG123456',
            'expire' => 901,
            'useZh' => false,
            'zhSet' => '测试验证码',
            'useImgBg' => false,
            'fontSize' => 20,
            'useCurve' => false,
            'useNoise' => false,
            'imageH' => 42,
            'imageW' => 160,
            'length' => 6,
            'fontttf' => '',
            'bg' => [0, 64, 255],
            'reset' => false,
        ];

        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/register_login_captcha', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        foreach ($switches as $setting => $value) {
            $this->assertSame((string) $value, DB::table('configuration')
                ->where('setting', $setting)->value('value'));
        }
        $this->assertSame($expectedConfig, $this->storedCaptchaConfig());
        $this->assertSame(1, DB::table('activity_log')->count());

        $response = $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/config_general/captcha_page')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.captcha_length', '6')
            ->assertJsonPath('data.captcha_combination', '3');
        foreach ($switches as $setting => $value) {
            $response->assertJsonPath('data.'.$setting, $value);
        }
        $this->assertSame($expectedConfig, $response->json('data.captcha_configuration'));
    }

    public static function nestedConfigFormats(): array
    {
        return [
            'camelCase config returned by the settings page' => ['camel'],
            'snake_case config submitted by legacy callers' => ['snake'],
        ];
    }

    #[DataProvider('nestedConfigFormats')]
    public function test_captcha_settings_accept_nested_configuration_and_prioritize_flat_fields(string $format): void
    {
        $payload = $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/config_general/captcha_page')
            ->assertOk()->assertJsonPath('status', 200)->json('data');
        $expectedConfig = $this->nestedCustomConfig();
        $payload['captcha_configuration'] = $format === 'camel'
            ? $expectedConfig : $this->snakeCaseCustomConfig();
        $payload['font_size'] = 18;
        $expectedConfig['fontSize'] = 18;

        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/register_login_captcha', $payload)
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($expectedConfig, $this->storedCaptchaConfig());
        $response = $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/config_general/captcha_page')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($expectedConfig, $response->json('data.captcha_configuration'));
    }

    #[DataProvider('nestedConfigFormats')]
    public function test_general_settings_path_saves_and_reads_submitted_captcha_configuration(string $format): void
    {
        $expectedConfig = $this->nestedCustomConfig();
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/newGeneral', [
                'is_captcha' => '0',
                'allow_login_admin_captcha' => '0',
                'captcha_configuration' => $format === 'camel'
                    ? $expectedConfig : $this->snakeCaseCustomConfig(),
            ])->assertOk()->assertJsonPath('status', 200);

        $config = $this->storedCaptchaConfig();
        $this->assertEqualsCanonicalizing(self::CONFIG_KEYS, array_keys($config));
        $this->assertSame($expectedConfig, $config);

        $response = $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/getConfigOption', ['param' => ['is_captcha']])
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.is_captcha.allow_login_admin_captcha', 0);
        $this->assertSame($config, $response->json('data.is_captcha.captcha_configuration'));
        $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/config_general/captcha_page')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.is_captcha', 0)
            ->assertJsonPath('data.captcha_configuration', $config);
    }

    public static function verificationEndpoints(): array
    {
        return [
            'client captcha image' => ['/verify', 'allow_login_email_captcha'],
            'admin captcha image' => ['/admin/verify', 'allow_login_admin_captcha'],
        ];
    }

    #[DataProvider('verificationEndpoints')]
    public function test_saved_configuration_is_used_by_image_generation_and_both_check_helpers(
        string $endpoint, string $purpose
    ): void {
        $config = array_replace($this->nestedCustomConfig(), [
            'seKey' => 'synthetic-full-chain-key',
            'expire' => 1,
            'fontSize' => 20,
            'fontttf' => '1.ttf',
            'imageW' => 250,
            'imageH' => 70,
            'bg' => [12, 34, 56],
            'reset' => false,
        ]);
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/config_general/register_login_captcha',
                array_fill_keys(self::SWITCHES, 1) + [
                    'captcha_length' => '6',
                    'captcha_combination' => '2',
                    'captcha_configuration' => $config,
                ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($config, $this->storedCaptchaConfig());

        // Image generation is public and does not require submitting a login.
        session()->forget('ADMIN_ID');
        $response = $this->get($endpoint.'?'.http_build_query(['name' => $purpose]))
            ->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertSessionMissing('ADMIN_ID');
        $image = imagecreatefromstring($response->getContent());
        $this->assertNotFalse($image);
        $this->assertSame(250, imagesx($image));
        $this->assertSame(70, imagesy($image));
        $this->assertSame(['red' => 12, 'green' => 34, 'blue' => 56, 'alpha' => 0],
            imagecolorsforindex($image, imagecolorat($image, 0, 0)));

        $code = $GLOBALS['code'];
        $this->assertIsString($code);
        $this->assertSame(6, strlen($code));
        $challenges = array_filter(session()->all(), fn ($value) => is_array($value)
            && isset($value['verify_code'], $value['verify_time']));
        $this->assertCount(1, $challenges);
        $sessionKey = array_key_first($challenges);
        $challenge = $challenges[$sessionKey];

        $this->assertTrue(captcha_check($code, $purpose));
        $this->assertTrue(cmf_captcha_check(strtolower($code), $purpose));
        $this->assertTrue(captcha_check($code, $purpose));
        $this->assertSame($challenge, session()->get($sessionKey), 'reset=false retains the challenge');

        // Captcha uses time(), so modify the isolated session instead of sleeping
        // or changing Carbon's clock, which does not affect this implementation.
        $challenge['verify_time'] = time() - 2;
        session()->put($sessionKey, $challenge);
        $this->assertFalse(captcha_check($code, $purpose));
        $this->assertFalse(cmf_captcha_check($code, $purpose));
        $this->assertFalse(session()->has($sessionKey));
    }

    private function nestedCustomConfig(): array
    {
        return [
            'seKey' => 'synthetic-nested-key',
            'codeSet' => 'ABC123',
            'expire' => 0,
            'useZh' => false,
            'zhSet' => '验证码',
            'useImgBg' => false,
            'fontSize' => 21,
            'useCurve' => false,
            'useNoise' => false,
            'imageH' => 0,
            'imageW' => 160,
            'length' => 6,
            'fontttf' => '',
            'bg' => [0, 64, 255],
            'reset' => false,
        ];
    }

    private function snakeCaseCustomConfig(): array
    {
        return [
            'se_key' => 'synthetic-nested-key',
            'code_set' => 'ABC123',
            'expire' => 0,
            'use_zh' => false,
            'zh_set' => '验证码',
            'use_img_bg' => false,
            'font_size' => 21,
            'use_curve' => false,
            'use_noise' => false,
            'image_h' => 0,
            'image_w' => 160,
            'length' => 6,
            'fontttf' => '',
            'bg' => [0, 64, 255],
            'reset' => false,
        ];
    }

    private function storedCaptchaConfig(): array
    {
        return json_decode(DB::table('configuration')->where('setting', 'captcha_configuration')
            ->value('value'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting')->unique();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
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
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
