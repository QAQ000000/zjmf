<?php

namespace Tests\Feature;

use App\Services\Bots\BotNotifications;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Currencies;
use App\Services\Logic\Host;
use App\Services\Logic\Renew;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PaidRenewalRecoveryTest extends TestCase
{
    use ProductEditDatabase;

    private const DUE = 1800018000;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->assertIsolatedTestDatabase();
            DB::connection()->setTablePrefix('shd_');
        }
        $this->createProductEditTables([
            'configuration', 'clients', 'invoices', 'invoice_items', 'products', 'host',
            'renew_cycle', 'upgrades', 'run_maping', 'activity_log', 'admin_log', 'message_template',
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->mock(BotNotifications::class)->shouldIgnoreMissing();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Renewal customer', 'defaultgateway' => 'fixture']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'Paid']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 51, 'type' => 'renew']);
        DB::table('products')->insert(['id' => 11, 'api_type' => 'normal', 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Deleted', 'nextduedate' => self::DUE]);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'new_cycle' => 'monthly', 'new_recurring_amount' => '12.00']);
    }

    public function test_admin_retry_resumes_pending_local_renewal_once_after_host_recovers(): void
    {
        $this->mock(Host::class)->shouldReceive('renew')->once()->with(51)->andReturn(['status' => 200, 'msg' => 'OK']);
        $renew = new Renew();
        $renew->renewHandle(1);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'N', 'status' => 'Pending']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 5, 'status' => 0]);

        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Active']);
        $renew->is_admin = true;
        $this->assertSame(200, $renew->completePaidRenewal(1, 51)['status']);
        $this->assertSame(200, $renew->completePaidRenewal(1, 51)['status']);

        $nextDue = strtotime('+1 month', self::DUE);
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $nextDue, 'nextinvoicedate' => $nextDue]);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'Y', 'status' => 'Completed']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 5, 'status' => 1]);
    }

    public static function orderEntries(): array
    {
        return ['single' => [false], 'batch' => [true]];
    }

    #[DataProvider('orderEntries')]
    public function test_paid_term_waiting_for_fulfillment_cannot_be_ordered_again(bool $batch): void
    {
        $this->createProductEditTables(['orders', 'user_product_bates', 'user_products']);
        $this->mock(Currencies::class)->shouldReceive('getUserCurrency')->andReturn(['id' => 1]);
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Active', 'billingcycle' => 'monthly', 'amount' => '12.00']);
        DB::table('products')->where('id', 11)->update(['pay_method' => 'prepayment']);
        DB::table('renew_cycle')->where('id', 81)->update(['expire_time' => self::DUE]);
        DB::table('invoices')->where('id', 71)->update(['due_time' => $batch ? strtotime('+1 day', self::DUE) : self::DUE]);
        $renew = new Renew();
        $renew->is_admin = true;
        $renew->uid = 7;
        $order = fn () => $batch ? $renew->batchRenew([51], [51 => 'monthly']) : $renew->renew(51, 'monthly');

        $result = $order();
        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('续费账单已支付', $result['msg']);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'status' => 'Pending', 'paid' => 'N']);

        $nextDue = strtotime('+1 month', self::DUE);
        DB::table('host')->where('id', 51)->update(['nextduedate' => $nextDue]);
        DB::table('renew_cycle')->where('id', 81)->update(['paid' => 'Y']);
        $result = $order();
        $this->assertSame(200, $result['status'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $this->assertDatabaseHas('invoices', ['id' => $result['data']['invoice_id'], 'due_time' => $nextDue, 'status' => 'Unpaid']);
    }

    public static function invalidRetryChanges(): array
    {
        return [
            'refund' => ['invoices', 71, ['status' => 'Refunded']],
            'deleted invoice' => ['invoices', 71, ['is_delete' => 1]],
            'transfer' => ['host', 51, ['uid' => 8]],
            'changed invoice owner' => ['invoices', 71, ['uid' => 8]],
            'changed item target' => ['invoice_items', 1, ['rel_id' => 52]],
            'deleted line' => ['invoice_items', 1, ['delete_time' => 1]],
        ];
    }

    #[DataProvider('invalidRetryChanges')]
    public function test_admin_retry_revalidates_paid_invoice_item_and_host(string $table, int $id, array $change): void
    {
        $this->mock(Host::class)->shouldNotReceive('renew');
        $renew = new Renew();
        $renew->renewHandle(1);
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Active']);
        DB::table($table)->where('id', $id)->update($change);

        $renew->is_admin = true;
        $this->assertSame(400, $renew->completePaidRenewal(1, 51)['status']);
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => self::DUE]);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'N', 'status' => 'Pending']);
    }
}
