<?php

namespace Tests\Support;

use App\Services\Database\DatabaseUpgradeCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

trait ClientGatewayUpgradeCases
{
    public function test_upgrade_clears_only_retired_gateway_defaults_and_exits_maintenance(): void
    {
        $this->createProductEditTables(['plugin']);
        foreach (['UserCustom16', 'HpjAlipayPay', 'PayPal'] as $index => $name) {
            DB::table('plugin')->insert(['id' => 801 + $index, 'name' => $name, 'module' => 'gateways',
                'status' => 1, 'title' => $name, 'config' => '{}']);
        }
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'UserCustom16']);
        foreach ([8 => '801', 9 => 'HpjAlipayPay', 10 => '802', 11 => '803', 12 => 'wxPAY'] as $id => $default) {
            DB::table('clients')->insert(['id' => $id, 'defaultgateway' => $default]);
        }

        $this->assertSame('completed', $this->apply()['status']);
        $this->assertFalse($this->maintenance->active());
        $this->assertTrue(Schema::hasTable('finance_host_purchases'));
        $this->assertSame([7 => '', 8 => '', 9 => 'HpjAlipayPay', 10 => '802', 11 => '', 12 => ''],
            DB::table('clients')->orderBy('id')->pluck('defaultgateway', 'id')->all());
        $this->assertSame('55.55', DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame('already_current', $this->apply()['status']);
    }

    public function test_gateway_names_are_cleared_without_a_plugin_registry(): void
    {
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'UserCustom16']);
        $this->assertSame('completed', $this->apply()['status']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'defaultgateway' => '', 'credit' => '55.55']);
        $this->assertFalse($this->maintenance->active());
    }

    #[TestWith(['UserCustom16', '', true])]
    #[TestWith(['HpjAlipayPay', '', false])]
    #[TestWith(['UserCustom16', 'AliPay', false])]
    #[TestWith(['UserCustom16', 'UserCustom16', false])]
    public function test_gateway_fingerprint_rejects_unplanned_or_premature_changes(string $old, string $new, bool $beforeWrite): void
    {
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => $old]);
        $check = app(DatabaseUpgradeCheck::class);
        $before = $check->capture();
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => $new]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Business data verification failed for clients');
        $check->verifyData($before, $beforeWrite);
    }
}
