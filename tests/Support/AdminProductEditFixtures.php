<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait AdminProductEditFixtures
{
    use ProductEditDatabase;

    protected function setUpAdminProductEdit(): void
    {
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->createProductEditTables([
            'option', 'configuration', 'user', 'role', 'role_user', 'auth_rule', 'auth_access', 'user_token',
            'activity_log', 'admin_log', 'menu_active', 'menus', 'nav', 'products', 'product_groups',
            'product_upgrade_products', 'customfields', 'product_config_groups',
            'product_config_links', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'affiliates_products_setting', 'pricing', 'currencies',
            'server_groups', 'zjmf_finance_api', 'downloads', 'downloadcats', 'product_downloads',
            'client_groups', 'user_product_bates', 'user_products',
        ]);
        // The edit page uses MySQL CONCAT on configuration group labels.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('concat', static fn (...$parts) => in_array(null, $parts, true) ? null : implode('', $parts));
        }
        if (!Schema::hasColumn('products', 'resource_pid')) {
            Schema::table('products', static fn (Blueprint $table) => $table->unsignedInteger('resource_pid')->default(0));
        }

        DB::table('user')->insert(['id' => 1, 'user_login' => 'Product Editor', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'product_editor_fixture'],
            ['setting' => 'affiliate_enabled', 'value' => '1'],
        ]);
        DB::table('product_groups')->insert([
            'id' => 2, 'gid' => 1, 'name' => 'Group', 'headline' => '', 'tagline' => '',
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1],
            ['id' => 2, 'code' => 'USD', 'default' => 0, 'rate' => 7],
        ]);
        DB::table('nav')->insert([
            ['id' => 3, 'name' => 'Before', 'pid' => 0, 'nav_type' => 2, 'menu_type' => 1, 'menuid' => 1, 'relid' => '4', 'plugin' => ''],
            ['id' => 5, 'name' => 'After', 'pid' => 0, 'nav_type' => 2, 'menu_type' => 1, 'menuid' => 1, 'relid' => '6', 'plugin' => ''],
            ['id' => 7, 'name' => 'Page', 'pid' => 0, 'nav_type' => 1, 'menu_type' => 1, 'menuid' => 1, 'relid' => '', 'plugin' => ''],
        ]);
        DB::table('menus')->insert([
            'id' => 1, 'name' => 'Client menu',
            'nav_list' => json_encode([
                ['id' => 3, 'name' => 'Before', 'pid' => 0, 'nav_type' => 2, 'menu_type' => 1, 'relid' => '4'],
                ['id' => 5, 'name' => 'After', 'pid' => 0, 'nav_type' => 2, 'menu_type' => 1, 'relid' => '6'],
                ['id' => 7, 'name' => 'Page', 'pid' => 0, 'nav_type' => 1, 'menu_type' => 1, 'relid' => ''],
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);

    }

    protected function asProductEditor(): static
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }

    protected function seedEditProduct(int $id = 4, int $resourcePid = 0, array $overrides = []): void
    {
        DB::table('products')->insert(array_replace([
            'id' => $id,
            'name' => 'Original',
            'type' => 'other',
            'gid' => 2,
            'resource_pid' => $resourcePid,
            'api_type' => 'normal',
            'pay_method' => 'prepayment',
            'host' => '{}',
            'password' => '{}',
            'pay_type' => json_encode([
                'pay_type' => 'free', 'pay_hour_cycle' => 720, 'pay_day_cycle' => 30,
                'pay_ontrial_status' => 0, 'pay_ontrial_cycle' => 0, 'pay_ontrial_num' => 1,
                'pay_ontrial_condition' => [], 'pay_ontrial_cycle_type' => 'day',
                'pay_ontrial_num_rule' => 0, 'clientscount_rule' => 0,
            ], JSON_THROW_ON_ERROR),
        ], $overrides));
    }

    protected function editProductPayload(array $overrides = []): array
    {
        return array_replace([
            'id' => 4, 'name' => 'Edited', 'type' => 'other', 'gid' => 2, 'api_type' => 'normal',
            'pay_type' => 'free', 'pay_method' => 'prepayment', 'groupid' => 3, 'ptype' => 5,
            'qty' => 0, 'rate' => 1, 'upper_reaches_id' => 0, 'upstream_pid' => 0, 'server_group' => 0,
            'auto_terminate_days' => 0, 'auto_terminate_email' => 0, 'recurring_cycles' => 0,
            'upgrade_email' => 0, 'config_options_upgrade' => 0, 'affiliate_pay_amount' => 0,
            'is_domain' => 0, 'is_truename' => 0, 'is_bind_phone' => 0, 'clientscount' => 0,
            'description' => '', 'welcome_email' => 0, 'product_shopping_url' => '',
            'product_group_url' => '', 'auto_setup' => 'payment', 'server_type' => '',
            'affiliate_pay_type' => 'default', 'pay_ontrial_cycle_type' => 'day',
            'pay_ontrial_num_rule' => 0, 'clientscount_rule' => 0,
            'currency' => [], 'upgradepackages' => [], 'customfieldname' => [], 'configoptionlinks' => [],
            'packageconfigoption' => array_fill(1, 24, ''),
        ], $overrides);
    }

    protected function productPricePayload(array $overrides = []): array
    {
        $pricing = [];
        foreach (config('price_type') as [$cycle, $fee]) {
            $pricing[$cycle] = -1;
            $pricing[$fee] = 0;
        }

        return array_replace($pricing, $overrides);
    }

    protected function productMenuSnapshot(): string
    {
        return DB::table('menus')->where('id', 1)->value('nav_list');
    }
}
