<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\OrderController;
use App\Jobs\LegacyThinkJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GatewayReceiptAndProductRefundTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->createLedgerTables();

        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'billing-fixture-cookie'],
        ]);
        DB::table('clients')->insert(['id' => 42, 'username' => 'billing-fixture', 'currency' => 1, 'credit' => 40]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'isolated-admin', 'last_login_time' => time()]);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 42, 'type' => 'product', 'payment' => 'AliPay', 'subtotal' => 100, 'total' => 100]);
        DB::table('invoice_items')->insert(['id' => 201, 'uid' => 42, 'invoice_id' => 101, 'type' => 'host', 'rel_id' => 8, 'amount' => 100]);
        $now = time();
        DB::table('host')->insert(['id' => 8, 'uid' => 42, 'regdate' => $now - 2592000, 'nextduedate' => $now + 2592000]);
        Queue::fake();
    }

    public function test_gateway_receipt_records_overpayment_once_and_queues_fulfillment_after_commit(): void
    {
        Queue::beforePushing(function () {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('Paid', DB::table('invoices')->where('id', 101)->value('status'));
        });

        $this->assertTrue($this->recordReceipt('110.00'));
        $this->assertTrue($this->recordReceipt('110.00'));

        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertEquals(110, DB::table('accounts')->value('amount_in'));
        $this->assertEquals(1, DB::table('accounts')->value('rate'));
        $this->assertEquals(50, DB::table('clients')->value('credit'));
        $this->assertEquals(10, DB::table('credit')->value('amount'));
        $this->assertSame('Paid', DB::table('invoices')->value('payment_status'));
        $this->assertSame('AliPay', DB::table('invoice_items')->value('payment'));
        Queue::assertPushed(LegacyThinkJob::class, 1);
    }

    public function test_gateway_failure_rolls_back_the_new_receipt_without_deleting_existing_ledger_rows(): void
    {
        DB::table('accounts')->insert(['id' => 1, 'uid' => 42, 'invoice_id' => 99, 'trans_id' => 'existing-fixture']);
        DB::statement("CREATE TRIGGER reject_item_payment BEFORE UPDATE ON invoice_items BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");

        $this->assertFalse($this->recordReceipt('110.00'));
        $this->assertSame(['existing-fixture'], DB::table('accounts')->pluck('trans_id')->all());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame('', DB::table('invoices')->value('payment_status'));
        Queue::assertNothingPushed();

        DB::statement('DROP TRIGGER reject_item_payment');
        $this->assertTrue($this->recordReceipt('110.00'));
        $this->assertSame(2, DB::table('accounts')->count());
        Queue::assertPushed(LegacyThinkJob::class, 1);
    }

    public function test_gateway_applies_only_the_balance_not_already_booked_by_an_admin(): void
    {
        DB::table('invoices')->where('id', 101)->update(['total' => 60, 'credit' => 20]);
        DB::table('credit')->insert([
            'uid' => 42, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => 20,
        ]);

        $this->assertTrue($this->recordReceipt('60.00'));

        $this->assertEquals(20, DB::table('clients')->value('credit'));
        $this->assertEquals(40, DB::table('credit')->sum('amount'));
        $this->assertEquals(40, DB::table('invoices')->value('credit'));
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
    }

    public function test_gateway_partial_receipt_keeps_the_invoice_open_until_the_cash_due_is_received(): void
    {
        $this->assertTrue($this->recordReceipt('30.00'));
        $this->assertTrue($this->recordReceipt('30.00'));
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertSame('', DB::table('invoices')->value('payment_status'));
        $this->assertSame(1, DB::table('accounts')->count());
        Queue::assertNothingPushed();

        $this->assertTrue($this->recordReceipt('70.00', 'gateway-remainder-fixture'));
        $this->assertEquals(100, DB::table('accounts')->sum('amount_in'));
        $this->assertSame('Paid', DB::table('invoices')->value('status'));
        Queue::assertPushed(LegacyThinkJob::class, 1);
    }

    public function test_gateway_does_not_record_an_amount_that_rounds_to_zero(): void
    {
        $this->assertFalse($this->recordReceipt('0.001'));
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame('Unpaid', DB::table('invoices')->value('status'));
        $this->assertEquals(40, DB::table('clients')->value('credit'));
        Queue::assertNothingPushed();
    }

    public function test_product_day_refund_posts_the_remaining_period_fraction_once(): void
    {
        $this->markInvoicePaid();
        $this->refund('day')->assertOk()->assertJsonPath('status', 200);
        $this->refund('day')->assertOk()->assertJsonPath('status', 400);

        $this->assertEquals(50, DB::table('accounts')->sum('amount_out'));
        $this->assertEquals(50, DB::table('accounts')->sum('amount_in'));
        $this->assertEquals(90, DB::table('clients')->value('credit'));
        $this->assertEquals(50, DB::table('credit')->value('amount'));
        $this->assertSame(2, DB::table('accounts')->count());
        $this->assertStringStartsWith('product-refund:8:', DB::table('accounts')->where('amount_out', '>', 0)->value('trans_id'));

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->getJson('/admin/clients_services/refund_page?hid=8')
            ->assertOk()->assertJsonPath('data.refund_amount', 0);
    }

    public function test_new_paid_renewal_has_an_independent_refundable_amount(): void
    {
        $this->markInvoicePaid();
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);

        DB::table('invoices')->insert([
            'id' => 102, 'uid' => 42, 'type' => 'renew', 'status' => 'Paid', 'subtotal' => 25, 'total' => 25,
        ]);
        DB::table('invoice_items')->insert([
            'uid' => 42, 'invoice_id' => 102, 'type' => 'renew', 'rel_id' => 8, 'amount' => 25,
        ]);
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);

        $this->assertEquals(125, DB::table('accounts')->sum('amount_out'));
        $this->assertEquals(165, DB::table('clients')->value('credit'));
    }

    public function test_marking_an_external_product_refund_does_not_change_the_customer_balance(): void
    {
        $this->markInvoicePaid();
        $this->refund('full', null, 'only')->assertOk()->assertJsonPath('status', 200);
        $this->refund('full')->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertEquals(100, DB::table('accounts')->value('amount_out'));
        $this->assertSame('AliPay', DB::table('accounts')->value('gateway'));
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
    }

    public function test_invalid_refund_duration_or_amount_has_no_financial_effect(): void
    {
        $this->markInvoicePaid();
        DB::table('host')->update(['regdate' => 1800000000, 'nextduedate' => 1800000000]);

        $this->refund('day')->assertOk()->assertJsonPath('status', 400);
        $this->refund('custom', '-2')->assertOk()->assertJsonPath('status', 400);
        $this->refund('custom', '100.01')->assertOk()->assertJsonPath('status', 400);

        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));
    }

    public function test_product_refund_failure_rolls_back_the_ledger_marker_and_balance(): void
    {
        $this->markInvoicePaid();
        DB::statement("CREATE TRIGGER reject_credit_log BEFORE INSERT ON credit BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");

        $this->refund('full')->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
        $this->assertEquals(40, DB::table('clients')->value('credit'));

        DB::statement('DROP TRIGGER reject_credit_log');
        $this->refund('full')->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(140, DB::table('clients')->value('credit'));
    }

    private function recordReceipt(string $amount, string $id = 'gateway-fixture'): bool
    {
        return (new OrderController())->orderPayHandle([
            'invoice_id' => 101, 'amount_in' => $amount, 'trans_id' => $id,
            'currency' => 'CNY', 'payment' => 'AliPay', 'paid_time' => '2026-11-28 13:00:00',
        ]);
    }

    private function markInvoicePaid(): void
    {
        DB::table('invoices')->where('id', 101)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
    }

    private function refund(string $method, ?string $amount = null, string $type = 'addascredit'): TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/clients_services/refund', [
                'hid' => 8, 'refund_method' => $method, 'refund_type' => $type, 'amount' => $amount,
            ]);
    }

    private function createLedgerTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('options', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale', 'cat_ownerless', 'last_login_time', 'last_act_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', function (Blueprint $table) {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->integer('currency');
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('defaultgateway')->default('AliPay');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->string('type');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
            $table->string('payment')->default('');
            foreach (['create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('invoice_id');
            $table->string('type');
            $table->integer('rel_id');
            $table->decimal('amount', 10, 2);
            $table->integer('delete_time')->default(0);
            $table->string('payment')->default('');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('regdate');
            $table->integer('nextduedate');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'create_time', 'pay_time', 'invoice_id', 'refund', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['currency', 'gateway', 'description', 'trans_id'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
            $table->decimal('rate', 10, 5)->default(0);
        });
        Schema::create('credit', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('relid')->default(0);
            $table->string('description');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 12, 2)->default(0);
            $table->integer('create_time')->default(0);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->nullable();
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('sessionid');
        });
    }
}
