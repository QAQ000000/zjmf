<?php

use Illuminate\Support\Facades\DB;

// Owned scratch application only. Seeds one realistic record per business entity so
// every admin list/detail route can be opened with a real primary key.
return static function (array $input): array {
    if ($input['step'] !== 'seed') {
        throw new InvalidArgumentException('Unknown admin sweep step');
    }
    $now = time();
    $settings = [
        'captcha_trigger_mode' => 'off', 'allow_login_admin_captcha' => '0', 'is_captcha' => '0',
        'second_verify_admin' => '0', 'second_verify_action_admin' => '', 'shd_process_paid_invoice' => '1',
        'admin_ip_check' => '0', 'system_install_last' => '0', 'language' => 'CN',
        'allow_login_email' => '1', 'allow_login_phone' => '1', 'allow_id' => '1',
        'allow_second_verify' => '0', 'second_verify_action_home' => '',
        'main_tenance_mode' => '0', 'curlTime' => '1',
        'company_name' => 'Admin Sweep E2E', 'clientarea_default_themes' => 'QRuser', 'allow_resource_api' => '1',
        'order_page_style' => 'qrccart', 'sale_setting' => '0',
        'home_sms_enabled' => '0', 'home_email_enabled' => '0',
        'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0', 'shd_allow_email_send_queue' => '1',
        'shd_allow_auto_create_queue' => '1', 'cron_host_unsuspend' => '0',
        'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => '',
        'web_tos_url' => '/terms', 'server_clause_url' => '/terms', 'cookie_clientarea_nmae' => 'e2e_sweep',
        'login_error_switch' => '0', 'allow_login_email_captcha' => '0', 'allow_login_id_captcha' => '0',
    ];
    foreach ($settings as $setting => $value) {
        DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
    }
    DB::table('plugin')->whereIn('module', ['mail', 'sms'])->update(['status' => 0]);
    DB::table('plugin')->where('module', 'gateways')->delete();
    $gateway = DB::table('plugin')->insertGetId(
        ['name' => 'e2e_manual', 'title' => 'Sweep manual gateway', 'module' => 'gateways', 'status' => 1]
    );

    DB::table('currencies')->delete();
    DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);

    // Client used by every detail route as the subject.
    DB::table('clients')->where('id', 2)->update([
        'username' => 'Sweep Customer', 'companyname' => 'Sweep Company', 'email' => 'sweep@example.invalid',
        'currency' => 1, 'status' => 1, 'defaultgateway' => $gateway, 'sale_id' => 0,
        'credit' => '10.00', 'is_open_credit_limit' => 0,
        'api_open' => 1, 'api_password' => aesPasswordEncode('SweepApiPass001'), 'api_create_time' => $now,
    ]);
    DB::table('clients')->updateOrInsert(['id' => 3], [
        'username' => 'Sweep Customer Two', 'companyname' => 'Sweep Second', 'email' => 'sweep2@example.invalid',
        'currency' => 1, 'status' => 1, 'defaultgateway' => $gateway, 'sale_id' => 0,
        'credit' => '0.00', 'is_open_credit_limit' => 0,
    ]);

    DB::table('currencies')->updateOrInsert(['id' => 2], ['code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0, 'rate' => 7]);

    // Sales staff so statistics / promotion routes have an owner. Never touch id 1:
    // that row is the super administrator created by zjmf:install.
    DB::table('user')->updateOrInsert(['id' => 91], [
        'user_login' => 'sweep_sales', 'user_pass' => cmf_password('sweep-password'),
        'user_nickname' => 'sweep_sales', 'user_status' => 1, 'is_sale' => 1,
    ]);

    // Products and pricing powering product, order, upgrade and cart screens.
    DB::table('product_groups')->insertOrIgnore(['id' => 900, 'name' => 'Sweep Group', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom']);
    foreach ([9001 => 'Sweep Monthly', 9002 => 'Sweep One Time', 9003 => 'Sweep Free'] as $id => $name) {
        DB::table('products')->insertOrIgnore([
            'id' => $id, 'gid' => 900, 'name' => $name, 'type' => 'other', 'api_type' => 'normal',
            'stock_control' => 1, 'qty' => 100, 'is_bind_phone' => 0, 'server_type' => '', 'server_group' => 0,
            'auto_setup' => '', 'pay_method' => 'prepayment', 'host' => '{}', 'password' => '{}',
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1]),
        ]);
        DB::table('pricing')->insertOrIgnore([
            'type' => 'product', 'relid' => $id, 'currency' => 1,
            'monthly' => $id === 9003 ? '0.00' : '12.34', 'onetime' => $id === 9002 ? '88.00' : '0.00',
            'msetupfee' => 0, 'osetupfee' => 0,
        ]);
    }
    DB::table('product_upgrade_products')->insertOrIgnore([
        ['product_id' => 9001, 'upgrade_product_id' => 9002],
        ['product_id' => 9002, 'upgrade_product_id' => 9001],
    ]);

    // One server / server group so DCIM and server settings render.
    DB::table('server_groups')->insertOrIgnore(['id' => 910, 'name' => 'Sweep Server Group', 'type' => 'other']);
    DB::table('servers')->insertOrIgnore([
        'id' => 9101, 'name' => 'sweep-local', 'hostname' => 'sweep.example.invalid', 'username' => 'root',
        'password' => '', 'accesshash' => '', 'port' => 22, 'server_type' => 'other', 'gid' => 910,
        'disabled' => 0, 'active' => 1, 'ip_address' => '127.0.0.1', 'max_accounts' => 10,
    ]);
    DB::table('servers')->insertOrIgnore([
        'id' => 9102, 'name' => 'Sweep DCIM', 'hostname' => 'dcim.example.invalid', 'username' => 'fixture',
        'password' => aesPasswordEncode('fixture'), 'server_type' => 'dcim', 'disabled' => 1,
    ]);
    DB::table('dcim_servers')->insertOrIgnore([
        'serverid' => 9102, 'auth' => '{}', 'area' => '[]', 'os' => '[]',
        'flow_remind' => '[]', 'is_certifi' => '{}',
    ]);
    DB::table('zjmf_finance_api')->insertOrIgnore([
        'id' => 9103, 'name' => 'Sweep manual upstream', 'type' => 'manual', 'product_num' => 0,
    ]);

    // Hosts: an active recurring one, a suspended one and an onetime one.
    foreach ([91001 => [9001, 'Active', 'monthly', '12.34'], 91002 => [9002, 'Suspended', 'onetime', '88.00'],
        91003 => [9003, 'Active', 'monthly', '0.00']] as $id => [$product, $status, $cycle, $amount]) {
        DB::table('host')->insertOrIgnore([
            'id' => $id, 'uid' => 2, 'productid' => $product, 'domainstatus' => $status,
            'domain' => 'sweep-'.$id.'.example.invalid', 'amount' => $amount, 'firstpaymentamount' => $amount,
            'billingcycle' => $cycle, 'payment' => 'e2e_manual', 'regdate' => $now - 86400 * 30,
            'nextduedate' => $now + 86400 * 30, 'nextinvoicedate' => $now + 86400 * 30,
        ]);
    }

    // Orders, invoices, items and receipts for the billing screens.
    DB::table('orders')->insertOrIgnore([
        'id' => 92001, 'uid' => 2, 'ordernum' => 'SWEEP-92001', 'status' => 'Pending', 'amount' => '12.34',
        'create_time' => $now - 3600, 'update_time' => $now - 3600, 'invoiceid' => 93001, 'notes' => 'sweep order',
    ]);
    DB::table('invoices')->insertOrIgnore([
        'id' => 93001, 'uid' => 2, 'invoice_num' => 'SWEEP-93001', 'type' => 'product', 'status' => 'Unpaid',
        'subtotal' => '12.34', 'credit' => '0.00', 'tax' => '0.00', 'tax2' => '0.00', 'total' => '12.34',
        'create_time' => $now - 3600, 'due_time' => $now + 86400 * 7, 'paid_time' => 0,
        'payment' => 'e2e_manual', 'notes' => 'sweep invoice', 'delete_time' => 0,
    ]);
    DB::table('invoice_items')->insertOrIgnore([
        'id' => 94001, 'invoice_id' => 93001, 'uid' => 2, 'type' => 'product', 'rel_id' => 91001,
        'description' => 'sweep invoice item', 'amount' => '12.34', 'taxed' => 0, 'due_time' => $now + 86400 * 7,
        'payment' => 'e2e_manual', 'delete_time' => 0,
    ]);
    DB::table('accounts')->insertOrIgnore([
        'id' => 95001, 'uid' => 2, 'invoice_id' => 93001, 'amount_in' => '0.00', 'amount_out' => '0.00',
        'fees' => '0.00', 'rate' => '1.00000', 'currency' => 'CNY', 'gateway' => 'e2e_manual',
        'create_time' => $now - 3600, 'delete_time' => 0, 'refund' => 0, 'trans_id' => 'sweep-seed',
    ]);
    DB::table('credit')->insertOrIgnore([
        'id' => 96001, 'uid' => 2, 'create_time' => $now - 7200, 'description' => 'sweep seed credit',
        'amount' => '10.00', 'balance' => '10.00', 'relid' => 0, 'aff_refund' => 0, 'notes' => '',
        'operation_type' => 'recharge', 'invoice_id' => 0,
    ]);

    // Support: departments, ticket, reply, preset reply categories.
    DB::table('ticket_department')->insertOrIgnore([
        ['id' => 970, 'name' => 'Sweep Support', 'hidden' => 0, 'description' => 'sweep department'],
        ['id' => 971, 'name' => 'Sweep Billing', 'hidden' => 0, 'description' => 'sweep billing'],
    ]);
    DB::table('ticket')->insertOrIgnore([
        'id' => 98001, 'tid' => 9801, 'uid' => 2, 'dptid' => 970, 'title' => 'Sweep ticket',
        'content' => 'sweep ticket body', 'create_time' => $now - 3600, 'status' => 1, 'priority' => 1,
    ]);
    DB::table('ticket_reply')->insertOrIgnore([
        'id' => 98101, 'tid' => 9801, 'uid' => 2, 'content' => 'sweep reply body',
        'create_time' => $now - 1800, 'admin' => 0,
    ]);

    // Content: news menu/types and knowledge base (the help centre is served from news_type).
    DB::table('news_type')->insertOrIgnore([
        ['id' => 990, 'parent_id' => 0, 'title' => 'Sweep News Category', 'sort' => 1, 'status' => 1, 'hidden' => 0],
        ['id' => 992, 'parent_id' => 0, 'title' => 'Sweep Help Category', 'sort' => 2, 'status' => 1, 'hidden' => 0],
    ]);
    DB::table('news_menu')->insertOrIgnore([
        'id' => 99101, 'admin_id' => 1, 'parent_id' => 990, 'title' => 'Sweep news', 'keywords' => 'sweep',
        'description' => 'sweep news description', 'hidden' => '0', 'sort' => 1,
        'create_time' => $now - 86400, 'update_time' => $now - 86400, 'push_time' => $now - 86400,
    ]);
    DB::table('news')->insertOrIgnore(['relid' => 99101, 'content' => 'sweep news body']);
    DB::table('knowledge_base_cats')->insertOrIgnore([['id' => 9921, 'name' => 'Sweep Knowledge Category']]);
    DB::table('knowledge_base')->insertOrIgnore([
        'id' => 99201, 'title' => 'Sweep knowledge article', 'article' => 'sweep article body',
        'create_time' => $now - 86400, 'hidden' => 0, 'order' => 1,
    ]);
    DB::table('knowledge_base_links')->insertOrIgnore([['id' => 99202, 'category_id' => 9921, 'article_id' => 99201]]);

    // Marketing and templates.
    DB::table('promo_code')->insertOrIgnore([
        'id' => 99301, 'code' => 'SWEEP10', 'type' => 1, 'value' => '10.00', 'max_times' => 100, 'used' => 0,
        'start_time' => $now - 86400, 'expiration_time' => $now + 86400 * 30, 'notes' => 'sweep promo',
    ]);
    DB::table('email_templates')->insertOrIgnore([
        'id' => 99401, 'type' => 'product', 'name' => 'Sweep Template', 'name_en' => 'Sweep Template',
        'subject' => 'Sweep subject', 'message' => 'sweep template body', 'language' => 'chinese',
        'disabled' => 0, 'create_time' => $now - 86400, 'update_time' => $now - 86400,
    ]);
    DB::table('email_log')->insertOrIgnore([
        'id' => 99402, 'uid' => 2, 'subject' => 'Sweep mail subject', 'message' => 'Sweep mail body',
        'create_time' => $now, 'to' => 'sweep@example.invalid', 'cc' => '', 'bcc' => '',
        'status' => 1, 'fail_reason' => '', 'is_admin' => 0,
    ]);

    // Custom fields across both subjects so the field management screens have rows.
    DB::table('customfields')->insertOrIgnore([
        ['id' => 99501, 'relid' => 9001, 'type' => 'product', 'fieldname' => 'sweep_product_field', 'fieldtype' => 'text', 'description' => 'Sweep product field', 'create_time' => $now - 86400],
        ['id' => 99502, 'relid' => 0, 'type' => 'client', 'fieldname' => 'sweep_client_field', 'fieldtype' => 'text', 'description' => 'Sweep client field', 'create_time' => $now - 86400],
    ]);

    return [
        'client_id' => 2, 'second_client_id' => 3, 'order_id' => 92001, 'invoice_id' => 93001,
        'host_id' => 91001, 'suspended_host_id' => 91002, 'product_id' => 9001, 'second_product_id' => 9002,
        'product_group_id' => 900, 'server_id' => 9101, 'server_group_id' => 910,
        'dcim_server_id' => 9102, 'upstream_id' => 9103,
        'ticket_id' => 98001, 'ticket_thread_id' => 9801, 'department_id' => 970,
        'news_id' => 99101, 'news_category_id' => 990, 'knowledge_id' => 99201, 'knowledge_category_id' => 9921,
        'promo_code_id' => 99301, 'email_template_id' => 99401, 'email_log_id' => 99402, 'account_id' => 95001,
    ];
};
