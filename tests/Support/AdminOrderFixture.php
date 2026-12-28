<?php

namespace Tests\Support {
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Schema;

    trait AdminOrderFixture
    {
        use ProductEditDatabase;

        private function prepareStockOrder(array $quantities, string $status = 'Pending'): void
        {
            $items = array_map(static fn (int $quantity): array => ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => $quantity], $quantities);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => $status, 'promo_code' => '',
                'use_credit' => 0, 'admingenerateinvoice' => 1, 'ops' => $items,
            ]));
        }

        private function prepareBalanceOrder(int $balance): void
        {
            $this->seedProduct('monthly');
            DB::table('clients')->where('id', 7)->update(['credit' => $balance]);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => '', 'use_credit' => 1, 'admingenerateinvoice' => 1,
                'ops' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]],
            ]));
        }

        private function quotePricing(array $items, string $code = '', int $expectedStatus = 200): array
        {
            $payload = ['uid' => 7, 'code' => $code];
            foreach ($items as $index => $item) {
                $payload['pid'][$index] = $item['pid'];
                $payload['billingcycle'][$index] = $item['billingcycle'];
                $payload['qty'][$index] = $item['qty'] ?? null;
                $payload['configoption'][$index] = $item['configoptions'] ?? [];
                $payload['price_override'][$index] = $item['interior_price'] ?? '';
                $payload['price_override_renew'][$index] = $item['interior_price_renew'] ?? '';
                $payload['customfield'][$index] = $item['customfield'] ?? [];
            }
            $this->app->instance('request', Request::create('/admin/get_total', 'POST', $payload));
            $quote = $this->controller->getMultiTotal()->getData(true);
            $this->assertSame($expectedStatus, $quote['status'], $quote['msg'] ?? '');
            return $quote;
        }

        private function savePricing(array $items, string $code = '', bool $createInvoice = true): array
        {
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => $code, 'use_credit' => 0, 'adminorderconf' => 0,
                'admingenerateinvoice' => (int) $createInvoice, 'adminsendinvoice' => 0, 'ops' => $items,
            ]));
            return $this->controller->save()->getData(true);
        }

        private function assertOrderAmountsAgree(string $amount): void
        {
            $this->assertEquals($amount, DB::table('orders')->value('amount'));
            $this->assertEquals($amount, DB::table('invoices')->value('subtotal'));
            $this->assertEquals($amount, DB::table('invoices')->value('total'));
            $this->assertEquals($amount, DB::table('invoice_items')->sum('amount'));
        }

        private function seedProduct(string $cycle, int|string $price = 100, int $setupFee = 10): void
        {
            DB::table('products')->insert([
                'id' => 11, 'name' => 'Synthetic optional OS service',
                'pay_type' => json_encode([
                    'pay_type' => $cycle === 'free' ? 'free' : 'recurring',
                    'pay_ontrial_status' => 0, 'pay_monthly_cycle' => 1,
                    'pay_ontrial_cycle_type' => 'day',
                ]),
                'host' => json_encode(['rule' => [], 'prefix' => 'synthetic', 'show' => 0]),
                'password' => '{}', 'type' => 'other', 'server_group' => 1,
            ]);
            DB::table('pricing')->insert([
                'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => $price, 'msetupfee' => $setupFee,
            ]);
        }

        private function seedSelectionOption(int $price, int $setupFee = 0, bool $rebate = false, bool $discount = false): void
        {
            DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
            DB::table('product_config_options')->insert([
                'id' => 31, 'gid' => 21, 'option_type' => 1, 'option_name' => 'memory|内存',
                'is_rebate' => (int) $rebate, 'is_discount' => (int) $discount,
            ]);
            DB::table('product_config_options_sub')->insert([
                'id' => 131, 'config_id' => 31, 'option_name' => 'large|大内存',
            ]);
            DB::table('pricing')->insert([
                'type' => 'configoptions', 'relid' => 131, 'currency' => 1,
                'monthly' => $price, 'msetupfee' => $setupFee,
            ]);
        }

        private function createTables(): void
        {
            $this->createProductEditTables(['run_maping']);
            Schema::create('user', function (Blueprint $table) {
                $table->unsignedTinyInteger('user_status')->default(1);
                $table->integer('id')->primary();
                foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                    $table->integer($column)->default(0);
                }
            });
            Schema::create('configuration', function (Blueprint $table) {
                $table->string('setting');
                $table->text('value');
                $table->integer('create_time')->default(0);
                $table->integer('update_time')->default(0);
            });
            Schema::create('clients', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('username')->default('');
                $table->integer('currency');
                $table->integer('groupid');
                $table->string('defaultgateway')->default('');
                $table->decimal('credit');
            });
            Schema::create('currencies', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('default');
                $table->string('code')->default('CNY');
                $table->string('prefix')->default('');
                $table->string('suffix')->default('');
                $table->decimal('rate')->default(1);
            });
            Schema::create('plugin', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                    $table->string($column)->default('');
                }
                $table->integer('status');
                $table->integer('order')->default(0);
            });
            Schema::create('products', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'type', 'auto_setup', 'upstream_price_type'] as $column) {
                    $table->string($column)->default('');
                }
                foreach (['server_group', 'upstream_pid', 'zjmf_api_id', 'stock_control', 'qty', 'upstream_version'] as $column) {
                    $table->integer($column)->default(0);
                }
                $table->decimal('upstream_price_value')->default(0);
            });
            Schema::create('pricing', function (Blueprint $table) {
                $table->string('type');
                $table->integer('relid');
                $table->integer('currency');
                $table->decimal('monthly')->default(-1);
                $table->decimal('msetupfee')->default(0);
                foreach (['ontrial', 'onetime', 'fourly', 'hour', 'day'] as $column) {
                    $table->decimal($column)->default(-1);
                }
                foreach (['ontrialfee', 'osetupfee', 'foursetupfee', 'hsetupfee', 'dsetupfee'] as $column) {
                    $table->decimal($column)->nullable();
                }
            });
            Schema::create('server_groups', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('mode');
            });
            Schema::create('servers', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['gid', 'disabled', 'max_accounts'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('host', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'productid', 'serverid', 'regdate', 'create_time', 'orderid', 'dcim_os', 'nextduedate', 'nextinvoicedate', 'promoid', 'flag'] as $column) {
                    $table->integer($column)->default(0);
                }
                foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os', 'os_url', 'domain', 'username', 'password', 'flag_cycle'] as $column) {
                    $table->string($column)->default('');
                }
                $table->decimal('firstpaymentamount')->default(0);
                $table->decimal('amount')->default(0);
                $table->string('binding_api_type')->default('');
                $table->integer('binding_zjmf_api_id')->default(0);
            });
            Schema::create('api_user_product', function (Blueprint $table) {
                foreach (['uid', 'pid', 'ontrial', 'qty'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('customfields', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('relid');
                $table->string('type');
                $table->integer('sortorder')->default(0);
            });
            Schema::create('product_config_links', function (Blueprint $table) {
                $table->integer('pid');
                $table->integer('gid');
            });
            Schema::create('product_config_options', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('gid');
                $table->integer('order')->default(0);
                $table->integer('option_type')->default(1);
                $table->string('option_name')->default('');
                $table->integer('hidden')->default(0);
                $table->integer('is_rebate')->default(0);
                $table->integer('qty_minimum')->default(0);
                $table->integer('qty_maximum')->default(0);
                $table->integer('is_discount')->default(0);
            });
            Schema::create('product_config_options_sub', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('config_id');
                $table->string('option_name');
                $table->integer('sort_order')->default(0);
                $table->integer('qty_minimum')->default(0);
                $table->integer('qty_maximum')->default(0);
            });
            Schema::create('promo_code', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('code');
                $table->string('type');
                $table->decimal('value');
                $table->integer('recurring')->default(0);
                $table->integer('one_time')->default(0);
                $table->integer('max_times')->default(0);
                $table->integer('used')->default(0);
            });
            Schema::create('user_product_bates', function (Blueprint $table) {
                foreach (['type', 'products', 'user'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('bates');
            });
            Schema::create('user_products', function (Blueprint $table) {
                $table->integer('gid');
                $table->integer('pid');
            });
            Schema::create('orders', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'create_time', 'update_time', 'invoiceid'] as $column) {
                    $table->integer($column);
                }
                foreach (['ordernum', 'status', 'payment', 'promo_code', 'promo_type'] as $column) {
                    $table->string($column)->default('');
                }
                $table->decimal('amount');
                $table->decimal('promo_value')->default(0);
            });
            Schema::create('invoices', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('is_delete')->default(0);
                $table->integer('delete_time')->default(0);
                $table->integer('update_time')->default(0);
                foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $column) {
                    $table->integer($column);
                }
                foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $column) {
                    $table->decimal($column)->default(0);
                }
                foreach (['status', 'payment_status', 'payment', 'notes', 'type', 'url'] as $column) {
                    $table->string($column)->default('');
                }
            });
            Schema::create('accounts', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('invoice_id');
                $table->integer('delete_time')->default(0);
                $table->decimal('amount_in')->default(0);
            });
            Schema::create('credit', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('amount');
                $table->decimal('balance');
                $table->text('description');
                $table->text('notes');
            });
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'due_time', 'invoice_id', 'rel_id'] as $column) {
                    $table->integer($column);
                }
                foreach (['type', 'description', 'description2', 'payment'] as $column) {
                    $table->text($column);
                }
                $table->decimal('amount');
            });
            Schema::create('menu_active', function (Blueprint $table) {
                $table->string('type');
                $table->integer('menuid');
            });
            Schema::create('customfieldsvalues', function (Blueprint $table) {
                $table->id();
                $table->integer('fieldid');
                $table->integer('relid');
                $table->string('value')->default('');
                $table->integer('create_time')->default(0);
            });
            Schema::create('host_config_options', function (Blueprint $table) {
                $table->id();
                $table->integer('relid');
                $table->integer('configid')->default(0);
                $table->integer('optionid')->default(0);
                $table->integer('qty')->default(0);
            });
        }
    }
}
