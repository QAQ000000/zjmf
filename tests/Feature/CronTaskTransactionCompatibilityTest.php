<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CronTaskTransactionCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->createProductEditTables([
            'configuration', 'clients', 'accounts', 'invoices', 'invoice_items', 'orders', 'host',
            'products', 'credit', 'customfields', 'customfieldsvalues', 'host_config_options',
        ]);
        updateConfiguration('cookie_clientarea_nmae', 'cron-task-fixture');
        DB::table('clients')->insert(['id' => 7, 'credit' => 50]);
        DB::table('invoices')->insert([
            'id' => 71, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid',
            'subtotal' => 10, 'total' => 5, 'credit' => 5, 'create_time' => strtotime('-3 days'),
        ]);
        DB::table('orders')->insert(['id' => 81, 'uid' => 7, 'invoiceid' => 71, 'status' => 'Pending', 'create_time' => strtotime('-3 days')]);
        DB::table('products')->insert(['id' => 11, 'qty' => 10, 'stock_control' => 1]);
        DB::table('host')->insert(['id' => 91, 'uid' => 7, 'orderid' => 81, 'productid' => 11, 'domainstatus' => 'Pending']);
        DB::table('invoice_items')->insert(['id' => 101, 'uid' => 7, 'invoice_id' => 71, 'type' => 'host', 'rel_id' => 91]);
        DB::table('customfields')->insert(['id' => 111, 'type' => 'product', 'relid' => 11]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 111, 'relid' => 91, 'value' => 'fixture']);
        DB::table('host_config_options')->insert(['relid' => 91, 'configid' => 121, 'optionid' => 131]);
    }

    public static function cleanupActions(): array
    {
        return ['cancel' => ['Cancel'], 'delete' => ['Delete']];
    }

    #[DataProvider('cleanupActions')]
    public function test_inventory_failure_rolls_back_the_entire_cleanup_including_restored_credit_and_deleted_configuration(string $action): void
    {
        $tables = ['clients', 'invoices', 'invoice_items', 'orders', 'host', 'products', 'credit', 'customfields', 'customfieldsvalues', 'host_config_options'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toArray();
        }
        DB::unprepared("CREATE TRIGGER reject_cron_stock BEFORE UPDATE OF qty ON products BEGIN SELECT RAISE(ABORT, 'fixture cron inventory failure'); END");

        try {
            (new Cron())->order([
                'cron_order_unpaid_time_high' => 1, 'cron_order_unpaid_time' => 1,
                'cron_order_unpaid_action' => $action,
            ]);
            $this->fail('Inventory failure should abort the whole task transaction');
        } catch (QueryException $error) {
            $this->assertStringContainsString('fixture cron inventory failure', $error->getMessage());
        }

        foreach ($tables as $table) {
            $this->assertEquals($before[$table], DB::table($table)->orderBy('id')->get()->toArray(), $table);
        }
        $this->assertSame(0, DB::transactionLevel());
    }
}
