<?php

namespace Tests\Feature;

use App\Services\Logic\ConfigOptions;
use App\Services\Logic\PaymentGateways;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OperationalTablePrefixTest extends TestCase
{
    use ProductEditDatabase;

    public function test_host_configuration_update_uses_the_active_connection_prefix(): void
    {
        $this->usePrefixFor(['host', 'products', 'host_config_options', 'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub']);
        DB::table('host')->insert(['id' => 4, 'productid' => 7]);
        DB::table('products')->insert(['id' => 7]);
        DB::table('product_config_groups')->insert(['id' => 20]);
        DB::table('product_config_links')->insert(['pid' => 7, 'gid' => 20]);
        DB::table('product_config_options')->insert(['id' => 8, 'gid' => 20, 'option_type' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 9, 'config_id' => 8]);

        $this->assertSame(200, (new ConfigOptions())->updateConfig(4, [8 => 9])['status']);
        $this->assertDatabaseHas('host_config_options', ['relid' => 4, 'configid' => 8, 'optionid' => 9]);
    }

    public function test_admin_preferences_read_columns_from_the_current_connection(): void
    {
        $this->usePrefixFor(['configuration', 'user', 'user_token', 'role_user', 'user_tastes']);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        Schema::table('user_tastes', static fn (Blueprint $table) => $table->string('fixture_taste')->default(''));
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture_admin_tastes']);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/tastes/editUserTanstes', ['fixture_taste' => 'compact', 'uid' => 25])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('user_tastes', ['uid' => 1, 'fixture_taste' => 'compact']);
    }

    public function test_legacy_gateway_settings_use_the_active_connection_prefix(): void
    {
        $this->usePrefixFor(['payment_gateways']);
        DB::table('payment_gateways')->insert([
            ['gateway' => 'Fixture', 'setting' => 'visible', 'value' => 'on'],
            ['gateway' => 'Fixture', 'setting' => 'name', 'value' => 'Fixture gateway'],
        ]);

        $this->assertSame([['gateway' => 'Fixture', 'name' => 'Fixture gateway']], (new PaymentGateways())->getActiveGatewayArr());
    }

    private function usePrefixFor(array $tables): void
    {
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            DB::statement('ALTER TABLE `'.$table.'` RENAME TO `fixture_'.$table.'`');
        }
        DB::connection()->setTablePrefix('fixture_');
    }
}
