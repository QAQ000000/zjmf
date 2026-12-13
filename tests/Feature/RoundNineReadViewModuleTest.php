<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ViewClientsController;
use App\Http\Controllers\Admin\ViewSystemController;
use App\Services\Logic\ClientNotifications;
use Firebase\JWT\JWT;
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
final class RoundNineReadViewModuleTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalGet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $_GET = [];
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'accounts', 'invoices', 'invoice_items',
            'host', 'products', 'orders', 'user', 'plugin', 'hook_plugin', 'activity_log', 'admin_log',
            'ticket', 'ticket_department', 'ticket_department_admin', 'ticket_status', 'customfields', 'customfieldsvalues',
            'ticket_deliver', 'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream',
            'servers', 'server_groups', 'product_upgrade_products',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'round-nine-fixture'],
            ['setting' => 'addfunds_enabled', 'value' => '1'],
            ['setting' => 'addfunds_minimum', 'value' => '1'],
            ['setting' => 'addfunds_maximum', 'value' => '1000'],
            ['setting' => 'addfunds_maximum_balance', 'value' => '2000'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1, 'suffix' => '元']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owned customer', 'email' => 'owned@example.test', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other customer', 'email' => 'other@example.test', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        parent::tearDown();
    }

    public static function prefixes(): array
    {
        return [['openapi']];
    }

    #[DataProvider('prefixes')]
    public function test_funds_projects_outgoing_amount_and_keeps_refund_direction_and_customer_scope(string $prefix): void
    {
        DB::table('invoices')->insert(['id' => 91, 'uid' => 7, 'type' => 'product']);
        DB::table('accounts')->insert([
            ['id' => 1, 'uid' => 7, 'trans_id' => 'incoming', 'invoice_id' => 91, 'amount_in' => '25.50', 'amount_out' => 0],
            ['id' => 2, 'uid' => 7, 'trans_id' => 'refund', 'invoice_id' => 91, 'amount_in' => 0, 'amount_out' => '12.25'],
            ['id' => 3, 'uid' => 8, 'trans_id' => 'foreign', 'invoice_id' => 91, 'amount_in' => 999, 'amount_out' => 0],
        ]);
        $response = $this->getJson('/'.$prefix.'/funds', $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 2)->assertJsonCount(2, 'data.invoices');
        $rows = array_column($response->json('data.invoices'), null, 'trans_id');
        $this->assertSame('25.5元', $rows['incoming']['amount_in']);
        $this->assertSame('-12.25元', $rows['refund']['amount_in']);
        $this->assertSame('产品退款', $rows['refund']['type']);
        $this->assertArrayNotHasKey('foreign', $rows);
    }

    #[DataProvider('prefixes')]
    public function test_invoice_status_not_found_and_foreign_ids_are_business_errors(string $prefix): void
    {
        DB::table('invoices')->insert([
            ['id' => 91, 'uid' => 7, 'payment_status' => 'Paid', 'url' => 'owned-path'],
            ['id' => 92, 'uid' => 8, 'payment_status' => 'Paid', 'url' => 'secret-foreign-path'],
        ]);
        foreach ([99999, 92] as $id) {
            $this->getJson('/'.$prefix.'/invoices/'.$id.'/status', $this->identity())->assertOk()
                ->assertExactJson(['status' => 400, 'msg' => '账单不存在']);
        }
        $this->getJson('/'.$prefix.'/invoices/91/status', $this->identity())->assertOk()
            ->assertJsonPath('status', 1000)->assertJsonPath('data.url', 'owned-path');
    }

    #[DataProvider('prefixes')]
    public function test_ticket_page_returns_empty_fields_for_a_department_without_custom_fields(string $prefix): void
    {
        DB::table('ticket_department')->insert([
            ['id' => 1, 'name' => 'No custom fields', 'hidden' => 0],
            ['id' => 2, 'name' => 'Custom fields', 'hidden' => 0],
            ['id' => 3, 'name' => 'Hidden', 'hidden' => 1],
        ]);
        DB::table('customfields')->insert([
            'id' => 10, 'type' => 'ticket', 'relid' => 2, 'fieldtype' => 'dropdown', 'fieldname' => 'Region', 'fieldoptions' => 'A,B',
        ]);
        $this->getJson('/'.$prefix.'/tickets/page', $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'data.department')->assertJsonPath('data.department.0.custom_fields', [])
            ->assertJsonPath('data.department.1.custom_fields.0.options', ['A', 'B']);
    }

    #[DataProvider('prefixes')]
    public function test_ticket_creation_requires_custom_fields_without_warning_or_partial_insert(string $prefix): void
    {
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Fixture', 'hidden' => 0]);
        DB::table('customfields')->insert(['id' => 10, 'type' => 'ticket', 'relid' => 1, 'fieldname' => 'Required region', 'required' => 1]);
        foreach ([[], ['custom_field' => []], ['customfield' => 'invalid']] as $extra) {
            $this->postJson('/'.$prefix.'/tickets', $extra + ['department_id' => 1, 'title' => 'Fixture', 'content' => 'Fixture body'], $this->identity())
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'Required region cannot be empty');
        }
        $this->assertDatabaseEmpty('ticket');
    }

    #[DataProvider('prefixes')]
    public function test_ticket_custom_field_arrays_are_rejected_before_any_ticket_or_value_is_inserted(string $prefix): void
    {
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Fixture', 'hidden' => 0]);
        DB::table('customfields')->insert(['id' => 10, 'type' => 'ticket', 'relid' => 1, 'fieldname' => 'Region', 'regexpr' => '.+']);
        foreach ([0, 1] as $required) {
            DB::table('customfields')->where('id', 10)->update(['required' => $required]);
            foreach (['customfield', 'custom_field'] as $alias) {
                $this->postJson('/'.$prefix.'/tickets', [
                    'department_id' => 1, 'title' => 'Fixture', 'content' => 'Fixture body', $alias => [10 => ['nested value']],
                ], $this->identity())->assertOk()->assertExactJson(['status' => 400, 'msg' => 'Invalid custom field value']);
                $this->assertDatabaseEmpty('ticket');
                $this->assertDatabaseEmpty('customfieldsvalues');
            }
        }
    }

    #[DataProvider('prefixes')]
    public function test_ticket_creation_defaults_priority_and_preserves_service_ownership(string $prefix): void
    {
        // Keep the actual controller, SQL writes and customer middleware; isolate notification delivery only.
        eval('namespace App\\Http\\Controllers\\OpenApi; function asyncCurlMulti($data, $timeout = 5) { return ["status" => 200]; }');
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Fixture', 'hidden' => 0]);
        DB::table('host')->insert([['id' => 71, 'uid' => 7], ['id' => 81, 'uid' => 8]]);
        foreach ([[], ['service' => 71], ['service' => 81, 'id' => 71]] as $extra) {
            $this->postJson('/'.$prefix.'/tickets', $extra + ['department_id' => 1, 'title' => 'Fixture', 'content' => 'Fixture body'], $this->identity())
                ->assertOk()->assertJsonPath('status', 200);
        }
        $this->assertSame([0, 71, 0], array_map('intval', DB::table('ticket')->orderBy('id')->pluck('service')->all()));
        $this->assertSame(['medium'], DB::table('ticket')->distinct()->pluck('priority')->all());
        $this->assertSame([7], DB::table('ticket')->distinct()->pluck('uid')->all());
    }

    public function test_admin_customer_logs_read_the_nested_response_and_preserve_denials(): void
    {
        $this->app->instance(ViewClientsController::class, new class extends ViewClientsController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
        $mock = Mockery::mock();
        $mock->shouldReceive('logRecord')->once()->andReturn(['status' => 200, 'data' => ['count' => 1, 'log_list' => [['id' => 3, 'description' => 'Visible log']]]]);
        $mock->shouldReceive('logRecord')->once()->andReturn(['status' => 403, 'msg' => '无权访问该客户']);
        $this->app->instance('App\\Http\\Controllers\\Admin\\UserManageController', $mock);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/clientslog?uid=7')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.description', 'Visible log');
        $this->getJson('/admin/clientslog?uid=8')->assertOk()->assertExactJson(['status' => 403, 'msg' => '无权访问该客户']);
    }

    public static function smsConfigurations(): array
    {
        return [
            'current field name' => [['sms_operator' => 'configured'], 'configured'],
            'historical field name' => [['smg_operator' => 'legacy'], 'legacy'],
            'no operator configured' => [[], ''],
        ];
    }

    #[DataProvider('smsConfigurations')]
    public function test_sms_view_reads_the_configured_operator_and_defaults_empty_lists(array $config, string $expected): void
    {
        $this->app->instance(ViewSystemController::class, new class extends ViewSystemController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
        $mock = Mockery::mock();
        $mock->shouldReceive('configMobile')->once()->andReturn(['status' => 200, 'msg_config' => $config]);
        $mock->shouldReceive('templateList')->once()->with([
            'page' => 1, 'order' => 'id', 'order_method' => 'asc', 'limit' => 10, 'sms_operator' => $expected,
        ])->andReturn(['status' => 200]);
        $mock->shouldReceive('updateTemStatus')->once()->with(['sms_operator' => $expected]);
        $this->app->instance('App\\Http\\Controllers\\Admin\\ConfigMessageController', $mock);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/smstemplateindex?page=4')->assertOk()->assertJsonPath('sms_operator', $expected)
            ->assertJsonPath('total', 0)->assertJsonPath('selectedOptions', [])->assertJsonPath('datalist', []);
        $this->assertSame('4', request()->input('page'));
        $this->assertNull(request()->input('sms_operator'));
    }

    public static function smsDenials(): array
    {
        return [['configMobile', 400], ['configMobile', 403], ['templateList', 400], ['templateList', 403]];
    }

    #[DataProvider('smsDenials')]
    public function test_sms_view_preserves_service_denials_and_does_not_run_status_updates(string $method, int $status): void
    {
        $this->app->instance(ViewSystemController::class, new class extends ViewSystemController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
        $denial = ['status' => $status, 'msg' => 'Fixture service refusal'];
        $mock = Mockery::mock();
        $mock->shouldReceive('configMobile')->once()->andReturn($method === 'configMobile'
            ? $denial : ['status' => 200, 'msg_config' => ['sms_operator' => 'configured']]);
        if ($method === 'templateList') {
            $mock->shouldReceive('templateList')->once()->andReturn($denial);
        } else {
            $mock->shouldNotReceive('templateList');
        }
        $mock->shouldNotReceive('updateTemStatus');
        $this->app->instance('App\\Http\\Controllers\\Admin\\ConfigMessageController', $mock);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/smstemplateindex')->assertOk()->assertExactJson($denial);
    }

    public static function flowReplies(): array
    {
        return [
            'null response' => [null, 8],
            'no data' => [[], 8],
            'null data' => [['data' => null], 8],
            'flow error' => [['data' => ['flow' => ['code' => 1]]], 8],
            'missing counters' => [['data' => ['flow' => ['code' => 0, 'data' => []]]], 8],
            'missing limit updates usage only' => [['data' => ['flow' => ['code' => 0, 'data' => ['in' => 1073741824, 'out' => 1073741824]]]], 2],
            'missing limit does not unsuspend' => [['data' => ['flow' => ['code' => 0, 'data' => ['in' => 1073741824, 'out' => 1073741824]]]], 2, 'Suspended'],
            'valid usage and limit' => [['data' => ['flow' => ['code' => 0, 'data' => ['in' => 1073741824, 'out' => 1073741824]], 'flow_limit' => 20]], 2],
        ];
    }

    #[DataProvider('flowReplies')]
    public function test_nokvm_cron_skips_invalid_remote_flow_and_preserves_existing_limits($reply, int $usage, string $state = 'Active'): void
    {
        DB::table('server_groups')->insert(['id' => 1, 'type' => 'nokvm', 'system_type' => 'normal']);
        DB::table('servers')->insert(['id' => 1, 'gid' => 1, 'password' => 'fixture']);
        DB::table('products')->insert(['id' => 1, 'api_type' => 'normal']);
        DB::table('host')->insert(['id' => 71, 'uid' => 7, 'productid' => 1, 'serverid' => 1, 'domainstatus' => $state, 'nextduedate' => time() + 3600, 'bwusage' => 8, 'bwlimit' => 30]);
        DB::table('customfields')->insert(['id' => 1, 'type' => 'product', 'relid' => 1, 'fieldname' => 'vserverid']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 71, 'value' => 100]);
        // Feed the production cron an isolated host selection; exercise its real DB updates and stub outbound transport.
        $selection = Mockery::mock();
        $selection->shouldReceive('alias', 'field', 'leftJoin', 'whereIn', 'where', 'select')->andReturnSelf();
        $earliestSelectionTime = time();
        $selection->shouldReceive('whereRaw')->once()->with(
            '(a.nextduedate=0 OR a.nextduedate>?)',
            Mockery::on(static fn ($bindings) => is_array($bindings)
                && array_keys($bindings) === [0]
                && is_int($bindings[0])
                && $bindings[0] >= $earliestSelectionTime
                && $bindings[0] <= time()),
        )->andReturnSelf();
        $selection->shouldReceive('toArray')->once()->andReturn([array_merge((array) DB::table('host')->where('id', 71)->first(), [
            'server_password' => 'fixture', 'server_ip' => '192.0.2.1', 'server_host' => '', 'server_username' => '',
            'secure' => 0, 'port' => 0, 'accesshash' => '', 'vserverid' => 100,
        ])]);
        $db = Mockery::mock('alias:Tests\\Fixtures\\RoundNineNokvm\\Db');
        $db->shouldReceive('name')->with('host')->andReturn($selection, \App\Support\ThinkDbBridge::name('host'));
        $source = file_get_contents(public_path('plugins/servers/nokvm/nokvm.php'));
        $start = strpos($source, 'function nokvm_FiveMinuteCron()');
        $end = strpos($source, '// 每天任务', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        eval('namespace Tests\\Fixtures\\RoundNineNokvm; use app\\common\\logic\\RunMap; use app\\common\\model\\HostModel; '
            .'function aesPasswordDecode($value) { return $value; } function nokvm_CreateSign($value) { return []; } '
            .'function nokvm_GetUrl($params, $path, $query) { return "fixture://flow"; } '
            .'function nokvm_Curl(...$args) { return $GLOBALS["round_nine_flow_reply"]; } '.substr($source, $start, $end - $start));
        $GLOBALS['round_nine_flow_reply'] = $reply;
        try {
            \Tests\Fixtures\RoundNineNokvm\nokvm_FiveMinuteCron();
        } finally {
            unset($GLOBALS['round_nine_flow_reply']);
        }
        $host = DB::table('host')->where('id', 71)->first();
        $this->assertEquals($usage, $host->bwusage);
        $this->assertEquals(isset($reply['data']['flow_limit']) ? 20 : 30, $host->bwlimit);
        $this->assertSame($state, $host->domainstatus);
    }

    private function identity(): array
    {
        config(['zjmf.jwt_key' => 'round-nine-read-view-fixture-key']);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Owned customer'], 'exp' => time() + 120], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 120);
        return ['Authorization' => 'Bearer '.$token];
    }
}
