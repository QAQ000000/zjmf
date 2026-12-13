<?php

namespace Tests\Feature;

use App\Services\Billing\Home\InvoiceCancellation;
use App\Services\Orders\AdminOrderClosure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ManualOrderCancellationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'accounts', 'clients', 'configuration', 'credit', 'host', 'invoice_items', 'invoices', 'orders', 'products', 'user',
        ]);

        DB::table('clients')->insert(['id' => 7, 'credit' => 10]);
        DB::table('invoices')->insert([
            'id' => 21, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => 20, 'total' => 17, 'credit' => 3,
        ]);
        DB::table('products')->insert(['id' => 41, 'stock_control' => 1, 'qty' => 1]);
        foreach ([31, 32] as $id) {
            DB::table('orders')->insert(['id' => $id, 'uid' => 7, 'invoiceid' => 21, 'status' => 'Pending']);
            DB::table('host')->insert(['id' => $id, 'uid' => 7, 'orderid' => $id, 'productid' => 41, 'domainstatus' => 'Pending']);
        }
    }

    public function test_client_cancels_every_order_and_restores_balance_and_stock_once(): void
    {
        $this->assertSame(200, $this->cancelAsClient());
        $this->assertSame(400, $this->cancelAsClient());
        $this->assertSame(200, $this->closeAsAdmin());

        $this->assertDatabaseHas('invoices', ['id' => 21, 'status' => 'Cancelled', 'credit' => 0, 'total' => 20]);
        $this->assertSame(['Cancelled', 'Cancelled'], DB::table('orders')->orderBy('id')->pluck('status')->all());
        $this->assertSame(['Cancelled', 'Cancelled'], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 13]);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'relid' => 21, 'amount' => -3]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('products', ['id' => 41, 'qty' => 3]);
    }

    public function test_partial_receipt_prevents_manual_cancellation_and_archival(): void
    {
        DB::table('accounts')->insert(['invoice_id' => 21, 'uid' => 7, 'amount_in' => 2, 'delete_time' => 0]);

        $this->assertSame(400, $this->cancelAsClient());
        $this->assertSame(400, $this->closeAsAdmin());
        $this->assertSame(400, $this->closeAsAdmin(delete: true));
        $this->assertOrderUnchanged();
        $this->assertDatabaseHas('accounts', ['invoice_id' => 21, 'amount_in' => 2, 'delete_time' => 0]);
    }

    public static function unsafeHostLinks(): iterable
    {
        yield 'already provisioned' => ['product', 7, 'Active'];
        yield 'different owner' => ['product', 8, 'Pending'];
        yield 'renewal' => ['renew', 7, 'Pending'];
        yield 'upgrade' => ['upgrade', 7, 'Pending'];
    }

    #[DataProvider('unsafeHostLinks')]
    public function test_client_does_not_cancel_a_shared_invoice_if_an_instance_cannot_be_cancelled(
        string $type, int $hostOwner, string $hostStatus,
    ): void {
        DB::table('invoices')->where('id', 21)->update(['type' => $type]);
        DB::table('host')->where('id', 32)->update(['uid' => $hostOwner, 'domainstatus' => $hostStatus]);

        $this->assertSame(400, $this->cancelAsClient());
        $this->assertOrderUnchanged($hostStatus);
    }

    private function assertOrderUnchanged(string $secondHost = 'Pending'): void
    {
        $this->assertDatabaseHas('invoices', ['id' => 21, 'status' => 'Unpaid', 'credit' => 3, 'delete_time' => 0]);
        $this->assertSame(['Pending', 'Pending'], DB::table('orders')->where('delete_time', 0)->orderBy('id')->pluck('status')->all());
        $this->assertSame(['Pending', $secondHost], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        $this->assertDatabaseHas('products', ['id' => 41, 'qty' => 1]);
        $this->assertDatabaseEmpty('credit');
    }

    private function cancelAsClient(): int
    {
        $request = new class
        {
            public int $uid = 7;

            public function param(): array
            {
                return ['id' => 21];
            }
        };
        $cancellation = new InvoiceCancellation($request, static fn () => [
            'UserInvoice_home_deleteOrder_success' => 'Invoice %d order %d cancelled',
        ], static fn () => null);

        return $cancellation->deleteOrder()->getData(true)['status'];
    }

    private function closeAsAdmin(bool $delete = false): int
    {
        return app(AdminOrderClosure::class)->close(
            [31, 32], $delete, static fn () => false, static fn () => true, static fn () => null,
        )->getData(true)['status'];
    }
}
