<?php

use App\Support\PasswordHashes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if (!str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('OAuth E2E requires an isolated database.');
    }
    $email = 'oauth-callback@example.invalid';
    if ($input['step'] === 'seed') {
        foreach (['clientarea_default_themes' => 'QRuser', 'allow_new_login_template' => '',
            'allow_login_email' => '1', 'allow_login_phone' => '0', 'allow_id' => '1',
            'allow_second_verify' => '0', 'second_verify_home' => '0', 'second_verify_action_home' => '',
            'captcha_trigger_mode' => 'off', 'allow_login_email_captcha' => '0', 'allow_login_id_captcha' => '0',
            'main_tenance_mode' => '0', 'sale_setting' => '0', 'oauth_redirect_allowlist' => '',
            'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0', 'shd_allow_email_send_queue' => '1',
            'home_email_enabled' => '0', 'home_sms_enabled' => '0', 'cookie_clientarea_nmae' => 'e2e_oauth_callback',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => ''] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->where('id', 2)->update(['email' => $email,
            'password' => PasswordHashes::make($input['password']), 'lastlogin' => 0,
            'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        $root = (string) getenv('ZJMF_E2E_ROOT');
        copy($root.'/public/themes/clientarea/QRuser/favicon.ico', $root.'/public/favicon.ico');
        return ['client_id' => 2, 'email' => $email, 'cookie' => 'e2e_oauth_callback'];
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown OAuth E2E step.');
    }
    $client = DB::table('clients')->where('id', 2)->first();
    return ['client_id' => $client->id, 'lastlogin' => $client->lastlogin,
        'allowlist' => configuration('oauth_redirect_allowlist'),
        'password_matches' => PasswordHashes::verify($input['password'], $client->password),
        'grants' => array_map(static fn (string $token): bool => Cache::has('oauth_access_token_'.$token), $input['tokens'] ?? [])];
};
