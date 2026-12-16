<?php

namespace Tests\Feature;

use app\admin\model\AdminUserModel;
use App\Http\LegacyRequest;
use App\Services\System\AdminNavigationData;
use App\Support\AdminAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminNavigationDataTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'role', 'role_user', 'auth_rule', 'auth_access']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
    }

    public function test_upgrade_adds_metadata_idempotently_without_changing_permission_assignments(): void
    {
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->text('language_map')->nullable());
        $this->rule(714, 0, ['name' => 'settings', 'title' => 'Settings']);
        $this->rule(822, 714, [
            'name' => 'app\\admin\\controller\\PluginController::plIndex',
            'url' => '/config-payment', 'language_map' => json_encode(['FR' => 'Pilotes locaux']),
        ]);
        $this->rule(823, 822, [
            'name' => 'app\\admin\\controller\\PluginController::install', 'is_display' => 0,
        ]);
        $this->rule(901, 0, ['name' => 'app\\admin\\controller\\DeveloperController::index']);
        $this->rule(902, 901, ['name' => 'custom-child', 'url' => '/old-developer-child']);
        DB::table('role')->insert(['id' => 8, 'name' => 'Scoped operator', 'status' => 1, 'auth_role' => '714,822,823,902']);
        DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 8]);
        foreach ([714, 822, 823, 902] as $id) {
            DB::table('auth_access')->insert(['role_id' => 8, 'rule_id' => $id, 'type' => 'admin_url']);
        }
        $roles = DB::table('role')->get()->all();
        $access = DB::table('auth_access')->orderBy('rule_id')->get()->all();
        $action = DB::table('auth_rule')->find(823);
        $this->assertTrue(AdminAccess::allows(2, 'app\\admin\\controller\\PluginController::install'));
        $assigned = (new AdminUserModel())->get_auth_role(2);

        app(AdminNavigationData::class)->ensure();

        $this->assertTrue(Schema::hasColumn('auth_rule', 'navigation'));
        $navigation = json_decode(DB::table('auth_rule')->where('id', 822)->value('navigation'), true);
        $this->assertSame('sidebar', $navigation['presentation']);
        $this->assertSame('internal', $navigation['target']);
        $this->assertDatabaseHas('auth_rule', ['id' => 822, 'is_display' => 1]);
        $this->assertDatabaseHas('auth_rule', ['id' => 901, 'is_display' => 0, 'status' => 1]);
        $this->assertDatabaseHas('auth_rule', ['id' => 902, 'is_display' => 0, 'status' => 1]);
        $this->assertSame('Pilotes locaux', json_decode(DB::table('auth_rule')->where('id', 822)->value('language_map'), true)['FR']);
        $upgradedAction = DB::table('auth_rule')->find(823);
        foreach (['id', 'pid', 'name', 'status', 'is_display', 'type', 'app'] as $field) {
            $this->assertSame($action->{$field}, $upgradedAction->{$field}, $field);
        }
        $this->assertEquals($roles, DB::table('role')->get()->all());
        $this->assertEquals($access, DB::table('auth_access')->orderBy('rule_id')->get()->all());
        $this->assertSame($assigned, (new AdminUserModel())->get_auth_role(2));
        $this->assertTrue(AdminAccess::allows(2, 'app\\admin\\controller\\PluginController::install'));
        $before = DB::table('auth_rule')->orderBy('id')->get()->all();
        app(AdminNavigationData::class)->ensure();
        $this->assertEquals($before, DB::table('auth_rule')->orderBy('id')->get()->all());
        $this->assertDatabaseCount('auth_rule', 5);
    }

    public function test_historical_ids_and_similar_urls_do_not_identify_retired_features(): void
    {
        $this->addNavigationColumn();
        $this->rule(1895, 0, [
            'name' => 'reports', 'title' => 'Custom reports', 'url' => '/reports',
            'navigation' => json_encode(['presentation' => 'sidebar', 'target' => 'internal', 'audit' => 'keep']),
        ]);
        foreach ([
            [1899, 'app\\admin\\controller\\AppStoreControllerArchive::index', '/app-store/reporting'],
            [1903, 'external-docs', 'https://example.invalid/app-store'],
            [1940, 'plugins-help', '/reports/app-store'],
            [1941, 'custom-report', '/app-store-report'],
            [1942, 'credit-manual', '/credit-setting-notes'],
        ] as [$id, $name, $url]) {
            $this->rule($id, 1895, compact('name', 'url'));
        }
        app(AdminNavigationData::class)->ensure();
        $beforeRead = DB::table('auth_rule')->orderBy('id')->get()->all();

        $tree = $this->readWithoutWrites(1);

        $this->assertSame([1895], array_column($tree, 'id'));
        $this->assertSame('reports', $tree[0]['name']);
        $this->assertSame('Custom reports', $tree[0]['title']);
        $this->assertSame('/reports', $tree[0]['url']);
        $this->assertSame('sidebar', $tree[0]['navigation']['presentation']);
        $this->assertSame([1899, 1903, 1940, 1941, 1942], array_column($tree[0]['list'], 'id'));
        $external = collect($tree[0]['list'])->firstWhere('id', 1903);
        $this->assertSame('external', $external['navigation']['target']);
        $stored = json_decode(DB::table('auth_rule')->where('id', 1895)->value('navigation'), true);
        $this->assertSame('keep', $stored['audit']);
        $this->assertEquals($beforeRead, DB::table('auth_rule')->orderBy('id')->get()->all());
    }

    public function test_credit_history_labels_are_migrated_and_translated_independently_of_the_destination(): void
    {
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->text('language_map')->nullable());
        $this->rule(842, 0, ['name' => 'finance', 'title' => 'Finance']);
        $this->rule(965, 842, [
            'name' => 'app\\admin\\controller\\CreditLimitController', 'title' => 'Credit management',
            'url' => '/credit-management', 'language_map' => json_encode(['FR' => 'Historique personnalisé']),
        ]);
        $this->rule(966, 842, ['name' => 'credit-settings', 'url' => '/credit-setting']);
        app(AdminNavigationData::class)->ensure();
        $history = DB::table('auth_rule')->find(965);
        $this->assertSame('历史信用账单', $history->title);
        $labels = json_decode($history->language_map, true);
        $this->assertSame('Credit history', $labels['english']);
        $this->assertSame('歷史信用帳單', $labels['chinese_tw']);
        $this->assertSame('Historique personnalisé', $labels['FR']);
        $this->assertDatabaseHas('auth_rule', ['id' => 966, 'is_display' => 0, 'status' => 1]);
        DB::table('auth_rule')->where('id', 965)->update(['url' => '/custom-history']);

        foreach (['english' => 'Credit history', 'US' => 'Credit history', 'en-us' => 'Credit history',
            'chinese_tw' => '歷史信用帳單', 'HK' => '歷史信用帳單', 'zh-hk' => '歷史信用帳單',
            'FR' => 'Historique personnalisé'] as $locale => $title) {
            $this->app->instance('request', LegacyRequest::create('/admin/menu?languagesys='.$locale));
            $tree = $this->readWithoutWrites(1);
            $this->assertSame([965], array_column($tree[0]['list'], 'id'));
            $this->assertSame($title, $tree[0]['list'][0]['title']);
            $this->assertSame('/custom-history', $tree[0]['list'][0]['url']);
        }
    }

    public function test_runtime_consumes_explicit_menu_data_without_reclassifying_names_or_urls(): void
    {
        $this->addNavigationColumn();
        $navigation = json_encode(['presentation' => 'dropdown', 'target' => 'internal']);
        $this->rule(104, 0, ['name' => 'custom-group', 'title' => 'Custom group', 'url' => '/custom', 'navigation' => $navigation]);
        $this->rule(1903, 104, [
            'name' => 'app\\admin\\controller\\AppStoreController::index', 'url' => '/app-store',
            'title' => 'Explicitly configured entry', 'navigation' => $navigation,
        ]);
        app(AdminNavigationData::class)->ensure();
        $this->assertDatabaseHas('auth_rule', ['id' => 1903, 'is_display' => 1, 'title' => 'Explicitly configured entry']);

        $tree = $this->readWithoutWrites(1);

        $this->assertSame([104], array_column($tree, 'id'));
        $this->assertSame([1903], array_column($tree[0]['list'], 'id'));
        $this->assertSame('Explicitly configured entry', $tree[0]['list'][0]['title']);
        $this->assertSame('dropdown', $tree[0]['navigation']['presentation']);
    }

    public function test_inherited_destination_uses_the_authorized_child_instead_of_the_global_first_child(): void
    {
        $this->rule(820, 0, ['name' => 'reports', 'title' => 'Reports']);
        $this->rule(821, 820, ['url' => '/first-report']);
        $this->rule(822, 820, ['url' => '/second-report']);
        DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        foreach ([820, 822] as $id) {
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
        }
        app(AdminNavigationData::class)->ensure();
        $this->assertDatabaseHas('auth_rule', ['id' => 820, 'url' => '']);
        $this->assertTrue(json_decode(DB::table('auth_rule')->where('id', 820)->value('navigation'), true)['inherit']);

        $tree = $this->readWithoutWrites(2);

        $this->assertSame([820], array_column($tree, 'id'));
        $this->assertSame([822], array_column($tree[0]['list'], 'id'));
        $this->assertSame('/second-report', $tree[0]['url']);
        $this->assertSame('internal', $tree[0]['navigation']['target']);
    }

    public function test_inherited_external_destination_is_explicit_in_the_returned_metadata(): void
    {
        $this->rule(420, 0, ['name' => 'documentation', 'title' => 'Documentation']);
        $this->rule(421, 420, ['url' => 'https://example.invalid/docs']);
        app(AdminNavigationData::class)->ensure();

        $tree = $this->readWithoutWrites(1);

        $this->assertSame('https://example.invalid/docs', $tree[0]['url']);
        $this->assertSame('external', $tree[0]['navigation']['target']);
    }

    public function test_explicitly_configured_history_titles_are_not_overwritten_by_future_upgrades(): void
    {
        $this->addNavigationColumn();
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->text('language_map')->nullable());
        $navigation = json_encode(['presentation' => 'sidebar', 'target' => 'internal']);
        $this->rule(120, 0, ['name' => 'finance', 'navigation' => $navigation]);
        $this->rule(121, 120, [
            'url' => '/credit-management', 'title' => 'Custom historical statements',
            'language_map' => json_encode(['english' => 'Custom English history']), 'navigation' => $navigation,
        ]);
        app(AdminNavigationData::class)->ensure();

        $this->assertDatabaseHas('auth_rule', ['id' => 121, 'title' => 'Custom historical statements']);
        $this->assertSame(['english' => 'Custom English history'], json_decode(DB::table('auth_rule')->where('id', 121)->value('language_map'), true));
    }

    private function addNavigationColumn(): void
    {
        Schema::table('auth_rule', static fn (Blueprint $table) => $table->text('navigation')->nullable());
    }

    private function rule(int $id, int $pid, array $attributes = []): void
    {
        DB::table('auth_rule')->insert($attributes + [
            'id' => $id, 'pid' => $pid, 'name' => 'custom-'.$id, 'title' => 'Menu '.$id,
            'url' => '', 'is_display' => 1, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
        ]);
    }

    private function readWithoutWrites(int $uid): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $tree = (new AdminUserModel())->get_rule($uid);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(?:insert|update|delete|replace|alter|create|drop)\b/i', $query['query']);
        }

        return $tree;
    }
}
