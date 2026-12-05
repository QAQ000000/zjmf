<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Product;
use App\Services\Cart\CheckoutCallbacks;
use App\Services\Cart\CheckoutChannel;
use App\Services\Cart\CheckoutEligibility;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminProductBatchEditTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['product_first_groups']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First']);
        $this->seedEditProduct(overrides: ['location_version' => 8, 'update_time' => 10]);
        $this->seedEditProduct(5, overrides: ['name' => 'Other', 'location_version' => 4, 'update_time' => 20]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withoutExceptionHandling();
        $this->asProductEditor();
    }

    public function test_patch_changes_only_selected_fields_and_products_and_refreshes_cache_once_after_commit(): void
    {
        $this->seedEditProduct(6);
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4, 5])->andReturnUsing(function (): bool {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseCount('activity_log', 2);
            return true;
        });
        $this->postJson('/admin/batch_edit_product', ['ids' => [5, 4], 'changes' => ['is_bind_phone' => 1, 'cancel_control' => 1]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.selected_count', 2)
            ->assertJsonPath('data.updated_count', 2)->assertJsonMissingPath('changed_ids');

        foreach ([4, 5] as $id) {
            $after = (array) DB::table('products')->where('id', $id)->first();
            $this->assertSame(1, $after['is_bind_phone']);
            $this->assertSame(1, $after['cancel_control']);
            $this->assertSame($before['products'][$id]['location_version'] + 1, $after['location_version']);
            $this->assertGreaterThan($before['products'][$id]['update_time'], $after['update_time']);
            foreach (['is_bind_phone', 'cancel_control', 'location_version', 'update_time'] as $key) {
                unset($after[$key], $before['products'][$id][$key]);
            }
            $this->assertSame($before['products'][$id], $after);
        }
        $this->assertSame($before['products'][6], (array) DB::table('products')->where('id', 6)->first());
        foreach (['pricing', 'product_upgrade_products', 'customfields', 'product_config_links', 'menus', 'nav'] as $table) {
            $this->assertSame($before[$table], $this->snapshot()[$table]);
        }
        $logs = DB::table('activity_log')->orderBy('id')->pluck('description')->all();
        $this->assertStringContainsString('Product ID: 4', $logs[0]);
        $this->assertStringContainsString('购买需绑定手机:0→1', $logs[0]);
        $this->assertStringContainsString('Product ID: 5', $logs[1]);
    }

    public static function supportedFields(): iterable
    {
        foreach (['allow_qty', 'hidden', 'is_truename', 'is_bind_phone', 'cancel_control'] as $field) {
            yield $field.' enable' => [$field, 0, 1];
            yield $field.' disable' => [$field, 1, 0];
        }
        yield 'limit enable' => ['clientscount', 0, 3];
        yield 'limit unlimited' => ['clientscount', 3, 0];
    }

    #[DataProvider('supportedFields')]
    public function test_each_scalar_field_can_be_set_in_both_directions(string $field, int $old, int $new): void
    {
        DB::table('products')->where('id', 4)->update([$field => $old]);
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4])->andReturn(true);
        $this->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => [$field => $new]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.updated_count', 1);
        $this->assertDatabaseHas('products', ['id' => 4, $field => $new]);
        $this->assertStringContainsString(':'.$old.'→'.$new, DB::table('activity_log')->sole()->description);
    }

    public function test_count_rule_merges_each_products_json_without_overwriting_its_other_values(): void
    {
        $payTypes = [
            4 => ['pay_type' => 'recurring', 'pay_monthly_cycle' => 2, 'clientscount_rule' => 0, 'extension' => ['preserve' => '中文']],
            5 => ['pay_type' => 'onetime', 'pay_ontrial_num' => 3, 'clientscount_rule' => 0, 'unknown' => 'keep'],
        ];
        foreach ($payTypes as $id => $payType) {
            DB::table('products')->where('id', $id)->update(['pay_type' => json_encode($payType)]);
        }
        $this->mock(Product::class)->shouldReceive('updateCache')->twice()->with([4, 5])->andReturn(true);
        foreach ([1, 0] as $rule) {
            $this->postJson('/admin/batch_edit_product', ['ids' => [4, 5], 'changes' => ['clientscount_rule' => $rule]])
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.updated_count', 2);
            foreach ($payTypes as $id => $payType) {
                $this->assertSame(array_replace($payType, ['clientscount_rule' => $rule]), json_decode(DB::table('products')->where('id', $id)->value('pay_type'), true));
            }
        }
    }

    public static function invalidRequests(): iterable
    {
        yield 'empty ids' => [['ids' => [], 'changes' => ['hidden' => 1]]];
        yield 'duplicate ids' => [['ids' => [4, '4'], 'changes' => ['hidden' => 1]]];
        yield 'invalid id' => [['ids' => [0], 'changes' => ['hidden' => 1]]];
        yield 'associative ids' => [['ids' => ['one' => 4], 'changes' => ['hidden' => 1]]];
        yield 'empty changes' => [['ids' => [4], 'changes' => []]];
        yield 'unsupported field' => [['ids' => [4], 'changes' => ['hidden' => 1, 'retired' => 1]]];
        yield 'unknown nested field' => [['ids' => [4], 'changes' => ['pay_type' => ['clientscount_rule' => 1]]]];
        yield 'invalid switch' => [['ids' => [4], 'changes' => ['hidden' => 2]]];
        yield 'null switch' => [['ids' => [4], 'changes' => ['hidden' => null]]];
        yield 'negative quantity' => [['ids' => [4], 'changes' => ['clientscount' => -1]]];
        yield 'fraction quantity' => [['ids' => [4], 'changes' => ['clientscount' => 1.5]]];
        yield 'quantity overflow' => [['ids' => [4], 'changes' => ['clientscount' => 2147483648]]];
    }

    #[DataProvider('invalidRequests')]
    public function test_invalid_patch_never_writes_product_or_audit_records(array $payload): void
    {
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->postJson('/admin/batch_edit_product', $payload)->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_missing_product_rejects_the_entire_batch_with_a_specific_reason(): void
    {
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->postJson('/admin/batch_edit_product', ['ids' => [4, 999], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data.invalid_products.0.id', 999)
            ->assertJsonPath('data.invalid_products.0.name', '')->assertJsonPath('data.invalid_products.0.reason', '商品已不存在，请刷新列表');
        $this->assertSame($before, $this->snapshot());
    }

    public static function restrictedFields(): iterable
    {
        foreach (['hidden', 'is_truename', 'is_bind_phone', 'clientscount', 'cancel_control', 'allow_qty', 'clientscount_rule'] as $field) {
            yield 'restricted upstream '.$field => [$field, 'zjmf_api', 0, 'order', 400];
            yield 'payment upstream '.$field => [$field, 'zjmf_api', 0, 'payment', 200];
            yield 'resource upstream '.$field => [$field, 'zjmf_api', 1, 'payment', in_array($field, ['clientscount_rule']) ? 200 : 400];
        }
        yield 'local resource allow quantity' => ['allow_qty', 'normal', 1, '', 200];
        yield 'local resource blocks hidden' => ['hidden', 'normal', 1, '', 400];
    }

    #[DataProvider('restrictedFields')]
    public function test_field_restrictions_match_single_product_details(string $field, string $apiType, int $resource, string $setup, int $status): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 11, 'type' => 'zjmf_api', 'is_resource' => $resource]);
        DB::table('products')->where('id', 5)->update(['api_type' => $apiType, 'zjmf_api_id' => 11, 'upstream_auto_setup' => $setup]);
        $before = $this->snapshot();
        $cache = $this->mock(Product::class);
        if ($status === 200) {
            $cache->shouldReceive('updateCache')->once()->with([4, 5])->andReturn(true);
        } else {
            $cache->shouldNotReceive('updateCache');
        }
        $response = $this->postJson('/admin/batch_edit_product', ['ids' => [4, 5], 'changes' => [$field => 1]])
            ->assertOk()->assertJsonPath('status', $status);
        if ($status !== 200) {
            $response->assertJsonPath('data.invalid_products.0.id', 5)->assertJsonPath('data.invalid_products.0.name', 'Other');
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_marketplace_or_detached_products_are_outside_the_list_scope(): void
    {
        DB::table('product_groups')->insert(['id' => 3, 'gid' => 1, 'name' => 'Retired market', 'order_frm_tpl' => 'uuid']);
        $this->seedEditProduct(6, overrides: ['gid' => 3]);
        $this->seedEditProduct(7, overrides: ['gid' => 999]);
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->postJson('/admin/batch_edit_product', ['ids' => [4, 6, 7], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonCount(2, 'data.invalid_products');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_plain_switches_preserve_invalid_json_but_rule_patches_are_rejected_atomically(): void
    {
        DB::table('products')->where('id', 5)->update(['pay_type' => '{broken']);
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([5])->andReturn(true);
        $this->postJson('/admin/batch_edit_product', ['ids' => [5], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('{broken', DB::table('products')->where('id', 5)->value('pay_type'));
        $before = $this->snapshot();
        $this->postJson('/admin/batch_edit_product', ['ids' => [4, 5], 'changes' => ['clientscount_rule' => 1, 'is_truename' => 1]])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data.invalid_products.0.id', 5);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_noop_patch_preserves_versions_timestamps_json_and_does_not_refresh_cache(): void
    {
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->postJson('/admin/batch_edit_product', ['ids' => [4, 5], 'changes' => ['hidden' => 0, 'clientscount_rule' => 0]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.selected_count', 2)->assertJsonPath('data.updated_count', 0);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_mixed_changed_and_unchanged_products_refresh_only_changed_ids(): void
    {
        DB::table('products')->where('id', 5)->update(['hidden' => 1]);
        $before = (array) DB::table('products')->where('id', 5)->first();
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4])->andReturn(true);
        $this->postJson('/admin/batch_edit_product', ['ids' => [5, 4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.selected_count', 2)
            ->assertJsonPath('data.updated_count', 1);
        $this->assertSame($before, (array) DB::table('products')->where('id', 5)->first());
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_late_database_failure_rolls_back_both_product_and_audit_updates(): void
    {
        DB::unprepared("CREATE TRIGGER fail_batch BEFORE UPDATE ON products WHEN NEW.id=5 BEGIN SELECT RAISE(ABORT, 'Synthetic batch failure'); END");
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->postJson('/admin/batch_edit_product', ['ids' => [5, 4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cache_failure_does_not_claim_the_committed_change_was_rolled_back(): void
    {
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4])->andThrow(new \RuntimeException('Synthetic cache failure'));
        $this->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.updated_count', 1);
        $this->assertDatabaseHas('products', ['id' => 4, 'hidden' => 1]);
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_real_product_caches_see_new_rules_and_remove_hidden_goods_without_losing_other_goods(): void
    {
        $products = app(Product::class);
        $products->updateCache([4, 5]);
        $this->assertSame([4, 5], array_keys($products->getListCache()));

        $this->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => [
            'hidden' => 1, 'is_bind_phone' => 1, 'clientscount' => 2, 'clientscount_rule' => 1,
        ]])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame([5], array_keys($products->getListCache()));
        $detail = $products->getDetailCache(4)[4];
        $this->assertSame(1, $detail['hidden']);
        $this->assertSame(1, $detail['is_bind_phone']);
        $this->assertSame(2, $detail['clientscount']);
        $this->assertSame(1, json_decode($detail['pay_type'], true)['clientscount_rule']);
        $infos = array_column($products->getInfoCache(), null, 'id');
        $this->assertSame(9, $infos[4]['location_version']);
        $this->assertSame(4, $infos[5]['location_version']);
    }

    public function test_checkout_uses_batch_limits_count_rules_phone_and_realname_switches(): void
    {
        $this->createProductEditTables(['host', 'api_user_product', 'plugin']);
        DB::table('host')->insert(['uid' => 7, 'productid' => 4, 'domainstatus' => 'Terminated']);
        $this->mock(Product::class)->shouldReceive('updateCache')->times(4)->with([4])->andReturn(true);
        $callbacks = new CheckoutCallbacks(
            static fn () => throw new \LogicException('Local products cannot call a supplier'),
            static fn () => false, static fn () => true, static fn () => null,
        );
        $check = static fn () => (new CheckoutEligibility())->check(7, ['products' => [['pid' => 4, 'qty' => 1]]],
            ['phonenumber' => ''], '', CheckoutChannel::Home, $callbacks);
        $patch = function (array $changes): void {
            $this->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => $changes])
                ->assertOk()->assertJsonPath('status', 200);
        };
        $patch(['clientscount' => 1]);
        $this->assertSame(406, $check()['status']);
        $patch(['clientscount_rule' => 1]);
        $this->assertNull($check());
        $patch(['is_bind_phone' => 1]);
        $this->assertSame(415, $check()['status']);
        $patch(['is_truename' => 1]);
        $this->assertSame(410, $check()['status']);
        $this->assertArrayHasKey('msg_phone', $check());
    }

    public static function routeCollections(): iterable
    {
        yield 'normal routes' => [false];
        yield 'compiled routes' => [true];
    }

    #[DataProvider('routeCollections')]
    public function test_batch_inherits_product_edit_permission_without_a_new_permission_rule(bool $compiled): void
    {
        if ($compiled) {
            $router = $this->app['router'];
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }
        DB::table('user')->insert(['id' => 2, 'user_login' => 'Limited editor', 'last_login_time' => time()]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_rule')->insert([
            ['id' => 51, 'name' => 'app\\admin\\controller\\productcontroller::edit', 'title' => 'Edit product', 'type' => 'admin_url', 'app' => 'admin', 'status' => 1],
            ['id' => 52, 'name' => 'app\\admin\\controller\\productcontroller::getprouductlistpage', 'title' => 'List product', 'type' => 'admin_url', 'app' => 'admin', 'status' => 1],
        ]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 52]);
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4])->andReturn(true);
        $this->withSession(['ADMIN_ID' => null])->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2], 'AUTH_IDS_2' => '[]'])
            ->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 401);
        $this->assertDatabaseHas('products', ['id' => 4, 'hidden' => 0]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 51]);
        $this->withSession(['AUTH_IDS_2' => '[]'])->postJson('/admin/batch_edit_product', ['ids' => [4], 'changes' => ['hidden' => 1]])
            ->assertOk()->assertJsonPath('status', 200);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['products', 'pricing', 'product_upgrade_products', 'customfields', 'product_config_links', 'menus', 'nav', 'activity_log'] as $table) {
            $rows = DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
            $snapshot[$table] = $table === 'products' ? array_column($rows, null, 'id') : $rows;
        }
        return $snapshot;
    }
}
