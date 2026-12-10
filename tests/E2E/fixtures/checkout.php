<?php

use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if ($input['step'] === 'seed') {
        foreach (['clientarea_default_themes' => 'QRuser', 'order_page_style' => 'qrccart', 'allow_login_email' => '1', 'allow_login_phone' => '0',
            'allow_id' => '1', 'allow_second_verify' => '0', 'second_verify_action_home' => '', 'allow_new_login_template' => '',
            'login_error_switch' => '0', 'allow_login_email_captcha' => '0', 'allow_login_id_captcha' => '0', 'main_tenance_mode' => '0',
            'cookie_clientarea_nmae' => 'e2e_checkout_client', 'home_sms_enabled' => '0', 'home_email_enabled' => '0',
            'shd_allow_email_send_queue' => '1', 'shd_allow_auto_create_queue' => '1', 'sale_setting' => '0',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => '', 'web_tos_url' => '/terms', 'server_clause_url' => '/terms'] as $setting => $value) {
            DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
        }
        DB::table('clients')->where('id', 2)->update(['email' => 'checkout@example.invalid', 'password' => cmf_password($input['password']), 'credit' => '3.34']);
        DB::table('plugin')->where('module', 'gateways')->delete();
        $gateway = DB::table('plugin')->insertGetId(['name' => 'E2eCheckout', 'title' => '测试隔离网关', 'status' => 1, 'module' => 'gateways']);
        DB::table('clients')->where('id', 2)->update(['defaultgateway' => $gateway]);
        DB::table('product_groups')->insert(['id' => 81, 'name' => 'E2E Checkout Group', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom']);
        DB::table('products')->insert(['id' => 811, 'gid' => 81, 'name' => 'E2E Checkout Service', 'type' => 'other',
            'api_type' => 'normal', 'stock_control' => 1, 'qty' => 10, 'is_bind_phone' => 0, 'allow_qty' => 1,
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}', 'host' => '{"show":0}', 'password' => '{"show":0}', 'auto_setup' => '']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 811, 'currency' => 1, 'monthly' => '20.66', 'msetupfee' => 0]);
        $root = (string) getenv('ZJMF_E2E_ROOT');
        $driver = $root.'/public/plugins/gateways/e2e_checkout';
        mkdir($driver.'/controller', 0755, true);
        copy(__DIR__.'/../support/checkout-driver.php', $driver.'/E2eCheckoutPlugin.php');
        file_put_contents($driver.'/controller/IndexController.php', "<?php\nrequire_once dirname(__DIR__).'/E2eCheckoutPlugin.php';\n");
        file_put_contents($root.'/.e2e-gateway-key', bin2hex(random_bytes(32)));chmod($root.'/.e2e-gateway-key', 0600);
        if (is_file($root.'/public/themes/clientarea/QRuser/favicon.ico')) copy($root.'/public/themes/clientarea/QRuser/favicon.ico', $root.'/public/favicon.ico');
        return ['product' => 811, 'price' => '20.66', 'wallet' => '3.34', 'cash' => '17.32', 'email' => 'checkout@example.invalid'];
    }
    if ($input['step'] === 'block') DB::table('products')->where('id', 811)->update(['is_bind_phone' => 1]);
    elseif ($input['step'] === 'unblock') DB::table('products')->where('id', 811)->update(['is_bind_phone' => 0]);
    elseif ($input['step'] === 'full-wallet') DB::table('clients')->where('id', 2)->update(['credit' => '30.66']);
    elseif ($input['step'] !== 'snapshot') throw new RuntimeException('Unknown checkout fixture step');
    return ['orders' => DB::table('orders')->where('uid', 2)->orderBy('id')->get(),
        'invoices' => DB::table('invoices')->where('uid', 2)->orderBy('id')->get(),
        'items' => DB::table('invoice_items')->where('uid', 2)->orderBy('id')->get(),
        'hosts' => DB::table('host')->where('uid', 2)->orderBy('id')->get(),
        'accounts' => DB::table('accounts')->where('uid', 2)->orderBy('id')->get(),
        'credit_entries' => DB::table('credit')->where('uid', 2)->orderBy('id')->get(),
        'balance' => DB::table('clients')->where('id', 2)->value('credit'),
        'stock' => DB::table('products')->where('id', 811)->value('qty'),
        'dispatches' => DB::table('paid_invoice_dispatches')->orderBy('id')->get()];
};
