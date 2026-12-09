<?php

use App\Services\Security\AlternativeLoginPolicy;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if ($input['step'] === 'seed') {
        $seed = require __DIR__.'/authentication-policy.php';
        $fixture = $seed($input);
        foreach (array_keys(AlternativeLoginPolicy::FIELDS) as $key) updateConfiguration($key, '1');
        updateConfiguration('web_url', getenv('APP_URL'));
        updateConfiguration('email_operator', 'e2eauth');
        DB::table('plugin')->updateOrInsert(['name' => 'E2eauth', 'module' => 'mail'],
            ['status' => 1, 'config' => '{}', 'title' => 'Isolated authentication mail']);
        $dir = getenv('ZJMF_E2E_ROOT').'/public/plugins/mail/e2eauth';
        mkdir($dir, 0775, true);
        copy(__DIR__.'/../support/login-mail-driver.php', $dir.'/E2eauthPlugin.php');
        return $fixture + ['admin_email' => DB::table('user')->where('id', 1)->value('user_email')];
    }
    if ($input['step'] === 'mfa') {
        foreach (['second_verify_admin' => '1', 'second_verify_action_admin' => 'login',
            'second_verify_home' => '1', 'second_verify_action_home' => 'login',
            'second_verify_action_home_type' => 'email'] as $key => $value) updateConfiguration($key, $value);
        DB::table('clients')->where('id', 2)->update(['second_verify' => 1]);
        return ['enabled' => true];
    }
    if ($input['step'] === 'disable-client') {
        DB::table('clients')->where('id', 2)->update(['status' => 0]);
        return ['disabled' => true];
    }
    if ($input['step'] === 'snapshot') {
        return ['credentials' => DB::table('login_passkeys')->get(['id', 'account_type', 'account_id', 'name', 'last_used_at']),
            'client_lastlogin' => DB::table('clients')->where('id', 2)->value('lastlogin'),
            'admin_lastlogin' => DB::table('user')->where('id', 1)->value('last_login_time'),
            'template_count' => DB::table('email_templates')->where('name', '登录验证码')->count(),
            'policy' => app(AlternativeLoginPolicy::class)->values()];
    }
    throw new InvalidArgumentException('Unknown alternative login E2E step');
};
