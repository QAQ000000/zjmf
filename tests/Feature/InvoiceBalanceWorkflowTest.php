<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Home\PayController;
use App\Http\Controllers\OpenApi\PayController as OpenApiPayController;
use App\Services\Logic\InvoiceBalance;
use App\Services\PluginManager;
use App\Support\ThinkDbBridge;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InvoiceBalanceWorkflowTest extends TestCase
{
    private array $paidHooks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        Queue::fake();

        foreach ([PayController::class, OpenApiPayController::class, InvoiceController::class] as $controller) {
            // Keep business methods and real route middleware. The constructor
            // loads legacy menus and verification settings unrelated to settling an invoice.
            $instance = (new \ReflectionClass($controller))->newInstanceWithoutConstructor();
            $property = new \ReflectionProperty(\think\Controller::class, 'request');
            $property->setValue($instance, new \think\Request());
            if ($controller === InvoiceController::class) {
                $language = new \ReflectionProperty(InvoiceController::class, 'lang');
                $language->setValue($instance, ['Invoice_admin_refund' => 'Refund %s %s %s', 'Invoice_admin_addPayInvoice' => 'Apply %s %s']);
            }
            $this->app->instance($controller, $instance);
        }
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturnUsing(function (string $hook, mixed $data): array {
            if ($hook === 'invoice_paid') {
                $this->paidHooks[] = [$data['invoice_id'], DB::transactionLevel(), DB::table('invoices')->where('id', $data['invoice_id'])->value('status')];
            }

            return [];
        });
        $this->app->instance(PluginManager::class, $plugins);

        $this->createTables();
        DB::table('clients')->insert(['id' => 7, 'credit' => '30.00', 'username' => 'Synthetic client', 'status' => 1]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'subtotal' => '10.00', 'total' => '10.00']);
        DB::table('configuration')->insert([
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-balance-client'],
        ]);
        DB::table('user')->insert(['id' => 1]);
    }

    public static function paymentChannels(): array
    {
        return [
            'home' => ['/apply_credit', ['invoiceid' => 71, 'use_credit' => 1]],
            'openapi' => ['/openapi/invoices/71/fund', ['use_credit' => 1]],
        ];
    }

    #[DataProvider('paymentChannels')]
    public function test_successful_balance_payment_commits_before_hook_and_duplicate_is_not_charged(string $path, array $input): void
    {
        $this->authenticateCustomer();
        $this->postJson($path, $input)->assertOk()->assertJsonPath('status', 1001);
        $this->postJson($path, $input)->assertOk()->assertJsonPath('data.PayStatus', 'Paid');

        $this->assertEquals(20.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame('Paid', DB::table('invoices')->where('id', 71)->value('payment_status'));
        $this->assertSame([[71, 0, 'Paid']], $this->paidHooks);
        $this->assertEquals(10.00, DB::table('credit')->sole()->amount);
    }

    public function test_a_stale_invoice_snapshot_cannot_apply_a_second_debit(): void
    {
        $balance = new InvoiceBalance();
        $snapshot = ThinkDbBridge::name('invoices')->where('id', 71)->find();

        $this->assertTrue($balance->pay($snapshot, '10.00', '10.00'));
        $this->assertFalse($balance->pay($snapshot, '10.00', '10.00'));
        $this->assertEquals(20.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(1, DB::table('credit')->count());
    }

    public function test_invoice_claim_rolls_back_if_available_balance_has_changed(): void
    {
        $balance = new InvoiceBalance();
        $snapshot = ThinkDbBridge::name('invoices')->where('id', 71)->find();
        DB::table('clients')->where('id', 7)->update(['credit' => '9.99']);

        try {
            $balance->pay($snapshot, '10.00', '10.00');
            $this->fail('Expected the debit to be rejected.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Insufficient balance', $e->getMessage());
        }

        $this->assertSame('Unpaid', DB::table('invoices')->where('id', 71)->value('status'));
        $this->assertEquals(9.99, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(0, DB::table('credit')->count());
    }

    public static function cancellationChannels(): array
    {
        return [
            'home' => ['POST', '/apply_credit', ['invoiceid' => 71, 'use_credit' => 0]],
            'openapi' => ['DELETE', '/openapi/invoices/71/fund', []],
            'openapi POST' => ['POST', '/openapi/invoices/71/fund', ['use_credit' => 0]],
        ];
    }

    #[DataProvider('cancellationChannels')]
    public function test_cancelling_balance_reverses_posted_credit_once_and_discards_only_the_selection(string $method, string $path, array $input): void
    {
        $this->authenticateCustomer();
        DB::table('invoices')->where('id', 71)->update(['credit' => '4.00', 'total' => '4.00']);
        DB::table('clients')->where('id', 7)->update(['credit' => '26.00']);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 71, 'description' => 'Credit Applied to Invoice #71', 'amount' => '4.00']);

        $this->json($method, $path, $input)->assertOk()->assertJsonPath('status', 200);
        $this->json($method, $path, $input)->assertOk()->assertJsonPath('status', 200);

        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $invoice = DB::table('invoices')->where('id', 71)->sole();
        $this->assertEquals(0.00, $invoice->credit);
        $this->assertEquals(10.00, $invoice->total);
        $reversal = DB::table('credit')->where('description', 'Credit Removed from Invoice #71')->sole();
        $this->assertEquals(-4.00, $reversal->amount);
        $this->assertSame([], $this->paidHooks);
    }

    public function test_admin_partial_apply_then_customer_cancel_restores_posted_balance(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/add_pay_invoice', ['id' => 71, 'amount' => '4.00'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(26.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(4.00, DB::table('invoices')->where('id', 71)->value('credit'));

        $this->authenticateCustomer();
        $this->postJson('/apply_credit', ['invoiceid' => 71, 'use_credit' => 0])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(0.00, DB::table('credit')->sum('amount'));
    }

    public function test_payment_choice_can_be_saved_for_an_open_owned_invoice(): void
    {
        $this->authenticateCustomer();
        $this->postJson('/change_paymt', ['invoiceid' => 71, 'paymt' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/change_paymt', ['invoiceid' => 71, 'paymt' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(1, DB::table('invoices')->where('id', 71)->value('use_credit_limit'));
    }

    public function test_account_refund_checks_the_remaining_amount_and_commits_both_entries_and_balance(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '10.00']);

        $this->withSession(['ADMIN_ID' => 1]);
        $this->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])->assertOk()->assertJsonPath('status', 400);
        $this->assertEquals(36.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(6.00, DB::table('accounts')->where('refund', 91)->sole()->amount_out);
        $this->assertEquals(6.00, DB::table('credit')->sole()->amount);
        $this->assertSame('Refunded', DB::table('invoices')->where('id', 71)->value('status'));
    }

    public function test_refund_rolls_back_account_entries_if_customer_balance_cannot_be_updated(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
        DB::table('accounts')->insert(['id' => 91, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '10.00']);
        DB::unprepared("CREATE TRIGGER test_reject_refund BEFORE UPDATE OF credit ON clients BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END");

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/refund', ['id' => 91, 'amount' => '6.00'])
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertSame('Paid', DB::table('invoices')->where('id', 71)->value('status'));
        $this->assertEquals(30.00, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(1, DB::table('accounts')->count());
        $this->assertSame(0, DB::table('credit')->count());
    }

    private function authenticateCustomer(): void
    {
        $key = 'synthetic-balance-workflow-key-for-tests';
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->string('user_login')->default('Administrator');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('module');
            $table->string('name');
            $table->integer('status');
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->string('sessionid');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->default('');
            $table->integer('status')->default(1);
            $table->decimal('credit', 10, 2);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
            $table->string('type')->default('product');
            $table->string('url')->default('');
            $table->string('payment')->default('');
            $table->integer('use_credit_limit')->default(0);
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            foreach (['create_time', 'due_time', 'paid_time', 'delete_time', 'last_capture_attempt'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('rel_id')->default(0);
            $table->string('type')->default('host');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoice_id', 'refund', 'create_time', 'pay_time', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['trans_id', 'currency', 'description', 'gateway'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->string('description')->default('');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2)->default(0);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('invoiceid');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('orderid');
        });
    }
}
