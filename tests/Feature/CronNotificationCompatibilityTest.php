<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Services\Logic\ClientNotifications;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CronNotificationCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private array $services = [];

    protected function setUp(): void
    {
        foreach (['Email', 'Sms', 'Host', 'RunMap', 'Dcim'] as $service) {
            $this->services[$service] = Mockery::mock('overload:app\\common\\logic\\'.$service);
        }
        $this->services['HostModel'] = Mockery::mock('overload:app\\common\\model\\HostModel');
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_session']);
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr', 'port'] as $field) {
                $table->string($field)->nullable();
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('run_croning', function (Blueprint $table) {
            $table->id();
            foreach (['cron_type', 'active_type', 'status', 'create_time', 'datetime'] as $field) {
                $table->integer($field);
            }
            $table->string('unique_tab');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->id();
            $table->string('user_login');
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('sessionid');
        });
    }

    public function test_cron_deletes_unpaid_recharges_and_logs_only_the_matching_customer(): void
    {
        $this->createProductEditTables(['invoices', 'invoice_items', 'accounts', 'host', 'clients']);
        foreach ([
            10 => [],
            11 => ['uid' => 102],
            12 => ['status' => 'Paid'],
            13 => ['type' => 'product'],
            14 => ['create_time' => time()],
            15 => [], // Partially paid after the candidate scan.
            16 => [], // Settled after the candidate scan.
            17 => ['credit' => '3.00'],
            18 => ['delete_time' => time()],
        ] as $id => $changes) {
            DB::table('invoices')->insert($changes + [
                'id' => $id, 'uid' => 101, 'type' => 'recharge', 'status' => 'Unpaid', 'create_time' => time() - 8 * 86400,
            ]);
        }
        DB::table('invoice_items')->insert([
            ['invoice_id' => 10, 'uid' => 101, 'type' => 'recharge'],
            ['invoice_id' => 15, 'uid' => 101, 'type' => 'recharge'],
        ]);
        $scanned = false;
        DB::listen(static function (QueryExecuted $query) use (&$scanned): void {
            if (!$scanned && str_starts_with($query->sql, 'select `id` from `invoices`')) {
                $scanned = true;
                DB::table('accounts')->insert(['invoice_id' => 15, 'uid' => 101, 'amount_in' => '12.34']);
                DB::table('invoices')->where('id', 16)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
            }
        });

        $config = ['cron_invoice_recharge_delete' => 1, 'cron_invoice_recharge_delete_time' => 7,
            'cron_invoice_create_default_days' => 7, 'cron_invoice_pay_email' => 0];
        $cron = new Cron();
        $cron->invoice($config);
        $cron->invoice($config);

        $this->assertTrue($scanned);
        $this->assertSame([12, 13, 14, 15, 16, 17, 18], DB::table('invoices')->orderBy('id')->pluck('id')->all());
        $this->assertSame([15], DB::table('invoice_items')->pluck('invoice_id')->all());
        $logs = DB::table('activity_log')->where('description', 'like', '%删除未付款充值账单成功%')->orderBy('id')->get();
        $this->assertSame([101, 102], $logs->pluck('uid')->all());
        $this->assertStringContainsString('User ID:101 - Invoice ID:10', $logs[0]->description);
        $this->assertStringContainsString('User ID:102 - Invoice ID:11', $logs[1]->description);
        $this->assertSame(2, DB::table('activity_log')->where('description', 'like', '%续费账单 - 无续费账单%')->count());
    }

    public function test_overdue_sms_uses_the_matching_invoice_recipient_and_host_data(): void
    {
        // Separate processes allow the legacy service names to be replaced safely.
        $this->services['Email']->shouldReceive('sendEmailBase')->andReturn(true);
        $sent = [];
        $this->services['Sms']->shouldReceive('sendSms')->andReturnUsing(function ($type, $phone, $params, $admin, $uid) use (&$sent): void {
            $sent[$uid] = [$type, $phone, $params];
        });
        config(['message_template_type' => [['name' => 'first_invoice_payment_reminder', 'id' => 15]]]);
        $notifications = $this->mock(ClientNotifications::class);
        $notifications->shouldReceive('smsRecipient')->with(15, 101, Mockery::any())->once()
            ->andReturn(['phone_code' => '+86', 'phonenumber' => '111']);
        $notifications->shouldReceive('smsRecipient')->with(15, 102, Mockery::any())->once()
            ->andReturn(['phone_code' => '+1', 'phonenumber' => '222']);

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->string('status')->default('Unpaid');
            $table->integer('due_time')->default(1);
            $table->integer('due_email_times')->default(0);
            $table->integer('delete_time')->default(0);
            $table->decimal('total')->default(10);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->integer('currency')->default(1);
            $table->string('email')->default('');
            $table->string('phone_code')->default('');
            $table->string('phonenumber')->default('');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('suffix');
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->integer('invoiceid');
            $table->integer('create_time');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            $table->integer('orderid');
            $table->integer('productid');
            $table->string('domain');
            $table->integer('uid')->default(0);
            $table->integer('initiative_renew')->default(0);
            $table->integer('nextduedate')->default(0);
            $table->string('domainstatus')->default('Pending');
            $table->string('billingcycle')->default('monthly');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('currencies')->insert(['id' => 1, 'suffix' => 'CNY']);
        DB::table('clients')->insert([['id' => 101], ['id' => 102]]);
        DB::table('products')->insert([['id' => 1, 'name' => 'Product A'], ['id' => 2, 'name' => 'Product B']]);
        foreach ([1 => '2026-11-14', 2 => '2026-11-16'] as $id => $created) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 100 + $id]);
            DB::table('orders')->insert(['id' => 10 + $id, 'invoiceid' => $id, 'create_time' => strtotime($created)]);
            DB::table('host')->insert(['id' => 20 + $id, 'orderid' => 10 + $id, 'productid' => $id, 'domain' => 'host-'.$id]);
        }

        (new Cron())->invoice([
            'cron_invoice_recharge_delete' => 0,
            'cron_invoice_recharge_delete_time' => 7,
            'cron_invoice_create_default_days' => 0,
            'cron_invoice_pay_email' => 1,
            'cron_invoice_unpaid_email' => 0,
            'cron_invoice_third_overdue_email' => 0,
            'cron_invoice_second_overdue_email' => 0,
            'cron_invoice_first_overdue_email' => 1,
        ]);

        $this->assertSame([
            101 => [15, '+86111', ['product_first_time' => '2026-11-14', 'product_name' => 'Product A', 'hostname' => 'host-1']],
            102 => [15, '+1222', ['product_first_time' => '2026-11-16', 'product_name' => 'Product B', 'hostname' => 'host-2']],
        ], $sent);
        $this->assertSame([1, 1], DB::table('invoices')->orderBy('id')->pluck('due_email_times')->all());
        $this->assertSame(2, DB::table('run_croning')->where('cron_type', 12)->where('status', 1)->count());
    }

    public function test_contract_suspension_only_acts_on_hosts_matching_each_unsigned_contract(): void
    {
        $suspended = [];
        $this->services['Host']->shouldReceive('suspend')->andReturnUsing(function ($id) use (&$suspended): array {
            $suspended[] = $id;
            DB::table('host')->where('id', $id)->update(['domainstatus' => 'Suspended']);

            return ['status' => 200];
        });
        $this->services['HostModel']->shouldReceive('isZjmfApi')->andReturn(false);
        $this->services['RunMap']->shouldReceive('saveMap', 'cronSuccess')->andReturnNull();
        Schema::create('contract', function (Blueprint $table) {
            $table->id();
            foreach (['status', 'force', 'suspended', 'base'] as $field) {
                $table->integer($field);
            }
            $table->string('suspended_type');
            $table->string('product_id');
        });
        Schema::create('contract_pdf', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('status');
            $table->integer('contract_id');
        });
        Schema::create('clients', fn (Blueprint $table) => $table->id());
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'regdate', 'productid'] as $field) {
                $table->integer($field);
            }
            $table->string('domainstatus')->default('Active');
        });
        DB::table('clients')->insert([['id' => 101], ['id' => 102], ['id' => 103]]);
        DB::table('contract')->insert([
            ['id' => 1, 'status' => 1, 'force' => 1, 'suspended' => 2, 'base' => 0, 'suspended_type' => 'suspended', 'product_id' => '9'],
            ['id' => 2, 'status' => 1, 'force' => 1, 'suspended' => 2, 'base' => 1, 'suspended_type' => 'none', 'product_id' => ''],
            ['id' => 3, 'status' => 1, 'force' => 1, 'suspended' => 2, 'base' => 1, 'suspended_type' => 'suspended', 'product_id' => ''],
        ]);
        DB::table('contract_pdf')->insert([
            ['uid' => 102, 'status' => 1, 'contract_id' => 1],
            ['uid' => 101, 'status' => 3, 'contract_id' => 3],
            ['uid' => 102, 'status' => 4, 'contract_id' => 3],
        ]);
        DB::table('host')->insert([
            ['id' => 21, 'uid' => 101, 'productid' => 9, 'regdate' => time() - 3 * 86400],
            ['id' => 22, 'uid' => 102, 'productid' => 9, 'regdate' => time() - 3 * 86400],
            ['id' => 23, 'uid' => 103, 'productid' => 8, 'regdate' => time() - 3 * 86400],
            ['id' => 24, 'uid' => 103, 'productid' => 8, 'regdate' => time() - 86400],
        ]);

        (new Cron())->contractHostSuspended();

        $this->assertSame([21, 23], $suspended);
        $this->assertSame([22, 24], DB::table('host')->where('domainstatus', 'Active')->orderBy('id')->pluck('id')->all());
    }

    public function test_dcim_reminder_uses_host_identity_and_saves_the_highest_crossed_threshold_once(): void
    {
        $dcim = $this->services['Dcim'];
        $dcim->shouldReceive('init')->andReturnNull();
        $dcim->shouldReceive('serverDetailflowData')->with(21, 31)->andReturn([
            'status' => 'success', 'limit' => 100, 'temp_traffic' => 0, 'type' => 'usage',
            'data' => ['month' => ['usage' => '95GB', 'used_percent' => '95%']],
        ]);
        $deliveries = [];
        $this->services['Email']->shouldReceive('sendEmail')->andReturnUsing(function ($template, $host) use (&$deliveries): array {
            $deliveries[] = [$template, $host];

            return ['status' => 'success'];
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'serverid', 'productid', 'dcimid', 'regdate', 'nextduedate', 'bwlimit', 'lastupdate'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->float('bwusage')->default(0);
            $table->string('domainstatus')->default('Active');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('type')->default('dcim');
            $table->string('api_type')->default('normal');
            $table->string('config_option1')->default('rent');
        });
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('server_type')->default('dcim');
            foreach (['secure', 'hostname', 'username', 'password', 'port', 'accesshash'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('dcim_servers', function (Blueprint $table) {
            $table->integer('serverid');
            $table->string('bill_type')->default('month');
            $table->text('flow_remind');
        });
        Schema::create('dcim_percent', function (Blueprint $table) {
            $table->integer('hostid')->primary();
            $table->integer('percent');
            $table->integer('send_email');
        });
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        DB::table('host')->insert(['id' => 21, 'uid' => 101, 'serverid' => 1, 'productid' => 1, 'dcimid' => 31]);
        DB::table('products')->insert(['id' => 1]);
        DB::table('servers')->insert(['id' => 1]);
        DB::table('dcim_servers')->insert(['serverid' => 1, 'flow_remind' => json_encode([
            ['tid' => 9, 'percent' => 90], ['tid' => 5, 'percent' => 50],
        ])]);
        DB::table('email_templates')->insert(['id' => 9, 'name' => 'Traffic alert']);

        $cron = new Cron();
        $cron->updateHostFlow();
        $cron->updateHostFlow();

        $this->assertSame([[9, 21]], $deliveries);
        $this->assertDatabaseHas('dcim_percent', ['hostid' => 21, 'percent' => 90, 'send_email' => 1]);
        $this->assertDatabaseHas('host', ['id' => 21, 'bwlimit' => 100, 'bwusage' => 95]);
    }
}
