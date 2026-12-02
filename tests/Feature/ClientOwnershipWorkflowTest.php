<?php

namespace Tests\Feature;

use App\Jobs\InvoicePaidJob;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientOwnershipWorkflowTest extends TestCase
{
    private const CLIENT_ID = 7;
    private const OTHER_CLIENT_ID = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));

        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'contract_open', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'ownership_test_cookie'],
            ['setting' => 'voucher_rate', 'value' => '5'],
        ]);
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
            foreach (['username', 'email', 'phone_code', 'phonenumber', 'defaultgateway', 'companyname', 'address1'] as $field) {
                $table->string($field)->default('');
            }
        });
        DB::table('clients')->insert([
            ['id' => self::CLIENT_ID, 'username' => 'First customer', 'defaultgateway' => 'testgateway'],
            ['id' => self::OTHER_CLIENT_ID, 'username' => 'Second customer', 'defaultgateway' => 'testgateway'],
        ]);
        $this->withHeader('Authorization', 'JWT '.$this->clientToken());
        $this->withoutExceptionHandling();
    }

    public function test_home_and_openapi_list_the_current_customers_messages(): void
    {
        $this->createMessages();

        $this->getJson('/sys_messgage')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.unread_count.2.unread_num', 2)
            ->assertJsonPath('data.list.0.id', 12)
            ->assertJsonPath('data.list.1.id', 11);

        $this->getJson('/sys_messgage_unread')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.unread_num', 2);

        $this->getJson('/openapi/message')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.unread_message.2.count', 2)
            ->assertJsonPath('data.message.0.id', 12)
            ->assertJsonPath('data.message.1.id', 11);
    }

    public function test_message_updates_only_change_the_selected_owned_records(): void
    {
        $this->createMessages();

        $this->putJson('/openapi/message/11')->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(0, DB::table('system_message')->where('id', 11)->value('read_time'));
        $this->assertSame(0, DB::table('system_message')->where('id', 12)->value('read_time'));

        $this->postJson('/read_messgage', ['ids' => [12]])->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(0, DB::table('system_message')->where('id', 12)->value('read_time'));
        $this->assertSame(0, DB::table('system_message')->where('id', 13)->value('read_time'));

        $this->deleteJson('/openapi/message/11')->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(0, DB::table('system_message')->where('id', 11)->value('delete_time'));
        $this->assertSame(0, DB::table('system_message')->where('id', 12)->value('delete_time'));

        $this->postJson('/delete_messgage', ['ids' => [12]])->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(0, DB::table('system_message')->where('id', 12)->value('delete_time'));
        $this->assertSame(0, DB::table('system_message')->where('id', 13)->value('delete_time'));
    }

    public function test_host_cancellation_and_auto_renew_are_scoped_and_logged_to_the_owner(): void
    {
        $this->createHosts();
        Schema::create('cancel_requests', function (Blueprint $table) {
            $table->integer('relid');
            $table->string('type');
            $table->string('reason');
            $table->integer('delete_time')->default(0);
        });
        DB::table('cancel_requests')->insert([
            ['relid' => 21, 'type' => 'End of Billing Period', 'reason' => 'First request'],
            ['relid' => 22, 'type' => 'End of Billing Period', 'reason' => 'Second request'],
        ]);
        Schema::create('cancel_reason', fn (Blueprint $table) => $table->string('reason'));
        Schema::create('activity_log', function (Blueprint $table) {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->string($field);
            }
        });

        $this->getJson('/host/cancel?host_id=21')->assertOk()
            ->assertJsonPath('data.host_cancel.reason', 'First request');
        $this->getJson('/host/cancel?host_id=22')->assertOk()->assertJsonPath('status', 406);
        $this->deleteJson('/host/cancel', ['id' => 22])->assertOk()->assertJsonPath('status', 406);

        $this->postJson('/host/autorenew', ['hostid' => 22, 'initiative_renew' => 1])
            ->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/host/autorenew', ['hostid' => 21, 'initiative_renew' => '1'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->deleteJson('/host/cancel', ['id' => 21])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame(1, DB::table('host')->where('id', 21)->value('initiative_renew'));
        $this->assertSame(0, DB::table('host')->where('id', 22)->value('initiative_renew'));
        $this->assertSame([22], DB::table('cancel_requests')->pluck('relid')->all());
        $this->assertSame([self::CLIENT_ID, self::CLIENT_ID], DB::table('activity_log')->pluck('uid')->all());
    }

    public function test_vouchers_reference_only_eligible_source_invoices_and_cannot_be_submitted_twice(): void
    {
        $this->createVoucherTables();
        DB::table('invoices')->insert([
            ['id' => 31, 'uid' => self::CLIENT_ID, 'status' => 'Paid', 'type' => 'product', 'subtotal' => 100],
            ['id' => 32, 'uid' => self::CLIENT_ID, 'status' => 'Unpaid', 'type' => 'product', 'subtotal' => 200],
            ['id' => 33, 'uid' => self::OTHER_CLIENT_ID, 'status' => 'Paid', 'type' => 'product', 'subtotal' => 300],
        ]);
        $shipment = ['type_id' => 1, 'post_id' => 1, 'express_id' => 1];

        $this->postJson('/voucher/issuevoucher', $shipment + ['invoice_ids' => [31, 32]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/voucher/issuevoucher', $shipment + ['invoice_ids' => [31, 33]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(3, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('voucher_invoices')->count());

        $response = $this->postJson('/voucher/issuevoucher', $shipment + ['invoice_ids' => [31, '31']])
            ->assertOk()->assertJsonPath('status', 200);
        $invoice = DB::table('invoices')->find($response->json('data.invoice_id'));
        $this->assertSame(self::CLIENT_ID, $invoice->uid);
        $this->assertEquals(8, $invoice->total);
        $this->assertSame([31], DB::table('voucher_invoices')->pluck('invoice_id')->all());
        $this->assertEquals([3, 5], DB::table('invoice_items')->orderBy('amount')->pluck('amount')->all());

        $this->postJson('/voucher/issuevoucher', $shipment + ['invoice_ids' => 31])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(1, DB::table('voucher')->count());
    }

    public function test_a_voucher_header_can_only_be_read_and_edited_by_its_owner(): void
    {
        $this->createVoucherTables();

        $this->getJson('/voucher/voucherinfo?id=1')->assertOk()
            ->assertJsonPath('data.voucher_info.title', 'First customer');
        $this->getJson('/voucher/voucherinfo?id=2')->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/voucher/voucherinfo', ['id' => 2, 'issue_type' => 'person', 'title' => 'New title'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/voucher/voucherinfo', ['id' => 1, 'issue_type' => 'person', 'title' => 'New title'])
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('New title', DB::table('voucher_type')->where('id', 1)->value('title'));
        $this->assertSame('Second customer', DB::table('voucher_type')->where('id', 2)->value('title'));
        $this->assertSame(self::OTHER_CLIENT_ID, DB::table('voucher_type')->where('id', 2)->value('uid'));
    }

    public function test_free_voucher_persists_paid_invoice_and_dispatch_together(): void
    {
        $this->createVoucherTables();
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('configuration')->where('setting', 'voucher_rate')->update(['value' => '0']);
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('express')->where('id', 1)->update(['price' => 0]);
        DB::table('invoices')->insert([
            'id' => 31, 'uid' => self::CLIENT_ID, 'status' => 'Paid', 'type' => 'product', 'subtotal' => 100,
        ]);
        Queue::fake();
        DB::unprepared("CREATE TRIGGER reject_voucher_dispatch BEFORE INSERT ON paid_invoice_dispatches
            BEGIN SELECT RAISE(ABORT, 'Synthetic voucher dispatch failure'); END");
        $params = ['type_id' => 1, 'post_id' => 1, 'express_id' => 1, 'invoice_ids' => [31]];

        $this->postJson('/voucher/issuevoucher', $params)->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('voucher', 0);
        $this->assertDatabaseCount('voucher_invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseCount('invoices', 1);
        Queue::assertNothingPushed();

        DB::unprepared('DROP TRIGGER reject_voucher_dispatch');
        $this->postJson('/voucher/issuevoucher', $params)->assertOk()->assertJsonPath('status', 1001);
        $invoice = DB::table('invoices')->where('type', 'voucher')->sole();
        $this->assertSame('Paid', $invoice->status);
        $this->assertSame('Paid', $invoice->payment_status);
        $this->assertDatabaseHas('paid_invoice_dispatches', [
            'invoice_id' => $invoice->id, 'paid_time' => $invoice->paid_time, 'status' => 'queued',
        ]);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_contract_candidates_keep_both_eligible_branches_within_the_current_customer(): void
    {
        $this->createHosts();
        $this->createVoucherTables();
        Schema::create('contract', function (Blueprint $table) {
            $table->string('product_id');
            $table->integer('status');
        });
        Schema::create('contract_pdf', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('host_id');
            $table->string('pdf_num')->default('');
            $table->integer('status');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('invoiceid');
            $table->integer('create_time')->default(0);
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('default');
            $table->string('code');
            $table->string('prefix');
            $table->string('suffix');
        });
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '', 'suffix' => '']);
        DB::table('products')->insert(['id' => 1, 'name' => 'Hosting']);
        DB::table('contract')->insert(['product_id' => '1', 'status' => 1]);
        DB::table('host')->insert([
            ['id' => 23, 'uid' => self::CLIENT_ID, 'domainstatus' => 'Active'],
            ['id' => 24, 'uid' => self::CLIENT_ID, 'domainstatus' => 'Cancelled'],
        ]);
        DB::table('contract_pdf')->insert([
            ['host_id' => 22, 'status' => 0],
            ['host_id' => 23, 'status' => 0],
            ['host_id' => 24, 'status' => 0],
        ]);

        $this->getJson('/contract/host?order=a.id&sort=asc')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.hosts.0.id', 21)
            ->assertJsonPath('data.hosts.1.id', 23);
    }

    private function clientToken(): string
    {
        $key = str_repeat('ownership-test', 3);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode([
            'userinfo' => ['id' => self::CLIENT_ID, 'username' => 'First customer'],
            'nbf' => time() - 10,
            'exp' => time() + 600,
            'ip' => '127.0.0.1',
        ], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, self::CLIENT_ID);

        return $token;
    }

    private function createMessages(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('system_message', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('type')->default(3);
            foreach (['read_time', 'delete_time', 'create_time', 'is_market'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['title', 'content', 'attachment'] as $field) {
                $table->string($field)->default('');
            }
        });
        DB::table('system_message')->insert([
            ['id' => 11, 'uid' => self::CLIENT_ID],
            ['id' => 12, 'uid' => self::CLIENT_ID],
            ['id' => 13, 'uid' => self::OTHER_CLIENT_ID],
        ]);
    }

    private function createHosts(): void
    {
        Schema::create('host', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('productid')->default(1);
            foreach (['initiative_renew', 'orderid', 'nextduedate', 'amount'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('domainstatus')->default('Active');
            $table->string('domain')->default('');
            $table->string('dedicatedip')->default('');
        });
        DB::table('host')->insert([
            ['id' => 21, 'uid' => self::CLIENT_ID],
            ['id' => 22, 'uid' => self::OTHER_CLIENT_ID],
        ]);
    }

    private function createVoucherTables(): void
    {
        Schema::create('voucher_type', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            foreach (['title', 'issue_type', 'voucher_type', 'tax_id', 'bank', 'account', 'address', 'phone'] as $field) {
                $table->string($field)->default('');
            }
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('voucher_post', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
        });
        Schema::create('express', function (Blueprint $table) {
            $table->increments('id');
            $table->decimal('price');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            foreach (['status', 'payment_status', 'type', 'payment', 'url'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['subtotal', 'credit', 'total'] as $field) {
                $table->decimal($field)->default(0);
            }
            foreach (['create_time', 'update_time', 'paid_time', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('voucher', function (Blueprint $table) {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'type_id', 'post_id', 'express_id', 'create_time', 'check_time', 'update_time'] as $field) {
                $table->integer($field);
            }
            $table->decimal('amount');
            $table->string('status');
            $table->string('notes');
        });
        Schema::create('voucher_invoices', function (Blueprint $table) {
            $table->integer('invoice_id');
            $table->integer('voucher_id');
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            foreach (['uid', 'invoice_id', 'rel_id'] as $field) {
                $table->integer($field);
            }
            foreach (['type', 'description', 'payment'] as $field) {
                $table->string($field);
            }
            $table->decimal('amount');
        });
        DB::table('voucher_type')->insert([
            ['id' => 1, 'uid' => self::CLIENT_ID, 'title' => 'First customer'],
            ['id' => 2, 'uid' => self::OTHER_CLIENT_ID, 'title' => 'Second customer'],
        ]);
        DB::table('voucher_post')->insert(['id' => 1, 'uid' => self::CLIENT_ID]);
        DB::table('express')->insert(['id' => 1, 'price' => 3]);
    }
}
