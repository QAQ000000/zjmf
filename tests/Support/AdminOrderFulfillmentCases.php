<?php

namespace Tests\Support {
    use App\Services\Orders\OptionalOsOrderEffects;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Queue;
    use Illuminate\Support\Facades\Schema;
    use PHPUnit\Framework\Attributes\DataProvider;

    trait AdminOrderFulfillmentCases
    {
        public function test_admin_order_without_invoice_dispatches_only_after_commit(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
            $result = $this->savePricing([['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]], '', false);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertEquals(0, DB::table('orders')->value('invoiceid'));
            $this->assertSame(0, DB::table('invoices')->count());
            $this->assertSame(0, DB::table('invoice_items')->count());
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame(['async', 'async', 'async_create'], array_column(OptionalOsOrderEffects::$requests, 'url'));
            $this->assertEquals(DB::table('host')->value('id'), OptionalOsOrderEffects::$requests[2]['data']['hid']);
            $this->assertTrue(OptionalOsOrderEffects::$requests[2]['data']['is_admin']);
        }

        public function test_admin_order_mixes_free_and_paid_hosts_and_links_to_their_menu(): void
        {
            $this->seedProduct('monthly', 0, 0);
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'payment']);
            $free = (array) DB::table('products')->where('id', 11)->first();
            $free['id'] = 12;
            $free['pay_type'] = '{"pay_type":"free"}';
            $free['auto_setup'] = 'order';
            DB::table('products')->insert($free);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);

            Schema::create('menus', function (Blueprint $table) {
                $table->id();
                $table->text('nav_list');
            });
            Schema::create('nav', function (Blueprint $table) {
                $table->id();
                $table->string('url');
                $table->string('plugin')->default('');
                $table->integer('nav_type')->default(2);
                $table->string('lang')->default('');
            });
            DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
            DB::table('menus')->insert([
                'id' => 1, 'nav_list' => json_encode([['id' => 1, 'nav_type' => 2, 'relid' => '12,11', 'order' => 1]]),
            ]);
            DB::table('nav')->insert(['id' => 1, 'url' => 'services/fixture']);

            $result = $this->savePricing([
                ['pid' => 12, 'billingcycle' => 'free', 'qty' => 1],
                ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1],
            ]);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertDatabaseHas('invoices', [
                'status' => 'Paid', 'payment_status' => 'Paid', 'url' => 'services/fixture', 'total' => 0,
            ]);
            $this->assertSame(['free', 'monthly'], DB::table('host')->orderBy('id')->pluck('billingcycle')->all());
            $this->assertSame([
                ['url' => 'async_create', 'data' => [
                    'hid' => 1, 'ip' => request()->ip(), 'is_admin' => true, 'checkout_order_id' => $result['data']['orderid'],
                ]],
            ], OptionalOsOrderEffects::$requests);
            Queue::assertPushed(\App\Jobs\InvoicePaidJob::class, 1);
        }

        public static function mixedOrderResults(): iterable
        {
            yield 'success' => [false];
            yield 'failure while linking the invoice' => [true];
        }

        #[DataProvider('mixedOrderResults')]
        public function test_mixed_order_keeps_free_options_custom_fields_and_one_time_promotion(bool $fail): void
        {
            $this->seedProduct('monthly', 100, 0);
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 2]);
            $free = (array) DB::table('products')->where('id', 11)->first();
            DB::table('products')->insert(array_replace($free, [
                'id' => 12, 'name' => 'Fixture free host', 'pay_type' => '{"pay_type":"free"}',
            ]));
            DB::table('promo_code')->insert([
                'id' => 1, 'code' => 'MIXED', 'type' => 'fixed', 'value' => 20, 'one_time' => 1,
            ]);
            DB::table('customfields')->insert([
                ['id' => 51, 'relid' => 12, 'type' => 'product', 'sortorder' => 2],
                ['id' => 52, 'relid' => 12, 'type' => 'product', 'sortorder' => 1],
                ['id' => 53, 'relid' => 11, 'type' => 'product', 'sortorder' => 3],
            ]);
            DB::table('product_config_links')->insert(['pid' => 12, 'gid' => 21]);
            foreach ([31 => 5, 32 => 4, 33 => 4, 34 => 1, 35 => 1] as $id => $type) {
                DB::table('product_config_options')->insert([
                    'id' => $id, 'gid' => 21, 'order' => $id, 'option_type' => $type,
                    'qty_minimum' => 2, 'qty_maximum' => 10,
                ]);
            }
            DB::table('product_config_options_sub')->insert([
                ['id' => 131, 'config_id' => 31, 'option_name' => 'debian|Debian12^Debian 12', 'sort_order' => 1, 'qty_minimum' => 0, 'qty_maximum' => 0],
                ['id' => 132, 'config_id' => 32, 'option_name' => 'large', 'sort_order' => 1, 'qty_minimum' => 6, 'qty_maximum' => 10],
                ['id' => 133, 'config_id' => 32, 'option_name' => 'small', 'sort_order' => 2, 'qty_minimum' => 2, 'qty_maximum' => 5],
                ['id' => 134, 'config_id' => 33, 'option_name' => 'fallback', 'sort_order' => 1, 'qty_minimum' => 6, 'qty_maximum' => 10],
                ['id' => 135, 'config_id' => 34, 'option_name' => 'invalid selection target', 'sort_order' => 1, 'qty_minimum' => 0, 'qty_maximum' => 0],
            ]);
            if ($fail) {
                $this->rejectDatabaseWrite('reject_mixed_order_link', 'UPDATE', 'invoices', 'mixed order link rejected');
            }

            $paidItem = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1];
            $freeItem = ['pid' => 12, 'billingcycle' => 'free', 'qty' => 1];
            $result = $this->savePricing([
                $freeItem + ['os' => [93 => 'Factory OS'],
                    'customfield' => [51 => 'asset-12', 52 => '', 53 => 'different product'],
                    'configoptions' => [31 => 131, 32 => 2, 33 => 6]],
                $paidItem,
                $freeItem,
                $paidItem,
            ], 'MIXED');

            if ($fail) {
                $this->assertSame(400, $result['status']);
                $this->assertStringContainsString('mixed order link rejected', $result['msg']);
                foreach (['orders', 'invoices', 'invoice_items', 'host', 'customfieldsvalues', 'host_config_options', 'paid_invoice_dispatches'] as $table) {
                    $this->assertDatabaseEmpty($table);
                }
                $this->assertSame([2, 2], DB::table('products')->orderBy('id')->pluck('qty')->all());
                $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 0]);
                $this->assertSame([], OptionalOsOrderEffects::$requests);
                $this->assertSame([], OptionalOsOrderEffects::$logs);
                $this->assertNull(OptionalOsOrderEffects::$dispatchTransactionLevel);
                Queue::assertNothingPushed();
                return;
            }

            $this->assertSame(200, $result['status'], $result['msg']);
            $order = DB::table('orders')->sole();
            $this->assertSame(['orderid' => $order->id, 'invoiceid' => $order->invoiceid], $result['data']);
            $hosts = DB::table('host')->orderBy('id')->get();
            $this->assertSame(['free', 'monthly', 'free', 'monthly'], $hosts->pluck('billingcycle')->all());
            $this->assertEquals([0, 80, 0, 100], $hosts->pluck('firstpaymentamount')->all());
            $this->assertEquals([0, 100, 0, 100], $hosts->pluck('amount')->all());
            $this->assertSame([0, 1, 0, 0], $hosts->pluck('promoid')->all());
            $this->assertSame([0, $hosts[1]->nextduedate, 0, $hosts[3]->nextduedate], $hosts->pluck('nextinvoicedate')->all());
            $this->assertSame(93, $hosts[0]->dcim_os);
            $this->assertSame('Debian 12', $hosts[0]->os);
            $this->assertSame('Debian', $hosts[0]->os_url);
            $this->assertSame('', $hosts[2]->os);
            $this->assertSame([
                ['relid' => $hosts[0]->id, 'configid' => 31, 'optionid' => 131, 'qty' => 0],
                ['relid' => $hosts[0]->id, 'configid' => 32, 'optionid' => 133, 'qty' => 2],
                ['relid' => $hosts[0]->id, 'configid' => 33, 'optionid' => 134, 'qty' => 6],
            ], DB::table('host_config_options')->orderBy('id')->get(['relid', 'configid', 'optionid', 'qty'])->map(fn ($row) => (array) $row)->all());
            $this->assertSame([
                ['fieldid' => 52, 'relid' => $hosts[0]->id, 'value' => ''],
                ['fieldid' => 51, 'relid' => $hosts[0]->id, 'value' => 'asset-12'],
            ], DB::table('customfieldsvalues')->orderBy('id')->get(['fieldid', 'relid', 'value'])->map(fn ($row) => (array) $row)->all());
            $this->assertSame(2, DB::table('customfieldsvalues')->where('create_time', '>=', $hosts[0]->create_time)->count());

            $this->assertOrderAmountsAgree('180.00');
            $this->assertSame([$hosts[1]->id, $hosts[3]->id], DB::table('invoice_items')->where('type', 'host')->orderBy('id')->pluck('rel_id')->all());
            $promotionLine = DB::table('invoice_items')->where('type', 'promo')->sole();
            $this->assertSame($hosts[1]->id, $promotionLine->rel_id);
            $this->assertEquals(-20, $promotionLine->amount);
            $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 1]);
            $this->assertSame([0, 0], DB::table('products')->orderBy('id')->pluck('qty')->all());
            $this->assertSame(0, OptionalOsOrderEffects::$dispatchTransactionLevel);
            $this->assertSame([$hosts[1]->id, $hosts[1]->id, $hosts[3]->id, $hosts[3]->id],
                array_column(array_column(OptionalOsOrderEffects::$requests, 'data'), 'relid'));
            $this->assertCount(2, OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public static function balanceOrders(): array
        {
            return [
                'full credit' => [125, 110, 15, 'Paid'],
                'partial credit' => [20, 20, 0, 'Unpaid'],
            ];
        }

        public function test_paid_order_and_balance_changes_roll_back_when_fulfillment_cannot_be_recorded(): void
        {
            $this->prepareBalanceOrder(125);
            $this->rejectDatabaseWrite('reject_paid_order_dispatch', 'INSERT', 'paid_invoice_dispatches', 'Synthetic dispatch failure');

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('Synthetic dispatch failure', $result['msg']);
            $this->assertEquals(125, DB::table('clients')->find(7)->credit);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit', 'paid_invoice_dispatches'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
            Queue::assertNothingPushed();
        }

        #[DataProvider('balanceOrders')]
        public function test_order_invoice_and_ledger_agree_after_applying_credit(int $balance, int $used, int $remaining, string $status): void
        {
            $this->prepareBalanceOrder($balance);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $invoice = DB::table('invoices')->sole();
            $credit = DB::table('credit')->sole();
            $this->assertSame($status, $invoice->status);
            $this->assertSame($status === 'Paid' ? 'Paid' : '', $invoice->payment_status);
            $this->assertEquals(110 - $used, $invoice->total);
            $this->assertEquals($used, $invoice->credit);
            $this->assertEquals($used, $credit->amount);
            $this->assertEquals($invoice->id, $credit->relid);
            $this->assertEquals($remaining, DB::table('clients')->where('id', 7)->value('credit'));
            if ($status === 'Paid') {
                Queue::assertPushed(\App\Jobs\InvoicePaidJob::class, 1);
            } else {
                Queue::assertNothingPushed();
            }
        }

        public function test_balance_debit_failure_rolls_back_the_whole_order(): void
        {
            $this->prepareBalanceOrder(125);
            // Exhaust the quoted balance inside the transaction before the conditional debit.
            $invoiceTable = DB::connection()->getQueryGrammar()->wrapTable('invoices');
            DB::connection()->beforeExecuting(static function (string $sql) use ($invoiceTable): void {
                if (str_starts_with($sql, 'insert into '.$invoiceTable)) {
                    DB::table('clients')->where('id', 7)->update(['credit' => 0]);
                }
            });

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('余额不足', $result['msg']);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
            $this->assertEquals(125, DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame([], OptionalOsOrderEffects::$requests);
            $this->assertSame([], OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public function test_invoice_link_failure_rolls_back_stock_credit_and_promo_usage(): void
        {
            $this->prepareBalanceOrder(125);
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 1]);
            DB::table('promo_code')->insert(['id' => 1, 'code' => 'FIXTURE', 'type' => 'fixed', 'value' => 20]);
            $this->seedSelectionOption(10);
            request()->merge([
                'promo_code' => 'FIXTURE',
                'ops' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'configoptions' => [31 => 131]]],
            ]);
            $this->rejectDatabaseWrite('reject_order_link', 'UPDATE OF url', 'invoices', 'order link rejected');

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('order link rejected', $result['msg']);
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 1]);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 125]);
            $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => 0]);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'host_config_options', 'credit'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
            $this->assertSame([], OptionalOsOrderEffects::$requests);
            $this->assertSame([], OptionalOsOrderEffects::$logs);
            Queue::assertNothingPushed();
        }

        public function test_activating_an_order_checks_all_instance_ownership_before_leaving_changes(): void
        {
            $this->seedProduct('monthly');
            foreach ([41, 42] as $orderId) {
                DB::table('orders')->insert(['id' => $orderId, 'uid' => 7, 'create_time' => 1, 'update_time' => 0, 'invoiceid' => 0, 'amount' => 100, 'status' => 'Pending']);
                DB::table('host')->insert(['id' => $orderId, 'orderid' => $orderId, 'uid' => 7, 'productid' => 11, 'username' => 'old', 'serverid' => 1]);
            }
            $owned = ['id' => 41, 'username' => 'new', 'password' => 'synthetic', 'server' => 2];
            $other = ['id' => 42, 'username' => 'new', 'password' => 'synthetic', 'server' => 2, 'runcreate' => true];
            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned, $other],
            ]));

            $this->assertSame(400, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('orders')->find(41)->status);
            $this->assertSame(['old', 'old'], DB::table('host')->orderBy('id')->pluck('username')->all());
            $this->assertSame([], OptionalOsOrderEffects::$logs);

            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned],
            ]));

            $this->assertSame(200, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Active', DB::table('orders')->find(41)->status);
            $this->assertSame('new', DB::table('host')->find(41)->username);
            $this->assertEquals(2, DB::table('host')->find(41)->serverid);
            $this->assertSame('old', DB::table('host')->find(42)->username);
            Queue::assertNothingPushed();
        }

        public function test_stock_is_reserved_by_quantity_and_returned_once_between_cancel_and_delete(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 3]);
            $this->prepareStockOrder([2]);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            $this->assertSame(2, DB::table('host')->count());
            $id = $created['data']['orderid'];
            $invoiceId = DB::table('orders')->find($id)->invoiceid;
            $this->app->instance('request', Request::create('/admin/order/cancel', 'POST', ['ids' => $id]));

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame('Cancelled', DB::table('invoices')->find($invoiceId)->status);
            $this->assertSame(['Cancelled', 'Cancelled'], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$id]]));

            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame(0, DB::table('host')->count());
            $this->assertGreaterThan(0, DB::table('orders')->find($id)->delete_time);
            $this->assertGreaterThan(0, DB::table('invoices')->find($invoiceId)->delete_time);
            $this->assertSame(0, DB::table('invoice_items')->where('delete_time', 0)->count());
        }

        public function test_a_second_line_for_the_same_product_cannot_oversell_or_leave_partial_rows(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 1]);
            $this->prepareStockOrder([1, 1]);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('库存不足', $result['msg']);
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            foreach (['orders', 'host', 'invoices', 'invoice_items'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
        }

        public static function closedOrderStatuses(): array
        {
            return [['Cancelled'], ['Deleted'], ['Fraud']];
        }

        #[DataProvider('closedOrderStatuses')]
        public function test_creating_and_removing_a_closed_order_does_not_change_stock(string $status): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 0]);
            $this->prepareStockOrder([1], $status);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame($status, DB::table('host')->sole()->domainstatus);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));
            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
        }

        public function test_cancellation_closes_instances_and_releases_stock_after_manual_order_status_change(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 2]);
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $orderId = $created['data']['orderid'];

            $this->app->instance('request', Request::create('/admin/orders/change_status', 'POST', ['id' => $orderId, 'status' => 'Cancelled']));
            $this->assertSame(200, $this->controller->changeStatus()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('host')->sole()->domainstatus);
            $this->assertSame(1, DB::table('products')->find(11)->qty);

            $this->app->instance('request', Request::create('/admin/order/cancel', 'POST', ['ids' => $orderId]));
            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame('Cancelled', DB::table('host')->sole()->domainstatus);
            $this->assertSame('Cancelled', DB::table('invoices')->sole()->status);
            $this->assertSame(2, DB::table('products')->find(11)->qty);

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(2, DB::table('products')->find(11)->qty);
        }

        public function test_deleting_a_paid_order_retains_the_bill_and_original_ledger_reference(): void
        {
            $this->prepareBalanceOrder(125);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $invoice = DB::table('invoices')->sole();
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));

            $result = $this->controller->delete()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $archived = DB::table('invoices')->find($invoice->id);
            $this->assertSame('Paid', $archived->status);
            $this->assertGreaterThan(0, $archived->delete_time);
            $this->assertEquals($invoice->id, DB::table('credit')->sole()->relid);
            $this->assertEquals(15, DB::table('clients')->find(7)->credit);
            $this->assertSame(0, DB::table('host')->count());
        }

        public function test_deleting_one_of_two_orders_cannot_archive_their_shared_invoice(): void
        {
            $this->seedProduct('monthly');
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $order = DB::table('orders')->sole();
            DB::table('orders')->insert([
                'id' => 99, 'uid' => $order->uid, 'invoiceid' => $order->invoiceid, 'status' => 'Pending',
                'create_time' => time(), 'update_time' => 0, 'amount' => 50,
            ]);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$order->id]]));

            $this->assertSame(400, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(2, DB::table('orders')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('invoices')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('host')->count());
        }
    }
}
