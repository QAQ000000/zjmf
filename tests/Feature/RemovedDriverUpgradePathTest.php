<?php

namespace Tests\Feature;

use App\Services\Database\BusinessDatabaseUpgrade;
use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/**
 * An upgraded site may run only the explicit database upgrade (scripts/upgrade-database.php),
 * never `artisan migrate`. A driver removed from the package must be retired on both paths,
 * otherwise the client area keeps offering a payment channel whose class no longer exists.
 */
final class RemovedDriverUpgradePathTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['plugin', 'clients']);
        foreach ([['AliPay', 801], ['EpayAlipay', 802], ['UserCustom', 803], ['HpjAlipayPay', 804]] as [$name, $id]) {
            DB::table('plugin')->insert(['id' => $id, 'name' => $name, 'module' => 'gateways', 'title' => $name, 'status' => 1, 'config' => '{}']);
        }
        app(DriverLifecycleData::class)->ensure();
        // The state an already-upgraded database carries: every row is still active.
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')->update(['state' => 'active']);
    }

    public function test_the_explicit_upgrade_retires_drivers_removed_from_the_package(): void
    {
        app(DriverLifecycleData::class)->retireRemovedPackage();

        foreach (['alipay', 'usercustom'] as $name) {
            $this->assertDatabaseHas(DriverLifecycle::TABLE, ['module' => 'gateways', 'name' => $name, 'state' => 'retired']);
        }
        // The ePay family ships again, so it must not be retired by the conversion.
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'EpayAlipay'));
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'HpjAlipayPay'));
        foreach ([801, 803] as $id) {
            $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 0]);
        }
        $this->assertDatabaseHas('plugin', ['id' => 802, 'status' => 1]);
        $this->assertDatabaseHas('plugin', ['id' => 804, 'status' => 1]);
    }

    public function test_a_client_default_pointing_at_a_removed_gateway_is_cleared(): void
    {
        DB::table('clients')->insert([
            ['id' => 1, 'defaultgateway' => 'AliPay'],
            ['id' => 2, 'defaultgateway' => 'usercustom'],
            ['id' => 3, 'defaultgateway' => 'HpjAlipayPay'],
            ['id' => 4, 'defaultgateway' => '801'],
            ['id' => 5, 'defaultgateway' => 'EpayAlipay'],
        ]);

        // The conversion needs the registry table, exactly as an upgraded site has it.
        app(DriverLifecycleData::class)->ensure();
        app(DriverLifecycleData::class)->retireRemovedPackage();

        // A removed channel leaves the client without a default; a live one is kept,
        // and the check is case-insensitive like the plugin rows.
        $this->assertDatabaseHas('clients', ['id' => 1, 'defaultgateway' => '']);
        $this->assertDatabaseHas('clients', ['id' => 2, 'defaultgateway' => '']);
        $this->assertDatabaseHas('clients', ['id' => 3, 'defaultgateway' => 'HpjAlipayPay']);
        $this->assertDatabaseHas('clients', ['id' => 4, 'defaultgateway' => '']);
        $this->assertDatabaseHas('clients', ['id' => 5, 'defaultgateway' => 'EpayAlipay']);
    }

    public function test_gateway_cleanup_respects_explicit_lifecycle_and_ignores_other_modules(): void
    {
        DB::table('plugin')->insert([
            ['id' => 805, 'name' => 'PayPal', 'module' => 'gateways', 'title' => 'PayPal', 'config' => '{}'],
            ['id' => 806, 'name' => 'QQ', 'module' => 'oauth', 'title' => 'QQ', 'config' => '{}'],
        ]);
        DriverLifecycle::retire('gateways', 'HpjAlipayPay');
        foreach ([804, 805, 806] as $id) {
            DB::table('clients')->insert(['id' => $id, 'defaultgateway' => (string) $id]);
        }
        $data = app(DriverLifecycleData::class);
        $data->ensure();
        $data->retireRemovedPackage();

        $this->assertSame([804 => '', 805 => '805', 806 => '806'],
            DB::table('clients')->orderBy('id')->pluck('defaultgateway', 'id')->all());
    }

    public function test_the_conversion_is_idempotent_and_leaves_an_administrator_choice_alone(): void
    {
        $data = app(DriverLifecycleData::class);
        $data->retireRemovedPackage();
        $first = DB::table(DriverLifecycle::TABLE)->orderBy('id')->get()->toArray();

        $data->retireRemovedPackage();

        $this->assertEquals($first, DB::table(DriverLifecycle::TABLE)->orderBy('id')->get()->toArray());
        // A channel the administrator disabled on purpose keeps that state.
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')->where('name', 'hpjalipaypay')->update(['state' => 'active']);
        $data->retireRemovedPackage();
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'HpjAlipayPay'));
    }

    public function test_the_upgrade_version_moved_so_a_finished_site_runs_the_new_step(): void
    {
        $this->assertSame('finance-host-purchases-20261230', BusinessDatabaseUpgrade::VERSION);
    }

    public function test_the_restore_step_reopens_retired_epay_gateways_without_enabling_plugin_rows(): void
    {
        foreach (['EpayAlipay', 'EpayBank', 'EpayQqpay', 'EpayWxpay'] as $index => $name) {
            DB::table('plugin')->insert([
                'id' => 900 + $index, 'name' => $name, 'module' => 'gateways', 'title' => $name, 'status' => 1, 'config' => '{}',
            ]);
        }
        app(DriverLifecycleData::class)->ensure();
        // Reproduce the state the earlier removal conversion left behind: the
        // removed channels and the four ePay channels retired, their plugin rows disabled.
        app(DriverLifecycleData::class)->retireRemovedPackage();
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')->whereIn('name', [
            'epayalipay', 'epaybank', 'epayqqpay', 'epaywxpay',
        ])->update(['state' => 'retired']);
        DB::table('plugin')->whereIn('id', [900, 901, 902, 903])->update(['status' => 0]);
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'EpayAlipay'));

        app(DriverLifecycleData::class)->restoreReturnedPackage();

        foreach (['epayalipay', 'epaybank', 'epayqqpay', 'epaywxpay'] as $name) {
            $this->assertDatabaseHas(DriverLifecycle::TABLE, ['module' => 'gateways', 'name' => $name, 'state' => 'active']);
        }
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'EpayAlipay'));
        // Drivers that are really gone stay retired, and no payment channel is switched on.
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'AliPay'));
        foreach ([900, 901, 902, 903] as $id) {
            $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 0]);
        }
    }
}
