<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeTransactionContractTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'currencies', 'host', 'host_config_options', 'invoice_items',
            'invoices', 'orders', 'pricing', 'product_config_groups', 'product_config_links', 'products', 'renew_cycle',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'transaction-contract-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1, 'username' => 'Contract fixture']);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 7, 'username' => 'Contract fixture']));
        $this->withoutExceptionHandling();
    }

    public function test_switching_to_monthly_stores_the_recurring_amount_and_keeps_the_current_host_cycle(): void
    {
        $this->seedHourlyHost();

        $response = $this->postJson('/host/cycletomonyear', ['host_id' => 41, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 200);

        $invoice = DB::table('invoices')->sole();
        $line = DB::table('invoice_items')->sole();
        $this->assertEquals($invoice->id, $response->json('data.invoiceid'));
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'uid' => 7, 'status' => 'Unpaid', 'total' => '16.00']);
        $this->assertDatabaseHas('invoice_items', [
            'id' => $line->id, 'invoice_id' => $invoice->id, 'rel_id' => 41, 'type' => 'cycle_to_mon_year', 'amount' => '16.00',
        ]);
        $this->assertDatabaseHas('renew_cycle', [
            'uid' => 7, 'type' => 'cycle_to_mon_year', 'relid' => $line->id, 'new_cycle' => 'monthly',
            'new_recurring_amount' => '12.75', 'status' => 'Pending', 'paid' => 'N',
        ]);
        $this->assertDatabaseHas('host', ['id' => 41, 'billingcycle' => 'hour', 'amount' => '3.25']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_switching_cycle_rolls_back_the_invoice_when_the_renewal_record_fails(): void
    {
        $this->seedHourlyHost();
        DB::unprepared("CREATE TRIGGER reject_cycle_change BEFORE INSERT ON renew_cycle
            BEGIN SELECT RAISE(ABORT, 'synthetic cycle change failure'); END");

        $this->postJson('/host/cycletomonyear', ['host_id' => 41, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 406);

        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('invoice_items');
        $this->assertDatabaseEmpty('renew_cycle');
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_orders_list_projects_amount_to_balance_in_date_order_and_limits_results_to_the_client(): void
    {
        DB::table('orders')->insert([
            ['uid' => 7, 'amount' => '12.75', 'create_time' => 100, 'status' => 'Active', 'payment' => 'EpayAlipay'],
            ['uid' => 7, 'amount' => '4.10', 'create_time' => 300, 'status' => 'Active', 'payment' => 'EpayBank'],
            ['uid' => 8, 'amount' => '123.45', 'create_time' => 400, 'status' => 'Active', 'payment' => 'EpayAlipay'],
        ]);

        $result = $this->postJson('/orders', ['uid' => 8])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'orders')->assertJsonPath('orders.0.payment', 'EpayBank')
            ->assertJsonMissingPath('orders.0.amount');
        $this->assertEquals('4.10', $result->json('orders.0.balance'));
        $this->assertEquals('12.75', $result->json('orders.1.balance'));
    }

    private function seedHourlyHost(): void
    {
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Hourly fixture', 'pay_type' => '{"pay_type":"recurring","pay_hour_cycle":1}',
        ]);
        $pricing = ['type' => 'product', 'relid' => 11, 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $pricing[$amount] = -1;
            $pricing[$setup] = 0;
        }
        $pricing['monthly'] = '12.75';
        DB::table('pricing')->insert($pricing);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'billingcycle' => 'hour', 'amount' => '3.25',
        ]);
    }
}
