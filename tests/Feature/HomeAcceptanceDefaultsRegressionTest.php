<?php

namespace Tests\Feature;

use App\Services\Cart\Home\HomeCartContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Services\Cart\Home\CartContents;
use App\Services\Cart\Home\CartConfigurationDetails;
use App\Http\Controllers\Home\RegisterController;
use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\Home\ViewClientsController;
use App\Http\Controllers\Home\ViewProductDivertController;
use App\Http\LegacyRequest as Request;
use App\Jobs\SendMailJob;
use App\Services\Security\RegistrationEmailAllowlist;
use App\Services\Theme\BladeRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeAcceptanceDefaultsRegressionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        defined('VIEW_TEMPLATE_RETURN_ARRAY') || define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'user', 'customfields', 'customfieldsvalues',
            'plugin', 'hook', 'hook_plugin', 'activity_log', 'activity_log_home', 'admin_log',
            'nav_group', 'nav_group_user', 'affiliates', 'affiliates_user_setting',
            'api_resource_log', 'api_user_product', 'products', 'product_groups', 'pricing',
            'product_divert', 'invoices', 'cart_session', 'host', 'user_product_bates', 'user_products',
            'product_config_links', 'product_config_groups', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        foreach ([
            'language' => 'chinese', 'cookie_clientarea_nmae' => 'acceptance-regression',
            'clientarea_default_themes' => 'QRuser', 'allow_login_phone' => '0', 'allow_phone' => '0',
            'allow_login_email' => '1', 'allow_register_email' => '1', 'allow_register_phone' => '1',
            'allow_email_register_code' => '0', 'captcha_trigger_mode' => 'off', 'sale_reg_setting' => '0',
            'shd_allow_email_send_queue' => '1', 'marketing_emails_opt_in' => '0',
            'affiliate_enabled' => '1', 'affiliate_withdraw' => '10', 'affiliate_type' => '1',
            'affiliate_bates' => '5', 'allow_resource_api' => '1', 'domain' => url('/'), 'web_url' => url('/'),
        ] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'Acceptance client', 'email' => 'existing@example.test',
            'status' => 1, 'currency' => 1, 'api_open' => 1, 'api_password' => aesPasswordEncode('fixture-secret'),
        ]);
        Bus::fake([SendMailJob::class]);
        $this->withoutExceptionHandling();
    }

    public static function publicPages(): array
    {
        return [
            'register without query' => ['/register', 'register'],
            'register with sale referral' => ['/register?sale=2', 'register'],
            'register with affiliate referral' => ['/register?aff=7', 'register'],
            'password reset' => ['/pwreset', 'pwreset'],
            'login' => ['/login', 'login'],
            'login access token' => ['/loginAccessToken', 'loginaccesstoken'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_email_pages_remain_usable_when_phone_login_is_disabled(string $path, string $template): void
    {
        $page = new class extends ViewClientsController {
            public function __construct() {}
            public function zjmf_authorize() { return false; }
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        };
        $this->app->instance(ViewClientsController::class, $page);

        if ($path === '/loginAccessToken') {
            $path .= '?redirect_url='.rawurlencode(url('/callback'));
        }
        $this->getJson($path)->assertOk()->assertJsonPath('template', $template)->assertJsonPath('data.SmsCountry', []);
    }

    public function test_phone_login_bootstrap_and_oauth_keep_the_country_list_shape_when_disabled(): void
    {
        $this->getJson('/mobile_login_page')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data', []);
        $this->getJson('/api/oauth/logined')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.SmsCountry', [])->assertJsonPath('data.Login.allow_login_email', 1)
            ->assertJsonPath('data.Login.allow_login_phone', 0);
    }

    public function test_client_details_receives_the_configured_country_options(): void
    {
        $countries = [['id' => 1, 'name' => 'Fixture country', 'sort' => 0]];
        config(['country.country' => $countries]);
        $this->app->instance(ViewClientsController::class, new class extends ViewClientsController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        });

        $this->getJson('/details', $this->authorization())->assertOk()
            ->assertJsonPath('template', 'details')->assertJsonPath('data.Details.areas.country', $countries);
    }

    public static function registrationModes(): array
    {
        return [
            'email without email code' => ['email', false],
            'email with email code and legacy confirmation' => ['email', true, null, 'repassword'],
            'email allowed subdomain' => ['email', false, 'registration@MAIL.Example.COM'],
            'phone with code' => ['phone', true],
        ];
    }

    #[DataProvider('registrationModes')]
    public function test_registration_without_a_sale_selection_creates_the_client_and_a_valid_login_token(
        string $mode, bool $code, ?string $allowedEmail = null, string $confirmation = 'checkPassword'
    ): void
    {
        updateConfiguration('allow_email_register_code', $code ? '1' : '0');
        updateConfiguration('login_register_custom_require', '[{"name":"qq"}]');
        $payload = ['password' => 'FixturePassword!23', $confirmation => 'FixturePassword!23',
            'password_transport' => 'plain', 'username' => 'New test client'];
        if ($mode === 'email') {
            if ($allowedEmail !== null) {
                $this->enableEmailAllowlist();
            }
            $payload['email'] = $allowedEmail ?? 'registration@example.test';
            if ($code) {
                tp_cache('registeremail'.$payload['email'], '123456', 600);
                $payload['code'] = '123456';
            }
        } else {
            $payload += ['phone_code' => '86', 'phone' => '13800000009', 'code' => '123456'];
            tp_cache('registertel'.$payload['phone'], '123456', 600);
        }

        $response = $this->postJson('/register_'.$mode, $payload)->assertOk()->assertJsonPath('status', 200);
        $client = DB::table('clients')->where('username', $payload['username'])->first();
        $this->assertNotNull($client);
        $this->assertSame(0, (int) $client->sale_id);
        $this->assertTrue(cmf_compare_password($payload['password'], $client->password));
        $jwt = $response->json('jwt');
        $this->assertSame((int) $client->id, (int) \Illuminate\Support\Facades\Cache::get('client_user_login_token_'.$jwt));
        $this->assertSame($client->username, session('user.username'));
        if ($mode === 'email') {
            Bus::assertDispatched(SendMailJob::class);
        }
    }

    public function test_optional_field_does_not_disable_a_following_required_field(): void
    {
        updateConfiguration('login_register_custom_require', '[{"name":"qq"},{"name":"username","require":"1"}]');
        $payload = ['email' => 'registration@example.test', 'password' => 'FixturePassword!23',
            'checkPassword' => 'FixturePassword!23', 'password_transport' => 'plain'];
        $this->postJson('/register_email', $payload)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '姓名必填');
        $this->postJson('/openapi/register', ['email' => $payload])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '姓名必填');
        $this->assertDatabaseCount('clients', 1);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    public function test_registration_rejects_missing_or_invalid_fields_before_registration(): void
    {
        updateConfiguration('allow_email_register_code', '1');
        $this->app->instance(ViewClientsController::class, new class extends ViewClientsController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return ['error' => $data['ErrorMsg']]; }
        });
        $password = 'FixturePassword!23';
        $email = ['email' => 'registration@example.test', 'password' => $password, 'code' => '123456'];
        $phone = ['phone' => '13800000009', 'password' => $password, 'code' => 123456];

        $this->post('/register', $email)->assertOk()->assertJsonPath('error', '两次密码不一致');
        $this->postJson('/register_email', $email)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '两次密码不一致');
        $this->postJson('/register_email', ['email' => $email['email']])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '密码必填');
        $this->postJson('/register_email', ['checkPassword' => $password] + array_diff_key($email, ['code' => true]))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码必填');
        $this->postJson('/register_phone', $phone)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '两次密码不一致');

        foreach ([
            ['/register_email', ['code' => ['123456'], 'checkPassword' => $password] + $email],
            ['/register_phone', ['phone_code' => ['86'], 'repassword' => $password] + $phone],
            ['/register_phone', ['password' => [$password], 'checkPassword' => [$password]] + $phone],
        ] as [$route, $payload]) {
            $this->postJson($route, $payload)->assertOk()->assertJsonPath('status', 400);
        }

        $this->assertDatabaseCount('clients', 1);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    public function test_openapi_reset_page_without_login_channels_still_returns_data(): void
    {
        updateConfiguration('allow_login_email', '0');
        updateConfiguration('allow_login_phone', '0');
        $this->getJson('/openapi/pwreset')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
    }

    public function test_registration_messages_match_company_and_address_limits(): void
    {
        $common = ['password' => 'FixturePassword!23', 'checkPassword' => 'FixturePassword!23', 'code' => '123456'];
        foreach (['/register_email' => ['email' => 'new@example.com'], '/register_phone' => ['phone' => '13800000009']] as $route => $fields) {
            foreach (['companyname' => [50, '公司名'], 'address1' => [100, '地址']] as $key => [$limit, $label]) {
                $this->postJson($route, $common + $fields + [$key => str_repeat('字', $limit + 1)])
                    ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $label.'不超过'.$limit.'个字符');
            }
        }
    }

    public function test_email_registration_rechecks_the_allowlist_even_with_an_issued_code(): void
    {
        $this->enableEmailAllowlist();
        updateConfiguration('allow_email_register_code', '1');
        $email = 'new@example.com.other.test';
        $key = 'registeremail'.$email;
        tp_cache($key, '123456', 600);
        $payload = ['email' => $email, 'code' => '123456', 'password' => 'FixturePassword!23',
            'checkPassword' => 'FixturePassword!23', 'password_transport' => 'plain'];

        $this->postJson('/register_email', $payload)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '该邮箱域名不允许注册');
        $this->assertSame('123456', tp_cache($key));
        $this->assertDatabaseCount('clients', 1);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    public static function registrationPages(): array
    {
        return [
            'register form' => ['/register?action=email'],
            'guest checkout' => ['/cart?action=viewcart&statuscart=checkout'],
        ];
    }

    #[DataProvider('registrationPages')]
    public function test_website_and_checkout_reject_unapproved_email_addresses(string $path): void
    {
        updateConfiguration('login_register_custom_require', '[{"name":"qq"}]');
        $this->enableEmailAllowlist();
        $this->app->instance(ViewClientsController::class, new class extends ViewClientsController {
            public function __construct() {}
            public function zjmf_authorize() { return false; }
            public function view($template, $data = [], $config = []) { return ['error' => $data['ErrorMsg']]; }
        });
        $this->app->instance(ViewCartController::class, new class extends ViewCartController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return ['error' => $data['ErrorMsg']]; }
            public function cartGroupTpl(\think\Request $request, $order_frm_tpl = '', $tpl_type = '') {}
        });
        $this->app->bind(CartContents::class, fn () => new class {
            public function getShopDataPage(\think\Request $request) { return ['status' => 200, 'data' => []]; }
        });
        $this->app->bind(CartConfigurationDetails::class, fn () => new class {
            public function setConfToShopData($data, $req) { return $data; }
        });

        $this->postJson($path, ['email' => 'new@notexample.com', 'password' => 'FixturePassword!23',
            'checkPassword' => 'FixturePassword!23', 'password_transport' => 'plain',
            'terms' => '1', 'register_or_login' => 'register', 'phone_code' => ''])
            ->assertOk()->assertJsonPath('error', '该邮箱域名不允许注册');
        $this->assertDatabaseCount('clients', 1);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    public function test_openapi_checks_registration_email_and_the_optional_email_from_phone_registration(): void
    {
        updateConfiguration('login_register_custom_require', '[{"name":"qq"}]');
        $this->enableEmailAllowlist();
        $email = 'new@notexample.com';
        $payload = ['email' => $email, 'password' => 'FixturePassword!23', 'sale_id' => 0,
            'system_fields' => ['username' => 'API test client']];
        $phone = ['phone' => '13800000009', 'phone_code' => '86', 'code' => '123456'];
        Cache::put('verification_code_register_phone8613800000009', '123456', 600);

        $this->postJson('/openapi/register', ['email' => $payload])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', 'This email domain is not allowed for registration');
        $this->postJson('/openapi/register', ['phone' => $phone + $payload])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', 'This email domain is not allowed for registration');
        $this->assertDatabaseCount('clients', 1);
        Bus::assertNotDispatched(SendMailJob::class);

        $payload['email'] = 'new@MAIL.Example.COM';
        $this->postJson('/openapi/register', ['email' => $payload])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['email' => $payload['email']]);
        $this->postJson('/openapi/register', ['phone' => $phone + array_diff_key($payload, ['email' => true])])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['phonenumber' => $phone['phone'], 'email' => '']);
    }

    public function test_openapi_optional_username_matches_the_saved_client_for_both_channels(): void
    {
        updateConfiguration('login_register_custom_require', '[{"name":"username","require":"0"}]');
        $phone = '13800000009';
        Cache::put('verification_code_register_phone86'.$phone, '123456', 600);
        foreach ([
            ['email', ['email' => 'alice@example.com'], 'alice'],
            ['email', ['email' => 'bob@example.com', 'system_fields' => ['username' => '']], 'bob'],
            ['phone', ['phone' => $phone, 'code' => '123456', 'system_fields' => []], $phone],
        ] as [$channel, $payload, $expected]) {
            $response = $this->postJson('/openapi/register', [$channel => $payload + ['password' => 'FixturePassword!23']])
                ->assertOk()->assertJsonPath('status', 200);
            $identity = \App\Support\ClientJwt::decode($response->json('jwt'))->userinfo;
            $this->assertSame($expected, $identity->username);
            $this->assertDatabaseHas('clients', ['id' => $identity->id, 'username' => $expected]);
        }
    }

    public function test_openapi_validates_nested_profile_lengths_before_writing(): void
    {
        $payload = ['email' => 'profile@example.com', 'password' => 'FixturePassword!23'];
        foreach (['username' => 20, 'qq' => 20, 'companyname' => 50, 'address1' => 100] as $name => $limit) {
            $payload['system_fields'][$name] = str_repeat('字', $limit + 1);
            $response = $this->postJson('/openapi/register', ['email' => $payload])
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertStringContainsString($limit.' characters', $response->json('msg'));
            $this->assertDatabaseCount('clients', 1);
            $payload['system_fields'][$name] = str_repeat('字', $limit);
        }
        $this->postJson('/openapi/register', ['email' => $payload])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', $payload['system_fields']);
    }

    public function test_openapi_custom_field_failure_rolls_back_client_before_notifications(): void
    {
        DB::table('customfields')->insert(['id' => 81, 'type' => 'client', 'fieldname' => 'Example']);
        $this->rejectDatabaseWrite('fail_profile', 'INSERT', 'customfieldsvalues', 'fixture profile failure');
        $this->postJson('/openapi/register', ['email' => [
            'email' => 'rollback@example.com', 'password' => 'FixturePassword!23', 'custom_fields' => [81 => 'abc'],
        ]])->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('customfieldsvalues', 0);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    private function enableEmailAllowlist(): void
    {
        updateConfiguration(RegistrationEmailAllowlist::ENABLED, '1');
        updateConfiguration(RegistrationEmailAllowlist::DOMAINS, 'example.com');
    }

    public static function salesModes(): array
    {
        return [
            'selection disabled' => ['0', '0', false, 0],
            'random allocation without sales' => ['1', '1', false, 0],
            'sequential allocation without sales' => ['1', '0', false, 0],
            'random allocation' => ['1', '1', true, 21],
            'sequential allocation' => ['1', '0', true, 21],
        ];
    }

    #[DataProvider('salesModes')]
    public function test_default_sales_allocation_always_returns_a_numeric_sales_id(string $setting, string $auto, bool $hasSale, int $expected): void
    {
        updateConfiguration('sale_reg_setting', $setting);
        updateConfiguration('sale_auto_setting', $auto);
        if ($hasSale) {
            DB::table('user')->insert(['id' => 21, 'is_sale' => 1, 'user_login' => 'Fixture sales']);
        }
        $controller = new RegisterController();
        $this->assertSame($expected, $controller->getSalerId());
        $this->assertSame(33, $controller->getSalerId('33'));
    }

    public function test_disabled_affiliate_page_redirects_before_loading_affiliate_data(): void
    {
        updateConfiguration('affiliate_enabled', '0');
        $this->get('/affiliates')->assertRedirect('/login');
        $headers = $this->authorization();

        DB::enableQueryLog();
        foreach (['/affiliates', '/affiliates?action=affbuyrecord', '/affiliates?action=withdrawrecord',
            '/affiliates?action=useraffilist'] as $url) {
            $this->get($url, $headers)->assertRedirect('/clientarea');
        }
        foreach (DB::getQueryLog() as $query) {
            $this->assertStringNotContainsString('affiliates', $query['query']);
        }
    }

    public function test_unactivated_affiliate_page_returns_empty_data_without_creating_an_affiliate(): void
    {
        $page = new class extends ViewClientsController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        };
        $this->app->instance(ViewClientsController::class, $page);
        $this->getJson('/affiliates', $this->authorization())->assertOk()->assertJsonPath('data.Affiliates.aff', 0)
            ->assertJsonPath('data.Affiliates.data', [])->assertJsonPath('data.Affiliates.datarr', [])
            ->assertJsonPath('data.Affiliates.is_withdraw', false);
        $this->assertDatabaseCount('affiliates', 0);
        $this->assertDatabaseCount('affiliates_user_setting', 0);
    }

    public function test_disabled_contract_pages_redirect_before_loading_contract_data(): void
    {
        updateConfiguration('contract_open', '0');
        $headers = $this->authorization();
        foreach (['/contract', '/contracthost'] as $url) {
            $this->get($url)->assertRedirect('/login');
            $this->get($url, $headers)->assertRedirect('/clientarea');
        }
    }

    public function test_activated_affiliate_without_individual_settings_uses_global_commission_settings(): void
    {
        DB::table('affiliates')->insert(['id' => 11, 'uid' => 7, 'balance' => '20.00', 'url_identy' => 'fixture-affiliate']);
        $request = Request::create('/affindex');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $result = (new \App\Http\Controllers\Home\UserAffiliateController())->affindex(new ThinkRequest($request));
        $this->assertSame(200, $result['status']);
        $this->assertSame('¥5.00', $result['datarr'][0]['affiliate_bates']);
        $this->assertTrue($result['is_withdraw']);
    }

    public static function apiCounts(): array
    {
        return ['all zero' => [0, 0, 0, '0%', 1], 'new traffic' => [2, 0, 0, '100%', 1], 'traffic falls to zero' => [0, 0, 2, '0%', 0], 'normal base' => [3, 2, 1, '150%', 1]];
    }

    #[DataProvider('apiCounts')]
    public function test_api_summary_handles_zero_comparison_counts(int $today, int $yesterday, int $before, string $ratio, int $up): void
    {
        foreach ([$today, $yesterday, $before] as $days => $count) {
            for ($i = 0; $i < $count; $i++) {
                DB::table('api_resource_log')->insert(['uid' => 7, 'create_time' => strtotime('-'.$days.' days noon')]);
            }
        }
        $this->getJson('/zjmf_finance_api/summary', $this->authorization())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.client.ratio', $ratio)->assertJsonPath('data.client.up', $up);
    }

    public function test_api_management_page_follows_the_saved_enable_and_disable_state(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        DB::table('clients')->where('id', 7)->update(['api_open' => 0]);
        $this->app->bind(ViewClientsController::class, fn () => new class extends ViewClientsController {
            public function view($template, $data = [], $config = [])
            {
                return app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.apimanage', $data + [
                    'Lang' => ['api_no_open_title' => 'Synthetic API disabled', 'api_no_open_title_total' => 'Synthetic API unavailable'],
                ], config: ['autoinclude' => false]);
            }
        });
        $headers = $this->authorization();

        $this->assertApiManagementState($headers, false);
        $this->postJson('/zjmf_finance_api/open', ['api_open' => 1], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 1]);
        $this->assertApiManagementState($headers, true);

        $this->postJson('/zjmf_finance_api/open', ['api_open' => 0], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 0]);
        $this->assertApiManagementState($headers, false);
    }

    private function assertApiManagementState(array $headers, bool $enabled): void
    {
        foreach (Route::getRoutes() as $route) {
            if ($route->uri() === 'apimanage') {
                $route->flushController();
            }
        }
        $response = $this->get('/apimanage', $headers)->assertOk();
        $document = new \DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertCount($enabled ? 0 : 1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " api-apply ")]'));
        $this->assertCount($enabled ? 1 : 0, $xpath->query('//*[@id="closeApi"]'));
        $this->assertCount($enabled ? 0 : 1, $xpath->query('//script[@data-qruser-config="qruser-api-open"]'));
        $this->assertCount($enabled ? 1 : 0, $xpath->query('//script[@data-qruser-config="qruser-api-summary"]'));
    }

    public function test_transfer_list_passes_real_pagination_and_excludes_other_clients(): void
    {
        for ($id = 1; $id <= 23; $id++) {
            DB::table('product_divert')->insert(['id' => $id, 'push_userid' => $id % 2 ? 7 : 8, 'pull_userid' => $id % 2 ? 8 : 7]);
        }
        DB::table('product_divert')->insert(['id' => 24, 'push_userid' => 8, 'pull_userid' => 9]);
        $page = new class extends ViewProductDivertController {
            public function __construct() {}
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        };
        $this->app->instance(ViewProductDivertController::class, $page);
        $this->getJson('/product_divert/pushpulllist?page=2&limit=10', $this->authorization())->assertOk()
            ->assertJsonPath('data.Limit', 10)->assertJsonPath('data.Total', 23)
            ->assertJsonCount(10, 'data.product_divert')->assertJsonPath('data.product_divert.0.id', 13);
        $this->getJson('/product_divert/pushpulllist', $this->authorization())->assertOk()->assertJsonPath('data.Limit', 20)
            ->assertJsonCount(20, 'data.product_divert');
    }

    public function test_transfer_blade_renders_an_empty_default_page_without_pagination_variables(): void
    {
        view()->addNamespace('theme', resource_path('views/themes/clientarea/QRuser'));
        $html = view('themes.clientarea.QRuser.product_divert.pushpulllist', ['product_divert' => [], 'Lang' => [], 'themeAssetRoot' => '/themes/clientarea/QRuser'])->render();
        $this->assertStringContainsString('value="20" selected', $html);
        $this->assertStringContainsString('共 0 条', $html);
    }

    public function test_web_configuration_submit_adds_a_product_without_configoption_or_promocode(): void
    {
        DB::table('product_groups')->insert(['id' => 21]);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 21, 'groupid' => 1, 'name' => 'No configurable options', 'type' => 'other',
            'qty' => 100, 'allow_qty' => 1, 'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0,"pay_ontrial_num":1,"pay_ontrial_cycle":0}',
        ]);
        $price = ['type' => 'product', 'relid' => 11, 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $price[$amount] = -1;
            $price[$setup] = 0;
        }
        $price['monthly'] = '10.37';
        $price['msetupfee'] = '2.15';
        DB::table('pricing')->insert($price);
        $request = Request::create('/cart?action=configureproduct&pid=11', 'POST', ['pid' => 11, 'billingcycle' => 'monthly', 'currencyid' => 1, 'qty' => 1]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $page = new class extends ViewCartController {
            public function __construct() { $this->ViewModel = (object) ["domain" => "http://localhost"]; }
            public function submit($request, $cart) { return $this->confProductFun($request, $cart, $request->param()); }
        };
        try {
            $input = new ThinkRequest($request);
            $page->submit($input, HomeCartContext::forRequest($input));
            $this->fail('The successful add must reach the redirect boundary.');
        } catch (HttpResponseException $exception) {
            $this->assertSame("http://localhost/cart?action=viewcart", $exception->getResponse()->headers->get("Location"));
            $stored = json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(11, $stored['products'][0]['pid']);
            $this->assertSame([], $stored['products'][0]['configoptions']);
            $this->assertSame('', $stored['promo']);
        }
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Acceptance client'])];
    }
}
