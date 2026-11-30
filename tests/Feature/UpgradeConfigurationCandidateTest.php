<?php

namespace Tests\Feature;

use App\Services\Logic\ConfigOptions;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class UpgradeConfigurationCandidateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::unprepared(<<<'SQL'
            CREATE TABLE options (id INTEGER PRIMARY KEY);
            CREATE TABLE configuration (setting TEXT PRIMARY KEY, value TEXT);
            CREATE TABLE clients (id INTEGER PRIMARY KEY, username TEXT, currency INTEGER, status INTEGER DEFAULT 1);
            CREATE TABLE currencies (id INTEGER PRIMARY KEY, code TEXT, prefix TEXT, suffix TEXT, "default" INTEGER DEFAULT 0);
            CREATE TABLE host (id INTEGER PRIMARY KEY, uid INTEGER, productid INTEGER, billingcycle TEXT, domainstatus TEXT, flag INTEGER DEFAULT 0);
            CREATE TABLE products (id INTEGER PRIMARY KEY, config_options_upgrade INTEGER DEFAULT 1, api_type TEXT DEFAULT 'normal',
                upstream_price_type TEXT DEFAULT '', upstream_price_value NUMERIC DEFAULT 0);
            CREATE TABLE product_upgrade_products (product_id INTEGER);
            CREATE TABLE product_config_groups (id INTEGER PRIMARY KEY, name TEXT DEFAULT '', description TEXT DEFAULT '');
            CREATE TABLE product_config_links (pid INTEGER, gid INTEGER);
            CREATE TABLE product_config_options (id INTEGER PRIMARY KEY, gid INTEGER DEFAULT 1, option_type INTEGER, option_name TEXT,
                hidden INTEGER DEFAULT 0, upgrade INTEGER DEFAULT 1, "order" INTEGER DEFAULT 0, linkage_pid INTEGER DEFAULT 0,
                linkage_top_pid INTEGER DEFAULT 0, qty_minimum INTEGER DEFAULT 0, qty_maximum INTEGER DEFAULT 80,
                is_discount INTEGER DEFAULT 0, upstream_id INTEGER DEFAULT 0, auto INTEGER DEFAULT 0, notes TEXT DEFAULT '',
                qty_stage INTEGER DEFAULT 1, unit TEXT DEFAULT 'GB');
            CREATE TABLE product_config_options_sub (id INTEGER PRIMARY KEY, config_id INTEGER, option_name TEXT,
                qty_minimum INTEGER DEFAULT 0, qty_maximum INTEGER DEFAULT 80, hidden INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0,
                linkage_level TEXT DEFAULT '', linkage_top_pid INTEGER DEFAULT 0, linkage_pid INTEGER DEFAULT 0);
            CREATE TABLE product_config_options_links (id INTEGER PRIMARY KEY, config_id INTEGER, relation TEXT, sub_id TEXT, type TEXT, relation_id INTEGER);
            CREATE TABLE host_config_options (relid INTEGER, configid INTEGER, optionid INTEGER, qty INTEGER);
            CREATE TABLE pricing (id INTEGER PRIMARY KEY, type TEXT, relid INTEGER, currency INTEGER, monthly NUMERIC, msetupfee NUMERIC,
                onetime NUMERIC DEFAULT -1, osetupfee NUMERIC DEFAULT 0, ontrial NUMERIC DEFAULT -1, ontrialfee NUMERIC DEFAULT 0);
            SQL);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture-upgrade-cookie']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Fixture client', 'currency' => 1],
            ['id' => 8, 'username' => 'Other client', 'currency' => 1],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => ' USD', 'default' => 0],
        ]);
        DB::table('products')->insert(['id' => 10]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 10, 'billingcycle' => 'monthly', 'domainstatus' => 'Active',
        ]);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 10, 'gid' => 1]);

        $key = str_repeat('config-upgrade-candidate-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Fixture client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    public static function candidateRoutes(): array
    {
        return [
            'Home' => ['/upgrade/index/41'],
            'OpenAPI hosts' => ['/openapi/hosts/41/actions/upgradeconfig'],
            'OpenAPI products' => ['/openapi/products/41/actions/upgradeconfig'],
            'v1 hosts' => ['/v1/hosts/41/actions/upgradeconfig'],
            'v1 products' => ['/v1/products/41/actions/upgradeconfig'],
        ];
    }

    #[DataProvider('candidateRoutes')]
    public function test_candidates_use_the_requested_currency_and_exclude_unpriced_choices(string $route): void
    {
        $this->addOption(11, 1, 101);
        $this->addSuboption(11, 101, 2, 10);
        $this->addSuboption(11, 102, 1, 20);
        $this->addSuboption(11, 103, 2, 30);

        $snapshot = DB::table('host_config_options')->get()->all();
        $response = $this->getJson($route.'?currencyid=2')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.pid', 10)
            ->assertJsonPath('data.currency.id', 2)
            ->assertJsonPath('data.host.0.subid', 101)
            ->assertJsonPath('data.host.0.fee', 10)
            ->assertJsonPath('data.host.0.setupfee', 4)
            ->assertJsonPath('data.links', []);
        $this->assertSame([101, 103], array_column($response->json('data.host.0.sub'), 'id'));
        $response->assertJsonPath('data.host.0.sub.1.show_pricing', 'Tier 103 $30 USD');
        $this->assertEquals($snapshot, DB::table('host_config_options')->get()->all());
    }

    #[DataProvider('candidateRoutes')]
    public function test_percent_projection_uses_correct_amounts_in_all_aliases(string $route): void
    {
        DB::table('products')->where('id', 10)->update([
            'api_type' => 'zjmf_api', 'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
        ]);
        $this->addOption(11, 1, 101);
        $this->addSuboption(11, 101, 2, 10);
        $this->addSuboption(11, 102, 2, 20);

        $this->getJson($route.'?currencyid=2')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.currency.id', 2)
            ->assertJsonPath('data.host.0.fee', 15)
            ->assertJsonPath('data.host.0.setupfee', 6)
            ->assertJsonPath('data.host.0.sub.0.pricing', 15)
            ->assertJsonPath('data.host.0.sub.1.pricing', 30);
    }

    public function test_config_loaders_scale_price_columns_without_mutating_pricing_metadata(): void
    {
        DB::table('products')->where('id', 10)->update([
            'api_type' => 'zjmf_api', 'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
        ]);
        $this->addOption(11, 1, 101);
        $this->addSuboption(11, 101, 2, 10);
        DB::table('pricing')->where('id', 101)->update(['osetupfee' => 1, 'ontrial' => 3, 'ontrialfee' => 2]);
        $configOptions = new ConfigOptions();

        foreach (['getConfigInfo', 'openAPIconfig'] as $method) {
            $pricing = $configOptions->{$method}(10)[0]['sub'][0]['pricing'][0];
            $this->assertEquals([
                'id' => 101, 'type' => 'configoptions', 'relid' => 101, 'currency' => 2,
                'monthly' => 15, 'msetupfee' => 6, 'onetime' => -1, 'osetupfee' => 1.5,
                'ontrial' => 4.5, 'ontrialfee' => 3,
            ], $pricing);
        }

        DB::table('products')->where('id', 10)->update(['upstream_price_value' => 0]);
        $pricing = $configOptions->getConfigInfo(10)[0]['sub'][0]['pricing'][0];
        $this->assertSame(-1, $pricing['onetime']);
        $this->assertSame(0.0, $pricing['monthly']);
        $this->assertDatabaseHas('pricing', ['id' => 101, 'relid' => 101, 'currency' => 2, 'monthly' => 10, 'msetupfee' => 4]);
    }

    public function test_config_catalog_batches_suboptions_and_prices_without_changing_first_toggle_choice(): void
    {
        $this->addOption(11, 3, 101);
        $this->addSuboption(11, 101, 1, 5);
        $this->addSuboption(11, 102, 1, 6);
        $this->addSuboption(11, 103, 1, 7);
        DB::table('product_config_options_sub')->where('id', 101)->update(['hidden' => 1]);
        DB::table('pricing')->where('relid', 102)->delete();

        $this->addOption(12, 1, 121);
        $this->addSuboption(12, 121, 2, 10);
        $this->addSuboption(12, 122, 1, 20);
        $this->addSuboption(12, 123, 1, 30);
        DB::table('product_config_options_sub')->where('id', 121)->update(['sort_order' => 1]);
        DB::table('product_config_options_sub')->where('id', 123)->update(['hidden' => 1]);
        DB::table('pricing')->insert([
            'id' => 124, 'type' => 'configoptions', 'relid' => 122, 'currency' => 2, 'monthly' => 40, 'msetupfee' => 4,
        ]);

        foreach (range(13, 30) as $optionId) {
            $this->addOption($optionId, 1, $optionId * 10);
            $this->addSuboption($optionId, $optionId * 10, 1, $optionId);
        }

        $configOptions = new ConfigOptions();
        DB::enableQueryLog();
        try {
            $public = $configOptions->getConfigInfo(10);
            $publicQueries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $admin = $configOptions->getConfigInfo(10, true);

        $this->assertSame(range(11, 30), array_column($public, 'id'));
        $this->assertArrayNotHasKey('sub', $public[0]);
        $this->assertSame([101], array_column($admin[0]['sub'], 'id'));
        $this->assertSame([122, 121], array_column($public[1]['sub'], 'id'));
        $this->assertSame([122, 123, 121], array_column($admin[1]['sub'], 'id'));
        $this->assertSame([1, 2], array_column($public[1]['sub'][0]['pricing'], 'currency'));
        $this->assertSame([], $configOptions->getConfigInfo(999));
        $this->assertCount(4, $publicQueries);
    }

    #[DataProvider('candidateRoutes')]
    public function test_types_14_and_19_keep_the_current_and_larger_tiers_only(string $route): void
    {
        $this->addOption(11, 14, 102, 25);
        $this->addOption(12, 19, 105, 26);
        foreach ([11 => 101, 12 => 104] as $configId => $firstId) {
            $this->addSuboption($configId, $firstId, 1, 10, 0, 19);
            $this->addSuboption($configId, $firstId + 1, 1, 20, 20, 39);
            $this->addSuboption($configId, $firstId + 2, 1, 30, 40, 60);
        }

        $data = $this->getJson($route.'?currencyid=1')->assertOk()->assertJsonPath('status', 200)->json('data.host');
        $byId = array_column($data, null, 'id');
        $this->assertSame([102, 103], array_column($byId[11]['sub'], 'id'));
        $this->assertSame([25, 40], array_column($byId[11]['sub'], 'qty_minimum'));
        $this->assertSame([105, 106], array_column($byId[12]['sub'], 'id'));
        $this->assertSame([26, 40], array_column($byId[12]['sub'], 'qty_minimum'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_home_and_openapi_share_eligibility_and_keep_linkage_payloads(): void
    {
        $this->addOption(11, 1, 101);
        $this->addOption(12, 1, 104);
        $this->addOption(13, 1, 106);
        $this->addOption(14, 1, null);
        foreach ([101 => 11, 102 => 11, 103 => 11, 104 => 12, 105 => 12, 106 => 13, 107 => 13, 108 => 14, 109 => 14] as $subId => $configId) {
            $this->addSuboption($configId, $subId, 1, 10);
        }
        DB::table('product_config_options_sub')->where('id', 103)->update(['hidden' => 1]);
        DB::table('product_config_options')->where('id', 12)->update(['hidden' => 1]);
        DB::table('product_config_options')->where('id', 13)->update(['upgrade' => 0]);
        DB::table('product_config_options_links')->insert([
            ['id' => 1, 'config_id' => 12, 'relation' => 'seq', 'sub_id' => '[104]', 'type' => 'condition', 'relation_id' => 0],
            ['id' => 2, 'config_id' => 11, 'relation' => 'seq', 'sub_id' => '[101]', 'type' => 'result', 'relation_id' => 1],
        ]);

        $path = '/v1/products/41/actions/upgradeconfig?currencyid=1';
        $homePath = '/upgrade/index/41?currencyid=1';
        $home = $this->getJson($homePath)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonStructure(['is_aff', 'data' => ['host_config_options', 'links']])->json('data');
        $api = $this->getJson($path)->assertOk()->assertJsonPath('status', 200)->assertJsonMissingPath('is_aff')->json('data');
        $this->assertSame($home, $api);
        $this->assertSame([11], array_column($home['host'], 'id'));
        $this->assertSame([101, 102], array_column($home['host'][0]['sub'], 'id'));
        $this->assertSame([104], $home['links'][0]['sub_id']);
        $this->assertSame([101], $home['links'][0]['result'][0]['sub_id']);
        $this->assertSame([['configid' => 12, 'optionid' => 104, 'qty' => 0]], array_values($home['host_config_options']));

        DB::table('products')->where('id', 10)->update(['config_options_upgrade' => 0]);
        foreach ([$homePath, $path] as $endpoint) {
            $this->getJson($endpoint)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '产品未开启配置项升级');
        }
        DB::table('products')->where('id', 10)->update(['config_options_upgrade' => 1]);
        DB::table('host')->where('id', 41)->update(['domainstatus' => 'Suspended']);
        foreach ([$homePath, $path] as $endpoint) {
            $this->getJson($endpoint)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '产品未激活');
        }
        DB::table('host')->where('id', 41)->update(['domainstatus' => 'Active']);
        DB::table('host')->where('id', 41)->update(['uid' => 8]);
        foreach ([$homePath, $path] as $endpoint) {
            $this->getJson($endpoint)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '产品未激活');
        }
    }

    public function test_linkage_tree_follows_the_stored_root_selection_in_all_aliases(): void
    {
        $this->addOption(21, 20, 201);
        $this->addOption(22, 20, 211);
        $this->addOption(23, 20, 221);
        DB::table('product_config_options')->whereIn('id', [22, 23])->update(['linkage_pid' => 21, 'linkage_top_pid' => 21]);
        foreach ([201 => 21, 202 => 21, 211 => 22, 212 => 22, 221 => 23, 222 => 23] as $subId => $configId) {
            $this->addSuboption($configId, $subId, 1, 10);
        }
        DB::table('product_config_options_sub')->where('id', 201)->update(['linkage_level' => '0-201']);
        DB::table('product_config_options_sub')->where('id', 202)->update(['linkage_level' => '0-202']);
        DB::table('product_config_options_sub')->whereIn('id', [211, 212])->update(['linkage_pid' => 201, 'linkage_top_pid' => 201]);
        DB::table('product_config_options_sub')->whereIn('id', [221, 222])->update(['linkage_pid' => 202, 'linkage_top_pid' => 202]);
        DB::table('product_config_options_sub')->where('id', 211)->update(['linkage_level' => '0-201-211']);
        DB::table('product_config_options_sub')->where('id', 221)->update(['linkage_level' => '0-202-221']);

        foreach (self::candidateRoutes() as [$route]) {
            $data = $this->getJson($route.'?sub_id=202')->assertOk()->assertJsonPath('status', 200)->json('data.host');
            $this->assertSame([21], array_column($data, 'id'));
            $this->assertSame(201, (int) $data[0]['checkSubId']);
            $this->assertSame([22], array_column($data[0]['son'], 'id'));
            $this->assertSame(211, (int) $data[0]['son'][0]['checkSubId']);
        }
    }

    private function addOption(int $id, int $type, ?int $selected, int $quantity = 0): void
    {
        DB::table('product_config_options')->insert(['id' => $id, 'option_type' => $type, 'option_name' => 'option|Option '.$id]);
        if ($selected !== null) {
            DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $id, 'optionid' => $selected, 'qty' => $quantity]);
        }
    }

    private function addSuboption(int $configId, int $id, int $currency, int $amount, int $min = 0, int $max = 80): void
    {
        DB::table('product_config_options_sub')->insert([
            'id' => $id, 'config_id' => $configId, 'option_name' => $id.'|Tier '.$id, 'qty_minimum' => $min, 'qty_maximum' => $max,
        ]);
        DB::table('pricing')->insert([
            'id' => $id, 'type' => 'configoptions', 'relid' => $id, 'currency' => $currency, 'monthly' => $amount, 'msetupfee' => 4,
        ]);
    }
}
