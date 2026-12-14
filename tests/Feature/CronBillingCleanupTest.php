<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Services\Cron\CreditEnforcement;
use App\Services\Cron\CronTaskContext;
use App\Services\Cron\OrderCleanup;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class CronBillingCleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        foreach ([
            'CREATE TABLE invoices (id INTEGER PRIMARY KEY, type TEXT, status TEXT, payment_status TEXT DEFAULT \'\', is_delete INTEGER DEFAULT 0, create_time INTEGER, update_time INTEGER, delete_time INTEGER DEFAULT 0, due_time INTEGER, paid_time INTEGER DEFAULT 0, combined_into INTEGER DEFAULT 0, total NUMERIC, subtotal NUMERIC, credit NUMERIC DEFAULT 0, uid INTEGER)',
            'CREATE TABLE accounts (id INTEGER PRIMARY KEY, invoice_id INTEGER, amount_in NUMERIC, delete_time INTEGER DEFAULT 0)',
            'CREATE TABLE orders (id INTEGER PRIMARY KEY, uid INTEGER, invoiceid INTEGER, create_time INTEGER, update_time INTEGER, delete_time INTEGER DEFAULT 0, status TEXT)',
            'CREATE TABLE host (id INTEGER PRIMARY KEY, uid INTEGER DEFAULT 7, productid INTEGER, orderid INTEGER, domainstatus TEXT)',
            'CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, uid INTEGER, type TEXT, rel_id INTEGER, description TEXT, amount NUMERIC, delete_time INTEGER DEFAULT 0)',
            'CREATE TABLE customfields (id INTEGER PRIMARY KEY, type TEXT, relid INTEGER)',
            'CREATE TABLE customfieldsvalues (id INTEGER PRIMARY KEY, fieldid INTEGER, relid INTEGER)',
            'CREATE TABLE host_config_options (id INTEGER PRIMARY KEY, relid INTEGER)',
            'CREATE TABLE products (id INTEGER PRIMARY KEY, qty INTEGER, stock_control INTEGER)',
            'CREATE TABLE clients (id INTEGER PRIMARY KEY, username TEXT, credit NUMERIC)',
            'CREATE TABLE credit (id INTEGER PRIMARY KEY, uid INTEGER, description TEXT, amount NUMERIC, relid INTEGER, notes TEXT, balance NUMERIC, create_time INTEGER, aff_refund INTEGER)',
            'CREATE TABLE user (id INTEGER PRIMARY KEY, user_login TEXT)',
            'CREATE TABLE admin_log (sessionid TEXT)',
            'CREATE TABLE activity_log (description TEXT, uid INTEGER, create_time INTEGER, user TEXT, usertype TEXT, ipaddr TEXT, type INTEGER, activeid INTEGER, port INTEGER, type_data_id INTEGER)',
            'CREATE TABLE run_croning (cron_type INTEGER, active_type INTEGER, status INTEGER, create_time INTEGER, datetime TEXT, unique_tab TEXT)',
            'CREATE TABLE configuration (setting TEXT, value TEXT)',
        ] as $statement) {
            DB::statement($statement);
        }
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'test_client_cookie']);
    }

    public static function cleanupActions(): array
    {
        return [['Cancelled'], ['Delete']];
    }

    #[DataProvider('cleanupActions')]
    public function test_cleanup_changes_the_order_and_instances_and_releases_each_tracked_product_unit_once(string $action): void
    {
        $this->seedUnpaidOrder();
        DB::table('clients')->insert(['id' => 7, 'credit' => 40]);
        DB::table('invoices')->where('id', 1)->update(['credit' => 20, 'subtotal' => 110, 'total' => 90]);
        $cron = new Cron();

        $cron->order($this->orderConfig($action));
        $cron->order($this->orderConfig($action));

        $this->assertSame(12, DB::table('products')->find(51)->qty);
        $this->assertSame(10, DB::table('products')->find(52)->qty);
        $this->assertSame(1, DB::table('run_croning')->count());
        $this->assertSame(60, DB::table('clients')->find(7)->credit);
        $this->assertSame(-20, DB::table('credit')->sole()->amount);
        $this->assertSame(0, DB::table('invoices')->find(1)->credit);
        if ($action === 'Delete') {
            $this->assertGreaterThan(0, DB::table('orders')->find(11)->delete_time);
            $this->assertGreaterThan(0, DB::table('invoices')->find(1)->delete_time);
            $this->assertGreaterThan(0, DB::table('invoice_items')->find(1)->delete_time);
            $this->assertSame(0, DB::table('host')->count());
            $this->assertSame(0, DB::table('customfieldsvalues')->count());
            $this->assertSame(0, DB::table('host_config_options')->count());
        } else {
            $this->assertSame('Cancelled', DB::table('orders')->find(11)->status);
            $this->assertSame('Cancelled', DB::table('invoices')->find(1)->status);
            $this->assertSame(['Cancelled', 'Cancelled', 'Cancelled', 'Cancelled'], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
        }
    }

    #[DataProvider('cleanupActions')]
    public function test_abandoned_invoice_with_pending_order_obeys_the_order_switch_and_deadline(string $action): void
    {
        $this->seedUnpaidOrder();
        DB::table('invoices')->where('id', 1)->update(['is_delete' => 1]);
        $cron = new Cron();
        $config = $this->orderConfig($action);

        $cron->order(['cron_order_unpaid_time_high' => 0] + $config);
        $cron->order(['cron_order_unpaid_time' => 7] + $config);

        $this->assertDatabaseHas('invoices', ['id' => 1, 'status' => 'Unpaid', 'delete_time' => 0]);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertDatabaseHas('orders', ['id' => 11, 'status' => 'Pending', 'delete_time' => 0]);
        $this->assertSame(10, DB::table('products')->find(51)->qty);

        $cron->order($config);
        $cron->order($config);

        $this->assertSame(12, DB::table('products')->find(51)->qty);
        $this->assertDatabaseCount('run_croning', 1);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_order_expiry_waits_for_a_full_day_and_leaves_unrelated_abandoned_invoices_alone(): void
    {
        require_once __DIR__.'/../Support/CronCandidateTestCase.php';
        require_once __DIR__.'/../Fixtures/cron_candidate_effects.php';
        $this->seedUnpaidOrder();
        $created = strtotime('2026-12-12 23:59:00');
        DB::table('orders')->where('id', 11)->update(['create_time' => $created]);
        DB::table('invoices')->insert(['id' => 2, 'type' => 'recharge', 'status' => 'Unpaid', 'uid' => 7, 'create_time' => $created, 'is_delete' => 1]);
        $cleanup = new OrderCleanup(new CronTaskContext(static fn () => null));
        $config = $this->orderConfig('Cancelled');
        $GLOBALS['cron_closure_clock'] = $created + 86399;
        $cleanup->expireUnpaidOrders($config);
        $this->assertSame('Pending', DB::table('orders')->find(11)->status);
        $this->assertSame(10, DB::table('products')->find(51)->qty);

        $GLOBALS['cron_closure_clock']++;
        $cleanup->expireUnpaidOrders($config);
        $this->assertSame('Cancelled', DB::table('orders')->find(11)->status);
        $this->assertSame(12, DB::table('products')->find(51)->qty);
        $this->assertDatabaseHas('invoices', ['id' => 2, 'status' => 'Unpaid', 'delete_time' => 0]);
    }

    public static function protectedOrders(): iterable
    {
        foreach (self::cleanupActions() as [$action]) {
            yield "$action active order" => [$action, 'orders', ['status' => 'Active']];
            yield "$action order owner mismatch" => [$action, 'orders', ['uid' => 8]];
            yield "$action host owner mismatch" => [$action, 'host', ['uid' => 8]];
            yield "$action active host" => [$action, 'host', ['domainstatus' => 'Active']];
            yield "$action suspended host" => [$action, 'host', ['domainstatus' => 'Suspended']];
        }
    }

    #[DataProvider('protectedOrders')]
    public function test_cleanup_skips_the_entire_invoice_if_an_order_or_host_changes_during_scan(string $action, string $table, array $changes): void
    {
        $this->seedUnpaidOrder();
        DB::table('orders')->insert(['id' => 12, 'uid' => 7, 'invoiceid' => 1, 'create_time' => strtotime('-3 days'), 'status' => 'Pending']);
        DB::table('host')->where('id', 22)->update(['orderid' => 12]);
        DB::table('clients')->insert(['id' => 7, 'credit' => 40]);
        DB::table('invoices')->where('id', 1)->update(['credit' => 20, 'subtotal' => 110, 'total' => 90]);
        $changed = false;
        DB::listen(static function (QueryExecuted $query) use (&$changed, $table, $changes): void {
            if (!$changed && str_contains($query->sql, 'from `orders` as `a`')) {
                $changed = true;
                DB::table($table)->where('id', $table === 'orders' ? 12 : 22)->update($changes);
            }
        });

        (new Cron())->order($this->orderConfig($action));

        $this->assertTrue($changed);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'status' => 'Unpaid', 'credit' => 20, 'delete_time' => 0]);
        $this->assertDatabaseHas('orders', ['id' => 11, 'status' => 'Pending', 'delete_time' => 0]);
        $this->assertDatabaseHas('orders', ['id' => 12, 'status' => $changes['status'] ?? 'Pending', 'delete_time' => 0]);
        $this->assertDatabaseHas('host', ['id' => 21, 'domainstatus' => 'Pending']);
        $this->assertDatabaseHas('host', ['id' => 22, 'domainstatus' => $changes['domainstatus'] ?? 'Pending']);
        $this->assertSame(10, DB::table('products')->find(51)->qty);
        $this->assertSame(40, DB::table('clients')->find(7)->credit);
        $this->assertDatabaseCount('host_config_options', 1);
        $this->assertDatabaseCount('run_croning', 0);
    }

    #[DataProvider('cleanupActions')]
    public function test_cleanup_preserves_a_payment_committed_after_reading_candidates(string $action): void
    {
        $this->seedUnpaidOrder();
        $paidDuringScan = false;
        DB::listen(static function (QueryExecuted $query) use (&$paidDuringScan): void {
            if (!$paidDuringScan && str_contains($query->sql, 'from `orders` as `a`')) {
                $paidDuringScan = true;
                DB::table('invoices')->where('id', 1)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
            }
        });

        (new Cron())->order($this->orderConfig($action));

        $this->assertTrue($paidDuringScan);
        $this->assertSame('Paid', DB::table('invoices')->find(1)->status);
        $this->assertSame(0, DB::table('invoices')->find(1)->delete_time);
        $this->assertSame('Pending', DB::table('orders')->find(11)->status);
        $this->assertSame(4, DB::table('host')->count());
        $this->assertSame(10, DB::table('products')->find(51)->qty);
    }

    #[DataProvider('cleanupActions')]
    public function test_cleanup_preserves_partial_receipts_recorded_after_the_scan(string $action): void
    {
        $this->seedUnpaidOrder();
        DB::table('clients')->insert(['id' => 7, 'credit' => 40]);
        DB::table('invoices')->where('id', 1)->update(['credit' => 20, 'subtotal' => 110, 'total' => 90]);
        $inserted = false;
        DB::listen(static function (QueryExecuted $query) use (&$inserted): void {
            if (!$inserted && str_contains($query->sql, 'from `orders` as `a`')) {
                $inserted = true;
                DB::table('accounts')->insert(['invoice_id' => 1, 'amount_in' => '10.25']);
            }
        });

        (new Cron())->order($this->orderConfig($action));

        $this->assertTrue($inserted);
        $this->assertDatabaseHas('invoices', ['id' => 1, 'status' => 'Unpaid', 'credit' => 20, 'delete_time' => 0]);
        $this->assertDatabaseHas('orders', ['id' => 11, 'status' => 'Pending', 'delete_time' => 0]);
        $this->assertSame(4, DB::table('host')->count());
        $this->assertSame(10, DB::table('products')->find(51)->qty);
        $this->assertSame(40, DB::table('clients')->find(7)->credit);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_abandoned_cleanup_preserves_receipts_combination_and_legacy_recharge_balance(): void
    {
        $created = time() - 86400;
        foreach ([
            1 => [],
            2 => ['combined_into' => 10],
            3 => ['type' => 'recharge', 'credit' => 20],
            4 => ['paid_time' => $created],
            5 => [],
            6 => ['credit' => 5, 'subtotal' => 30, 'total' => 25],
            10 => ['type' => 'combine', 'is_delete' => 0],
        ] as $id => $changes) {
            DB::table('invoices')->insert($changes + ['id' => $id, 'uid' => 7, 'type' => 'product',
                'status' => 'Unpaid', 'create_time' => $created, 'is_delete' => 1]);
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'uid' => 7, 'type' => 'host']);
        }
        DB::table('accounts')->insert([
            ['invoice_id' => 1, 'amount_in' => '10.25', 'delete_time' => 0],
            ['invoice_id' => 5, 'amount_in' => '10.25', 'delete_time' => $created],
        ]);
        DB::table('clients')->insert(['id' => 7, 'credit' => 40]);

        (new Cron())->order($this->orderConfig('Delete'));
        (new Cron())->order($this->orderConfig('Delete'));

        $this->assertSame([1, 2, 3, 4, 10], DB::table('invoices')->orderBy('id')->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4, 10], DB::table('invoice_items')->orderBy('invoice_id')->pluck('invoice_id')->all());
        $this->assertSame(45, DB::table('clients')->find(7)->credit);
        $this->assertSame(-5, DB::table('credit')->sole()->amount);
    }

    public function test_late_fee_applies_once_per_day_and_preserves_subtotal_and_total_difference(): void
    {
        $this->seedCreditInvoice();
        $cron = new Cron();
        $config = ['cron_credit_limit_suspend_time' => 0];

        $cron->creditLimit($config);
        $cron->creditLimit($config);

        $invoice = DB::table('invoices')->find(1);
        $this->assertSame(110, $invoice->subtotal);
        $this->assertSame(100, $invoice->total);
        $this->assertSame(1, DB::table('invoice_items')->where('type', 'liquidated_damages')->count());

        $enforcement = new CreditEnforcement(new CronTaskContext(static fn () => null));
        $enforcement->applyCreditLimitLateFees(strtotime('tomorrow'), 10.0);

        $invoice = DB::table('invoices')->find(1);
        $this->assertSame(120, $invoice->subtotal);
        $this->assertSame(110, $invoice->total);
        $this->assertSame(2, DB::table('invoice_items')->where('type', 'liquidated_damages')->count());
    }

    public function test_late_fee_item_rolls_back_when_writing_the_total_fails(): void
    {
        $this->seedCreditInvoice();
        DB::unprepared("CREATE TRIGGER fail_invoice_total BEFORE UPDATE OF total ON invoices BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");

        try {
            (new Cron())->creditLimit(['cron_credit_limit_suspend_time' => 0]);
            $this->fail('The total update should fail.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('synthetic failure', $exception->getMessage());
        }

        $this->assertSame(90, DB::table('invoices')->find(1)->total);
        $this->assertSame(0, DB::table('invoice_items')->where('type', 'liquidated_damages')->count());
    }

    private function seedUnpaidOrder(): void
    {
        $created = strtotime('-3 days');
        DB::table('invoices')->insert(['id' => 1, 'type' => 'product', 'status' => 'Unpaid', 'create_time' => $created, 'uid' => 7]);
        DB::table('orders')->insert(['id' => 11, 'uid' => 7, 'invoiceid' => 1, 'create_time' => $created, 'status' => 'Pending']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 1, 'uid' => 7, 'type' => 'host', 'rel_id' => 21]);
        DB::table('host')->insert([
            ['id' => 21, 'productid' => 51, 'orderid' => 11, 'domainstatus' => 'Pending'],
            ['id' => 22, 'productid' => 51, 'orderid' => 11, 'domainstatus' => 'Pending'],
            ['id' => 23, 'productid' => 52, 'orderid' => 11, 'domainstatus' => 'Pending'],
            ['id' => 24, 'productid' => 51, 'orderid' => 11, 'domainstatus' => 'Cancelled'],
        ]);
        DB::table('products')->insert([
            ['id' => 51, 'qty' => 10, 'stock_control' => 1],
            ['id' => 52, 'qty' => 10, 'stock_control' => 0],
        ]);
        DB::table('host_config_options')->insert(['relid' => 21]);
        DB::table('customfields')->insert(['id' => 81, 'type' => 'product', 'relid' => 51]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 81, 'relid' => 21]);
    }

    private function orderConfig(string $action): array
    {
        return ['cron_order_unpaid_time_high' => 1, 'cron_order_unpaid_action' => $action, 'cron_order_unpaid_time' => 1];
    }

    private function seedCreditInvoice(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'shd_credit_limit_liquidated_damages', 'value' => '1'],
            ['setting' => 'shd_credit_limit_liquidated_damages_percent', 'value' => '10'],
        ]);
        DB::table('invoices')->insert(['id' => 1, 'type' => 'credit_limit', 'status' => 'Unpaid', 'due_time' => time() - 5, 'total' => 90, 'subtotal' => 100, 'uid' => 7]);
        DB::table('invoice_items')->insert(['invoice_id' => 1, 'uid' => 7, 'type' => 'credit_limit', 'amount' => 100]);
    }
}
