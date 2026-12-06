<?php

namespace Tests\Feature;

use App\Models\SeniorConf as SeniorConfModel;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\SeniorConf;
use App\Services\Logic\Upgrade;
use App\Services\Logic\UpgradeConfigCandidates;
use App\Support\SiteDataCache;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\SeniorConfLogicBeforeBatch;
use Tests\Fixtures\SeniorConfModelBeforeBatch;
use Tests\Fixtures\UpgradeConfigCandidatesBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class SeniorConfigurationBatchQueryTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'currencies', 'products', 'host', 'host_config_options', 'pricing',
            'product_upgrade_products', 'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links']);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        DB::statement('ALTER TABLE shd_product_config_options_sub ADD KEY configid (config_id,hidden)');
        DB::statement('ALTER TABLE shd_product_config_options ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_product_config_links ADD KEY pid (pid), ADD KEY gid (gid)');
        DB::statement('ALTER TABLE shd_pricing ADD KEY catalogue_price (type,relid,currency)');
        DB::statement('ALTER TABLE shd_host_config_options ADD KEY relid (relid)');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'senior-batch-test']);
        DB::table('clients')->insert([['id' => 7, 'username' => 'Rule owner', 'currency' => 1, 'status' => 1], ['id' => 8, 'username' => 'Other', 'currency' => 1, 'status' => 1]]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元']);
        DB::table('products')->insert(['id' => 10, 'name' => 'Configuration', 'api_type' => 'normal', 'config_options_upgrade' => 1]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 10, 'billingcycle' => 'monthly', 'domainstatus' => 'Active']);
        DB::table('product_config_groups')->insert(['id' => 1, 'name' => 'Group']);
        DB::table('product_config_links')->insert(['pid' => 10, 'gid' => 1]);
        config(['zjmf.jwt_key' => str_repeat('senior-batch-test', 3)]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Rule owner'], 'nbf' => time() - 10, 'exp' => time() + 600,
            'ip' => '127.0.0.1'], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*(?:\(\s*)*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_model_service_and_reference_queries_are_bounded_for_one_twenty_and_one_hundred_rules(string $engine): void
    {
        $this->engine($engine);
        $model = new SeniorConfModel;
        $oldModel = new SeniorConfModelBeforeBatch;
        $service = new SeniorConf;
        $oldService = new SeniorConfLogicBeforeBatch;
        $conf = [];
        foreach (range(1, 100) as $offset) {
            $this->rule($offset);
            $conf[$offset * 2] = $offset * 20;
            $conf[$offset * 2 + 1] = $offset * 20 + 2;
        }
        foreach ([1, 20, 100] as $size) {
            DB::table('product_config_options')->update(['hidden' => 1]);
            DB::table('product_config_options')->where('id', '<=', $size * 2 + 1)->update(['hidden' => 0]);
            foreach (['getProductUseConfLinksList' => 'forward', 'getProductUseConfLinksListExchange' => 'exchange'] as $method => $label) {
                [$actual, $queries] = $this->read(fn () => $model->$method(10));
                [$before, $oldQueries] = $this->read(fn () => $oldModel->$method(10));
                $this->assertSame($before, $actual);
                $this->assertCount(3, $queries);
                $this->assertCount(2 + $size, $oldQueries);
                fwrite(STDERR, "senior $engine $label n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
            }
            [$actual, $queries] = $this->read(fn () => $service->checkConf(10, $conf));
            [$before, $oldQueries] = $this->read(fn () => $oldService->checkConf(10, $conf));
            $this->assertSame($before, $actual);
            $this->assertNull($actual);
            $this->assertCount(5, $queries);
            $this->assertCount(2 + 5 * $size, $oldQueries);
            fwrite(STDERR, "senior $engine checkConf n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
            $data = $oldData = [20, 22, 23, 22];
            [$actual, $queries] = $this->read(function () use ($service, $conf, &$data) {
                return $service->aloneCheckConf(10, $conf, 3, $data);
            });
            [$before, $oldQueries] = $this->read(function () use ($oldService, $conf, &$oldData) {
                return $oldService->aloneCheckConf(10, $conf, 3, $oldData);
            });
            $this->assertSame($before, $actual);
            $this->assertSame($oldData, $data);
            $this->assertSame([22], $data);
            $this->assertCount(6, $queries);
            $this->assertCount(4 + 2 * $size, $oldQueries);
            fwrite(STDERR, "senior $engine aloneCheckConf n=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
        }
    }

    #[DataProvider('engines')]
    public function test_rule_payload_order_native_name_comparisons_first_result_and_reference_mutations_match_old_code(string $engine): void
    {
        $this->engine($engine);
        $this->rule(1);
        $this->rule(2);
        $this->rule(3);
        DB::table('product_config_options')->where('id', 2)->update(['option_name' => 'x|CPU']);
        DB::table('product_config_options_sub')->where('id', 20)->update(['option_name' => 'one|1 核']);
        DB::table('product_config_options_sub')->where('id', 21)->update(['option_name' => 'two|2 核']);
        $sub = $this->discrete(['21suffix', '20', '2.1e1', '21.5', 999]);
        DB::table('product_config_options_links')->where('id', 10)->update(['sub_id' => $sub]);
        // Opposite primary-key and insertion order, duplicate config conditions, and ignored non-result rows.
        foreach ([103, 102, 101] as $id) {
            DB::table('product_config_options_links')->insert(['id' => $id, 'config_id' => 3, 'relation_id' => 10,
                'type' => $id === 102 ? 'condition' : 'result', 'relation' => 'sneq', 'sub_id' => $this->discrete([23])]);
        }
        DB::table('product_config_options_links')->insert(['id' => 100, 'config_id' => 2, 'relation_id' => 0,
            'type' => 'condition', 'relation' => 'seq', 'sub_id' => $this->discrete([20])]);
        DB::table('product_config_options_links')->insert(['id' => 104, 'config_id' => 3, 'relation_id' => 100,
            'type' => 'result', 'relation' => 'seq', 'sub_id' => $this->discrete([22])]);
        DB::table('product_config_options_links')->where('id', 30)->delete();
        DB::table('product_config_options_links')->insert(['id' => 300, 'config_id' => 6, 'relation_id' => 0,
            'type' => 'condition', 'relation' => 'seq', 'sub_id' => 'null']);
        $model = new SeniorConfModel;
        $oldModel = new SeniorConfModelBeforeBatch;
        foreach (['getProductUseConfLinksList', 'getProductUseConfLinksListExchange'] as $method) {
            $this->assertSame($oldModel->$method(10), $model->$method(10));
        }
        foreach (['getProductUseConfLinksMap', 'getProductUseConfLinksMapExchange'] as $method) {
            foreach (['2,3', ['2suffix', 3], [], null] as $ids) {
                $this->assertSame($oldModel->$method($ids), $model->$method($ids));
            }
        }
        // Keep malformed/null payloads model-visible; only valid rules are reached by this check.
        DB::table('product_config_options')->where('id', 6)->update(['hidden' => 1]);
        DB::table('product_config_options_links')->whereIn('id', [31, 300])->delete();
        $conf = [2 => 20, 3 => 23, 4 => 40, 5 => 42, 6 => 60, 7 => 62];
        [$actual] = $this->read(fn () => (new SeniorConf)->checkConf(10, $conf));
        [$before] = $this->read(fn () => (new SeniorConfLogicBeforeBatch)->checkConf(10, $conf));
        $this->assertSame($before, $actual);
        $this->assertIsString($actual);
        $this->assertStringContainsString('【CPU】在1 核,2 核', $actual);
        foreach ([2, 3, null] as $id) {
            foreach ([[20, 21, 22, 23, 23], []] as $allowed) {
                $data = $oldData = $allowed;
                $actual = (new SeniorConf)->aloneCheckConf(10, $conf, $id, $data);
                $before = (new SeniorConfLogicBeforeBatch)->aloneCheckConf(10, $conf, $id, $oldData);
                $this->assertSame($before, $actual);
                $this->assertSame($oldData, $data);
            }
        }
    }

    public function test_short_circuit_unused_malformed_results_empty_products_and_later_calls_remain_compatible(): void
    {
        $this->rule(1);
        DB::table('product_config_options_links')->where('id', 11)->update(['sub_id' => 'null']);
        $conf = [2 => 999, 3 => 22];
        $service = new SeniorConf;
        $old = new SeniorConfLogicBeforeBatch;
        $this->assertSame($old->checkConf(10, $conf), $service->checkConf(10, $conf));
        foreach ([null, [], ['qty_minimum' => null, 'qty_maximum' => null]] as $value) {
            DB::table('product_config_options_links')->where('id', 11)->update(['sub_id' => json_encode([22 => $value])]);
            $this->assertSame($old->checkConf(10, $conf), $service->checkConf(10, $conf));
        }
        $this->assertFalse($service->checkConf(999, []));
        $data = ['untouched'];
        $this->assertFalse($service->aloneCheckConf(999, [], 2, $data));
        $this->assertSame(['untouched'], $data);
        DB::table('product_config_options_links')->where('id', 11)->update(['sub_id' => $this->discrete([22])]);
        $this->assertNull($service->checkConf(10, [2 => 20, 3 => 22]));
        DB::table('product_config_options_sub')->where('id', 20)->update(['option_name' => 'Fresh label']);
        $this->assertSame($old->checkConf(10, [2 => 20, 3 => 999]), $service->checkConf(10, [2 => 20, 3 => 999]));
    }

    #[DataProvider('engines')]
    public function test_mixed_small_and_large_suboption_sets_keep_the_native_per_condition_name_order(string $engine): void
    {
        $this->engine($engine);
        $this->rule(1);
        $this->rule(2);
        foreach (array_reverse(range(100, 199)) as $id) {
            DB::table('product_config_options_sub')->insert(['id' => $id, 'config_id' => 2, 'option_name' => 'native|Name '.$id]);
        }
        DB::table('product_config_options_links')->where('id', 10)->update(['sub_id' => $this->discrete([199, 101])]);
        DB::table('product_config_options_links')->where('id', 20)->update(['sub_id' => json_encode(array_fill_keys(range(100, 199), []))]);
        $conf = [2 => 101, 3 => 23, 4 => 100, 5 => 42];
        [$actual] = $this->read(fn () => (new SeniorConf)->checkConf(10, $conf));
        [$before] = $this->read(fn () => (new SeniorConfLogicBeforeBatch)->checkConf(10, $conf));
        $this->assertSame($before, $actual);
        $this->assertStringContainsString('Name 101,Name 199', $actual);
    }

    public function test_quantity_and_sneq_rules_keep_boundary_boolean_and_reference_semantics(): void
    {
        $this->rule(1);
        foreach (['seq', 'sneq'] as $conditionRelation) {
            foreach (['seq', 'sneq'] as $resultRelation) {
                DB::table('product_config_options_links')->where('id', 10)->update(['relation' => $conditionRelation,
                    'sub_id' => json_encode([20 => ['qty_minimum' => 2, 'qty_maximum' => 4]])]);
                DB::table('product_config_options_links')->where('id', 11)->update(['relation' => $resultRelation,
                    'sub_id' => json_encode([22 => ['qty_minimum' => 3, 'qty_maximum' => 5]])]);
                foreach ([0, 2, 3, 4, 5, 6, null, false, '3'] as $qty) {
                    $conf = [2 => $qty, 3 => $qty];
                    $this->assertSame((new SeniorConfLogicBeforeBatch)->checkConf(10, $conf), (new SeniorConf)->checkConf(10, $conf));
                    $data = $oldData = [20, 22, '23'];
                    $this->assertSame((new SeniorConfLogicBeforeBatch)->aloneCheckConf(10, $conf, 3, $oldData),
                        (new SeniorConf)->aloneCheckConf(10, $conf, 3, $data));
                    $this->assertSame($oldData, $data);
                }
            }
        }
    }

    public function test_description_batches_bound_distinct_sets_and_reuse_duplicates_across_chunks(): void
    {
        $this->rule(1);
        $conditions = [];
        foreach (range(1, 501) as $id) {
            $conditions[] = ['config_id' => 2, 'sub_id' => [20 => [], 1000 + $id => []]];
        }
        [$actual, $queries] = $this->read(fn () => (new SeniorConfModel)->descriptionInputs($conditions));
        $this->assertCount(4, $queries); // One option read plus three batches of at most 250 native IN sets.
        $this->assertCount(501, $actual['names']);
        foreach ($actual['names'] as $names) {
            $this->assertSame(['internal|Choice 20'], $names);
        }
        foreach ($queries as $query) {
            $this->assertLessThanOrEqual(750, count($query['bindings']));
        }
        [$duplicates, $queries] = $this->read(fn () => (new SeniorConfModel)->descriptionInputs(array_fill(0, 501, $conditions[0])));
        $this->assertCount(2, $queries);
        $this->assertSame($actual['names'], $duplicates['names']);
    }

    public function test_check_conf_reuses_names_across_the_250_condition_boundary_without_shifting_indexes(): void
    {
        $conf = [];
        foreach (range(1, 151) as $offset) {
            $this->rule($offset);
            $conf[$offset * 2] = $offset > 125 ? 20 : $offset * 20;
            $conf[$offset * 2 + 1] = $offset > 125 ? 22 : $offset * 20 + 2;
            if ($offset > 125) {
                DB::table('product_config_options_links')->where('id', $offset * 10)->update(['sub_id' => $this->discrete([20])]);
                DB::table('product_config_options_links')->where('id', $offset * 10 + 1)->update(['sub_id' => $this->discrete([22])]);
            }
        }
        [$actual, $queries] = $this->read(fn () => (new SeniorConf())->checkConf(10, $conf));
        [$before, $oldQueries] = $this->read(fn () => (new SeniorConfLogicBeforeBatch())->checkConf(10, $conf));
        $this->assertSame($before, $actual);
        $this->assertNull($actual);
        $this->assertCount(5, $queries);
        $this->assertCount(757, $oldQueries);
        $conf[303] = 999;
        [$actual] = $this->read(fn () => (new SeniorConf())->checkConf(10, $conf));
        [$before] = $this->read(fn () => (new SeniorConfLogicBeforeBatch())->checkConf(10, $conf));
        $this->assertSame($before, $actual);
        $this->assertIsString($actual);
        $this->assertStringContainsString('【Option 303】在Choice 22', $actual);
    }

    #[DataProvider('engines')]
    public function test_live_home_and_openapi_candidate_pages_batch_links_and_match_complete_old_responses(string $engine): void
    {
        $this->engine($engine);
        foreach (range(1, 100) as $offset) {
            $this->rule($offset);
        }
        foreach ([1, 20, 100] as $size) {
            DB::table('product_config_options_links')->where('type', 'condition')->update(['relation_id' => 999999]);
            DB::table('product_config_options_links')->where('type', 'condition')->where('id', '<=', $size * 10)->update(['relation_id' => 0]);
            foreach (['/upgrade/index/41', '/openapi/hosts/41/actions/upgradeconfig', '/openapi/products/41/actions/upgradeconfig'] as $path) {
                [$actual, $queries] = $this->http($path);
                [$before, $oldQueries] = $this->http($path, true);
                $this->assertSame($before, $actual);
                $this->assertCount($size, $actual['data']['links']);
                $this->assertCount(2, $this->queriesFor($queries, 'product_config_options_links'));
                $this->assertCount(1 + $size, $this->queriesFor($oldQueries, 'product_config_options_links'));
                fwrite(STDERR, "senior $engine HTTP $path rules=$size SQL ".count($oldQueries).' -> '.count($queries)."\n");
            }
        }
        $new = new UpgradeConfigCandidates(app(ConfigOptions::class), app(Upgrade::class));
        $old = new UpgradeConfigCandidatesBeforeBatch(app(ConfigOptions::class), app(Upgrade::class));
        $this->assertSame($old->forHost(41, 7, 1, false), $new->forHost(41, 7, 1, false));
        $this->assertArrayNotHasKey('links', $new->forHost(41, 7, 1, false));
        // Candidate payload intentionally includes children of any type, unlike the SeniorConf model.
        DB::table('product_config_options_links')->insert(['id' => 10001, 'config_id' => 3, 'relation_id' => 10,
            'type' => 'condition', 'relation' => 'seq', 'sub_id' => 'null']);
        [$actual] = $this->http('/upgrade/index/41');
        [$before] = $this->http('/upgrade/index/41', true);
        $this->assertSame($before, $actual);
        $this->assertNull($actual['data']['links'][0]['result'][1]['sub_id']);
        DB::table('host')->where('id', 41)->update(['uid' => 8]);
        [$actual] = $this->http('/openapi/hosts/41/actions/upgradeconfig?uid=8', expectStatus: 400);
        $this->assertSame(400, $actual['status']);
    }

    private function rule(int $offset): void
    {
        $condition = $offset * 2;
        $result = $condition + 1;
        foreach ([$condition, $result] as $config) {
            DB::table('product_config_options')->insert(['id' => $config, 'gid' => 1, 'option_type' => 1,
                'option_name' => 'internal|Option '.$config, 'upgrade' => 1, 'qty_maximum' => 100]);
            foreach ([0, 1] as $choice) {
                $sub = $offset * 20 + ($config === $result ? 2 : 0) + $choice;
                DB::table('product_config_options_sub')->insert(['id' => $sub, 'config_id' => $config,
                    'option_name' => 'internal|Choice '.$sub, 'qty_maximum' => 100]);
                DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $sub, 'currency' => 1, 'monthly' => '1.37', 'msetupfee' => '0.17']);
                if ($choice === 0) {
                    DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $config, 'optionid' => $sub, 'qty' => 0]);
                }
            }
        }
        DB::table('product_config_options_links')->insert([
            ['id' => $offset * 10, 'config_id' => $condition, 'type' => 'condition', 'relation_id' => 0,
                'relation' => 'seq', 'sub_id' => $this->discrete([$offset * 20])],
            ['id' => $offset * 10 + 1, 'config_id' => $result, 'type' => 'result', 'relation_id' => $offset * 10,
                'relation' => 'seq', 'sub_id' => $this->discrete([$offset * 20 + 2])],
        ]);
    }

    private function discrete(array $ids): string
    {
        return json_encode(array_fill_keys($ids, ['qty_minimum' => 0, 'qty_maximum' => 0]));
    }

    private function engine(string $engine): void
    {
        foreach (['product_config_options', 'product_config_options_sub', 'product_config_options_links', 'product_config_links'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function http(string $path, bool $before = false, int $expectStatus = 200): array
    {
        $service = $before
            ? new UpgradeConfigCandidatesBeforeBatch(app(ConfigOptions::class), app(Upgrade::class))
            : new UpgradeConfigCandidates(app(ConfigOptions::class), app(Upgrade::class));
        app()->instance(UpgradeConfigCandidates::class, $service);
        app(SiteDataCache::class)->clear();

        return $this->read(fn () => $this->getJson($path)->assertOk()->assertJsonPath('status', $expectStatus)->json());
    }

    private function read(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            return [$callback(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function queriesFor(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query): bool => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
