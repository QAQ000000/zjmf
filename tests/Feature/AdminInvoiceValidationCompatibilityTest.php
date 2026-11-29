<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\InvoiceController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminInvoiceValidationCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        Queue::fake();
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();

        foreach ([AccountController::class, InvoiceController::class] as $class) {
            // Exercise the real controller action without unrelated admin menu initialization.
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            $controller->lang = [
                'Account_admin_add' => 'Account %s for customer %s and invoice %s, reference %s',
                'Invoice_admin_addPay' => 'Manual payment for customer %s and invoice %s',
                'Invoice_admin_option' => 'Edit options for customer %s and invoice %s',
            ];
            $this->app->instance($class, $controller);
        }

        $this->createTables();
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
    }

    public function test_creating_an_account_entry_requires_the_scene_appended_fields(): void
    {
        $entry = [
            'currency' => 'CNY', 'description' => 'Manual ledger entry', 'trans_id' => 'synthetic-entry',
            'gateway' => 'testgateway', 'amount_in' => '10.75', 'amount_out' => 0, 'fees' => 0,
            'invoice_id' => 0, 'refund' => 0,
        ];

        $this->postJson('/admin/accounts', $entry + ['uid' => 7])->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/admin/accounts', $entry + ['pay_time' => 1700000000])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('accounts')->count());

        $this->postJson('/admin/accounts', $entry + ['uid' => 7, 'pay_time' => 1700000000])
            ->assertOk()->assertJsonPath('status', 200);

        $saved = DB::table('accounts')->sole();
        $this->assertSame(7, $saved->uid);
        $this->assertSame(1700000000, $saved->pay_time);
        $this->assertEquals(10.75, $saved->amount_in);
    }

    public function test_invoice_options_accept_taxrate_endpoints_and_reject_out_of_range_values(): void
    {
        $options = [
            'id' => 71, 'status' => 'Unpaid', 'create_time' => 1700000000,
            'due_time' => 1700086400, 'invoice_num' => 'INV71', 'gateway' => 'testgateway', 'notes' => '',
        ];
        $this->postJson('/admin/invoice/option', $options + ['taxrate' => '1.01', 'taxrate2' => '0'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/admin/invoice/option', $options + ['taxrate' => '1', 'taxrate2' => '-0.01'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertEquals(0.5, DB::table('invoices')->where('id', 71)->value('taxrate'));

        $this->postJson('/admin/invoice/option', $options + ['taxrate' => '1', 'taxrate2' => '0'])
            ->assertOk()->assertJsonPath('status', 200);
        $invoice = DB::table('invoices')->find(71);
        $this->assertEquals(1, $invoice->taxrate);
        $this->assertEquals(0, $invoice->taxrate2);
    }

    public function test_manual_payment_validates_amount_against_fees_before_writing_the_ledger(): void
    {
        $entry = ['id' => 71, 'pay_time' => 1700000000, 'gateway' => 'testgateway', 'trans_id' => 'manual-71', 'email' => 0];

        $this->postJson('/admin/invoice/addpay', $entry + ['amount' => '1.25', 'fees' => '2.00'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('accounts')->count());

        $this->postJson('/admin/invoice/addpay', $entry + ['amount' => '2.50', 'fees' => '1.25'])
            ->assertOk()->assertJsonPath('status', 200);
        $saved = DB::table('accounts')->sole();
        $this->assertSame(71, $saved->invoice_id);
        $this->assertEquals(2.5, $saved->amount_in);
        $this->assertEquals(1.25, $saved->fees);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'invoice_validation_cookie'],
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
        ]);
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->increments('id');
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Test administrator']);
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('activity_log', function (Blueprint $table) {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->string('name');
            $table->string('title');
        });
        DB::table('plugin')->insert(['name' => 'testgateway', 'title' => 'Test gateway']);
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username');
            $table->integer('currency');
        });
        DB::table('clients')->insert(['id' => 7, 'username' => 'Test customer', 'currency' => 1]);
        Schema::create('currencies', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code');
        });
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        Schema::create('invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            foreach (['create_time', 'due_time', 'paid_time', 'delete_time', 'update_time', 'last_capture_attempt', 'use_credit_limit'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['status', 'type', 'invoice_num', 'payment', 'notes'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('payment_status')->default('Unpaid');
            foreach (['subtotal', 'total', 'credit', 'taxrate', 'taxrate2'] as $column) {
                $table->decimal($column)->default(0);
            }
        });
        DB::table('invoices')->insert([
            'id' => 71, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'subtotal' => 10, 'total' => 10, 'taxrate' => 0.5,
        ]);
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->integer('invoice_id');
            $table->integer('rel_id');
            $table->string('type');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'create_time', 'pay_time', 'delete_time', 'refund'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column)->default(0);
            }
            foreach (['trans_id', 'gateway', 'currency', 'description'] as $column) {
                $table->string($column)->default('');
            }
        });
    }
}
