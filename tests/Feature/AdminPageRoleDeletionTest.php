<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RbacPageController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminPageRoleDeletionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'user', 'role', 'role_user', 'auth_rule', 'auth_access', 'configuration', 'activity_log', 'admin_log',
        ]);
        Schema::create('role_page', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('remark')->default('');
            $table->integer('status')->default(1);
        });
        Schema::create('authpage_access', static function (Blueprint $table): void {
            $table->id();
            $table->integer('rolepage_id');
            $table->string('rule_name');
            $table->string('type');
        });
        DB::table('user')->insert(['id' => 1, 'user_login' => 'page-delete-admin', 'user_status' => 1]);
        DB::table('auth_rule')->insert([
            'id' => 100, 'name' => 'app\\admin\\controller\\PageController::index',
            'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
        ]);
        foreach ([1, 5, 6, 999] as $id) {
            DB::table('role')->insert(['id' => $id, 'name' => 'Admin role '.$id]);
            DB::table('role_user')->insert(['role_id' => $id, 'user_id' => $id + 10]);
            DB::table('auth_access')->insert(['role_id' => $id, 'rule_id' => 100 + $id]);
        }
        foreach ([1, 5, 6] as $id) {
            DB::table('role_page')->insert(['id' => $id, 'name' => 'Page role '.$id]);
            DB::table('authpage_access')->insert([
                'rolepage_id' => $id, 'rule_name' => 'page-'.$id, 'type' => 'admin_url',
            ]);
        }
        DB::table('authpage_access')->insert([
            'rolepage_id' => 5, 'rule_name' => 'page-5-second', 'type' => 'admin_url',
        ]);
        $controller = (new \ReflectionClass(RbacPageController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $controller->lang = ['Rabcpage_admin_deleteRole' => 'Page role %s deleted'];
        $this->app->instance(RbacPageController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_deletion_removes_only_the_page_role_and_its_permission_links(): void
    {
        $before = $this->administratorRoles();
        $otherPage = DB::table('role_page')->where('id', 6)->first();
        $otherAccess = DB::table('authpage_access')->where('rolepage_id', 6)->get()->all();

        $this->deleteJson('/admin/rbacpage/5')->assertOk()->assertJsonPath('status', 204);

        $this->assertDatabaseMissing('role_page', ['id' => 5]);
        $this->assertSame(0, DB::table('authpage_access')->where('rolepage_id', 5)->count());
        $this->assertEquals($before, $this->administratorRoles());
        $this->assertEquals($otherPage, DB::table('role_page')->where('id', 6)->first());
        $this->assertEquals($otherAccess, DB::table('authpage_access')->where('rolepage_id', 6)->get()->all());
        $this->assertSame(1, DB::table('activity_log')->count());
    }

    public function test_page_role_without_permission_links_can_be_deleted(): void
    {
        DB::table('authpage_access')->where('rolepage_id', 5)->delete();

        $this->deleteJson('/admin/rbacpage/5')->assertOk()->assertJsonPath('status', 204);

        $this->assertDatabaseMissing('role_page', ['id' => 5]);
        $this->assertDatabaseHas('role', ['id' => 5]);
    }

    public function test_default_page_role_is_preserved_with_its_links(): void
    {
        $this->deleteJson('/admin/rbacpage/1')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('IMPOSSIBILITY DELETE'));

        $this->assertDatabaseHas('role_page', ['id' => 1]);
        $this->assertDatabaseHas('authpage_access', ['rolepage_id' => 1]);
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public static function nonexistentPageIds(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'same numbered administrator role' => [999]];
    }

    #[DataProvider('nonexistentPageIds')]
    public function test_missing_page_roles_cannot_delete_an_administrator_role_or_leave_changes(int $id): void
    {
        $roles = $this->administratorRoles();
        $pages = DB::table('role_page')->get()->all();
        $access = DB::table('authpage_access')->get()->all();

        $this->deleteJson('/admin/rbacpage/'.$id)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('DELETE FAIL'));

        $this->assertEquals($roles, $this->administratorRoles());
        $this->assertEquals($pages, DB::table('role_page')->get()->all());
        $this->assertEquals($access, DB::table('authpage_access')->get()->all());
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public static function deleteFailures(): array
    {
        return ['SQL exception' => ["RAISE(ABORT, 'Synthetic deletion failure')"], 'zero affected rows' => ['RAISE(IGNORE)']];
    }

    #[DataProvider('deleteFailures')]
    public function test_page_deletion_failure_rolls_back_the_permission_link_cleanup(string $failure): void
    {
        $roles = $this->administratorRoles();
        $access = DB::table('authpage_access')->where('rolepage_id', 5)->get()->all();
        DB::unprepared('CREATE TRIGGER reject_page_role_delete BEFORE DELETE ON role_page WHEN OLD.id = 5 BEGIN SELECT '.$failure.'; END');

        $this->deleteJson('/admin/rbacpage/5')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('DELETE FAIL'));

        $this->assertDatabaseHas('role_page', ['id' => 5]);
        $this->assertEquals($access, DB::table('authpage_access')->where('rolepage_id', 5)->get()->all());
        $this->assertEquals($roles, $this->administratorRoles());
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::connection()->transactionLevel());
    }

    public function test_page_role_deletion_still_requires_an_authenticated_administrator(): void
    {
        session()->flush();

        $this->deleteJson('/admin/rbacpage/5', ['ADMIN_ID' => 1, 'admin_id' => 1])
            ->assertOk()->assertJsonPath('status', 405);

        $this->assertDatabaseHas('role_page', ['id' => 5]);
        $this->assertSame(2, DB::table('authpage_access')->where('rolepage_id', 5)->count());
    }

    public function test_editing_a_missing_page_role_returns_the_existing_update_failure(): void
    {
        $this->postJson('/admin/rbacpage/edit', [
            'id' => 999, 'name' => 'Missing page', 'remark' => '', 'status' => 1, 'auth' => [100],
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('UPDATE FAIL'));

        $this->assertDatabaseMissing('role_page', ['id' => 999]);
        $this->assertDatabaseMissing('authpage_access', ['rolepage_id' => 999]);
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_editing_a_page_role_deleted_after_the_initial_read_does_not_recreate_permission_links(): void
    {
        $deleted = false;
        DB::connection()->beforeStartingTransaction(function () use (&$deleted): void {
            if ($deleted) {
                return;
            }
            // Simulate a committed delete between the initial read and the edit transaction.
            DB::table('authpage_access')->where('rolepage_id', 5)->delete();
            DB::table('role_page')->where('id', 5)->delete();
            $deleted = true;
        });

        $this->postJson('/admin/rbacpage/edit', [
            'id' => 5, 'name' => 'Concurrent edit', 'remark' => '', 'status' => 1, 'auth' => [100],
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('UPDATE FAIL'));

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('role_page', ['id' => 5]);
        $this->assertDatabaseMissing('authpage_access', ['rolepage_id' => 5]);
        $this->assertSame(0, DB::table('activity_log')->count());
        $this->assertSame(0, DB::connection()->transactionLevel());
    }

    private function administratorRoles(): array
    {
        return [
            DB::table('role')->orderBy('id')->get()->all(),
            DB::table('role_user')->orderBy('role_id')->get()->all(),
            DB::table('auth_access')->orderBy('role_id')->get()->all(),
        ];
    }
}
