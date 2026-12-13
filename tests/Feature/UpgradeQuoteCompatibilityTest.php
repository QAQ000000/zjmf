<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Logic\Upgrade;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpgradeQuoteCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));
        $request = LegacyRequest::create('/upgrade/upgrade_config_page', 'GET');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $this->createTables();

        DB::table('currencies')->insert(['id' => 1]);
        DB::table('clients')->insert(['id' => 7]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture plans']);
        DB::table('products')->insert([
            ['id' => 10, 'name' => 'Starting plan', 'pay_type' => '{"pay_type":"recurring","pay_day_cycle":30}'],
            ['id' => 20, 'name' => 'Destination plan', 'pay_type' => '{"pay_type":"recurring","pay_day_cycle":0}'],
        ]);
        DB::table('product_upgrade_products')->insert(['product_id' => 10, 'upgrade_product_id' => 20]);
        $now = time();
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 10, 'billingcycle' => 'day',
            'regdate' => $now - 1296000, 'nextduedate' => $now + 1296000,
        ]);
        DB::table('product_config_links')->insert(['pid' => 10, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 11, 'option_name' => 'disk|Disk', 'is_rebate' => 1]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 101, 'config_id' => 11, 'option_name' => 'base|Base'],
            ['id' => 102, 'config_id' => 11, 'option_name' => 'larger|Larger'],
        ]);
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => 11, 'optionid' => 101, 'qty' => 1]);
        DB::table('pricing')->insert([
            ['relid' => 10, 'type' => 'product', 'day' => 0, 'monthly' => 15],
            ['relid' => 20, 'type' => 'product', 'day' => 40, 'monthly' => 45],
            ['relid' => 101, 'type' => 'configoptions', 'day' => 0, 'monthly' => 0],
            ['relid' => 102, 'type' => 'configoptions', 'day' => 10, 'monthly' => 10],
        ]);
    }

    public function test_deleted_product_selected_for_an_upgrade_returns_the_legacy_business_error(): void
    {
        DB::table('products')->where('id', 20)->delete();

        $quote = (new Upgrade())->upgradeProductCommon(41, 20, 'monthly', 1);

        $this->assertSame(['status' => 400, 'msg' => lang('INVALID_NEW_PRODUCT_ID')], $quote);
    }

    #[DataProvider('invalidVariablePeriods')]
    public function test_invalid_configured_duration_rejects_config_upgrade_before_checkout(mixed $period): void
    {
        DB::table('products')->where('id', 10)->update([
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_day_cycle' => $period], JSON_THROW_ON_ERROR),
        ]);

        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1, checkout: true);

        $this->assertSame(['status' => 400, 'msg' => lang('CYCLE_ERROR')], $quote);
        $this->assertSame(101, DB::table('host_config_options')->value('optionid'));
        $this->assertSame(0, DB::table('invoices')->count());
    }

    public static function invalidVariablePeriods(): array
    {
        return ['zero' => [0], 'missing' => [null], 'negative' => [-1], 'invalid' => ['unknown']];
    }

    public function test_missing_current_pricing_returns_business_error(): void
    {
        DB::table('pricing')->where('relid', 10)->where('type', 'product')->delete();

        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1);

        $this->assertSame(['status' => 400, 'msg' => lang('CYCLE_ERROR')], $quote);
    }

    public function test_invalid_target_period_rejects_a_product_quote(): void
    {
        $quote = (new Upgrade())->upgradeProductCommon(41, 20, 'day', 1);

        $this->assertSame(['status' => 400, 'msg' => lang('INVALID_NEW_BILLING_CYCLE')], $quote);
    }

    #[DataProvider('incompatibleTargetBindings')]
    public function test_product_upgrade_rejects_a_mismatched_instance_binding_before_checkout(array $target): void
    {
        DB::table('host')->where('id', 41)->update([
            'dcimid' => 71, 'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 11,
            'binding_upstream_pid' => 21,
        ]);
        // The product catalogue was rebound after the instance was provisioned.
        DB::table('products')->where('id', 10)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 12, 'upstream_pid' => 22,
        ]);
        DB::table('products')->where('id', 20)->update($target);

        $quote = (new Upgrade())->upgradeProductCommon(41, 20, 'monthly', 1);

        $this->assertSame(400, $quote['status'], $quote['msg'] ?? '');
        $this->assertDatabaseHas('host', ['id' => 41, 'productid' => 10, 'dcimid' => 71]);
        $this->assertDatabaseEmpty('invoices');
    }

    public static function incompatibleTargetBindings(): array
    {
        return [
            'different upstream account' => [['api_type' => 'zjmf_api', 'zjmf_api_id' => 12, 'upstream_pid' => 23]],
            'different upstream driver' => [['api_type' => 'whmcs', 'zjmf_api_id' => 11, 'upstream_pid' => 23]],
            'local target' => [['api_type' => 'normal', 'zjmf_api_id' => 0, 'upstream_pid' => 0]],
        ];
    }

    #[DataProvider('localTargetBindings')]
    public function test_product_upgrade_keeps_a_bound_local_server_in_its_group_and_module(array $target, int $status): void
    {
        DB::table('host')->where('id', 41)->update([
            'serverid' => 71, 'binding_api_type' => 'normal', 'binding_server_group' => 11,
            'binding_product_type' => 'dcim', 'binding_server_type' => 'dcim', 'binding_config_option1' => 'rent',
        ]);
        DB::table('products')->where('id', 20)->update($target + [
            'server_group' => 11, 'type' => 'dcim', 'server_type' => 'dcim', 'config_option1' => 'rent',
        ]);

        $quote = (new Upgrade())->upgradeProductCommon(41, 20, 'monthly', 1);

        $this->assertSame($status, $quote['status'], $quote['msg'] ?? '');
        $this->assertDatabaseHas('host', ['id' => 41, 'productid' => 10, 'serverid' => 71]);
        $this->assertDatabaseEmpty('invoices');
    }

    public static function localTargetBindings(): array
    {
        return [
            'different server group' => [['server_group' => 12], 400],
            'different module' => [['server_type' => 'dcimcloud'], 400],
            'different DCIM subtype' => [['config_option1' => 'bms'], 400],
            'same server group and module' => [[], 200],
        ];
    }

    public function test_valid_time_prorates_the_config_difference(): void
    {
        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1);

        $this->assertSame(200, $quote['status']);
        $this->assertEqualsWithDelta(5.0, (float) $quote['data']['total'], 0.01);
        $this->assertEquals(10, $quote['data']['alloption'][0]['upgrade_item']['recurring_change']);
    }

    public function test_quantity_upgrade_prorates_fractional_prices_and_preserves_the_callers_decimal_scale(): void
    {
        DB::table('product_config_options')->where('id', 11)->update(['option_type' => 4, 'qty_maximum' => 8]);
        DB::table('product_config_options_sub')->where('id', 101)->update(['qty_minimum' => 1, 'qty_maximum' => 8]);
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 101)->update(['day' => '2.38']);

        $originalScale = bcscale(0);
        try {
            $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 3], 1);

            $this->assertSame(200, $quote['status']);
            $this->assertSame('4.76000000000000000000', $quote['data']['alloption'][0]['upgrade_item']['recurring_change']);
            $this->assertEqualsWithDelta(2.38, (float) $quote['data']['total'], 0.01);
            $this->assertSame(0, bcscale());
        } finally {
            bcscale($originalScale);
        }
    }

    #[DataProvider('upgradeLabels')]
    public function test_configuration_quote_preserves_legacy_label_fallbacks(string $name, string $label): void
    {
        DB::table('product_config_options')->where('id', 11)->update(['option_name' => $name]);
        DB::table('product_config_options_sub')->whereIn('id', [101, 102])->update(['option_name' => $name]);

        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1);

        $this->assertSame(200, $quote['status']);
        $item = $quote['data']['alloption'][0];
        $this->assertSame($label, $item['option_name']);
        $this->assertSame($label, $item['suboption_name']);
        $this->assertSame($label, $item['old_suboption_name']);
    }

    public static function upgradeLabels(): array
    {
        return [
            ['plain', 'plain'], ['pipe|', 'pipe|'], ['pipe|0', 'pipe|0'],
            ['prefix|first|last', 'first'], ['prefix|Ubuntu^22.04', 'Ubuntu 22.04'],
        ];
    }

    public function test_partial_configuration_keeps_missing_old_selection_state_local_to_each_option(): void
    {
        DB::table('product_config_options_sub')->where('id', 101)->delete();
        DB::table('pricing')->where('relid', 101)->delete();
        DB::table('product_config_options')->insert([
            ['id' => 12, 'option_name' => 'Switch', 'option_type' => 3],
            ['id' => 13, 'option_name' => 'Second', 'option_type' => 1],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 103, 'config_id' => 12, 'option_name' => 'Switch option'],
            ['id' => 104, 'config_id' => 13, 'option_name' => 'Second option'],
        ]);
        DB::table('pricing')->insert(['relid' => 104, 'type' => 'configoptions', 'day' => 2]);

        $upgrade = new Upgrade();
        $this->assertSame(103, $upgrade->filterConfigOptions(10, [11 => 102], true)[12]);
        $quote = $upgrade->upgradeConfigCommon(41, [11 => 102, 13 => 104], 1);

        $this->assertSame(200, $quote['status']);
        $items = array_column($quote['data']['alloption'], null, 'oid');
        $this->assertSame('', $items[11]['old_suboption_name']);
        $this->assertSame(101, $items[11]['old_suboption_id']);
        $this->assertArrayNotHasKey(12, $items);
        $this->assertSame('', $items[13]['old_suboption_id']);
        $this->assertSame('13=>', $items[13]['upgrade_item']['original_value']);
    }

    public function test_free_configuration_upgrade_uses_the_selected_option_without_pricing(): void
    {
        DB::table('host')->where('id', 41)->update(['billingcycle' => 'free']);
        DB::table('products')->where('id', 10)->update(['pay_type' => '{"pay_type":"free"}']);
        DB::table('pricing')->delete();

        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1);

        $this->assertSame(200, $quote['status']);
        $this->assertSame('0.00', $quote['data']['total']);
        $this->assertSame(102, $quote['data']['alloption'][0]['suboption_id']);
        $this->assertSame('free', $quote['data']['billingcycle']);
    }

    public function test_missing_new_price_and_currency_reject_checkout_without_writes(): void
    {
        DB::table('pricing')->where('relid', 102)->delete();
        $upgrade = new Upgrade();

        foreach ([1, 9] as $currency) {
            $quote = $upgrade->upgradeConfigCommon(41, [11 => 102], $currency, checkout: true);
            $this->assertSame(['status' => 400, 'msg' => lang('CYCLE_ERROR')], $quote);
        }
        $this->assertSame(400, $upgrade->upgradeConfigAdmin(99, [11 => 102])['status']);
        $this->assertDatabaseHas('host_config_options', ['relid' => 41, 'optionid' => 101]);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_target_quantity_fallback_uses_selected_suboption_id_name_setup_and_recurring(): void
    {
        DB::table('product_config_links')->insert(['pid' => 20, 'gid' => 2]);
        DB::table('product_config_options')->where('id', 11)->update(['option_name' => 'Disk', 'option_type' => 4]);
        DB::table('product_config_options_sub')->where('id', 101)->update([
            'option_name' => 'a|First', 'qty_minimum' => 4, 'qty_maximum' => 8,
        ]);
        DB::table('host_config_options')->where('relid', 41)->update(['qty' => 3]);
        DB::table('product_config_options')->insert([
            ['id' => 12, 'option_name' => 'Disk', 'option_type' => 4, 'gid' => 2],
            ['id' => 13, 'option_name' => 'Empty switch', 'option_type' => 3, 'gid' => 2],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 201, 'config_id' => 12, 'option_name' => 'a|First', 'qty_minimum' => 4, 'qty_maximum' => 8],
            ['id' => 202, 'config_id' => 12, 'option_name' => 'b|Last', 'qty_minimum' => 9, 'qty_maximum' => 12],
        ]);
        DB::table('pricing')->insert([
            ['id' => 70, 'relid' => 201, 'type' => 'configoptions', 'monthly' => 13, 'msetupfee' => 2],
            ['id' => 71, 'relid' => 202, 'type' => 'configoptions', 'monthly' => 29, 'msetupfee' => 8],
        ]);

        $result = (new Upgrade())->getProductUpgradeConfig(41, 20, 'monthly', 1);

        $this->assertCount(1, $result);
        $option = $result[0];
        $this->assertSame(201, $option['selsubid']);
        $this->assertSame('First', $option['suboptionname']);
        $this->assertSame(3, $option['selectedqty']);
        $this->assertEquals(6, $option['selsetupfee']);
        $this->assertEquals(39, $option['selrecurring']);
        $this->assertSame('First', $option['suboptions'][0]['nameonly']);
        $this->assertEquals(13, $option['suboptions'][0]['recurring']);
        $this->assertStringContainsString(' + 2 ', $option['suboptions'][0]['name']);
    }

    public function test_product_upgrade_rejects_a_target_with_no_paid_option_price(): void
    {
        DB::table('product_config_links')->insert(['pid' => 20, 'gid' => 2]);
        DB::table('product_config_options')->insert(['id' => 12, 'option_name' => 'Disk', 'gid' => 2]);
        DB::table('product_config_options_sub')->insert(['id' => 201, 'config_id' => 12, 'option_name' => 'Bigger']);

        $upgrade = new Upgrade();
        $quote = $upgrade->upgradeProductCommon(41, 20, 'monthly', 1);

        $this->assertSame(['status' => 400, 'msg' => lang('INVALID_NEW_BILLING_CYCLE')], $quote);
        $this->assertDatabaseEmpty('invoices');
        $free = $upgrade->getProductUpgradeConfig(41, 20, 'free', 1)[0];
        $this->assertSame(201, $free['selsubid']);
        $this->assertSame(0, $free['selsetupfee']);
        $this->assertSame(0, $free['selrecurring']);
    }

    public function test_free_and_unmapped_stage_pricing_return_the_two_legacy_values(): void
    {
        $this->assertSame([0, 0], quantityStagePrice(11, 1, 3, 'free'));
        $this->assertSame([6, 1.0], quantityStagePrice(11, 1, 3, 'unknown', 2, 1));
    }

    public function test_discount_equal_to_new_total_is_usable_when_previous_total_is_zero(): void
    {
        DB::table('user_products')->insert(['gid' => 1, 'pid' => 10]);
        DB::table('user_product_bates')->insert(['user' => 1, 'products' => 1, 'type' => 2, 'bates' => 10]);

        $quote = (new Upgrade())->upgradeConfigCommon(41, [11 => 102], 1);

        $this->assertSame(200, $quote['status']);
        $this->assertSame('0.00', $quote['data']['total']);
        $this->assertSame('0.00', $quote['data']['alloption'][0]['new_sub_pricing']);
        $this->assertEquals(0, $quote['data']['alloption'][0]['upgrade_item']['recurring_change']);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->integer('default')->default(1);
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(1);
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->integer('gid')->default(1);
            $table->string('name');
            $table->string('description')->default('');
            $table->text('pay_type');
            $table->string('api_type')->default('normal');
            foreach (['type', 'server_type', 'config_option1'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('upstream_price_type')->default('');
            $table->decimal('upstream_price_value', 10, 2)->default(0);
            foreach (['stock_control', 'qty', 'zjmf_api_id', 'upstream_pid', 'down_configoption_refund', 'server_group'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_upgrade_products', function (Blueprint $table) {
            $table->integer('product_id');
            $table->integer('upgrade_product_id');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'productid', 'regdate', 'nextduedate', 'promoid', 'flag', 'dcimid',
                'binding_zjmf_api_id', 'binding_upstream_pid', 'serverid', 'binding_server_group'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['binding_product_type', 'binding_server_type', 'binding_config_option1'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('domain')->default('upgrade-fixture.example.invalid');
            $table->string('payment')->default('');
            $table->string('billingcycle');
            $table->string('binding_api_type')->default('');
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->integer('currency')->default(1);
            $table->integer('relid');
            foreach (['day', 'dsetupfee', 'monthly', 'msetupfee'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('order')->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->id();
            $table->string('option_name');
            $table->string('unit')->default('');
            $table->integer('option_type')->default(1);
            $table->integer('gid')->default(1);
            $table->integer('upgrade')->default(1);
            foreach (['hidden', 'order', 'qty_minimum', 'qty_maximum', 'linkage_top_pid', 'is_discount', 'is_rebate', 'qty_stage'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->id();
            $table->integer('config_id');
            $table->string('option_name');
            foreach (['sort_order', 'hidden', 'qty_minimum', 'qty_maximum'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('host_config_options', function (Blueprint $table) {
            foreach (['relid', 'configid', 'optionid', 'qty'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            foreach (['user', 'products', 'type'] as $column) {
                $table->integer($column);
            }
            $table->decimal('bates', 10, 2);
        });
        Schema::create('promo_code', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('status')->default('Unpaid');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('rel_id');
            $table->string('type');
        });
    }
}
