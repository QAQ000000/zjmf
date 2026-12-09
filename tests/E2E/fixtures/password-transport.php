<?php

use App\Support\PasswordHashes;
use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if (!str_starts_with(DB::connection()->getDatabaseName(), 'zjmf_test_')) {
        throw new RuntimeException('Password E2E requires an isolated database.');
    }
    if ($input['step'] === 'seed') {
        foreach (['clientarea_default_themes' => 'QRuser', 'allow_new_login_template' => '',
            'allow_login_email' => '1', 'allow_login_phone' => '0', 'allow_id' => '1',
            'allow_register_email' => '1', 'allow_register_phone' => '0', 'allow_email_register_code' => '0',
            'allow_register_email_captcha' => '0', 'login_register_custom_require' => '[]',
            'allow_second_verify' => '0', 'second_verify_home' => '0', 'second_verify_action_home' => '',
            'login_error_switch' => '0', 'allow_login_email_captcha' => '0', 'allow_login_id_captcha' => '0',
            'main_tenance_mode' => '0', 'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0',
            'home_email_enabled' => '0', 'home_sms_enabled' => '0', 'sale_setting' => '0',
            'cookie_clientarea_nmae' => 'e2e_password_transport',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => ''] as $setting => $value) {
            DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
        }
        DB::table('clients')->where('id', 2)->update(['email' => 'password-transport@example.invalid',
            'password' => cmf_password($input['password']), 'lastlogin' => 0, 'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        $field = DB::table('customfields')->insertGetId(['type' => 'depot', 'fieldname' => 'tfs', 'fieldtype' => 'text']);
        DB::table('customfieldsvalues')->insert(['fieldid' => $field, 'relid' => 0, 'value' => '1']);
        $root = (string) getenv('ZJMF_E2E_ROOT');
        copy($root.'/public/themes/clientarea/QRuser/favicon.ico', $root.'/public/favicon.ico');

        return ['client_id' => 2, 'email' => 'password-transport@example.invalid'];
    }
    if ($input['step'] !== 'snapshot') {
        throw new InvalidArgumentException('Unknown password E2E step.');
    }
    $client = DB::table('clients')->where('id', 2)->first();

    $registered = DB::table('clients')->where('email', 'registered-transport@example.invalid')->first();
    return ['client_id' => $client->id, 'lastlogin' => $client->lastlogin,
        'password_matches' => PasswordHashes::verify($input['password'], $client->password),
        'registered' => $registered ? ['id' => $registered->id,
            'password_matches' => PasswordHashes::verify($input['registration_password'] ?? '', $registered->password)] : null,
        'clients' => DB::table('clients')->count()];
};
