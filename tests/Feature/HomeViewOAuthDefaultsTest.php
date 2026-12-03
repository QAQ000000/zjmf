<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CreditLimitController;
use App\Http\Controllers\Home\CertificationController;
use App\Http\Controllers\Home\DownController;
use App\Http\Controllers\Home\HostController;
use App\Http\Controllers\Home\OauthController;
use App\Http\Controllers\Home\PayController;
use App\Http\Controllers\Home\SystemMessageController;
use App\Http\Controllers\Home\UserAffiliateController;
use App\Http\Controllers\Home\TicketController;
use App\Http\Controllers\Home\UserInvoiceController;
use App\Http\Controllers\Home\ViewClientsController;
use App\Http\Controllers\Home\VoucherController;
use App\Http\Controllers\Home\ZjmfFinanceApiController;
use App\Http\LegacyRequest;
use App\Services\Theme\BladeRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Arr;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeViewOAuthDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalSession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        defined('VIEW_TEMPLATE_RETURN_ARRAY') || define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->originalSession = $_SESSION ?? [];
        $_SESSION = [];
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'language', 'value' => 'chinese'],
            ['setting' => 'clientarea_default_themes', 'value' => 'QRuser'],
        ]);
        Schema::create('invoices', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->string('status')->default('Paid');
            $table->string('invoice_num')->default('');
            $table->decimal('subtotal', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('type')->default('product');
            $table->integer('use_credit_limit')->default(0);
            $table->integer('invoice_id')->default(0);
            $table->integer('is_delete')->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->decimal('credit', 10, 2)->default(0);
            $table->decimal('credit_limit', 10, 2)->default(0);
            $table->integer('is_open_credit_limit')->default(0);
            $table->integer('currency')->default(1);
            $table->string('phonenumber')->default('');
        });
        foreach (['news_type', 'news_menu'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('hidden')->default(0);
                $table->integer('parent_id')->default(0);
            });
        }
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->originalSession;
        parent::tearDown();
    }

    public static function detailPages(): array
    {
        return [
            'invoice' => ['viewbilling', UserInvoiceController::class, 'getInvoicesDetail', 'ViewBilling', []],
            'ticket' => ['viewticket', TicketController::class, 'ticketDetail', 'ViewTicket', []],
            'used credit' => ['creditdetail', CreditLimitController::class, 'creditLimitUsed', 'CreditUsedDetail', ['action' => 'used']],
            'credit invoice' => ['creditdetail', CreditLimitController::class, 'creditLimitInvoice', 'CreditDetail', []],
            'batch renewal' => ['mulitrenew', HostController::class, 'postBatchRenewPage', 'MultiRenew', []],
        ];
    }

    public function test_credit_limit_transactions_render_with_the_authenticated_clients_currency(): void
    {
        $this->createProductEditTables(['invoice_items', 'currencies', 'plugin']);
        Schema::table('invoices', function (Blueprint $table): void {
            foreach (['create_time', 'due_time', 'paid_time', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('payment')->default('');
        });
        DB::table('clients')->insert([
            ['id' => 7, 'currency' => 2],
            ['id' => 9, 'currency' => 1],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'EUR', 'prefix' => '€', 'suffix' => ' EUR', 'default' => 0],
        ]);
        DB::table('invoices')->insert([
            ['id' => 51, 'uid' => 7, 'subtotal' => '13.55', 'use_credit_limit' => 1],
            ['id' => 90, 'uid' => 9, 'subtotal' => '9.99', 'use_credit_limit' => 1],
        ]);

        $page = $this->page()->transaction($this->request('/transaction', ['action' => 'credit_limit', 'uid' => 9]));

        $this->assertSame('EUR', $page['data']['Currency']['code']);
        $this->assertSame(1, $page['data']['Total']);
        $this->assertSame([51], array_column($page['data']['Transaction'], 'id'));
        $html = $this->render($page);
        $this->assertStringContainsString('€13.55 EUR', $html);
        $this->assertStringNotContainsString('#90', $html);
    }

    #[DataProvider('detailPages')]
    public function test_missing_detail_data_renders_an_empty_fragment_without_warnings(
        string $method, string $class, string $apiMethod, string $key, array $query
    ): void {
        $this->stubResponse($class, $apiMethod, ['status' => 400, 'msg' => 'Record unavailable']);
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'subtotal' => '13.55']);

        $page = $this->page()->{$method}($this->request('/'.$method, $query + ['id' => 51]));

        $this->assertSame([], $page['data'][$key]);
        $this->assertNotEmpty($page['data']['Title']);
        $html = $this->render($page);
        $this->assertStringContainsString('card', $html);
        $this->assertStringNotContainsString('Undefined array key', $html);
        if ($method === 'viewbilling') {
            $this->assertSame('Paid', $page['data']['Pay']['PayStatus']);
            $this->assertEquals('13.55', $page['data']['Pay']['total']);
        }
    }

    #[DataProvider('detailPages')]
    public function test_successful_detail_data_and_amounts_remain_unchanged(
        string $method, string $class, string $apiMethod, string $key, array $query
    ): void {
        $payload = ['currency' => ['prefix' => '¥', 'suffix' => '元'], 'total' => '13.55', 'fixture' => $key];
        $this->stubResponse($class, $apiMethod, ['status' => 200, 'data' => $payload]);
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'subtotal' => '13.55']);

        $page = $this->page()->{$method}($this->request('/'.$method, $query + ['id' => 51]));

        $this->assertSame($payload, $page['data'][$key]);
        $this->assertEquals('13.55', DB::table('invoices')->where('id', 51)->value('subtotal'));
    }

    public static function creditPreviews(): array
    {
        return ['normal denied' => ['viewbilling', false], 'credit denied' => ['creditdetail', false],
            'normal success' => ['viewbilling', true], 'credit success' => ['creditdetail', true]];
    }

    public static function additionalDataProjections(): array
    {
        $pages = [
            'add funds' => ['addfunds', PayController::class, ['rechargePage'], 'Addfunds.addfunds', []],
            'ticket form' => ['submitticket', TicketController::class, ['getOpenTicketPage', 'getDepartmentList'], 'SubmitTicket.ticketpage', []],
            'invoice application' => ['invoicelist', VoucherController::class, ['getVoucherDetail', 'getCurrency'], 'Invoicedetail', ['id' => 51, 'action' => 'check']],
            'invoice company' => ['invoicecompany', VoucherController::class, ['getVoucherInfo'], 'Invoicecompany', ['id' => 51, 'action' => 'edit']],
            'downloads' => ['downloads', DownController::class, ['cates'], 'Downloads.downloads', []],
        ];
        $cases = [];
        foreach ($pages as $name => $page) {
            foreach (['missing' => ['status' => 400], 'null' => ['status' => 200, 'data' => null],
                'populated' => ['status' => 200, 'data' => ['fixture' => $name]]] as $state => $response) {
                $cases[$name.' '.$state] = [...$page, $response];
            }
        }
        return $cases;
    }

    #[DataProvider('additionalDataProjections')]
    public function test_other_public_view_projections_preserve_array_payloads_and_default_missing_or_null_data(
        string $method, string $class, array $apiMethods, string $key, array $query, array $response
    ): void {
        $mock = Mockery::mock($class);
        foreach ($apiMethods as $apiMethod) {
            $mock->shouldReceive($apiMethod)->once()->andReturn($response);
        }
        $this->app->instance($class, $mock);

        $page = $this->page()->{$method}($this->request('/'.$method, $query));

        $this->assertSame($response['data'] ?? [], Arr::get($page['data'], $key));
        $this->assertIsArray(Arr::get($page['data'], $key));
        if ($method === 'submitticket') {
            $this->assertSame($response['data'] ?? [], $page['data']['SubmitTicket']['department']);
        } elseif ($method === 'invoicelist') {
            $this->assertSame([], $page['data']['Currency']);
        }
        $this->assertNotEmpty($this->render($page));
    }

    public static function emptyApiData(): array
    {
        return ['missing' => [['status' => 400, 'msg' => 'Unavailable']],
            'null' => [['status' => 200, 'data' => null]], 'empty' => [['status' => 200, 'data' => []]]];
    }

    #[DataProvider('emptyApiData')]
    public function test_api_management_defaults_disabled_when_no_client_api_data_is_available(array $response): void
    {
        $this->stubResponse(ZjmfFinanceApiController::class, 'summary', $response);

        $page = $this->page()->apiManage($this->request('/apimanage'));

        $this->assertSame(0, $page['data']['api_open']);
        if (($response['status'] ?? 0) === 200) {
            $this->assertSame([], $page['data']['API']);
        }
        $this->assertNotEmpty($this->render($page));
    }

    #[DataProvider('emptyApiData')]
    public function test_denied_or_empty_certification_bootstrap_renders_without_starting_a_plugin_or_payment(array $response): void
    {
        $this->stubResponse(CertificationController::class, 'certifi', $response);

        $page = $this->page()->verified($this->request('/verified'));

        $this->assertSame([], $page['data']['Verified']);
        $this->assertSame($response['msg'] ?? lang('ERROR MESSAGE'), $page['data']['ErrorMsg']);
        $this->assertNotEmpty($this->render($page));
        $this->assertFalse(Schema::hasTable('certifi_log'));
    }

    #[DataProvider('emptyApiData')]
    public function test_affiliate_projection_has_safe_empty_metadata_when_its_api_omits_data(array $response): void
    {
        $mock = Mockery::mock(UserAffiliateController::class);
        $mock->shouldReceive('affpage')->once()->andReturn($response);
        $mock->shouldReceive('affindex')->once()->andReturn($response);
        $this->app->instance(UserAffiliateController::class, $mock);

        $page = $this->page()->affiliates($this->request('/affiliates'));

        $this->assertSame([], $page['data']['Affiliates']['data']);
        $this->assertSame(0, $page['data']['Affiliates']['aff']);
        $this->assertSame([], $page['data']['Affiliates']['datarr']);
        $this->assertSame(0, $page['data']['Affiliates']['is_withdraw']);
        $this->assertNotEmpty($this->render($page));
    }

    #[DataProvider('emptyApiData')]
    public function test_message_projection_paginates_an_empty_response_without_assuming_list_metadata(array $response): void
    {
        $mock = Mockery::mock(SystemMessageController::class);
        $mock->shouldReceive('getMessageList')->once()->andReturn($response);
        $mock->shouldReceive('getUnreadList')->once()->andReturn($response);
        $this->app->instance(SystemMessageController::class, $mock);

        $page = $this->page()->message($this->request('/message'));

        $this->assertSame([], $page['data']['Message']);
        $this->assertSame([], $page['data']['Sys_messgage_unread']);
        $this->assertSame(0, $page['data']['Total']);
        $this->assertSame(20, $page['data']['Limit']);
        $this->assertNotEmpty($this->render($page));
    }

    #[DataProvider('emptyApiData')]
    public function test_support_ticket_projection_defaults_its_list_and_pagination_together(array $response): void
    {
        $this->stubResponse(TicketController::class, 'getList', $response);

        $page = $this->page()->supporttickets($this->request('/supporttickets'));

        $this->assertSame([], $page['data']['SupportTickets']);
        $this->assertSame(0, $page['data']['Total']);
        $this->assertSame(20, $page['data']['Limit']);
        $this->assertNotEmpty($this->render($page));
    }

    #[DataProvider('creditPreviews')]
    public function test_credit_preview_failures_render_business_errors_and_success_keeps_amounts(string $method, bool $success): void
    {
        $this->stubResponse($method === 'viewbilling' ? UserInvoiceController::class : CreditLimitController::class,
            $method === 'viewbilling' ? 'getInvoicesDetail' : 'creditLimitInvoice', ['status' => 200, 'data' => []]);
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'status' => 'Unpaid', 'subtotal' => '13.55', 'total' => '13.55']);
        DB::table('clients')->insert(['id' => 7, 'credit' => '5.25']);
        $pay = Mockery::mock(PayController::class);
        $pay->shouldReceive('useCreditPage')->once()->andReturn($success ? [
            'status' => 200, 'data' => ['gateway_list' => [], 'payment' => '', 'total' => '13.55', 'credit' => '5.25',
                'invoiceid' => 51, 'deduction' => '5.25', 'currency' => ['prefix' => '¥', 'suffix' => '元']],
        ] : ['status' => 406, 'msg' => '账单未找到或不可支付']);
        if ($success) {
            $pay->shouldReceive('startPay')->once()->andReturn(['status' => 400, 'msg' => 'Gateway unavailable']);
        } else {
            $pay->shouldNotReceive('startPay');
        }
        $this->app->instance(PayController::class, $pay);

        $page = $this->page()->{$method}($this->request('/'.$method, ['id' => 51]));

        $this->assertSame($success ? 'Gateway unavailable' : '账单未找到或不可支付', $page['data']['ErrorMsg']);
        $this->assertEquals('13.55', $page['data']['Pay']['total']);
        $this->assertEquals(51, $page['data']['Pay']['invoiceid']);
        if ($success) {
            $this->assertSame('¥13.55元', $page['data']['Pay']['total_desc']);
            $this->assertSame('5.25', $page['data']['Pay']['deduction']);
        }
        $this->assertEquals('5.25', DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame('Unpaid', DB::table('invoices')->where('id', 51)->value('status'));
        $this->assertNotEmpty($this->render($page));
    }

    public static function unavailableInvoices(): array
    {
        return [
            'missing normal invoice' => ['viewbilling', 0, '/billing'],
            'other client normal invoice' => ['viewbilling', 8, '/billing'],
            'missing credit invoice' => ['creditdetail', 0, '/credit'],
            'other client credit invoice' => ['creditdetail', 8, '/credit'],
        ];
    }

    #[DataProvider('unavailableInvoices')]
    public function test_unavailable_invoice_detail_does_not_enter_payment_processing(string $method, int $owner, string $destination): void
    {
        $this->stubResponse($method === 'viewbilling' ? UserInvoiceController::class : CreditLimitController::class,
            $method === 'viewbilling' ? 'getInvoicesDetail' : 'creditLimitInvoice', ['status' => 400]);
        if ($owner > 0) {
            DB::table('invoices')->insert(['id' => 51, 'uid' => $owner]);
        }

        $response = $this->page()->{$method}($this->request('/'.$method, ['id' => 51, 'uid' => 8]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(url($destination), $response->getTargetUrl());
    }

    public static function oauthStates(): array
    {
        return ['missing' => [[]], 'empty' => [['oauth' => []]], 'null' => [['oauth' => null]],
            'partial' => [['oauth' => ['new_data' => []]]]];
    }

    #[DataProvider('oauthStates')]
    public function test_oauth_callback_without_initialization_returns_to_the_site(array $session): void
    {
        $_SESSION = $session + ['unrelated' => 'preserved'];
        $controller = $this->oauth();

        $response = $controller->callback($this->request('/oauth/callback/fixture'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://billing.example.test', $response->getTargetUrl());
        $this->assertSame('preserved', $_SESSION['unrelated']);
        $this->assertEmpty($_SESSION['oauth']['headerLoginUrl'] ?? null);
    }

    #[DataProvider('oauthStates')]
    public function test_oauth_callback_info_has_a_stable_default_without_session(array $session): void
    {
        $_SESSION = $session;
        $this->assertSame(['data' => ['callbackBind' => 0], 'status' => 200], $this->oauth()->callbackInfo());
    }

    public static function bindingModes(): array
    {
        return ['all' => [0], 'phone' => [1], 'email' => [2], 'login' => [3]];
    }

    #[DataProvider('bindingModes')]
    public function test_existing_oauth_binding_mode_is_preserved(int $mode): void
    {
        $_SESSION['oauth']['callbackBind'] = $mode;
        $this->assertSame($mode, $this->oauth()->callbackInfo()['data']['callbackBind']);
    }

    public static function bindingAttempts(): array
    {
        $cases = [];
        foreach (self::oauthStates() as $state => [$session]) {
            $cases['email '.$state] = ['bindLoginEmail', ['email' => 'view-defaults@example.test', 'code' => '123456'], 'registeremailview-defaults@example.test', $session];
            $cases['phone '.$state] = ['bindLoginPhone', ['phone_code' => '86', 'phone' => '13800138000', 'code' => '123456'], 'registertel13800138000', $session];
        }
        return $cases;
    }

    #[DataProvider('bindingAttempts')]
    public function test_binding_cannot_proceed_without_oauth_identifiers(string $method, array $payload, string $cacheKey, array $session): void
    {
        $_SESSION = $session;
        tp_cache($cacheKey, '123456', 60);

        $response = $this->oauth()->{$method}($this->request('/oauth/'.$method, $payload, 'POST'));

        $this->assertSame(400, $response['status']);
        $this->assertSame(lang('ERROR MESSAGE'), $response['msg']);
        $this->assertFalse(Schema::hasTable('clients_oauth'));
    }

    private function request(string $path, array $parameters = [], string $method = 'GET'): ThinkRequest
    {
        $request = LegacyRequest::create($path, $method, $parameters);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        return new ThinkRequest($request);
    }

    private function stubResponse(string $class, string $method, array $response): void
    {
        $mock = Mockery::mock($class)->shouldAllowMockingProtectedMethods();
        $mock->shouldReceive($method)->once()->andReturn($response);
        $this->app->instance($class, $mock);
    }

    private function page(): ViewClientsController
    {
        return new class extends ViewClientsController {
            public function __construct() {}

            public function view($tplName, $data = [], $config = [])
            {
                return ['template' => $tplName, 'data' => $data];
            }
        };
    }

    private function oauth(): OauthController
    {
        $controller = (new \ReflectionClass(OauthController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(OauthController::class, 'domain'))->setValue($controller, 'https://billing.example.test');
        return $controller;
    }

    private function render(array $page): string
    {
        return app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page['template'], $page['data'] + [
            'ErrorMsg' => '', 'SuccessMsg' => '', 'Lang' => [], 'Ver' => 'test',
        ], 'QRuser', ['autoinclude' => false]);
    }
}
