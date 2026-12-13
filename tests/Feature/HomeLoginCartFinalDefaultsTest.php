<?php

namespace Tests\Feature;

use App\Services\Cart\Home\ProductCatalogue;
use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\Home\WechatController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeLoginCartFinalDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private const EMAIL = 'final-login@example.invalid';
    private const PASSWORD = 'Synthetic-final-login-72';
    private array $deliveries = [];

    protected function setUp(): void
    {
        Mockery::mock('overload:app\\common\\logic\\Email')->shouldReceive('sendEmailCode')
            ->andReturnUsing(function ($email, $code): bool {
                $this->deliveries[] = compact('email', 'code');
                return true;
            });
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'product_groups', 'products', 'user']);
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        foreach ([
            'cookie_clientarea_nmae' => 'synthetic_final_defaults', 'captcha_trigger_mode' => 'off',
            'second_verify_action_home_type' => 'email,phone', 'allow_login_register' => '0',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('clients')->insert([
            'id' => 7, 'email' => self::EMAIL, 'phonenumber' => '13800138000', 'phone_code' => '86',
            'password' => password_hash(self::PASSWORD, PASSWORD_BCRYPT), 'status' => 1,
        ]);
        $this->withoutExceptionHandling();
    }

    public function test_product_catalog_without_type_and_without_groups_returns_an_array(): void
    {
        $this->getJson('/product_list_page')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('total', 0)->assertJsonPath('data', []);
    }

    public static function productTypes(): array
    {
        return ['generic' => ['', 'hostingaccount', 1], 'bare metal' => ['dcim', 'dcim', 2], 'cloud' => ['dcimcloud', 'dcimcloud', 3]];
    }

    #[DataProvider('productTypes')]
    public function test_product_catalog_preserves_type_filter_and_known_dictionary_values(string $query, string $type, int $group): void
    {
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Selected group', 'type' => $group]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Selected product', 'gid' => 1, 'type' => $type,
            'pay_type' => '{"pay_type":"recurring"}', 'pay_method' => 'prepayment', 'qty' => 5,
        ]);
        $this->getJson('/product_list_page'.($query ? '?type='.$query : ''))->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.0.products.0.id', 11)
            ->assertJsonPath('data.0.products.0.type_zh', config('product_type')[$type])
            ->assertJsonPath('data.0.products.0.pay_type', config('product_paytype')['recurring'])
            ->assertJsonPath('data.0.products.0.qty', 5);
    }

    public static function malformedPayTypes(): array
    {
        return ['empty' => [''], 'invalid JSON' => ['{'], 'JSON scalar' => ['"recurring"'],
            'JSON null' => ['null'], 'missing field' => ['{}'], 'array value' => ['{"pay_type":[]}']];
    }

    #[DataProvider('malformedPayTypes')]
    public function test_product_catalog_handles_unknown_type_and_invalid_pay_type_without_warnings(string $payType): void
    {
        DB::table('product_groups')->insert(['id' => 1, 'type' => 1]);
        DB::table('products')->insert(['id' => 11, 'gid' => 1, 'type' => 'historical_unknown', 'pay_type' => $payType]);
        $this->getJson('/product_list_page')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.products.0.type_zh', '')->assertJsonPath('data.0.products.0.pay_type', '');
    }

    public static function incompleteCredentials(): array
    {
        return ['missing both' => [[]], 'missing password' => [['username' => self::EMAIL]],
            'missing username' => [['password' => self::PASSWORD]], 'null fields' => [['username' => null, 'password' => null]],
            'array fields' => [['username' => [self::EMAIL], 'password' => [self::PASSWORD]]],
            'blank fields' => [['username' => ' ', 'password' => ' ']]];
    }

    #[DataProvider('incompleteCredentials')]
    public function test_second_verification_page_rejects_missing_credentials_with_its_business_error(array $payload): void
    {
        $this->getJson('/login/second_verify_page?'.http_build_query($payload))->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([], $this->deliveries);
    }

    #[DataProvider('incompleteCredentials')]
    public function test_second_verification_send_has_a_uniform_failure_for_incomplete_credentials(array $payload): void
    {
        $this->postJson('/login/second_verify_send', $payload)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([], $this->deliveries);
    }

    public function test_missing_credentials_still_participate_in_captcha_failure_tracking(): void
    {
        updateConfiguration('captcha_trigger_mode', 'threshold');
        updateConfiguration('captcha_threshold', '2');
        updateConfiguration('allow_login_phone_captcha', '1');
        $this->getJson('/login/second_verify_page')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonMissingPath('require_captcha');
        $this->getJson('/login/second_verify_page')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('require_captcha', true);
    }

    public function test_valid_credentials_keep_the_available_delivery_channels_and_missing_options_are_errors(): void
    {
        $credentials = ['username' => self::EMAIL, 'password' => self::PASSWORD];
        $response = $this->getJson('/login/second_verify_page?'.http_build_query($credentials))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['email', 'phone'], array_column($response->json('data.allow_type'), 'name'));
        $this->postJson('/login/second_verify_send', $credentials)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '发送方式错误');
        $this->postJson('/login/second_verify_send', $credentials + ['type' => 'email'])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '非法操作');
        $this->assertSame([], $this->deliveries);
    }

    public function test_valid_second_verification_delivery_keeps_the_cache_and_success_contract(): void
    {
        $this->postJson('/login/second_verify_send', [
            'username' => self::EMAIL, 'password' => self::PASSWORD, 'type' => 'email', 'action' => 'login',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertCount(1, $this->deliveries);
        $this->assertSame(self::EMAIL, $this->deliveries[0]['email']);
        $this->assertSame($this->deliveries[0]['code'], Cache::get('login_'.self::EMAIL));
    }

    public static function cartQueries(): array
    {
        return ['missing' => [[]], 'unrelated' => [['unrelated' => '1']], 'blank' => [['action' => '', 'keywords' => '']]];
    }

    #[DataProvider('cartQueries')]
    public function test_cart_entry_keeps_all_optional_defaults_when_action_and_keywords_are_absent(array $query): void
    {
        $this->cartPage();
        $this->app->bind(ProductCatalogue::class, fn () => Mockery::mock()->shouldNotReceive('globalSearch')->getMock());
        $response = $this->getJson('/cart?'.http_build_query($query))->assertOk()->assertJsonPath('template', 'product');
        foreach (['action', 'keywords', 'pid', 'fid', 'gid', 'carttheme'] as $name) {
            $this->assertSame('', $response->json('data.params.'.$name));
        }
    }

    public function test_cart_keywords_are_passed_to_search_without_changing_product_amounts(): void
    {
        $this->cartPage();
        $cart = Mockery::mock();
        $cart->shouldReceive('globalSearch')->once()->andReturn(['products' => [['id' => 11, 'amount' => '13.55']]]);
        $this->app->bind(ProductCatalogue::class, fn () => $cart);
        $this->getJson('/cart?keywords=fixture')->assertOk()->assertJsonPath('template', 'product')
            ->assertJsonPath('data.params.keywords', 'fixture')->assertJsonPath('data.products.0.amount', '13.55');
    }

    public static function invalidWechatCallbacks(): array
    {
        return ['missing state' => [[], '无效的请求'], 'wrong state' => [['state' => 'wrong', 'code' => 'fixture-code'], '无效的请求'],
            'missing code' => [['state' => 'fixture-state'], '错误的请求'], 'blank code' => [['state' => 'fixture-state', 'code' => ''], '错误的请求'],
            'array code' => [['state' => 'fixture-state', 'code' => ['fixture-code']], '错误的请求']];
    }

    #[DataProvider('invalidWechatCallbacks')]
    public function test_wechat_callback_missing_parameters_stop_before_transport(array $query, string $message): void
    {
        $controller = $this->wechat();
        $this->withSession(['wx_state' => 'fixture-state'])->getJson('/wechat_login_handle?'.http_build_query($query))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
        $this->assertSame([], $controller->requests);
    }

    public function test_valid_wechat_state_and_code_reach_only_the_stubbed_transport(): void
    {
        $controller = $this->wechat();
        $this->withSession(['wx_state' => 'fixture-state'])
            ->getJson('/wechat_login_handle?state=fixture-state&code=fixture-code')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '获取信息错误');
        $this->assertCount(1, $controller->requests);
        $this->assertStringContainsString('code=fixture-code', $controller->requests[0]);
    }

    private function cartPage(): void
    {
        $page = new class extends ViewCartController {
            public function __construct() {}
            public function addFun($request, $cart, $param, $data = []) { return []; }
            protected function productFun($request, $cart, $param, $products) { return ['params' => $param, 'products' => $products]; }
            public function view($tplName, $data = [], $config = []) { return ['template' => $tplName, 'data' => $data]; }
        };
        $this->app->instance(ViewCartController::class, $page);
    }

    private function wechat(): WechatController
    {
        $controller = new class extends WechatController {
            public array $requests = [];
            public function get_data($url) { $this->requests[] = $url; return ['errcode' => 400]; }
        };
        $this->app->instance(WechatController::class, $controller);
        return $controller;
    }
}
