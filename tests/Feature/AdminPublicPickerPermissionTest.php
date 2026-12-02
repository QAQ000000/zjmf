<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PublicController;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminPublicPickerPermissionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'role', 'role_user', 'auth_rule', 'auth_access',
            'clients', 'ticket_department', 'ticket_department_admin',
        ]);
        DB::table('user')->insert([
            'id' => 7, 'user_status' => 1, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0,
        ]);
        DB::table('role')->insert(['id' => 3, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 7, 'role_id' => 3]);
        DB::table('clients')->insert([
            ['id' => 10, 'username' => 'Owned client', 'sale_id' => 7],
            ['id' => 11, 'username' => 'Another client', 'sale_id' => 8],
        ]);
        DB::table('ticket_department')->insert([
            ['id' => 1, 'name' => 'Permitted department'], ['id' => 2, 'name' => 'Other department'],
        ]);
        DB::table('ticket_department_admin')->insert(['admin_id' => 7, 'dptid' => 1]);
        $this->withSession(['ADMIN_ID' => 7]);
        $this->withoutExceptionHandling();
    }

    public function test_login_bootstrap_stays_public_while_unauthorized_pickers_are_denied(): void
    {
        $this->getJson('/admin/getClient')->assertOk()->assertJsonPath('status', 401)->assertJsonMissingPath('data');
        $this->getJson('/admin/getTicketDepartment')->assertOk()->assertJsonPath('status', 401)->assertJsonMissingPath('data');
        session()->flush();

        $this->getJson('/admin/login_page')->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/getClient')->assertJsonPath('status', 405);
        $this->getJson('/admin/getTicketDepartment')->assertJsonPath('status', 405);
    }

    public function test_granted_pickers_preserve_client_and_department_scope(): void
    {
        foreach (['getClient', 'getTicketDepartment'] as $index => $action) {
            $name = 'APP\\ADMIN\\CONTROLLER\\PUBLICCONTROLLER::'.strtoupper($action);
            DB::table('auth_rule')->insert([
                'id' => $index + 1, 'name' => $name, 'app' => 'admin', 'type' => 'admin_url', 'status' => 1,
            ]);
            DB::table('auth_access')->insert(['role_id' => 3, 'rule_id' => $index + 1, 'rule_name' => $name]);
        }

        $this->getJson('/admin/getClient')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 10);
        $this->getJson('/admin/getTicketDepartment')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 1);

        DB::table('role')->where('id', 3)->update(['status' => 0]);
        $this->getJson('/admin/getClient')->assertJsonPath('status', 401);
        $this->getJson('/admin/getTicketDepartment')->assertJsonPath('status', 401);
    }

    public function test_remote_debug_import_method_is_removed(): void
    {
        $this->assertFalse(method_exists(PublicController::class, 'test'));
    }
}
