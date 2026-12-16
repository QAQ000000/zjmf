<?php

namespace Tests\Feature;

use app\admin\model\AdminUserModel;
use App\Services\System\AdminNavigationData;
use App\Services\System\AdminNavigationSchema;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class LegacyMenuPresentationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['user', 'role', 'role_user', 'auth_rule', 'auth_access']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
    }

    public static function ordinaryRootIdentities(): array
    {
        return [
            'customer' => ['client', '/customer-list', 6],
            'orders' => ['order', '/order-list', 1974],
            'finance' => ['Financial', '/business-statement', 731],
            'same-shape custom group' => ['custom-group', '/custom', 1897],
            'similar controller name' => ['app\admin\controller\ReportsControllerArchive', '/custom-reports', 443],
        ];
    }

    #[DataProvider('ordinaryRootIdentities')]
    public function test_ordinary_roots_keep_sidebar_presentation_with_blank_url_child_groups(string $name, string $url, int $id): void
    {
        $this->rule($id, 0, $name, $url);
        $this->rule($id + 10000, $id, 'group', '');
        $this->rule($id + 20000, $id + 10000, 'page', '/child');

        app(AdminNavigationData::class)->ensure();
        $tree = (new AdminUserModel())->get_rule(1);

        $this->assertSame('sidebar', $tree[0]['navigation']['presentation']);
        $this->assertSame($url, $tree[0]['url']);
        $this->assertSame('sidebar', $tree[0]['list'][0]['navigation']['presentation']);
    }

    public static function dropdownRootIdentities(): array
    {
        return [
            'legacy settings with reimported ID' => ['set', '/set', 811, ['/set', '/System', '/ProductController', '/zw']],
            'reports with reimported ID' => ['app\admin\controller\ReportsController', '/timing-results', 1008, ['/annual-statistics', '/timing-results']],
            'escaped reports identity' => ['app\\\\admin\\\\controller\\\\ReportsController', '/timing-results', 1407, ['/annual-statistics', '/timing-results']],
            'resource semantic group' => ['resources', '', 1713, ['/zjmf-api', '/supplier-management']],
        ];
    }

    #[DataProvider('dropdownRootIdentities')]
    public function test_legacy_dropdown_identity_is_independent_of_ids_and_children_having_urls(string $name, string $url, int $id, array $urls): void
    {
        $this->rule($id, 0, $name, $url);
        foreach ($urls as $offset => $childUrl) {
            $this->rule($id + 10000 + $offset, $id, 'section-'.$offset, $childUrl);
        }
        app(AdminNavigationData::class)->ensure();
        $before = DB::table('auth_rule')->orderBy('id')->get()->all();

        $tree = (new AdminUserModel())->get_rule(1);

        $this->assertSame('dropdown', $tree[0]['navigation']['presentation']);
        $this->assertSame($url ?: $urls[0], $tree[0]['url']);
        foreach ($tree[0]['list'] as $child) {
            $this->assertSame('sidebar', $child['navigation']['presentation']);
        }
        app(AdminNavigationData::class)->ensure();
        $this->assertEquals($before, DB::table('auth_rule')->orderBy('id')->get()->all());
    }

    public function test_explicit_metadata_is_not_reclassified_by_legacy_identity(): void
    {
        app(AdminNavigationSchema::class)->ensure();
        $this->rule(932, 0, 'set', '/set', [
            'navigation' => json_encode(['presentation' => 'sidebar', 'target' => 'internal']),
        ]);
        $this->rule(933, 932, 'section', '/system');
        app(AdminNavigationData::class)->ensure();

        $this->assertSame('sidebar', (new AdminUserModel())->get_rule(1)[0]['navigation']['presentation']);
    }

    public function test_exact_retired_feedback_links_and_descendants_stay_hidden_for_scoped_roles(): void
    {
        DB::table('user')->insert(['id' => 2, 'user_status' => 1]);
        DB::table('role')->insert(['id' => 2, 'status' => 1, 'auth_role' => '823,934,1045,1156']);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        $this->rule(712, 0, 'feedback', 'https://market.idcsmart.com/shop/#/demand');
        $this->rule(823, 712, 'discussion', 'https://market.idcsmart.com/shop/#/discussion');
        $this->rule(934, 712, 'bugs', 'https://market.idcsmart.com/shop/#/bug-list');
        $this->rule(1045, 934, 'custom-old-child', '/retired-feedback-child');
        $this->rule(1156, 1045, 'custom-old-grandchild', '/retired-feedback-grandchild');
        foreach ([823, 934, 1045, 1156] as $id) {
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id, 'type' => 'admin_url']);
        }
        $grants = DB::table('auth_access')->orderBy('rule_id')->get()->all();
        $roles = DB::table('role')->get()->all();

        app(AdminNavigationData::class)->ensure();

        foreach ([712, 823, 934, 1045, 1156] as $id) {
            $this->assertDatabaseHas('auth_rule', ['id' => $id, 'is_display' => 0, 'status' => 1]);
        }
        $this->assertSame([], (new AdminUserModel())->get_rule(1));
        $this->assertSame([], (new AdminUserModel())->get_rule(2));
        $this->assertEquals($grants, DB::table('auth_access')->orderBy('rule_id')->get()->all());
        $this->assertEquals($roles, DB::table('role')->get()->all());
    }

    public static function retiredFeedbackLinks(): array
    {
        return [
            'demand' => ['https://market.idcsmart.com/shop/#/demand'],
            'discussion' => ['https://market.idcsmart.com/shop/#/discussion'],
            'bugs' => ['https://market.idcsmart.com/shop/#/bug-list'],
        ];
    }

    #[DataProvider('retiredFeedbackLinks')]
    public function test_each_historical_feedback_destination_retires_its_own_root(string $url): void
    {
        $this->rule(541, 0, 'historical-feedback', $url);
        $this->rule(661, 541, 'old-child', '/old-feedback-child');

        app(AdminNavigationData::class)->ensure();

        $this->assertDatabaseHas('auth_rule', ['id' => 541, 'is_display' => 0, 'status' => 1]);
        $this->assertDatabaseHas('auth_rule', ['id' => 661, 'is_display' => 0, 'status' => 1]);
        $this->assertSame([], (new AdminUserModel())->get_rule(1));
    }

    public function test_similar_custom_feedback_urls_are_preserved(): void
    {
        $this->rule(1904, 0, 'custom-feedback', '/custom-feedback');
        $urls = [
            'https://market.idcsmart.com/shop/#/demand-custom',
            'https://market.idcsmart.com/shop/#/discussion/sub',
            'https://market.idcsmart.com/shop/#/bug-list-custom',
            'https://market.idcsmart.com/other/#/demand',
            'https://custom.example.test/shop/#/demand',
        ];
        foreach ($urls as $offset => $url) {
            $this->rule(2117 + $offset, 1904, 'custom-'.$offset, $url);
        }
        app(AdminNavigationData::class)->ensure();
        $tree = (new AdminUserModel())->get_rule(1);

        $this->assertSame([1904], array_column($tree, 'id'));
        $this->assertSame($urls, array_column($tree[0]['list'], 'url'));
        foreach ($tree[0]['list'] as $entry) {
            $this->assertSame('external', $entry['navigation']['target']);
        }
        $this->assertSame(0, DB::table('auth_rule')->where('is_display', 0)->count());
    }

    public function test_repair_hides_converted_feedback_and_updates_only_reviewed_layouts(): void
    {
        app(AdminNavigationSchema::class)->ensure();
        $nav = ['navigation' => json_encode(['presentation' => 'dropdown', 'target' => 'internal', 'audit' => 'keep'])];
        $this->rule(1, 0, 'client', '/customer-list', $nav);
        $this->rule(2, 1, 'group', '');
        $this->rule(3, 0, 'custom', '/custom', $nav);
        $this->rule(4, 3, 'page', '/page');
        $this->rule(5, 0, 'feedback', 'https://market.idcsmart.com/shop/#/bug-list?tab=1', [
            'navigation' => json_encode(['presentation' => 'sidebar', 'target' => 'external']),
        ]);
        $this->rule(6, 5, 'child', '/child', $nav);
        $migration = require database_path('migrations/2026_12_17_000004_reconcile_retired_feedback_links.php');
        $migration->up();
        $this->assertSame(0, (int) DB::table('auth_rule')->whereIn('id', [5, 6])->sum('is_display'));
        $this->artisan('zjmf:repair-menu-layout')->assertSuccessful();
        $this->artisan('zjmf:repair-menu-layout --apply')->assertExitCode(2);
        $this->artisan('zjmf:repair-menu-layout --apply --id=1 --id=99')->assertExitCode(2);
        $this->assertDatabaseHas('auth_rule', ['id' => 1] + $nav);
        $this->artisan('zjmf:repair-menu-layout --apply --id=1')->assertSuccessful();
        $migration->up();
        $this->assertSame([3], array_column(app(AdminNavigationData::class)->layoutReview(), 'id'));
        $this->assertDatabaseHas('auth_rule', ['id' => 3] + $nav);
        $this->assertSame(['presentation' => 'sidebar', 'target' => 'internal', 'audit' => 'keep'],
            json_decode(DB::table('auth_rule')->where('id', 1)->value('navigation'), true));
    }

    public function test_confirming_an_unknown_root_preserves_its_destination_and_clears_review(): void
    {
        $this->rule(401, 0, 'my-root', '');
        $this->rule(402, 401, 'my-page', '/page');
        $navigation = app(AdminNavigationData::class);
        $this->assertSame([401], array_column($navigation->layoutReview(), 'id'));
        $navigation->ensure();
        $this->assertSame([401], array_column($navigation->layoutReview(), 'id'));
        $this->artisan('zjmf:repair-menu-layout --apply --id=401')->assertSuccessful();
        $this->assertSame([], $navigation->layoutReview());
        $this->assertSame('/page', (new AdminUserModel())->get_rule(1)[0]['url']);
    }

    private function rule(int $id, int $pid, string $name, string $url, array $attributes = []): void
    {
        DB::table('auth_rule')->insert($attributes + [
            'id' => $id, 'pid' => $pid, 'name' => $name, 'url' => $url, 'title' => $name,
            'status' => 1, 'is_display' => 1, 'app' => 'admin', 'type' => 'admin_url',
        ]);
    }
}
