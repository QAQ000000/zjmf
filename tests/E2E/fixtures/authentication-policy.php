<?php

use App\Services\Security\AuthenticationPolicy;
use App\Services\Security\PasswordResetChallenges;
use App\Support\PasswordHashes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    $email = 'policy-customer@example.invalid';
    if ($input['step'] === 'seed') {
        foreach (['clientarea_default_themes' => 'QRuser', 'allow_login_email' => '1', 'allow_login_phone' => '0',
            'allow_id' => '1', 'second_verify_home' => '0', 'allow_second_verify' => '0', 'second_verify_action_home' => '',
            'allow_new_login_template' => '', 'main_tenance_mode' => '0', 'sale_setting' => '0',
            'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0', 'shd_allow_email_send_queue' => '1',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => ''] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->where('id', 2)->update(['email' => $email, 'password' => PasswordHashes::make($input['password']),
            'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        // Synthetic stale automatic locks must not prevent the valid administrator login.
        Cache::put('admin_user_disable_login_key_codex-e2e-admin', 1, 1800);
        Cache::put('admin_user_login_error_num_codex-e2e-admin', 4, 300);
        Cache::put('cwxt_home_login_127.0.0.1__2_block', 1, 2592000);
        $root = (string) getenv('ZJMF_E2E_ROOT');
        copy($root.'/public/themes/clientarea/QRuser/favicon.ico', $root.'/public/favicon.ico');
        return ['email' => $email, 'client_id' => 2];
    }
    if ($input['step'] === 'issue-reset') {
        $issued = app(PasswordResetChallenges::class)->issue('resetemail'.$email, $input['code'] ?? '246810', 2);
        return ['issued' => $issued];
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown authentication policy E2E step.');
    }
    return ['policy' => app(AuthenticationPolicy::class)->values(),
        'password_matches' => PasswordHashes::verify($input['password'], DB::table('clients')->where('id', 2)->value('password')),
        'challenge_exists' => Cache::has('resetemail'.$email),
        'legacy_blacklist_rows' => DB::table('blacklist')->count(),
        'legacy_client_lock' => Cache::get('cwxt_home_login_127.0.0.1__2_block'),
        'admin_status' => DB::table('user')->where('id', 1)->value('user_status')];
};
