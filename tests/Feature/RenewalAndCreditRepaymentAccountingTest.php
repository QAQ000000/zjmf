<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Currencies;
use App\Services\Logic\Email;
use App\Services\Logic\InvoiceCombination;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\Renew;
use App\Services\PluginManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RenewalAndCreditRepaymentAccountingTest extends TestCase
{
    private const DUE_DATE = '2027-01-15 UTC';

    private array $hooks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createTables();
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require base_path('database/migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
        (require base_path('database/migrations/2026_12_02_000005_create_paid_upstream_renewals_table.php'))->up();

        $this->mock(Email::class)->shouldReceive('sendEmailBase')->andReturn(true);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturnUsing(function ($hook, $data) {
            $this->hooks[] = [$hook, $data, DB::transactionLevel()];
            return [];
        });

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-renewal']);
        DB::table('clients')->insert(['id' => 7, 'credit' => '30.00', 'bill_repayment_period' => 7, 'defaultgateway' => 'fixture']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'nextduedate' => strtotime(self::DUE_DATE)]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'pay_type' => '{}']);
    }

    public static function repaymentSources(): array
    {
        return ['scheduled' => ['createCreditLimit'], 'early' => ['createCreditLimitPrepayment']];
    }

    #[DataProvider('repaymentSources')]
    public function test_repayment_bills_the_exact_snapshot_even_if_a_new_credit_payment_arrives(string $method): void
    {
        $this->debt(71, '5.35');
        $this->debt(72, '7.85');
        $this->debt(73, '2.50', ['status' => 'Unpaid', 'use_credit_limit' => 0]);
        $this->debt(74, '99.99', ['uid' => 8]);
        $this->debt(75, '99.99', ['delete_time' => 1]);
        $flipped = false;
        DB::listen(function (QueryExecuted $query) use (&$flipped): void {
            if (!$flipped && str_contains($query->sql, 'order by "id" asc') && str_starts_with($query->sql, 'select "id" from "invoices"')) {
                $flipped = true;
                DB::table('invoices')->where('id', 73)->update(['status' => 'Paid', 'use_credit_limit' => 1]);
            }
        });

        $result = (new Invoices())->{$method}(7);
        $this->assertSame(200, $result['status']);
        $this->assertTrue($flipped);
        $id = $result['invoice_id'] ?? $result['invoiceid'];
        $invoice = DB::table('invoices')->find($id);
        $this->assertEquals('13.20', $invoice->total);
        $this->assertSame('Unpaid', $invoice->status);
        $this->assertSame([71, 72], DB::table('invoices')->where('invoice_id', $id)->orderBy('id')->pluck('id')->all());
        $this->assertEquals('13.20', DB::table('invoice_items')->sole()->amount);
        $this->assertSame(0, DB::table('invoices')->find(73)->invoice_id);
        if ($method === 'createCreditLimitPrepayment') {
            $this->assertSame([71, 72], json_decode($invoice->credit_limit_prepayment_invoices, true));
            $this->assertSame(400, (new Invoices())->createCreditLimitPrepayment(7)['status']);
        }
    }

    public function test_renewal_creation_rechecks_expiry_and_does_not_remove_an_old_bill_on_failure(): void
    {
        $due = strtotime(self::DUE_DATE);
        $invoices = new Invoices();
        $old = $this->renewal();

        $this->assertSame(400, $invoices->createRenew(51, 0, true, $due - 60)['status']);
        $this->assertNotNull(DB::table('invoices')->find($old));
        DB::table('host')->where('id', 51)->update(['billingcycle' => 'day']);
        $this->assertSame(400, $invoices->createRenew(51, 0, true, $due)['status']);
        $this->assertNotNull(DB::table('invoices')->find($old));
        DB::table('host')->where('id', 51)->update(['billingcycle' => 'monthly']);
        DB::unprepared("CREATE TRIGGER fail_renewal BEFORE INSERT ON renew_cycle BEGIN SELECT RAISE(ABORT, 'synthetic failed renewal'); END");
        $this->assertSame(400, $invoices->createRenew(51, 0, true, $due)['status']);
        $this->assertSame($old, DB::table('invoices')->sole()->id);
        $this->assertSame($old, DB::table('invoice_items')->sole()->invoice_id);

        DB::unprepared('DROP TRIGGER fail_renewal');
        $result = $invoices->createRenew(51, 0, true, $due);
        $this->assertSame(200, $result['status']);
        $this->assertEquals($due, DB::table('invoices')->find($result['invoice_id'])->due_time);
        $this->assertSame(500, $invoices->createRenew(51, 0, true, $due)['status']);
        $this->assertSame([$result['invoice_id']], DB::table('invoices')->pluck('id')->all());
        $this->assertContains(['renew_invoice_create', ['invoiceid' => $result['invoice_id'], 'hostid' => 51], 0], $this->hooks);
    }

    public function test_historical_early_repayment_does_not_rebind_other_invoices(): void
    {
        $this->debt(71, '5.35');
        $this->debt(72, '7.85', ['invoice_id' => 90]);
        $this->debt(73, '2.50', ['uid' => 8]);
        $this->debt(74, '2.50', ['status' => 'Unpaid']);
        DB::table('invoices')->insert([
            'id' => 80, 'uid' => 7, 'type' => 'credit_limit', 'status' => 'Paid',
            'credit_limit_prepayment' => 1, 'credit_limit_prepayment_invoices' => '[71,72,73,74]',
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => 80, 'uid' => 7, 'type' => 'credit_limit']);

        $this->assertTrue((new Invoices())->processPaidInvoiceFinal(80, false));
        $this->assertSame([71 => 80, 72 => 90, 73 => 0, 74 => 0], DB::table('invoices')
            ->whereIn('id', [71, 72, 73, 74])->orderBy('id')->pluck('invoice_id', 'id')->all());
    }

    public function test_paid_renewal_for_the_current_due_date_is_not_reissued_while_fulfillment_waits(): void
    {
        $old = $this->renewal(['status' => 'Paid', 'payment_status' => 'Paid']);
        $result = (new Invoices())->createRenew(51, 0, true, strtotime(self::DUE_DATE));

        $this->assertSame(400, $result['status']);
        $this->assertSame($old, DB::table('invoices')->sole()->id);
        $this->assertSame('N', DB::table('renew_cycle')->sole()->paid);
    }

    public function test_paid_renewal_with_invalid_duration_stays_pending_and_preserves_expiry(): void
    {
        Schema::table('host', fn (Blueprint $table) => $table->integer('port')->default(0));
        Schema::table('clients', fn (Blueprint $table) => $table->string('username')->default('fixture'));
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'create_time', 'last_execute_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'active_user', 'active_type_param', 'description'] as $field) {
                $table->string($field)->default('');
            }
        });
        $this->renewal(['status' => 'Paid', 'payment_status' => 'Paid']);
        $itemId = DB::table('invoice_items')->sole()->id;
        DB::table('renew_cycle')->update(['new_cycle' => 'hour']);
        DB::table('products')->update(['pay_type' => '{"pay_type":"hour"}']);

        (new Renew())->renewHandle($itemId);

        $this->assertSame(strtotime(self::DUE_DATE), DB::table('host')->find(51)->nextduedate);
        $this->assertSame('N', DB::table('renew_cycle')->sole()->paid);
        $this->assertSame('Pending', DB::table('renew_cycle')->sole()->status);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51]);
        $this->assertStringContainsString('周期配置无效', DB::table('run_maping')->sole()->description);
    }

    public static function protectedRenewals(): array
    {
        return ['multiple hosts' => ['batch'], 'posted credit' => ['credit'], 'gateway receipt' => ['gateway'], 'overdue' => ['overdue']];
    }

    #[DataProvider('protectedRenewals')]
    public function test_renewal_replacement_retains_multi_host_and_partially_paid_invoices(string $reason): void
    {
        $old = $this->renewal();
        if ($reason === 'batch') {
            DB::table('invoice_items')->insert(['invoice_id' => $old, 'uid' => 7, 'type' => 'renew', 'rel_id' => 52]);
        } elseif ($reason === 'credit') {
            DB::table('invoices')->where('id', $old)->update(['credit' => '1.25']);
        } elseif ($reason === 'gateway') {
            DB::table('accounts')->insert(['invoice_id' => $old, 'amount_in' => '1.25']);
        } else {
            DB::table('invoices')->where('id', $old)->update(['status' => 'Overdue']);
        }

        $this->assertSame(400, (new Invoices())->createRenew(51, 0, true, strtotime(self::DUE_DATE))['status']);
        $this->assertSame($old, DB::table('invoices')->sole()->id);
        $this->assertSame($reason === 'batch' ? 2 : 1, DB::table('invoice_items')->where('invoice_id', $old)->count());
    }

    public static function renewalEntryPoints(): iterable
    {
        yield 'single host' => [false];
        yield 'batch' => [true];
    }

    #[DataProvider('renewalEntryPoints')]
    public function test_replacement_preserves_a_combined_invoice_and_its_payable_sources(bool $batch): void
    {
        $this->prepareReplacement();
        $old = $this->renewal();
        $parent = DB::table('invoices')->insertGetId(['uid' => 7, 'type' => 'combine', 'subtotal' => '10.00', 'total' => '10.00']);
        DB::table('invoice_items')->insert(['invoice_id' => $parent, 'uid' => 7, 'type' => 'combine', 'rel_id' => $old, 'amount' => '10.00']);
        $combined = app(InvoiceCombination::class);
        $this->assertTrue($combined->canPay((array) DB::table('invoices')->find($parent)));

        $this->assertReplacementRejected($batch, '合并');
        $this->assertTrue($combined->canPay((array) DB::table('invoices')->find($parent)));
        $this->assertDatabaseHas('invoices', ['id' => $old, 'status' => 'Unpaid']);
        $this->assertDatabaseCount('invoices', 2);
        $this->assertDatabaseCount('invoice_items', 2);
        $this->assertDatabaseCount('renew_cycle', 1);

        DB::table('invoice_items')->where('invoice_id', $parent)->delete();
        DB::table('invoices')->where('id', $old)->update(['combined_into' => $parent]);
        $this->assertReplacementRejected($batch, '合并');

        DB::table('invoices')->where('id', $parent)->update(['status' => 'Cancelled']);
        DB::table('invoices')->where('id', $old)->update(['invoice_id' => $parent]);
        $this->assertReplacementRejected($batch, '合并');
        DB::table('invoices')->where('id', $old)->update(['invoice_id' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => $old, 'combined_into' => $parent]);

        $result = $this->replaceRenewal($batch);
        $this->assertSame(200, $result['status'], json_encode($result));
        $this->assertDatabaseMissing('invoices', ['id' => $old]);
        $this->assertDatabaseHas('invoices', ['id' => $parent, 'status' => 'Cancelled']);
        $this->assertDatabaseHas('invoices', ['id' => $result['data']['invoice_id'], 'status' => 'Unpaid']);
    }

    #[DataProvider('renewalEntryPoints')]
    public function test_replacement_preserves_other_hosts_and_non_renewal_items(bool $batch): void
    {
        $this->prepareReplacement();
        DB::table('host')->insert(['id' => 52, 'uid' => 7, 'productid' => 11, 'nextduedate' => strtotime(self::DUE_DATE)]);
        $old = $this->renewal();
        $item = ['invoice_id' => $old, 'uid' => 7, 'type' => 'renew', 'rel_id' => 52, 'amount' => '10.00'];
        $other = DB::table('invoice_items')->insertGetId($item);

        $this->assertReplacementRejected($batch, '其他产品');
        $this->assertDatabaseHas('invoice_items', $item);

        DB::table('invoice_items')->where('id', $other)->update(['rel_id' => 51, 'type' => 'product']);
        $this->assertReplacementRejected($batch, '不可替换');
        $this->assertDatabaseHas('invoice_items', ['id' => $other, 'invoice_id' => $old, 'type' => 'product']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 2);
        $this->assertDatabaseCount('renew_cycle', 1);
    }

    #[DataProvider('renewalEntryPoints')]
    public function test_replacement_rolls_back_if_the_refund_ledger_cannot_be_written(bool $batch): void
    {
        $this->prepareReplacement();
        $old = $this->renewal(['credit' => '1.25', 'total' => '8.75']);
        $item = DB::table('invoice_items')->sole();
        $cycle = DB::table('renew_cycle')->sole();
        DB::unprepared("CREATE TRIGGER fail_renewal_refund BEFORE INSERT ON credit BEGIN SELECT RAISE(ABORT, 'synthetic renewal refund ledger failure'); END");
        $refundTransactionLevel = null;
        DB::connection()->beforeExecuting(function (string $sql) use (&$refundTransactionLevel): void {
            if (str_starts_with($sql, 'insert into "credit"')) {
                $refundTransactionLevel = DB::transactionLevel();
            }
        });

        $this->assertReplacementRejected($batch);
        $this->assertSame(1, $refundTransactionLevel);
        $this->assertSame($old, DB::table('invoices')->sole()->id);
        $this->assertEquals($item, DB::table('invoice_items')->sole());
        $this->assertEquals($cycle, DB::table('renew_cycle')->sole());
        $this->assertEquals('30.00', DB::table('clients')->find(7)->credit);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
    }

    #[DataProvider('renewalEntryPoints')]
    public function test_replacement_refunds_an_independent_unpaid_invoice_once(bool $batch): void
    {
        $this->prepareReplacement();
        $old = $this->renewal(['credit' => '1.25', 'total' => '8.75']);
        DB::table('accounts')->insert(['invoice_id' => $old, 'amount_in' => '2.50', 'amount_out' => '0.30']);

        $result = $this->replaceRenewal($batch);
        $this->assertSame(200, $result['status'], json_encode($result));

        $new = $result['data']['invoice_id'];
        $invoice = DB::table('invoices')->sole();
        $item = DB::table('invoice_items')->sole();
        $this->assertNotSame($old, $new);
        $this->assertSame($new, $invoice->id);
        $this->assertSame('Unpaid', $invoice->status);
        $this->assertEquals('10.00', $invoice->total);
        $this->assertSame($new, $item->invoice_id);
        $this->assertSame(51, $item->rel_id);
        $this->assertDatabaseHas('renew_cycle', ['relid' => $item->id, 'new_cycle' => 'monthly', 'paid' => 'N']);
        $this->assertDatabaseCount('renew_cycle', 1);
        $this->assertEquals('33.45', DB::table('clients')->find(7)->credit);
        $refund = DB::table('credit')->sole();
        $this->assertSame($new, $refund->relid);
        $this->assertEquals('3.45', $refund->amount);
        $this->assertEquals('33.45', $refund->balance);
        $this->assertSame(0, DB::transactionLevel());
    }

    private function prepareReplacement(): void
    {
        (require database_path('migrations/2026_11_28_000012_add_combined_into_to_invoices.php'))->up();
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}']);
        $this->mock(Currencies::class)->shouldReceive('getUserCurrency')->andReturn(['id' => 1]);
        $request = LegacyRequest::createFrom(request());
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
    }

    private function replaceRenewal(bool $batch): array
    {
        $renew = new Renew();
        $renew->uid = 7;

        return $batch ? $renew->batchRenew([51], [51 => 'monthly']) : $renew->renew(51, 'monthly');
    }

    private function assertReplacementRejected(bool $batch, ?string $reason = null): void
    {
        $result = $this->replaceRenewal($batch);
        $this->assertSame(400, $result['status'], json_encode($result));
        $this->assertNotEmpty($result['msg']);
        if ($reason !== null) {
            $this->assertStringContainsString($reason, $result['msg']);
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_balance_payment_posts_only_the_outstanding_amount_and_renews_once(): void
    {
        $invoiceId = $this->renewal(['total' => '3.00', 'credit' => '4.00']);
        DB::table('accounts')->insert(['invoice_id' => $invoiceId, 'amount_in' => '2.00']);
        $invoices = new Invoices();

        $this->assertSame(200, $invoices->useCreditPay($invoiceId)['status']);
        $this->assertSame(400, $invoices->useCreditPay($invoiceId)['status']);
        $invoice = DB::table('invoices')->find($invoiceId);
        $this->assertSame('Paid', $invoice->status);
        $this->assertSame('Paid', $invoice->payment_status);
        $this->assertEquals('8.00', $invoice->credit);
        $this->assertEquals('0.00', $invoice->total);
        $this->assertEquals('26.00', DB::table('clients')->find(7)->credit);
        $credit = DB::table('credit')->sole();
        $this->assertEquals('4.00', $credit->amount);
        $this->assertSame($invoiceId, $credit->relid);
        $this->assertSame('Y', DB::table('renew_cycle')->sole()->paid);
        $this->assertSame(strtotime('2027-02-15 UTC'), DB::table('host')->find(51)->nextduedate);
        $this->assertSame([['invoice_paid', ['invoiceid' => $invoiceId], 0]], $this->hooks);
    }

    public function test_balance_renewal_keeps_the_snapshot_supplier_after_product_rebind(): void
    {
        $this->bindRenewalSupplier();
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/host/header', ['host_id' => 81], 'GET'))
            ->andReturn(['status' => 200, 'data' => ['host_data' => ['nextduedate' => strtotime(self::DUE_DATE)]]]);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/host/renew', ['hostid' => 81, 'billingcycles' => 'monthly']))
            ->andReturn(['status' => 200, 'data' => ['invoiceid' => 123]]);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/apply_credit', ['invoiceid' => 123, 'use_credit' => 1]))
            ->andReturn(['status' => 1001]);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/get_invoices_detail', ['id' => 123], 'GET'))
            ->andReturn(['status' => 400]);

        $invoiceId = $this->renewal();
        $this->assertSame(200, (new Invoices())->useCreditPay($invoiceId)['status']);
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'Paid']);
        $this->assertDatabaseHas('host', ['id' => 51, 'binding_zjmf_api_id' => 5, 'binding_upstream_pid' => 111]);
    }

    public function test_uncertain_order_observes_the_bound_host_before_reconciling_without_another_order(): void
    {
        $this->bindRenewalSupplier();
        $before = strtotime(self::DUE_DATE);
        $expected = getNextTime('monthly', 0, $before);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->times(3)->withArgs($this->supplierRequest('/host/header', ['host_id' => 81], 'GET'))
            ->andReturn(...array_map(static fn ($due) => ['status' => 200, 'data' => ['host_data' => ['nextduedate' => $due]]],
                [$before, $before, $expected]));
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/host/renew', ['hostid' => 81, 'billingcycles' => 'monthly']))
            ->andReturn(['status' => 400, 'msg' => 'CURL ERROR:Operation timed out']);

        $invoiceId = $this->renewal();
        $this->assertSame(400, (new Invoices())->useCreditPay($invoiceId)['status']);
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'creating', 'remote_due_before' => $before]);
        $this->travel(61)->seconds();
        $this->assertFalse(app(PaidInvoiceDispatches::class)->publish($dispatch->id, inline: true));
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'creating', 'remote_due_observed' => $before]);
        $this->travel(61)->seconds();
        $this->assertTrue(app(PaidInvoiceDispatches::class)->publish($dispatch->id, inline: true));
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'completed', 'cost' => '', 'remote_due_observed' => $expected]);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['id' => $dispatch->id, 'status' => 'completed']);
        $this->assertSame(1, DB::table('credit')->count());
        $this->assertSame($expected, (int) DB::table('host')->where('id', 51)->value('nextduedate'));
    }

    public static function renewalCosts(): array
    {
        return ['positive amount' => ['3.57'], 'explicit zero amount' => ['0.00']];
    }

    #[DataProvider('renewalCosts')]
    public function test_uncertain_payment_verifies_the_saved_invoice_and_writes_its_line_cost(string $cost): void
    {
        $this->bindRenewalSupplier();
        Schema::table('clients', function (Blueprint $table) {
            $table->integer('currency')->default(1);
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->decimal('rate', 12, 6)->default(1);
        });
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/host/header', ['host_id' => 81], 'GET'))
            ->andReturn(['status' => 200, 'data' => ['host_data' => ['nextduedate' => strtotime(self::DUE_DATE)]]]);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/host/renew', ['hostid' => 81, 'billingcycles' => 'monthly']))
            ->andReturn(['status' => 200, 'data' => ['invoiceid' => 123]]);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/apply_credit', ['invoiceid' => 123, 'use_credit' => 1]))
            ->andReturn(['status' => 400, 'msg' => 'CURL ERROR:Operation timed out']);
        $http->shouldReceive('request')->once()->withArgs($this->supplierRequest('/get_invoices_detail', ['id' => 123], 'GET'))
            ->andReturn(['status' => 200, 'data' => [
                'detail' => ['id' => 123, 'status' => 'Paid'],
                'invoice_items' => [['type' => 'renew', 'rel_id' => 81, 'amount' => $cost]],
                'currency' => ['code' => 'CNY'],
            ]]);

        $invoiceId = $this->renewal();
        $itemId = DB::table('invoice_items')->where('invoice_id', $invoiceId)->value('id');
        $this->assertSame(400, (new Invoices())->useCreditPay($invoiceId)['status']);
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->assertDatabaseHas('paid_upstream_renewals', ['invoice_item_id' => $itemId, 'state' => 'paying', 'supplier_invoice_id' => 123]);
        DB::table('host')->where('id', 51)->update(['billingcycle' => 'annually', 'amount' => '90.00']);
        $laterInvoice = $this->renewal(['status' => 'Paid']);
        $this->travel(61)->seconds();
        $this->assertTrue(app(PaidInvoiceDispatches::class)->publish($dispatch->id, inline: true));
        $this->assertDatabaseHas('paid_upstream_renewals', [
            'invoice_item_id' => $itemId, 'state' => 'completed', 'cycle' => 'monthly', 'supplier_invoice_id' => 123, 'cost' => $cost,
        ]);
        $this->assertSame(1, DB::table('paid_upstream_renewals')->count());
        $this->assertDatabaseHas('invoices', ['id' => $laterInvoice, 'status' => 'Paid']);
        $this->assertSame(1, DB::table('credit')->count());
    }

    private function bindRenewalSupplier(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->integer('zjmf_api_id')->default(0);
            $table->integer('upstream_pid')->default(0);
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            $table->string('hostname');
            $table->string('username')->default('');
            $table->string('password')->default('');
            $table->integer('is_resource')->default(0);
        });
        DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 5, 'upstream_pid' => 111]);
        DB::table('host')->where('id', 51)->update(['dcimid' => 81]);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->where('id', 11)->update(['zjmf_api_id' => 6, 'upstream_pid' => 222]);
        DB::table('zjmf_finance_api')->insert([
            ['id' => 5, 'hostname' => 'https://original.example.invalid'],
            ['id' => 6, 'hostname' => 'https://replacement.example.invalid'],
        ]);
        Cache::put('zjmf_finance_jwt_5', 'original-fixture-token', 3600);
        Cache::put('zjmf_finance_jwt_6', 'replacement-fixture-token', 3600);
    }

    private function supplierRequest(string $path, array $expected, string $method = 'POST'): \Closure
    {
        return static fn ($url, $payload, $timeout, $verb) => str_starts_with($url, 'https://original.example.invalid/')
            && str_ends_with($url, $path) && $payload === $expected && $verb === $method;
    }

    public function test_failed_renewal_payment_rolls_back_balance_ledger_state_and_due_date(): void
    {
        $invoiceId = $this->renewal();
        DB::unprepared("CREATE TRIGGER fail_due_date BEFORE UPDATE ON host BEGIN SELECT RAISE(ABORT, 'synthetic failed host update'); END");

        $this->assertSame(400, (new Invoices())->useCreditPay($invoiceId)['status']);
        $this->assertEquals('30.00', DB::table('clients')->find(7)->credit);
        $this->assertSame('Unpaid', DB::table('invoices')->find($invoiceId)->status);
        $this->assertSame('N', DB::table('renew_cycle')->sole()->paid);
        $this->assertSame(strtotime(self::DUE_DATE), DB::table('host')->find(51)->nextduedate);
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertSame([], $this->hooks);
    }

    public function test_cancellation_only_targets_live_and_unpaid_host_items(): void
    {
        $unpaid = $this->renewal();
        $paid = $this->renewal(['status' => 'Paid', 'payment_status' => 'Paid']);
        $gatewayPaid = $this->renewal(['payment_status' => 'Paid']);
        DB::table('invoices')->insert(['id' => 80, 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('invoice_items')->insert(['invoice_id' => 80, 'uid' => 7, 'rel_id' => 51, 'type' => 'combine']);

        (new Invoices())->cancelInvoices(51);

        $this->assertSame('Cancelled', DB::table('invoices')->find($unpaid)->status);
        $this->assertSame('Paid', DB::table('invoices')->find($paid)->status);
        $this->assertSame('Unpaid', DB::table('invoices')->find($gatewayPaid)->status);
        $this->assertSame('Unpaid', DB::table('invoices')->find(80)->status);
    }

    private function debt(int $id, string $total, array $overrides = []): void
    {
        DB::table('invoices')->insert($overrides + ['id' => $id, 'uid' => 7, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => $total]);
    }

    private function renewal(array $overrides = []): int
    {
        $due = strtotime(self::DUE_DATE);
        $id = DB::table('invoices')->insertGetId($overrides + ['uid' => 7, 'type' => 'renew', 'subtotal' => '10.00', 'total' => '10.00', 'due_time' => $due]);
        $itemId = DB::table('invoice_items')->insertGetId(['invoice_id' => $id, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51]);
        DB::table('renew_cycle')->insert(['relid' => $itemId, 'expire_time' => $due]);
        return $id;
    }

    private function createTables(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'use_credit_limit', 'is_cron', 'create_time', 'due_time', 'paid_time', 'update_time', 'delete_time', 'is_delete', 'credit_limit_prepayment'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'total'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['type', 'payment', 'payment_status', 'url', 'notes', 'invoice_num'] as $field) {
                $table->string($field)->default('');
            }
            $table->string('status')->default('Unpaid');
            $table->text('credit_limit_prepayment_invoices')->nullable();
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['invoice_id', 'uid', 'rel_id', 'delete_time', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type');
            $table->string('description')->default('');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('renew_cycle', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'expire_time', 'create_time', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type')->default('normal');
            $table->string('new_cycle')->default('monthly');
            $table->string('status')->default('Pending');
            $table->string('paid')->default('N');
            $table->decimal('new_recurring_amount', 10, 2)->default(10);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'nextduedate', 'nextinvoicedate', 'dcimid', 'promoid', 'flag'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('billingcycle')->default('monthly');
            $table->string('domainstatus')->default('Active');
            $table->string('domain')->default('fixture');
            $table->string('dedicatedip')->default('');
            $table->string('payment')->default('fixture');
            $table->decimal('amount', 10, 2)->default(10);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('pay_type');
            $table->string('api_type')->default('');
            $table->string('pay_method')->default('prepayment');
            $table->decimal('upstream_price_value', 10, 2)->default(0);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoiceid')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('credit', 10, 2);
            $table->integer('bill_repayment_period');
            $table->integer('groupid')->default(0);
            $table->string('defaultgateway');
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            $table->integer('type');
            $table->integer('bates');
            $table->integer('products');
            $table->integer('user');
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoice_id');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount_in', 10, 2)->default(0);
            $table->decimal('amount_out', 10, 2)->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $field) {
                $table->integer($field);
            }
            $table->text('description');
            $table->text('notes');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2);
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('dcim_buy_record', function (Blueprint $table): void {
            $table->integer('invoiceid');
            $table->integer('status');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_login');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
    }
}
