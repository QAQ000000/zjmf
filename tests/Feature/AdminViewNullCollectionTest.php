<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ConfigOptionsController;
use App\Http\Controllers\Admin\DcimCloudController;
use App\Http\Controllers\Admin\DcimController;
use App\Http\Controllers\Admin\ViewFinanceController;
use App\Http\Controllers\Admin\ViewGoodController;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminViewNullCollectionTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalGet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $_GET = [];
        $this->createProductEditTables([
            'user', 'configuration', 'accounts', 'invoices', 'plugin', 'currencies', 'clients',
            'activity_log', 'admin_log', 'dcim_flow_packet', 'servers', 'host', 'dcim_servers',
            'products', 'product_config_groups', 'product_config_links',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        parent::tearDown();
    }

    public function test_unknown_account_returns_a_business_error_before_loading_related_data(): void
    {
        $this->account();

        $this->getJson('/admin/accounts/999')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '流水记录不存在');
    }

    public function test_existing_account_keeps_its_legacy_success_fields_and_invoice_choices(): void
    {
        $this->account();
        DB::table('accounts')->insert(['id' => 55, 'uid' => 7, 'description' => 'Existing entry']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7]);

        $response = $this->getJson('/admin/accounts/55')->assertOk()
            ->assertJsonPath('stauts', 200)->assertJsonPath('list.uid', 7)
            ->assertJsonPath('list.description', 'Existing entry')->assertJsonPath('gateway', []);
        $this->assertSame(71, $response->json('invoices.1'));
    }

    public function test_invoice_choices_without_a_customer_id_are_rejected_explicitly(): void
    {
        $this->account();

        $this->getJson('/admin/accounts/createinvoice')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_optional_account_amounts_and_empty_invoice_reference_use_safe_defaults(): void
    {
        $this->account();
        DB::table('clients')->insert(['id' => 7]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);

        $this->postJson('/admin/accounts', [
            'uid' => 7, 'pay_time' => 1700000000, 'description' => 'Optional fields',
            'currency' => 'CNY', 'amount_in' => '10.25',
        ])->assertOk()->assertJsonPath('status', 200);
        $entry = DB::table('accounts')->sole();
        $this->assertEquals(10.25, $entry->amount_in);
        $this->assertEquals(0, $entry->amount_out);
        $this->assertEquals(0, $entry->fees);
        $this->assertEquals(0, $entry->invoice_id);
        $this->assertSame('', $entry->trans_id);
    }

    public function test_partial_account_update_keeps_omitted_fields_and_handles_unknown_gateway_labels(): void
    {
        $this->account();
        DB::table('accounts')->insert(['id' => 55, 'uid' => 7, 'gateway' => 'legacygateway', 'invoice_id' => 71]);

        $this->putJson('/admin/accounts/55', ['gateway' => 'anothergateway'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['id' => 55, 'uid' => 7, 'invoice_id' => 71, 'gateway' => 'anothergateway']);
    }

    public static function productPages(): array
    {
        return [
            ['configtraffic'], ['configdcimmoodule'], ['configzjmfcloud'], ['configproductoptions'],
        ];
    }

    #[DataProvider('productPages')]
    public function test_product_views_and_real_list_queries_accept_empty_tables_and_partial_query_strings(string $action): void
    {
        $this->productView();
        foreach ([DcimController::class, DcimCloudController::class, ConfigOptionsController::class] as $class) {
            $this->bindActionController($class);
        }
        // SQLite treats an unqualified joined `id` ordering as ambiguous. The
        // server count alias is a supported existing sort in both real actions.
        $_GET = ['search' => 'empty', 'orderby' => 'server_num'];

        $this->getJson('/admin/'.$action.'?'.http_build_query($_GET))->assertOk()->assertJsonPath('page', 1)
            ->assertJsonPath('datalist', [])->assertJsonPath('seachList', []);
    }

    public static function nullableProductResponses(): array
    {
        return [
            ['configtraffic', 'Dcim', 'listFlowPacket', ['data' => ['sum' => null, 'list' => null]]],
            ['configdcimmoodule', 'Dcim', 'serverList', ['data' => null]],
            ['configzjmfcloud', 'DcimCloud', 'serverList', []],
            ['configproductoptions', 'ConfigOptions', 'groupsList', ['list' => null]],
        ];
    }

    #[DataProvider('nullableProductResponses')]
    public function test_product_views_treat_null_and_missing_child_lists_as_empty_arrays(string $action, string $service, string $method, array $payload): void
    {
        $this->productView();
        $this->service($service)->shouldReceive($method)->once()->andReturn(response()->json($payload));

        $this->getJson('/admin/'.$action)->assertOk()->assertJsonPath('datalist', []);
    }

    public function test_traffic_rows_keep_the_formatted_creation_time(): void
    {
        $this->productView();
        $this->service('Dcim')->shouldReceive('listFlowPacket')->once()->withArgs(function ($listingRequest): bool {
            $this->assertSame('needle', $listingRequest['search']);
            $this->assertSame('price', $listingRequest['orderby']);
            $this->assertSame('desc', $listingRequest['sort']);
            return true;
        })->andReturn([
            'data' => ['sum' => 1, 'list' => [['id' => 11, 'create_time' => 1700000000]]],
        ]);

        $this->getJson('/admin/configtraffic?search=needle&orderby=price&sort=desc')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('datalist.0.create_time_format', date('Y-m-d H:i:s', 1700000000));
    }

    public static function financePages(): array
    {
        return [
            ['receipt', 'Voucher', 'listForRequest', ['data' => ['total' => 0, 'voucher' => null]]],
            ['withdrawdeposits', 'Affiliate', 'affiwithdrawrecord', ['total' => 0, 'data' => null]],
            ['configpromotions', 'PromoCode', 'getList', ['data' => null]],
            ['configgateways', 'Plugin', 'plIndex', []],
            ['configcurrencies', 'Currency', 'currencyList', ['currencies' => null]],
            ['configreceipt', 'Voucher', 'getExpressList', ['data' => ['total' => 0, 'express' => null]]],
        ];
    }

    #[DataProvider('financePages')]
    public function test_finance_views_accept_empty_lists_without_optional_query_fields(string $action, string $service, string $method, array $payload): void
    {
        $this->financeView();
        $this->service($service)->shouldReceive($method)->once()->andReturn(response()->json($payload));
        $_GET = $action === 'configreceipt' ? ['seleTab' => 'kd'] : ['unrelated' => '1'];

        $this->getJson('/admin/'.$action.'?'.http_build_query($_GET))->assertOk()->assertJsonPath('data', []);
    }

    public static function financeFilters(): array
    {
        return [
            'voucher status' => ['receipt?type=Pending&page=2', 'Voucher', 'listForRequest', 'status', null, 'Pending'],
            'withdrawal sorting' => ['withdrawdeposits?user_nickname=Client', 'Affiliate', 'affiwithdrawrecord', 'sort', null, 'desc'],
            'payment gateway module' => ['configgateways?moduleName=sms', 'Plugin', 'plIndex', 'moduleName', 'sms', 'gateways'],
            'promotion default' => ['configpromotions', 'PromoCode', 'getList', 'type', null, 'active'],
        ];
    }

    #[DataProvider('financeFilters')]
    public function test_finance_views_pass_local_filters_without_modifying_the_http_request(
        string $uri, string $service, string $method, string $key, ?string $original, string $expected,
    ): void {
        $this->financeView();
        $this->service($service)->shouldReceive($method)->once()->andReturnUsing(function (Request $filters) use ($key, $original, $expected) {
            $this->assertSame($expected, $filters->get($key));
            $this->assertSame($original, request()->query($key));
            return ['data' => []];
        });
        $_GET = [$key => 'outside HTTP request'];

        $this->getJson('/admin/'.$uri)->assertOk();
        $this->assertSame([$key => 'outside HTTP request'], $_GET);
    }

    public function test_empty_transactions_keep_search_controls_and_nested_currency_choices(): void
    {
        $this->financeView();
        $account = $this->service('Account');
        $account->shouldReceive('searchPage')->once()->andReturn(['salelist' => null, 'gateway' => null]);
        $account->shouldReceive('create')->once()->andReturn(['data' => ['currency' => [['id' => 1, 'code' => 'CNY']]]]);
        $account->shouldReceive('index')->once()->andReturn(['data' => null, 'page' => ['total' => 0]]);
        $this->service('Order')->shouldReceive('getclients')->once()->andReturn(['data' => null]);

        $this->getJson('/admin/transactions?description=needle')->assertOk()->assertJsonPath('data', [])
            ->assertJsonPath('page', 1)->assertJsonPath('total', 0)
            ->assertJsonPath('seachList.1.content', 'needle')->assertJsonPath('seachList.6.list', [['label' => '', 'value' => '']])
            ->assertJsonPath('modalList.8.list.1', ['label' => 'CNY', 'value' => 1]);
    }

    public function test_empty_invoices_keep_finance_totals_and_page_structure(): void
    {
        $this->financeView();
        $invoice = $this->service('Invoice');
        $invoice->shouldReceive('searchPage')->once()->andReturn([]);
        $invoice->shouldReceive('index')->once()->andReturn(['data' => null, 'page' => ['total' => 0]]);
        $this->service('Order')->shouldReceive('getclients')->once()->andReturn(['data' => null]);

        $this->getJson('/admin/invoices')->assertOk()->assertJsonPath('data', [])->assertJsonPath('total', 0)
            ->assertJsonPath('count', 0)->assertJsonPath('totalprice', 0);
    }

    public function test_finance_configuration_without_query_parameters_keeps_default_tabs(): void
    {
        $this->financeView();

        $this->getJson('/admin/configfund')->assertOk()->assertJsonPath('seleTab', 'cz');
        $this->getJson('/admin/configreceipt')->assertOk()->assertJsonPath('seleTab', 'fl');
        $this->getJson('/admin/configpromotionsadd')->assertOk()->assertJsonPath('page', 1);
    }

    private function account(): void
    {
        $controller = $this->bindActionController(AccountController::class);
        $controller->lang = [
            'Account_admin_add' => 'Account %s for customer %s and invoice %s, reference %s',
            'Account_admin_update' => 'Account %s for customer %s and invoice %s: %s',
        ];
    }

    private function productView(): void
    {
        $this->app->instance(ViewGoodController::class, new class extends ViewGoodController {
            public function __construct() {}

            public function display($data)
            {
                return $data;
            }
        });
    }

    private function financeView(): void
    {
        $this->app->instance(ViewFinanceController::class, new class extends ViewFinanceController {
            public function __construct() {}

            public function display($data)
            {
                return $data;
            }
        });
    }

    private function service(string $name): object
    {
        $mock = Mockery::mock();
        $this->app->instance('App\\Http\\Controllers\\Admin\\'.$name.'Controller', $mock);

        return $mock;
    }

    private function bindActionController(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $this->app->instance($class, $controller);

        return $controller;
    }
}
