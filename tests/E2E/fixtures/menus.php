<?php

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if ($input['step'] !== 'seed' || !str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('Menu fixtures require an owned isolated database.');
    }
    $menuAction = 'app\\admin\\controller\\SystemController::getSystemAuthRuleLanguage';
    if (!DB::table('auth_rule')->where('name', $menuAction)->exists()) {
        DB::table('auth_rule')->insert(['name' => $menuAction, 'app' => 'admin', 'type' => 'admin_url', 'status' => 1,
            'title' => 'Read own current menu', 'is_display' => 0]);
    }
    $ruleIds = DB::table('auth_rule')->where('status', 1)
        ->where('name', 'not like', '%BotChannelsController%')->where('name', 'not like', '%BotDeliveriesController%')
        ->orderBy('id')->pluck('id')->all();
    $roleId = DB::table('role')->insertGetId(['name' => 'Menu without robot permissions', 'status' => 1,
        'auth_role' => implode(',', $ruleIds), 'create_time' => time()]);
    foreach (array_chunk($ruleIds, 100) as $batch) {
        DB::table('auth_access')->insert(array_map(static fn ($id) => ['role_id' => $roleId, 'rule_id' => $id], $batch));
    }
    $admin = (array) DB::table('user')->where('id', 1)->first();
    unset($admin['id']);
    $admin = array_replace($admin, ['user_login' => 'menu-limited-admin', 'user_pass' => cmf_password($input['password']),
        'user_nickname' => 'Menu limited administrator', 'user_email' => 'menu-limited@example.invalid',
        'user_status' => 1, 'user_type' => 1, 'last_login_time' => 0, 'last_act_time' => 0]);
    $adminId = DB::table('user')->insertGetId($admin);
    DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $adminId]);
    app(SiteDataCache::class)->clear();

    return ['admin' => 'codex-e2e-admin', 'limited_admin' => $admin['user_login'], 'limited_id' => $adminId];
};
