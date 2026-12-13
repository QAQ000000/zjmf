<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostOptionalJsonTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'products', 'product_groups',
            'nav_group', 'menu_active', 'menus', 'nav', 'host', 'orders', 'invoices', 'promo_code', 'plugin', 'customfields',
            'customfieldsvalues', 'product_upgrade_products', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'host_config_options', 'pricing', 'servers',
            'downloads', 'product_downloads', 'cancel_reason', 'cancel_requests',
            'activity_log', 'admin_log', 'api_resource_log', 'dcim_buy_record', 'dcim_servers', 'role_user',
            'user', 'user_token', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'optional-host-json'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('products')->insert([
            'id' => 21, 'api_type' => 'normal', 'type' => 'dcim', 'name' => 'Fixture server',
            'gid' => 1, 'password' => '{}', 'pay_method' => 'prepayment', 'pay_type' => '{"pay_type":"recurring"}',
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture group']);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Fixture group']);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => '[{"id":0,"templatePage":"service","relid":"21"}]']);
        DB::table('nav')->insert(['id' => 0, 'url' => 'service', 'nav_type' => 2, 'plugin' => '']);
        DB::table('servers')->insert(['id' => 3, 'server_type' => 'dcim']);
        DB::table('orders')->insert(['id' => 31, 'uid' => 7, 'invoiceid' => 32, 'create_time' => 1700000000]);
        DB::table('invoices')->insert(['id' => 32, 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 31, 'domainstatus' => 'Pending',
            'billingcycle' => 'onetime', 'domain' => 'optional-json.example.test', 'serverid' => 3,
            'username' => 'fixture-owner', 'password' => cmf_encrypt('fixture-password'), 'dcim_area' => 7, 'dcim_os' => 9,
        ]);
        $this->withoutExceptionHandling();
    }

    public static function invalidConfigurations(): array
    {
        return [
            'no server configuration row' => [null],
            'JSON null' => ['null'],
            'malformed JSON' => ['{'],
            'scalar JSON' => ['"scalar"'],
            'non-array OS sections' => ['{"os":"invalid","group":"invalid"}'],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function test_host_details_return_empty_optional_sections_for_missing_or_invalid_json(?string $json): void
    {
        if ($json !== null) {
            DB::table('dcim_servers')->insert([
                'serverid' => 3, 'auth' => $json[0] === '{' && $json !== '{' ? 'null' : $json,
                'area' => $json, 'os' => $json,
            ]);
        }
        foreach (['details', 'header', 'dedicatedserver'] as $route) {
            $this->getJson('/host/'.$route.'?host_id=11', $this->authorization())->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.dcim.auth', [])->assertJsonPath('data.dcim.os_group', [])
                ->assertJsonPath('data.dcim.os', [])->assertJsonPath('data.dcim.area_code', '')
                ->assertJsonPath('data.dcim.area_name', '')->assertJsonPath('data.dcim.svg', '')
                ->assertJsonPath('data.host_data.password', 'fixture-password');
        }
    }

    #[DataProvider('invalidConfigurations')]
    public function test_host_list_area_search_accepts_optional_json_in_both_home_and_openapi(?string $json): void
    {
        if ($json !== null) {
            DB::table('dcim_servers')->insert(['serverid' => 3, 'area' => $json, 'auth' => 'null']);
        }
        foreach (['/host/list', '/openapi/products/cates/0'] as $route) {
            $this->getJson($route.'?dcim_area=East', $this->authorization())->assertOk()
                ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.list')
                ->assertJsonPath('data.list.0.id', 11);
        }
    }

    public function test_valid_dcim_mapping_keeps_auth_area_os_and_host_fields(): void
    {
        $groups = [['id' => 1, 'name' => 'Linux', 'svg' => 3]];
        $os = [['id' => 9, 'os_name' => 'Ubuntu 22', 'ostype' => 0, 'port' => 22, 'group_id' => 1]];
        DB::table('dcim_servers')->insert([
            'serverid' => 3, 'auth' => '{"on":"on"}', 'area' => '[{"id":7,"area":"east","name":"East"}]',
            'os' => json_encode(['group' => $groups, 'os' => $os]),
        ]);
        foreach (['details', 'header', 'dedicatedserver'] as $route) {
            $this->getJson('/host/'.$route.'?host_id=11', $this->authorization())->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.dcim.auth', ['on' => 'on'])->assertJsonPath('data.dcim.os_group', $groups)
                ->assertJsonPath('data.dcim.os', $os)->assertJsonPath('data.dcim.area_code', 'east')
                ->assertJsonPath('data.dcim.area_name', 'East')->assertJsonPath('data.dcim.svg', 3)
                ->assertJsonPath('data.host_data.os_osname', 'Ubuntu 22')->assertJsonPath('data.host_data.password', 'fixture-password');
        }
        $this->getJson('/openapi/products/cates/0?dcim_area=East', $this->authorization())->assertOk()
            ->assertJsonPath('data.list.0.area_code', 'east')->assertJsonPath('data.list.0.auth', ['on' => 'on']);
    }

    public function test_home_host_list_matches_the_area_id_for_each_server(): void
    {
        DB::table('dcim_servers')->insert([
            ['serverid' => 3, 'area' => '[{"id":7,"area":"east","name":"East"}]'],
            ['serverid' => 4, 'area' => '[{"id":8,"area":"east","name":"East"}]'],
        ]);
        $host = ['uid' => 7, 'productid' => 21, 'orderid' => 31, 'domainstatus' => 'Pending', 'billingcycle' => 'onetime'];
        DB::table('host')->insert([
            ['id' => 12, 'serverid' => 4, 'dcim_area' => 8] + $host,
            ['id' => 13, 'serverid' => 4, 'dcim_area' => 7] + $host,
            ['id' => 14, 'serverid' => 3, 'dcim_area' => 8] + $host,
            ['id' => 15, 'serverid' => 4, 'dcim_area' => 8, 'uid' => 99] + $host,
        ]);

        $this->getJson('/host/list?dcim_area=East&sort=asc', $this->authorization())->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.sum', 2)->assertJsonCount(2, 'data.list')
            ->assertJsonPath('data.list.0.id', 11)->assertJsonPath('data.list.1.id', 12);
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Fixture client'])];
    }
}
