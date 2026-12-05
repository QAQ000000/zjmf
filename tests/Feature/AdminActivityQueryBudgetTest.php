<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminActivityQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    public function test_multiple_page_reads_do_not_repeatedly_refresh_recent_admin_activity(): void
    {
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Activity fixture', 'user_status' => 1,
            'last_login_time' => time(), 'last_act_time' => time() - 70]);
        DB::table('role')->insert(['id' => 1, 'name' => 'Administrators', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('user_token')->insert(['user_id' => 1, 'device_type' => 'web', 'token' => 'activity-token']);
        $this->withSession(['ADMIN_ID' => 1, 'token' => 'activity-token']);
        DB::enableQueryLog();
        $this->getJson('/admin/rbac')->assertOk()->assertJsonPath('status', 200);
        $first = DB::getQueryLog();
        $updates = static fn (array $queries): array => array_filter($queries,
            static fn (array $query): bool => preg_match('/^update\s+[`"]?user[`"]?\s/i', $query['query']) === 1);
        $this->assertCount(1, $updates($first));
        $saved = DB::table('user')->where('id', 1)->value('last_act_time');
        $this->assertGreaterThanOrEqual(time() - 2, $saved);
        DB::flushQueryLog();
        foreach (range(1, 5) as $unused) {
            $this->getJson('/admin/rbac')->assertOk()->assertJsonPath('status', 200);
        }
        $this->assertCount(0, $updates(DB::getQueryLog()));
        $this->assertSame($saved, DB::table('user')->where('id', 1)->value('last_act_time'));
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->getJson('/admin/rbac')->assertOk()->assertJsonPath('status', 405);
    }
}
