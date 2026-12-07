<?php

use Illuminate\Support\Facades\DB;

// Owned scratch application only. Seeds the client-area entities the front-end sweep
// needs so every page opens with a real record instead of a redirect or empty table.
return static function (array $input): array {
    $step = $input['step'] ?? 'seed';
    $now = time();

    // The front-end login needs email+password live, so the password supplied by the
    // runner is written here rather than left to the install default.
    $password = (string) ($input['password'] ?? '');

    if ($step === 'seed') {
        $settings = [
            'clientarea_default_themes' => 'QRuser', 'order_page_style' => 'qrccart',
            // Email-only login: the email tab is the active one when phone login is off.
            'allow_login_email' => '1', 'allow_login_phone' => '0', 'allow_id' => '1',
            'allow_second_verify' => '0', 'second_verify_action_home' => '',
            'login_error_switch' => '0', 'allow_login_email_captcha' => '0', 'allow_login_id_captcha' => '0',
            'allow_new_login_template' => '', 'main_tenance_mode' => '0',
            'home_sms_enabled' => '0', 'home_email_enabled' => '0',
            'shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0',
            'shd_allow_email_send_queue' => '1', 'shd_allow_auto_create_queue' => '1',
            'sale_setting' => '0', 'cookie_clientarea_nmae' => 'e2e_home',
            'web_logo' => '', 'logo' => '', 'login_logo' => '', 'web_favicon' => '', 'custom_logo' => '',
            'web_tos_url' => '/terms', 'server_clause_url' => '/terms',
            'contract_open' => '0', 'credit_limit_open' => '0',
            'shd_process_paid_invoice' => '1', 'cancellation_time' => '1',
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

        // The client the sweep logs in as. Password comes from the runner so the real
        // login form accepts it.
        DB::table('clients')->where('id', 2)->update([
            'username' => 'Sweep Client', 'companyname' => 'Sweep Company',
            'email' => 'sweep-client@example.invalid',
            'password' => $password !== '' ? cmf_password($password) : DB::table('clients')->where('id', 2)->value('password'),
            'currency' => 1, 'status' => 1, 'defaultgateway' => $gateway, 'sale_id' => 0,
            'credit' => '100.00', 'is_open_credit_limit' => 0,
            'phonenumber' => '13800000000', 'phone_code' => '86',
            'country' => 'CN', 'province' => '440000', 'city' => '440300', 'region' => '440305',
        ]);

        // Products: a recurring one for cart configuration and a onetime one.
        DB::table('product_groups')->insertOrIgnore([
            'id' => 900, 'name' => 'Sweep Group', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom',
        ]);
        DB::table('product_first_groups')->insertOrIgnore(['id' => 901, 'name' => 'Sweep First Group', 'hidden' => 0]);
        foreach ([9001 => 'Sweep Monthly', 9002 => 'Sweep One Time'] as $id => $name) {
            DB::table('products')->insertOrIgnore([
                'id' => $id, 'gid' => 900, 'name' => $name, 'type' => 'other', 'api_type' => 'normal',
                'stock_control' => 1, 'qty' => 100, 'is_bind_phone' => 0, 'server_type' => '', 'server_group' => 0,
                'auto_setup' => '', 'pay_method' => 'prepayment', 'host' => '{"show":0}', 'password' => '{"show":0}',
                'pay_type' => json_encode(['pay_type' => $id === 9002 ? 'onetime' : 'recurring', 'pay_monthly_cycle' => 1]),
                'hidden' => 0, 'is_domain' => 0,
            ]);
            DB::table('pricing')->insertOrIgnore([
                'type' => 'product', 'relid' => $id, 'currency' => 1,
                'monthly' => $id === 9002 ? '0.00' : '12.34',
                'onetime' => $id === 9002 ? '88.00' : '0.00',
                'msetupfee' => 0, 'osetupfee' => 0,
            ]);
        }
        DB::table('product_upgrade_products')->insertOrIgnore([
            ['product_id' => 9001, 'upgrade_product_id' => 9002],
            ['product_id' => 9002, 'upgrade_product_id' => 9001],
        ]);

        // Hosts: an active one (service list + detail) and a suspended one.
        foreach ([91001 => [9001, 'Active'], 91002 => [9002, 'Suspended']] as $id => [$product, $status]) {
            DB::table('host')->insertOrIgnore([
                'id' => $id, 'uid' => 2, 'productid' => $product, 'domainstatus' => $status,
                'domain' => 'sweep-'.$id.'.example.invalid', 'amount' => '12.34', 'firstpaymentamount' => '12.34',
                'billingcycle' => 'monthly', 'payment' => 'e2e_manual', 'regdate' => $now - 86400 * 30,
                'nextduedate' => $now + 86400 * 30, 'nextinvoicedate' => $now + 86400 * 30,
            ]);
        }

        // Billing: an unpaid invoice with an item, a paid one, and a zero-amount record.
        DB::table('invoices')->insertOrIgnore([
            ['id' => 93001, 'uid' => 2, 'invoice_num' => 'SWEEP-93001', 'type' => 'product', 'status' => 'Unpaid',
                'subtotal' => '12.34', 'credit' => '0.00', 'tax' => '0.00', 'tax2' => '0.00', 'total' => '12.34',
                'create_time' => $now - 3600, 'due_time' => $now + 86400 * 7, 'paid_time' => 0,
                'payment' => 'e2e_manual', 'notes' => 'sweep unpaid', 'delete_time' => 0],
            ['id' => 93002, 'uid' => 2, 'invoice_num' => 'SWEEP-93002', 'type' => 'product', 'status' => 'Paid',
                'subtotal' => '88.00', 'credit' => '0.00', 'tax' => '0.00', 'tax2' => '0.00', 'total' => '88.00',
                'create_time' => $now - 86400 * 5, 'due_time' => $now - 86400 * 4, 'paid_time' => $now - 86400 * 4,
                'payment' => 'e2e_manual', 'notes' => 'sweep paid', 'delete_time' => 0],
        ]);
        DB::table('invoice_items')->insertOrIgnore([
            ['id' => 94001, 'invoice_id' => 93001, 'uid' => 2, 'type' => 'product', 'rel_id' => 91001,
                'description' => 'sweep monthly service', 'amount' => '12.34', 'taxed' => 0,
                'due_time' => $now + 86400 * 7, 'payment' => 'e2e_manual', 'delete_time' => 0],
            ['id' => 94002, 'invoice_id' => 93002, 'uid' => 2, 'type' => 'product', 'rel_id' => 91002,
                'description' => 'sweep onetime service', 'amount' => '88.00', 'taxed' => 0,
                'due_time' => $now - 86400 * 4, 'payment' => 'e2e_manual', 'delete_time' => 0],
        ]);
        DB::table('accounts')->insertOrIgnore([
            'id' => 95001, 'uid' => 2, 'invoice_id' => 93002, 'amount_in' => '88.00', 'amount_out' => '0.00',
            'fees' => '0.00', 'rate' => '1.00000', 'currency' => 'CNY', 'gateway' => 'e2e_manual',
            'create_time' => $now - 86400 * 4, 'delete_time' => 0, 'refund' => 0, 'trans_id' => 'sweep-paid',
        ]);
        DB::table('credit')->insertOrIgnore([
            'id' => 96001, 'uid' => 2, 'create_time' => $now - 7200, 'description' => 'sweep credit',
            'amount' => '100.00', 'balance' => '100.00', 'relid' => 0, 'aff_refund' => 0, 'notes' => '',
            'operation_type' => 'recharge', 'invoice_id' => 0,
        ]);

        // Support: a department and a ticket with a reply so the list and detail render.
        DB::table('ticket_department')->insertOrIgnore([
            ['id' => 970, 'name' => 'Sweep Support', 'hidden' => 0, 'description' => 'sweep department'],
        ]);
        DB::table('ticket')->insertOrIgnore([
            'id' => 98001, 'tid' => 9801, 'uid' => 2, 'dptid' => 970, 'title' => 'Sweep ticket',
            'content' => 'sweep ticket body', 'create_time' => $now - 3600, 'status' => 1, 'priority' => 1,
        ]);
        DB::table('ticket_reply')->insertOrIgnore([
            'id' => 98101, 'tid' => 9801, 'uid' => 2, 'content' => 'sweep reply body',
            'create_time' => $now - 1800, 'admin' => 0,
        ]);

        // Content: news and knowledge base so the public pages have a row to open.
        DB::table('news_type')->insertOrIgnore([
            ['id' => 990, 'parent_id' => 0, 'title' => 'Sweep News', 'sort' => 1, 'status' => 1, 'hidden' => 0],
        ]);
        DB::table('news_menu')->insertOrIgnore([
            'id' => 99101, 'admin_id' => 1, 'parent_id' => 990, 'title' => 'Sweep news article',
            'keywords' => 'sweep', 'description' => 'sweep news description', 'hidden' => '0', 'sort' => 1,
            'create_time' => $now - 86400, 'update_time' => $now - 86400, 'push_time' => $now - 86400,
        ]);
        DB::table('news')->insertOrIgnore(['relid' => 99101, 'content' => 'sweep news body']);
        DB::table('knowledge_base_cats')->insertOrIgnore([['id' => 9921, 'name' => 'Sweep Knowledge']]);
        DB::table('knowledge_base')->insertOrIgnore([
            'id' => 99201, 'title' => 'Sweep knowledge article', 'article' => 'sweep article body',
            'create_time' => $now - 86400, 'hidden' => 0, 'order' => 1,
        ]);
        DB::table('knowledge_base_links')->insertOrIgnore([
            ['id' => 99202, 'category_id' => 9921, 'article_id' => 99201],
        ]);

        // Download catalogue so /downloads is not empty.
        DB::table('downloadcats')->insertOrIgnore(['id' => 9931, 'name' => 'Sweep Downloads', 'hidden' => 0]);

        return [
            'email' => 'sweep-client@example.invalid', 'client_id' => 2,
            'host_id' => 91001, 'suspended_host_id' => 91002,
            'product_id' => 9001, 'onetime_product_id' => 9002, 'product_group_id' => 900,
            'invoice_id' => 93001, 'paid_invoice_id' => 93002,
            'ticket_id' => 98001, 'ticket_thread_id' => 9801, 'department_id' => 970,
            'news_id' => 99101, 'news_category_id' => 990,
            'knowledge_id' => 99201, 'knowledge_category_id' => 9921,
        ];
    }
    if ($step !== 'snapshot') {
        throw new InvalidArgumentException('Unknown front-end sweep step');
    }
    return [
        'clients' => DB::table('clients')->whereIn('id', [2])->get(),
        'hosts' => DB::table('host')->where('uid', 2)->orderBy('id')->get(),
        'invoices' => DB::table('invoices')->where('uid', 2)->orderBy('id')->get(),
    ];
};
