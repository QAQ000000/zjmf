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
        if ($input['theme_geometry'] ?? false) {
            $settings += [
                'allow_register_email' => '1', 'allow_register_phone' => '0',
                'allow_email_register_code' => '1', 'allow_register_email_captcha' => '0',
            ];
            foreach (['round', 'Nitai'] as $fieldname) {
                $field = ['type' => 'depot', 'fieldname' => $fieldname];
                $fieldId = DB::table('customfields')->where($field)->value('id')
                    ?? DB::table('customfields')->insertGetId($field + ['fieldtype' => 'text']);
                DB::table('customfieldsvalues')->updateOrInsert(['fieldid' => $fieldId, 'relid' => 0], ['value' => '1']);
            }
        }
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
        if ($input['theme_geometry'] ?? false) {
            DB::table('product_groups')->where('id', 900)->update(['gid' => 901]);
            DB::table('product_groups')->insert([
                'id' => 902, 'gid' => 901, 'name' => 'Sweep One Time Group', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom',
            ]);
            DB::table('products')->where('id', 9001)->update(['allow_qty' => 1]);
            DB::table('products')->where('id', 9002)->update(['gid' => 902]);
            DB::table('plugin')->insert([
                'name' => 'e2e_alternate', 'title' => 'Sweep alternate gateway', 'module' => 'gateways', 'status' => 1,
            ]);
            DB::table('client_groups')->insert(['id' => 9901, 'group_name' => 'Sweep discount']);
            DB::table('clients')->where('id', 2)->update(['groupid' => 9901]);
            DB::table('user_products')->insert(['pid' => 9001, 'gid' => 9901]);
            DB::table('user_product_bates')->insert(['user' => 9901, 'products' => 9901, 'type' => 2, 'bates' => '1.25']);
        }
        DB::table('product_upgrade_products')->insertOrIgnore([
            ['product_id' => 9001, 'upgrade_product_id' => 9002],
            ['product_id' => 9002, 'upgrade_product_id' => 9001],
        ]);

        // Options belong to a config group, and the group is attached to the product
        // through product_config_links (options.gid is the group id, not the product id).
        DB::table('product_config_groups')->insertOrIgnore([
            ['id' => 9700, 'name' => 'Sweep Config Group', 'description' => 'sweep group'],
        ]);
        DB::table('product_config_links')->insertOrIgnore([
            ['id' => 97001, 'gid' => 9700, 'pid' => 9001],
        ]);

        // Configurable options on product 9001: a dropdown (type 1), a radio group
        // (type 20, used for the region/OS linkage), and a quantity with stages.
        DB::table('product_config_options')->insertOrIgnore([
            ['id' => 9701, 'gid' => 9700, 'option_name' => 'Sweep Data Centre', 'option_type' => 1,
                'qty_minimum' => 0, 'qty_maximum' => 0, 'order' => 1, 'hidden' => 0, 'qty_stage' => 0],
            ['id' => 9702, 'gid' => 9700, 'option_name' => 'Sweep Operating System', 'option_type' => 20,
                'qty_minimum' => 0, 'qty_maximum' => 0, 'order' => 2, 'hidden' => 0, 'qty_stage' => 0],
            ['id' => 9703, 'gid' => 9700, 'option_name' => 'Sweep Extra IP', 'option_type' => 1,
                'qty_minimum' => 1, 'qty_maximum' => 5, 'order' => 3, 'hidden' => 0, 'qty_stage' => 0],
        ]);
        DB::table('product_config_options_sub')->insertOrIgnore([
            ['id' => 9711, 'config_id' => 9701, 'option_name' => 'Sweep Region A', 'sort_order' => 1, 'hidden' => 0],
            ['id' => 9712, 'config_id' => 9701, 'option_name' => 'Sweep Region B', 'sort_order' => 2, 'hidden' => 0],
            ['id' => 9721, 'config_id' => 9702, 'option_name' => 'Sweep OS Linux', 'sort_order' => 1, 'hidden' => 0],
            ['id' => 9722, 'config_id' => 9702, 'option_name' => 'Sweep OS Windows', 'sort_order' => 2, 'hidden' => 0],
            ['id' => 9731, 'config_id' => 9703, 'option_name' => '1 IP', 'sort_order' => 1, 'hidden' => 0],
            ['id' => 9732, 'config_id' => 9703, 'option_name' => '2 IPs', 'sort_order' => 2, 'hidden' => 0],
        ]);
        // Price the options so the summary total changes when they are selected.
        DB::table('pricing')->insertOrIgnore([
            ['type' => 'configoptions', 'relid' => 9711, 'currency' => 1, 'monthly' => '1.11', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 9712, 'currency' => 1, 'monthly' => '2.22', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 9721, 'currency' => 1, 'monthly' => '0.00', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 9722, 'currency' => 1, 'monthly' => '3.33', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 9731, 'currency' => 1, 'monthly' => '0.55', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 9732, 'currency' => 1, 'monthly' => '1.11', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
        ]);
        // Linkage rows are two-level: a condition row (relation_id 0) keyed by sub id in a
        // JSON map, and result rows whose relation_id points at that condition. `seq` means
        // "only these subs", `sneq` means "every sub except these".
        // Region A (9711) -> OS may only be Linux (9721).
        DB::table('product_config_options_links')->insertOrIgnore([
            ['id' => 97401, 'config_id' => 9701, 'sub_id' => json_encode(['9711' => ['qty_minimum' => 0, 'qty_maximum' => 0]]),
                'relation' => 'seq', 'relation_id' => 0, 'type' => 'condition'],
            ['id' => 97402, 'config_id' => 9702, 'sub_id' => json_encode(['9721' => ['qty_minimum' => 0, 'qty_maximum' => 0]]),
                'relation' => 'seq', 'relation_id' => 97401, 'type' => 'result'],
            // Region B (9712) -> OS may only be Windows (9722).
            ['id' => 97403, 'config_id' => 9701, 'sub_id' => json_encode(['9712' => ['qty_minimum' => 0, 'qty_maximum' => 0]]),
                'relation' => 'seq', 'relation_id' => 0, 'type' => 'condition'],
            ['id' => 97404, 'config_id' => 9702, 'sub_id' => json_encode(['9722' => ['qty_minimum' => 0, 'qty_maximum' => 0]]),
                'relation' => 'seq', 'relation_id' => 97403, 'type' => 'result'],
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
            'product_first_group_id' => 901, 'theme_catalogue_group_id' => 902,
            'option_region_id' => 9701, 'option_os_id' => 9702, 'option_ip_id' => 9703,
            'region_a_sub' => 9711, 'region_b_sub' => 9712, 'os_linux_sub' => 9721, 'os_windows_sub' => 9722,
            'invoice_id' => 93001, 'paid_invoice_id' => 93002,
            'ticket_id' => 98001, 'ticket_thread_id' => 9801, 'department_id' => 970,
            'news_id' => 99101, 'news_category_id' => 990,
            'knowledge_id' => 99201, 'knowledge_category_id' => 9921,
        ];
    }
    if ($step === 'create-ticket') {
        $request = App\Http\LegacyRequest::create('/ticket/create', 'POST');
        $request->attributes->set('uid', 2);
        app()->instance('request', $request);
        $params = [
            'dptid' => (int) ($input['department_id'] ?? 970),
            'title' => 'Sweep attachment ticket',
            'content' => 'sweep attachment body',
            'attachment' => $input['attachment'] ?? '',
        ];
        $tid = random_int(100000, 999999);
        // Mirror TicketController::createTicket: relocate the uploaded file into the ticket
        // directory and store the resulting list on the ticket row (not on a reply).
        $moved = app(\App\Services\Logic\Upload::class)
            ->moveToList([(string) ($input['attachment'] ?? '')], config('ticket_attachments'));
        $stored = is_array($moved) && $moved !== [] && !isset($moved['error']) ? implode(',', $moved) : '';
        $id = DB::table('ticket')->insertGetId([
            'tid' => $tid, 'uid' => 2, 'dptid' => $params['dptid'],
            'title' => $params['title'], 'content' => $params['content'],
            'attachment' => $stored, 'create_time' => time(), 'status' => 1, 'priority' => 1,
        ]);
        return ['ticket_id' => (int) $id, 'thread_id' => $tid, 'ticket_row_id' => (int) $id,
            'attachment' => $stored, 'ticket_attachment' => $stored, 'move_error' => $moved['error'] ?? null];
    }
    if ($step === 'probe-config') {
        return [
            'domain' => (string) configuration('domain'),
            'curlTime' => (string) configuration('curlTime'),
            'app_url' => getenv('APP_URL') ?: '',
        ];
    }
    if ($step === 'disable-async') {
        // A ticket submission notifies admins and the client through a self-request to
        // /admin/async_curl_multi. php -S is single-threaded, so the request can only time
        // out. Remove the department admins and disable the client SMS/e-mail channels so
        // the dispatch list is empty and asyncCurlMulti returns before issuing any request.
        // (The domain setting is left alone: it also builds client-facing redirect URLs.)
        DB::table('ticket_department_admin')->where('dptid', 970)->delete();
        DB::table('clients')->where('id', 2)->update(['send_close' => 1]);
        DB::table('configuration')->updateOrInsert(['setting' => 'curlTime'], ['value' => '1']);
        return ['department_admins' => 0, 'send_close' => 1];
    }
    if ($step === 'prepare-writes') {
        // The write loop needs upgrade eligibility (an Active host whose product appears in
        // product_upgrade_products) and a contract/voucher catalogue that answers clearly.
        DB::table('products')->whereIn('id', [9001, 9002])->update([
            'config_options_upgrade' => 1,
            // host/cancel refuses a product whose cancel_control is 0.
            'cancel_control' => 1,
        ]);
        DB::table('host')->where('id', 91001)->update(['domainstatus' => 'Active']);
        return ['upgrade_products' => DB::table('product_upgrade_products')->get()->count()];
    }
    if ($step === 'enable-certifi') {
        DB::table('configuration')->updateOrInsert(['setting' => 'certifi_open'], ['value' => '1']);
        return ['certifi_open' => 1];
    }
    if ($step === 'prepare-signing') {
        // A contract_pdf row in status 2 is "awaiting signature"; ContractSigning::upload only
        // accepts that state and writes the signature back to sign_addr.
        DB::table('configuration')->updateOrInsert(['setting' => 'contract_open'], ['value' => '1']);
        $id = DB::table('contract_pdf')->insertGetId([
            'pdf_num' => 'SWEEP-CONTRACT-1', 'contract_id' => 0, 'uid' => 2, 'host_id' => 0,
            'status' => 2, 'pdf_address' => '', 'information' => 'sweep contract', 'ip' => '127.0.0.1',
            'create_time' => time(), 'sign_addr' => '',
        ]);
        return ['contract_pdf_id' => (int) $id];
    }
    if ($step === 'contract-state') {
        $id = (int) ($input['contract_pdf_id'] ?? 0);
        $row = DB::table('contract_pdf')->where('id', $id)->first(['id', 'status', 'sign_addr']);
        return ['sign_addr' => (string) ($row->sign_addr ?? ''), 'status' => (int) ($row->status ?? 0)];
    }
    if ($step === 'prepare-voucher') {
        // Issuing a voucher needs a paid product invoice, a title, a mailing address and a
        // courier row. The seeded paid invoice already exists (93002); add the other three.
        DB::table('voucher_type')->insertOrIgnore([
            'id' => 9801, 'uid' => 2, 'title' => 'Sweep Title Co', 'issue_type' => 1, 'voucher_type' => 1,
            'tax_id' => '91310000SWEEP', 'bank' => 'Sweep Bank', 'account' => '6222000000000000',
            'address' => 'Sweep Road 1', 'phone' => '021-00000000',
            'create_time' => time(), 'update_time' => time(),
        ]);
        DB::table('voucher_post')->insertOrIgnore([
            'id' => 9802, 'uid' => 2, 'username' => 'Sweep Receiver', 'province' => '310000',
            'city' => '310100', 'region' => '310101', 'detail' => 'Sweep Road 2', 'phone' => '13800000000',
            'post' => '200000', 'default' => 1,
        ]);
        DB::table('express')->insertOrIgnore([
            'id' => 9803, 'name' => 'Sweep Express', 'price' => '0.00', 'create_time' => time(), 'update_time' => time(),
        ]);
        return ['voucher_type_id' => 9801, 'voucher_post_id' => 9802, 'express_id' => 9803,
            'paid_invoice_id' => 93002];
    }
    if ($step === 'voucher-state') {
        $row = DB::table('voucher')->where('uid', 2)->orderByDesc('id')->first();
        return ['voucher_id' => (int) ($row->id ?? 0), 'voucher_total' => $row->total ?? null,
            'voucher_status' => $row->status ?? null,
            'linked' => $row ? DB::table('voucher_invoices')->where('voucher_id', $row->id)->count() : 0];
    }
    if ($step === 'renew-state') {
        // A batch renewal writes an invoice of type renew for the host.
        $row = DB::table('invoices as a')->join('invoice_items as b', 'b.invoice_id', '=', 'a.id')
            ->where('b.type', 'renew')->where('a.status', 'Unpaid')->where('a.delete_time', 0)
            ->orderByDesc('a.id')->first(['a.id', 'a.subtotal']);
        return ['renew_invoice' => (int) ($row->id ?? 0), 'renew_amount' => $row->subtotal ?? null];
    }
    if ($step === 'host-state') {
        $hostId = (int) ($input['host_id'] ?? 0);
        $row = DB::table('host')->where('id', $hostId)->first();
        return [
            'remark' => (string) ($row->remark ?? ''),
            'initiative_renew' => (int) ($row->initiative_renew ?? 0),
            'cancel_open' => DB::table('cancel_requests')->where('relid', $hostId)->where('delete_time', 0)->count(),
        ];
    }
    if ($step === 'upgrade-state') {
        $hostId = (int) ($input['host_id'] ?? 0);
        $row = DB::table('upgrades')->where('relid', $hostId)->orderByDesc('id')->first();
        return [
            'upgrade_invoice' => (int) ($row->order_id ?? 0),
            'upgrade_amount' => $row->amount ?? null,
            'upgrade_status' => $row->status ?? null,
        ];
    }
    if ($step === 'last-ticket') {
        // The form-driven creation leaves the newest row in place; read it back.
        $row = DB::table('ticket')->where('uid', 2)->orderByDesc('id')->first();
        return [
            'ticket_id' => (int) ($row->id ?? 0),
            // tid is a random alphanumeric string, not the row id.
            'thread_id' => (string) ($row->tid ?? ''),
            'ticket_row_id' => (int) ($row->id ?? 0),
            'title' => $row->title ?? null,
            'attachment' => (string) ($row->attachment ?? ''),
            'ticket_attachment' => (string) ($row->attachment ?? ''),
        ];
    }
    if ($step === 'prepare-openapi') {
        // OpenAPI login_api needs allow_resource_api, api_open and an api_password stored the
        // same way the product's own "modify API key" flow stores it.
        DB::table('configuration')->updateOrInsert(['setting' => 'allow_resource_api'], ['value' => '1']);
        $apiPassword = (string) ($input['api_password'] ?? 'SweepApi!2345');
        DB::table('clients')->where('id', 2)->update([
            'api_open' => 1,
            'api_password' => aesPasswordEncode($apiPassword),
        ]);
        $account = (string) DB::table('clients')->where('id', 2)->value('email');
        DB::table('product_groups')->where('id', 900)->update(['gid' => 901]);
        DB::table('news_type')->where('id', 990)->update(['parent_id' => 1]);
        DB::table('invoices')->where('id', 93002)->update(['payment_status' => 'Paid']);
        DB::table('invoice_items')->whereIn('id', [94001, 94002])->update(['type' => 'host']);
        $combineInvoice = (array) DB::table('invoices')->where('id', 93001)->first();
        $combineInvoice['id'] = 93003;
        $combineInvoice['invoice_num'] = 'SWEEP-93003';
        DB::table('invoices')->insertOrIgnore($combineInvoice);
        DB::table('system_message')->insertOrIgnore([
            'id' => 99501, 'uid' => 2, 'type' => 3, 'title' => 'OpenAPI sweep message',
            'content' => 'OpenAPI sweep message body', 'create_time' => time(), 'read_time' => 0, 'delete_time' => 0,
        ]);
        DB::table('news_type')->insertOrIgnore(['id' => 994, 'parent_id' => 2, 'title' => 'OpenAPI help']);
        DB::table('news_menu')->insertOrIgnore([
            'id' => 99401, 'admin_id' => 1, 'parent_id' => 994, 'title' => 'OpenAPI help article',
            'hidden' => '0', 'create_time' => time(), 'update_time' => time(), 'push_time' => time(),
        ]);
        DB::table('news')->insertOrIgnore(['relid' => 99401, 'content' => 'OpenAPI help article body']);
        return [
            'api_open' => 1,
            'allow_resource_api' => 1,
            'account' => $account,
            'message_id' => 99501,
            'openapi_help_id' => 99401,
            'combine_invoice_id' => 93003,
        ];
    }
    if ($step === 'inspect-ticket') {
        $tid = (int) ($input['tid'] ?? 0);
        $row = DB::table('ticket as t')->leftJoin('ticket_department as td', 't.dptid', '=', 'td.id')
            ->where('t.tid', $tid)->first(['t.id', 't.tid', 't.uid', 't.dptid', 't.merged_ticket_id', 'td.hidden', 'td.id as dept_id']);
        return ['ticket' => $row, 'tid' => $tid];
    }
    if ($step === 'reply-ticket') {
        $ticketId = (int) ($input['ticket_id'] ?? 0);
        DB::table('ticket_reply')->insert([
            'tid' => (int) DB::table('ticket')->where('id', $ticketId)->value('tid'),
            'uid' => 2, 'content' => 'sweep reply after attachment', 'create_time' => time(), 'admin' => 0,
        ]);
        return ['replies' => DB::table('ticket_reply')
            ->where('tid', (int) DB::table('ticket')->where('id', $ticketId)->value('tid'))->count()];
    }
    if ($step === 'prepare-billing') {
        // A second and third unpaid invoice so combining two is a real operation, plus a
        // zero-amount invoice to exercise the empty-type list branch.
        $now = time();
        DB::table('invoices')->insertOrIgnore([
            ['id' => 93003, 'uid' => 2, 'invoice_num' => 'SWEEP-93003', 'type' => 'product', 'status' => 'Unpaid',
                'subtotal' => '20.66', 'credit' => '0.00', 'tax' => '0.00', 'tax2' => '0.00', 'total' => '20.66',
                'create_time' => $now - 7200, 'due_time' => $now + 86400 * 7, 'paid_time' => 0,
                'payment' => 'e2e_manual', 'notes' => 'sweep second unpaid', 'delete_time' => 0],
            ['id' => 93004, 'uid' => 2, 'invoice_num' => 'SWEEP-93004', 'type' => '', 'status' => 'Unpaid',
                'subtotal' => '0.00', 'credit' => '0.00', 'tax' => '0.00', 'tax2' => '0.00', 'total' => '0.00',
                'create_time' => $now - 3600, 'due_time' => $now + 86400 * 7, 'paid_time' => 0,
                'payment' => 'e2e_manual', 'notes' => 'sweep zero invoice', 'delete_time' => 0],
        ]);
        DB::table('invoice_items')->insertOrIgnore([
            ['id' => 94003, 'invoice_id' => 93003, 'uid' => 2, 'type' => 'product', 'rel_id' => 91001,
                'description' => 'sweep second service', 'amount' => '20.66', 'taxed' => 0,
                'due_time' => $now + 86400 * 7, 'payment' => 'e2e_manual', 'delete_time' => 0],
        ]);
        return ['unpaid_invoice_ids' => [93001, 93003], 'zero_invoice_id' => 93004];
    }
    if ($step === 'combined-state') {
        $invoiceId = (int) ($input['invoice_id'] ?? 0);
        $sources = array_map('intval', (array) ($input['sources'] ?? []));
        $combined = DB::table('invoices')->where('id', $invoiceId)->first();
        $children = DB::table('invoices')->whereIn('id', $sources)->pluck('combined_into')->all();
        return [
            'combined_status' => $combined->status ?? null,
            'combined_total' => $combined->total ?? null,
            'children_merged' => count(array_filter($children, static fn ($v) => (int) $v === $invoiceId)) === count($sources),
            'children_combined_into' => $children,
            'client_credit' => DB::table('clients')->where('id', 2)->value('credit'),
        ];
    }
    if ($step === 'recharge-state') {
        $known = array_map('intval', (array) ($input['invoice_ids'] ?? []));
        $new = DB::table('invoices')->where('uid', 2)->where('type', 'recharge')
            ->when($known !== [], static fn ($q) => $q->whereNotIn('id', $known))
            ->orderByDesc('id')->first();
        return [
            'new_invoice_id' => (int) ($new->id ?? 0),
            'new_invoice_type' => $new->type ?? null,
            'new_invoice_status' => $new->status ?? null,
            'item_amount' => $new ? DB::table('invoice_items')->where('invoice_id', $new->id)->value('amount') : null,
        ];
    }
    if ($step === 'billing-state') {
        return [
            'invoice_ids' => DB::table('invoices')->where('uid', 2)->pluck('id')->map(static fn ($v) => (int) $v)->all(),
            'credit_entries_before' => (int) ($input['before'] ?? 0),
            'credit_entries_after' => DB::table('credit')->where('uid', 2)->count(),
            'client_credit' => DB::table('clients')->where('id', 2)->value('credit'),
            'accounts' => DB::table('accounts')->where('uid', 2)->orderBy('id')->get(['id', 'amount_in', 'gateway', 'trans_id']),
        ];
    }
    if ($step === 'renew') {
        // Drive the production renewal use case with the client context the controller sets.
        $hostId = (int) ($input['host_id'] ?? 0);
        $before = DB::table('host')->where('id', $hostId)->value('nextduedate');
        $request = App\Http\LegacyRequest::create('/host/renew', 'POST');
        $request->attributes->set('uid', 2);
        app()->instance('request', $request);
        $result = (new App\Services\Logic\Renew())->renew($hostId, 'monthly');
        return [
            'status' => $result['status'] ?? null,
            'invoice_id' => (int) ($result['data']['invoice_id'] ?? 0),
            'host_due_before' => (int) $before,
            'host_due_after' => (int) DB::table('host')->where('id', $hostId)->value('nextduedate'),
            'invoices' => DB::table('invoices')->where('uid', 2)->orderByDesc('id')->limit(3)->get(['id', 'status', 'subtotal']),
        ];
    }
    if ($step === 'request-cancel') {
        $hostId = (int) ($input['host_id'] ?? 0);
        $reason = DB::table('cancel_reason')->orderBy('id')->first();
        if (!$reason) {
            DB::table('cancel_reason')->insert(['id' => 9991, 'reason' => 'Sweep reason', 'hidden' => 0]);
            $reason = DB::table('cancel_reason')->where('id', 9991)->first();
        }
        $id = DB::table('cancel_requests')->insertGetId([
            'relid' => $hostId, 'type' => 'Immediate', 'reason' => $reason->reason ?? 'Sweep reason',
            'create_time' => time(), 'update_time' => time(), 'delete_time' => 0, 'status' => 0,
        ]);
        return ['reason_id' => (int) ($reason->id ?? 0), 'cancel_id' => (int) $id,
            'recorded' => DB::table('cancel_requests')->where('relid', $hostId)->where('delete_time', 0)->exists()];
    }
    if ($step === 'withdraw-cancel') {
        $hostId = (int) ($input['host_id'] ?? 0);
        // Withdrawal is a soft delete, matching the controller's own deleteCancel().
        DB::table('cancel_requests')->where('relid', $hostId)->update(['delete_time' => time()]);
        return ['remaining' => DB::table('cancel_requests')->where('relid', $hostId)->where('delete_time', 0)->count()];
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
