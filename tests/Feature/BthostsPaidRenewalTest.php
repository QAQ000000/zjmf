<?php

namespace Tests\Feature;

use App\Services\Bots\BotNotifications;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Host;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\Provision;
use App\Services\Logic\Renew;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class BthostsPaidRenewalTest extends TestCase
{
    use ProductEditDatabase;

    private const ENDPOINT = 'http://127.0.0.1:18642/api/vhost/';
    private const OLD_DUE = '2027-01-15';
    private const NEW_DUE = '2027-02-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables([
            'configuration', 'clients', 'invoices', 'invoice_items', 'products', 'host', 'servers',
            'renew_cycle', 'upgrades', 'run_maping', 'activity_log', 'admin_log', 'message_template',
            'accounts', 'credit', 'orders', 'dcim_buy_record', 'customfields', 'customfieldsvalues',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'user',
        ]);
        foreach (['2026_11_28_000009_create_paid_invoice_dispatches_table',
            '2026_12_02_000004_create_paid_invoice_effects_table'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $this->mock(BotNotifications::class)->shouldIgnoreMissing();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        Http::preventStrayRequests();

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'isolated-fixture']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'fixture', 'credit' => 30, 'defaultgateway' => 'fixture']);
        DB::table('products')->insert(['id' => 11, 'name' => 'fixture', 'api_type' => 'normal',
            'type' => 'hostingaccount', 'server_group' => 1, 'server_type' => 'normal', 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('servers')->insert(['id' => 1, 'gid' => 1, 'type' => 'bthosts', 'ip_address' => '127.0.0.1', 'port' => 18642]);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 1,
            'domainstatus' => 'Active', 'nextduedate' => strtotime(self::OLD_DUE), 'billingcycle' => 'monthly', 'amount' => 10]);
        DB::table('customfields')->insert(['id' => 1, 'relid' => 11, 'type' => 'product', 'fieldname' => 'host_id']);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 51, 'value' => '81']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid', 'subtotal' => 10, 'total' => 10]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 51, 'type' => 'renew', 'amount' => 10]);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'new_cycle' => 'monthly', 'new_recurring_amount' => 10,
            'expire_time' => strtotime(self::OLD_DUE), 'status' => 'Pending', 'paid' => 'N']);
    }

    #[DataProvider('automaticResults')]
    public function test_automatic_payment_calls_bthosts_once_and_keeps_the_paid_term(int $http, int $code, string $state): void
    {
        foreach (['2026_12_02_000005_create_paid_upstream_renewals_table',
            '2026_12_05_000003_add_credit_operation_provenance'] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $this->createProductEditTables(['cancel_requests']);
        DB::table('host')->update(['initiative_renew' => 1]);
        DB::table('invoices')->update(['is_cron' => 1, 'due_time' => strtotime(self::OLD_DUE)]);
        DB::table('renew_cycle')->update(['uid' => 7]);
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}']);
        Http::fake([
            self::ENDPOINT.'host_recovery' => Http::response(['code' => 1]),
            self::ENDPOINT.'host_start' => Http::response(['code' => 1]),
            self::ENDPOINT.'host_endtime' => Http::response(['code' => $code], $http),
        ]);
        $invoices = new Invoices();
        $this->assertSame($state === 'completed' ? 200 : 400, $invoices->useCreditPay(71)['status']);
        $this->assertSame(400, $invoices->useCreditPay(71)['status']);
        $this->assertAccounting();
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'balance_renewal', 'status' => $state]);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 5, 'status' => $state === 'completed' ? 1 : 0]);
        if ($state === 'unknown') {
            $dispatch = DB::table('paid_invoice_dispatches')->sole();
            $this->assertSame(409, $invoices->retryBalanceRenewal($dispatch->id, 1, 51)['status']);
        }
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->url() === self::ENDPOINT.'host_endtime'
            && $request['endtime'] === self::NEW_DUE);
    }

    public static function automaticResults(): array
    {
        return [[200, 1, 'completed'], [200, 0, 'failed'], [504, 1, 'unknown']];
    }

    public static function expiryResponses(): array
    {
        return [
            'success' => [200, ['code' => 1], null],
            'numeric string success' => [200, ['code' => '1'], null],
            'rejection' => [200, ['code' => 0, 'msg' => 'fixture rejected'], '续费失败：fixture rejected'],
            'rejection without message' => [200, ['code' => '0'], '续费失败'],
            'gateway timeout with rejection' => [504, ['code' => 0, 'msg' => 'gateway timeout'], '模块结果待确认'],
            'HTTP error with success code' => [502, ['code' => 1], '模块结果待确认'],
            'redirect with success code' => [302, ['code' => 1], '模块结果待确认'],
            'invalid JSON' => [200, 'not-json', '模块结果待确认'],
            'missing code' => [200, ['msg' => 'fixture'], '模块结果待确认'],
            'boolean code' => [200, ['code' => true], '模块结果待确认'],
            'unrecognized code' => [200, ['code' => 2], '模块结果待确认'],
            'connection failure' => [null, null, '模块结果待确认'],
        ];
    }

    public static function paidRenewalResponses(): array
    {
        return self::expiryResponses() + [
            'expiry written but response lost' => [null, null, '模块结果待确认', true],
        ];
    }

    #[DataProvider('paidRenewalResponses')]
    public function test_paid_renewal_completes_only_with_confirmed_expiry_update(
        ?int $httpStatus, array|string|null $body, ?string $failureMessage, bool $expiryWritten = false
    ): void {
        $requests = [];
        $remoteDue = self::OLD_DUE;
        $completed = $failureMessage === null;
        $retrySucceeds = false;
        Http::fake([self::ENDPOINT.'*' => function (Request $request) use (&$requests, &$remoteDue, &$retrySucceeds, $completed, $httpStatus, $body, $expiryWritten) {
            $requests[] = $request;
            if ($request->url() !== self::ENDPOINT.'host_endtime') {
                // The legacy sequence continues after an acknowledged rejection of recovery or start.
                return Http::response(['code' => 0]);
            }
            if ($completed || $retrySucceeds || $expiryWritten) {
                $remoteDue = $request['endtime'];
            }
            if ($retrySucceeds) {
                return Http::response(['code' => 1]);
            }

            return $httpStatus === null ? (Http::failedConnection())($request) : Http::response($body, $httpStatus);
        }]);

        $invoice = (array) DB::table('invoices')->find(71);
        $balance = app(InvoiceBalance::class);
        $this->assertTrue($balance->pay($invoice, '10.00', '10.00', new Invoices()));
        $this->assertFalse($balance->pay($invoice, '10.00', '10.00', new Invoices()));
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $publisher = app(PaidInvoiceDispatches::class);
        $this->assertSame($completed, $publisher->publish($dispatch->id, inline: true));
        $this->assertAccounting();
        $this->assertRequestSequence($requests);
        $this->assertSame($completed || $expiryWritten ? self::NEW_DUE : self::OLD_DUE, $remoteDue);
        $this->assertFulfillment($completed);

        $renew = new Renew();
        $renew->is_admin = true;
        if ($failureMessage !== null) {
            $description = DB::table('run_maping')->where('host_id', 51)->where('active_type', 5)->value('description');
            $unknown = $failureMessage === '模块结果待确认';
            $this->assertStringContainsString($unknown ? '模块续期结果待核查' : $failureMessage, $description);
            $this->travel(61)->seconds();
            $this->assertFalse($publisher->publish($dispatch->id, inline: true));
            $this->assertRequestSequence($requests);
            $this->assertFulfillment(false);
            $this->assertAccounting();

            if ($unknown) {
                $this->assertSame(409, $renew->completePaidRenewal(1, 51)['status']);
                $this->assertRequestSequence($requests);
                $this->assertFulfillment(false);
                $this->travelBack();
                return;
            }
            $retrySucceeds = true;
            $this->assertSame(200, $renew->completePaidRenewal(1, 51)['status']);
            $this->assertRequestSequence($requests, 2);
            $this->travel(61)->seconds();
            $this->assertTrue($publisher->publish($dispatch->id, inline: true));
            $this->assertRequestSequence($requests, 2);
            $this->travelBack();
        }

        $requestCount = count($requests);
        $this->assertSame(200, $renew->completePaidRenewal(1, 51)['status']);
        $this->assertCount($requestCount, $requests);
        $this->assertSame(self::NEW_DUE, $remoteDue);
        $this->assertFulfillment(true);
        $this->assertAccounting();
    }

    public function test_restricted_host_only_updates_expiry_without_starting_the_host(): void
    {
        DB::table('host')->update(['domainstatus' => 'Suspended', 'suspendreason' => 'other-违规']);
        Http::fake([self::ENDPOINT.'host_endtime' => Http::response(['code' => 1])]);
        $this->assertSame(200, (new Host())->renew(51)['status']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === self::ENDPOINT.'host_endtime');
    }

    public function test_suspended_kangle_renewal_does_not_call_the_unsuspend_callback(): void
    {
        DB::table('host')->update(['domainstatus' => 'Suspended', 'suspendreason' => 'flow-超额']);
        foreach (['kanglehost', 'wlkanglepro'] as $module) {
            DB::table('servers')->update(['type' => $module]);
            $this->assertSame('保留暂停状态', (new Provision())->renew(51)['msg']);
        }
        Http::assertNothingSent();
    }

    public function test_unknown_preparation_result_stops_before_writing_expiry(): void
    {
        Http::fake([self::ENDPOINT.'host_recovery' => Http::response(['code' => 1], 504)]);

        $this->assertSame(['status' => 409, 'msg' => '模块结果待确认', 'uncertain' => true], (new Provision())->renew(51));
        Http::assertSentCount(1);
    }

    #[DataProvider('expiryResponses')]
    public function test_host_result_preserves_the_module_outcome(
        ?int $httpStatus, array|string|null $body, ?string $failureMessage
    ): void {
        Http::fake([
            self::ENDPOINT.'host_recovery' => Http::response(['code' => 1]),
            self::ENDPOINT.'host_start' => Http::response(['code' => 1]),
            self::ENDPOINT.'host_endtime' => $httpStatus === null
                ? Http::failedConnection() : Http::response($body, $httpStatus),
        ]);
        $result = (new Host())->renew(51);
        $expected = match ($failureMessage) {
            null => ['status' => 200, 'msg' => '续费成功'],
            '模块结果待确认' => ['status' => 409, 'msg' => $failureMessage, 'uncertain' => true],
            default => ['status' => 406, 'msg' => $failureMessage],
        };
        $this->assertSame($expected, $result);
    }

    public function test_missing_remote_id_is_a_local_failure_without_a_request(): void
    {
        Http::fake([]);
        DB::table('customfieldsvalues')->where('relid', 51)->delete();

        $this->assertSame(['status' => 'error', 'msg' => '宝塔主机ID错误'], (new Provision())->renew(51));
        Http::assertNothingSent();
    }

    private function assertRequestSequence(array $requests, int $attempts = 1): void
    {
        $this->assertCount($attempts * 3, $requests);
        foreach (array_chunk($requests, 3) as $group) {
            foreach (['host_recovery', 'host_start', 'host_endtime'] as $index => $action) {
                $request = $group[$index];
                $this->assertSame('POST', $request->method());
                $this->assertSame(self::ENDPOINT.$action, $request->url());
                $this->assertSame('81', (string) $request['id']);
                $this->assertSame($action === 'host_endtime' ? self::NEW_DUE : null, $request->data()['endtime'] ?? null);
                $this->assertSame(bthosts_CreateSign($request['time'], $request['random'], ''), $request['signature']);
            }
        }
    }

    private function assertFulfillment(bool $completed): void
    {
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'Y', 'status' => $completed ? 'Completed' : 'Pending']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => $completed ? 'completed' : 'pending']);
        $this->assertDatabaseHas('paid_invoice_effects', ['item_id' => 1, 'action' => 'renew', 'status' => $completed ? 'completed' : 'failed']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 5, 'status' => $completed ? 1 : 0]);
    }

    private function assertAccounting(): void
    {
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => 10, 'total' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'amount' => 10, 'relid' => 71]);
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => strtotime(self::NEW_DUE), 'nextinvoicedate' => strtotime(self::NEW_DUE)]);
    }
}
