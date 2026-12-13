<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ReportController;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminReportPrecisionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->withoutExceptionHandling();
        $this->withSession(['ADMIN_ID' => 1]);
    }

    public function test_monthly_trade_keeps_integer_counts_and_decimal_amounts(): void
    {
        DB::statement("SET time_zone = '+08:00'");
        $this->createProductEditTables(['base_info', 'configuration', 'invoices', 'orders', 'role_user', 'user']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('base_info')->insert(['name' => 'trade', 'desc' => 'Trade']);
        DB::table('invoices')->insert(['id' => 1, 'status' => 'Paid']);
        $month = new \DateTimeImmutable('first day of this month noon');
        $previousMonth = $month->modify('-1 month');
        DB::table('orders')->insert([
            ['invoiceid' => 1, 'status' => 'Active', 'create_time' => $month->modify('+4 days')->getTimestamp(), 'amount' => '10.25'],
            ['invoiceid' => 1, 'status' => 'Active', 'create_time' => $month->modify('+5 days')->getTimestamp(), 'amount' => '2.06'],
            ['invoiceid' => 1, 'status' => 'Active', 'create_time' => $previousMonth->getTimestamp(), 'amount' => '7.42'],
        ]);

        $controller = (new \ReflectionClass(ReportController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(ReportController::class, $controller);

        $previousScale = bcscale(4);
        try {
            $this->getJson('/admin/report/base_info')
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.modules.trade.tomonth_order_count', '2')
                ->assertJsonPath('data.modules.trade.pre_month_order_count', '1')
                ->assertJsonPath('data.modules.trade.tomonth_order_amount_count', '12.31')
                ->assertJsonPath('data.modules.trade.pre_month_order_amount_count', '7.42');
        } finally {
            bcscale($previousScale);
        }
    }

    public function test_order_sales_total_keeps_cents(): void
    {
        $this->createProductEditTables(['clients', 'configuration', 'currencies', 'orders', 'user']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('clients')->insert(['id' => 1, 'username' => 'Customer', 'currency' => 1, 'sale_id' => 1]);
        DB::table('orders')->insert([
            ['uid' => 1, 'create_time' => time(), 'amount' => '10.25'],
            ['uid' => 1, 'create_time' => time(), 'amount' => '2.06'],
        ]);
        $this->app->instance(OrderController::class, new class extends OrderController
        {
            public function initialize()
            {
                $this->user = ['id' => 1, 'is_sale' => 0];
            }
        });

        $this->getJson('/admin/order/saleorder')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('sum', '12.31');
    }
}
