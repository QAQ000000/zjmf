<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewClientsController;
use App\Http\Middleware\UserCheck;
use App\Services\Captcha\CaptchaManager;
use Illuminate\Database\Schema\Blueprint;
use App\Http\LegacyRequest as Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use Tests\Support\ProductEditDatabase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class HomeOptionalPageDefaultsTest extends TestCase
{
    use ProductEditDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        // Match the page controller's legacy array response mode inside each
        // isolated process, including the direct Contract/Ticket service calls.
        defined('VIEW_TEMPLATE_RETURN_ARRAY') || define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->assertIsolatedTestDatabase();
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'optional_page_fixture'],
            ['setting' => 'language', 'value' => 'chinese'],
        ]);
        $this->withoutMiddleware(UserCheck::class);
        $this->withoutExceptionHandling();
    }

    public function test_register_route_accepts_a_visitor_without_referral_fields(): void
    {
        $login = $this->service('Login');
        $login->shouldReceive('mobileLoginVerifyPage')->once()->andReturn(['data' => []]);
        $login->shouldReceive('LoginRegisterIndex')->once()->andReturn(['data' => [
            'saler' => [], 'setsaler' => 0, 'allow_login_register_sms_global' => 0,
            'allow_register_email' => 1, 'allow_register_phone' => 1, 'allow_email_register_code' => 0,
            'fields' => [], 'login_register_custom_require' => [],
        ]]);
        $this->service('Register');
        $this->mock(CaptchaManager::class)->shouldReceive('flags')->once()->andReturn(['is_captcha' => 0]);
        $this->page();

        $this->getJson('/register')->assertOk()->assertJsonPath('template', 'register')
            ->assertJsonPath('data.Register.allow_register_email', 1);
    }

    public static function defaultPages(): array
    {
        $row = ['id' => 11];
        return [
            'messages' => ['message', 'SystemMessage', [
                'getMessageList' => ['data' => ['list' => [$row], 'count' => 31]],
                'getUnreadList' => ['data' => []],
            ], 'Message'],
            'transactions' => ['transaction', 'UserInvoice', [
                'accountsRecord' => ['data' => ['accounts' => [$row], 'currency' => [], 'total' => 31]],
            ], 'Transaction'],
            'login logs' => ['loginlog', 'User', [
                'user_action_log' => ['data' => ['list' => [['id' => 11, 'create_time' => 1, 'description' => 'login', 'user' => 'client', 'ipaddr' => '127.0.0.1']], 'sum' => 31]],
            ], 'LoginLog'],
            'invoices' => ['invoicelist', 'Voucher', [
                'getCurrency' => ['data' => ['currency' => []]],
                'getVoucherList' => ['data' => ['voucher' => [$row], 'total' => 31]],
            ], 'Invoicelist'],
            'invoice applications' => ['invoicelist?action=invoiceapply', 'Voucher', [
                'getCurrency' => ['data' => ['currency' => []]],
                'getVoucherRequest' => ['data' => ['invoices' => [$row], 'total' => 31]],
                'getIssueVoucher' => ['data' => []],
            ], 'Invoiceapply'],
            'invoice companies' => ['invoicecompany', 'Voucher', [
                'getVoucherInfoList' => ['data' => ['voucher_type' => [$row], 'total' => 31]],
            ], 'Invoicecompany'],
            'invoice addresses' => ['invoiceaddress', 'Voucher', [
                'getVoucherPostList' => ['data' => ['voucher_post' => [$row], 'total' => 31]],
                'getAreaList' => ['data' => ['areas' => []]],
            ], 'Invoiceaddress'],
            'developer apps' => ['apps', 'Developer', [
                'getDeveloperAppList' => ['data' => ['products' => [$row], 'developer' => [], 'currency' => [], 'count' => 31]],
            ], 'Apps'],
            'developer transactions' => ['apptransaction', 'Developer', [
                'getAppAccounts' => ['data' => ['accounts' => [$row], 'currency' => [], 'count' => 31]],
            ], 'AppTransaction'],
            'developer logs' => ['applog', 'Developer', [
                'getDeveloperAppLogs' => ['data' => ['logs' => [['id' => 11, 'create_time' => 1, 'desc' => 'event', 'name' => 'app', 'username' => 'client']], 'count' => 31]],
            ], 'AppLog'],
        ];
    }

    #[DataProvider('defaultPages')]
    public function test_sidebar_routes_default_pagination_and_pass_the_actual_rows_to_the_paginator(
        string $uri, string $service, array $returns, string $listKey,
    ): void {
        $mock = $this->service($service);
        foreach ($returns as $method => $result) {
            $mock->shouldReceive($method)->once()->andReturn($result);
        }
        $page = $this->page();

        $this->getJson('/'.$uri)->assertOk()->assertJsonPath('data.Limit', 20)
            ->assertJsonCount(1, 'data.'.$listKey);
        $this->assertCount(1, $page->paginationCalls);
        [$rows, $limit, $number, $total] = $page->paginationCalls[0];
        $this->assertCount(1, $rows);
        $this->assertSame([20, 1, 31], [$limit, $number, $total]);
    }

    public function test_explicit_page_size_and_sort_are_preserved(): void
    {
        $service = $this->service('UserInvoice');
        $service->shouldReceive('accountsRecord')->once()->andReturnUsing(function () use ($service) {
            $this->assertSame(3, request()->input('page'));
            $this->assertSame(7, request()->input('limit'));
            $this->assertSame('amount_in', $service->request->order);
            $this->assertSame('ASC', request()->input('sorting'));
            return ['data' => ['accounts' => [], 'currency' => [], 'total' => 31]];
        });
        $page = $this->page();
        $this->getJson('/transaction?page=3&limit=7&orderby=amount_in&sort=ASC')
            ->assertOk()->assertJsonPath('data.Limit', 7);
        $this->assertSame([7, 3, 31], array_slice($page->paginationCalls[0], 1));
    }

    public function test_affiliates_defaults_the_optional_search_without_warning(): void
    {
        $service = $this->service('UserAffiliate');
        $service->shouldReceive('affpage')->once()->andReturn(['aff' => []]);
        $service->shouldReceive('affindex')->once()->with(Mockery::on(fn ($request) =>
            $request->page === 1 && $request->limit === 20 && $request->username === ''
        ))->andReturn(['data' => [], 'datarr' => [], 'is_withdraw' => 0, 'affiliate_withdraw' => 0]);
        $this->page();
        $this->getJson('/affiliates')->assertOk()->assertJsonPath('template', 'affiliates')
            ->assertJsonPath('data.Limit', 20);
    }

    public function test_downloads_without_an_action_shows_the_catalogue(): void
    {
        $this->service('Down')->shouldReceive('cates')->once()->andReturn(['data' => []]);
        $this->page();
        $this->getJson('/downloads')->assertOk()->assertJsonPath('template', 'downloads')
            ->assertJsonPath('data.Downloads.downloads', []);
    }

    public function test_unknown_contract_and_host_states_render_empty_labels(): void
    {
        $this->createProductEditTables(['contract_pdf', 'host', 'products', 'contract', 'orders']);
        Schema::table('contract', function (Blueprint $table) {
            $table->unsignedTinyInteger('base')->default(0);
        });
        Schema::table('contract_pdf', function (Blueprint $table) {
            $table->string('express_company')->default('');
            $table->string('express_order')->default('');
            $table->integer('cancel_post')->default(0);
        });
        DB::table('host')->insert(['id' => 11, 'domainstatus' => 'HistoricalUnknown']);
        DB::table('contract_pdf')->insert(['id' => 21, 'uid' => 7, 'host_id' => 11, 'status' => 99]);
        $this->mock(\App\Services\Logic\Currencies::class)->shouldReceive('getUserCurrency')->once()->with(7)->andReturn([]);
        $request = Request::create('/contract/contract_list');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $controller = new class(new ThinkRequest($request)) extends \App\Http\Controllers\Home\ContractController {
            public function __construct(ThinkRequest $request)
            {
                $this->request = $request;
            }
        };

        $result = $controller->contractList();
        $this->assertSame(200, $result['status']);
        $this->assertSame(1, $result['data']['total']);
        $this->assertSame('', $result['data']['lists'][0]['domainstatus_zh']);
        $this->assertSame('', $result['data']['lists'][0]['status_zh']);
    }

    public function test_home_ticket_list_defaults_page_and_limit_without_parameters(): void
    {
        $this->createProductEditTables(['ticket', 'ticket_department', 'ticket_status', 'host', 'products']);
        DB::table('ticket_department')->insert(['id' => 1, 'hidden' => 0, 'name' => 'Support']);
        DB::table('ticket')->insert(['id' => 11, 'uid' => 7, 'dptid' => 1, 'status' => 1]);
        $request = Request::create('/ticket/list');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $controller = new class extends \App\Http\Controllers\Home\TicketController {
            public function __construct()
            {
            }
        };

        $result = $controller->getList(new ThinkRequest($request));
        $this->assertSame(200, $result['status']);
        $this->assertSame(20, $result['data']['limit']);
        $this->assertSame(config('page'), $result['data']['page']);
        $this->assertSame(1, $result['data']['sum']);
        $this->assertSame(11, $result['data']['list'][0]['id']);
    }

    private function service(string $name): object
    {
        $class = 'App\\Http\\Controllers\\Home\\'.$name.'Controller';
        $mock = Mockery::mock();
        $mock->request = new ThinkRequest(request());
        $this->app->instance($class, $mock);
        return $mock;
    }

    private function page(): ViewClientsController
    {
        $page = new class extends ViewClientsController {
            public array $paginationCalls = [];

            public function __construct()
            {
            }

            protected function ajaxPages($rows = [], $limit = 10, $page = 1, $total = 0)
            {
                $this->paginationCalls[] = [$rows, $limit, $page, $total];
                return parent::ajaxPages($rows, $limit, $page, $total);
            }

            public function view($template, $data = [], $config = [])
            {
                return ['template' => $template, 'data' => $data];
            }
        };
        $this->app->instance(ViewClientsController::class, $page);
        return $page;
    }
}
