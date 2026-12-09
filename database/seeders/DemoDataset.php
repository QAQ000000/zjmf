<?php

namespace Database\Seeders;

use App\Support\PasswordHashes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Synthetic records for an explicitly selected, empty demonstration database. */
final class DemoDataset
{
    private int $now;

    public function seed(#[\SensitiveParameter] string $password): array
    {
        $this->now = time();
        $admin = DB::table('user')->where('user_type', 1)->where('user_status', 1)->orderBy('id')->first();
        $department = DB::table('ticket_department')->orderBy('order')->orderBy('id')->value('id');
        if (!$admin || !$department || DB::table('news_type')->whereIn('id', [1, 2])->count() !== 2) {
            throw new LogicException('Install the administrator, departments and content roots before loading demo data.');
        }
        $gateway = $this->gateway();
        $currencies = ['CNY' => $this->currency('CNY', '¥', '元', '1.00000'),
            'USD' => $this->currency('USD', '$', '', '0.14000')];
        $clients = $this->clients($password, $currencies, $gateway['name']);
        [$groups, $products] = $this->catalog($currencies);
        $business = $this->billing($clients, $products, $gateway['name']);
        $tickets = $this->tickets($clients['cny']['id'], $business['hosts']['paid'], (int) $department, $admin);
        $content = $this->content((int) $admin->id);

        return ['version' => 1, 'created_at' => $this->now, 'clients' => $clients, 'groups' => $groups,
            'products' => $products, 'currencies' => $currencies, 'gateway' => $gateway,
            'tickets' => $tickets, 'content' => $content] + $business;
    }

    private function currency(string $code, string $prefix, string $suffix, string $rate): int
    {
        $existing = DB::table('currencies')->where('code', $code)->orderBy('id')->value('id');
        if ($existing) {
            return (int) $existing;
        }
        return DB::table('currencies')->insertGetId(['code' => $code, 'prefix' => $prefix, 'suffix' => $suffix,
            'format' => '3', 'rate' => $rate, 'default' => DB::table('currencies')->where('default', 1)->exists() ? 0 : 1]);
    }

    private function gateway(): array
    {
        $existing = DB::table('plugin')->where('module', 'gateways')->where('name', 'UserCustom16')->first();
        if ($existing) {
            if ((int) $existing->status !== 1) {
                throw new LogicException('The existing offline payment channel must be enabled before loading demo data.');
            }
            return ['id' => (int) $existing->id, 'name' => $existing->name];
        }
        $id = DB::table('plugin')->insertGetId(['name' => 'UserCustom16', 'title' => '线下支付', 'module' => 'gateways',
            'status' => 1, 'description' => '线下支付', 'create_time' => $this->now,
            'config' => json_encode(['module_name' => '线下支付', 'seller_id' => '<p>线下支付</p>'], JSON_UNESCAPED_UNICODE)]);
        return ['id' => $id, 'name' => 'UserCustom16'];
    }

    private function clients(#[\SensitiveParameter] string $password, array $currencies, string $gateway): array
    {
        $strings = array_fill_keys(explode(',', 'avatar,profession,signature,companyname,country,province,city,region,address1,postcode,phonenumber,tax_id,authmodule,authdata,notes,securityqans,cardtype,cardlastfour,cardnum,startdate,expdate,issuenumber,bankname,banktype,bankcode,bankacct,lastloginip,ip,host,pwresetkey'), '');
        $numbers = array_fill_keys(explode(',', 'taxexempt,latefeeoveride,overideduenotices,separateinvoices,disableautocc,billingcid,securityqid,groupid,gatewayid,lastlogin,overrideautoclose,allow_sso,pwresetexpiry'), 0);
        $result = [];
        foreach (['cny' => ['测试客户', 'demo@example.test', 'CNY', '30.66', 1],
            'usd' => ['美元测试客户', 'demo-usd@example.test', 'USD', '0.00', 1],
            'disabled' => ['已关闭测试客户', 'demo-disabled@example.test', 'CNY', '0.00', 2]] as $key => [$name, $email, $currency, $balance, $status]) {
            $id = DB::table('clients')->insertGetId($strings + $numbers + ['uuid' => (string) Str::uuid(),
                'username' => $name, 'email' => $email, 'password' => PasswordHashes::make($password),
                'currency' => $currencies[$currency], 'defaultgateway' => $gateway, 'credit' => $balance, 'status' => $status,
                'language' => 'CN', 'emailoptout' => 1,
                'marketing_emails_opt_in' => 0, 'email_verified' => 1, 'email_remind' => 0, 'is_login_sms_reminder' => 0,
                'create_time' => $this->now, 'update_time' => $this->now, 'api_open' => 0, 'api_password' => '']);
            $result[$key] = ['id' => $id, 'email' => $email, 'currency' => $currencies[$currency], 'balance' => $balance];
        }
        return $result;
    }

    private function catalog(array $currencies): array
    {
        $first = DB::table('product_first_groups')->insertGetId(['name' => '测试商品', 'hidden' => 0, 'order' => -1,
            'create_time' => $this->now, 'update_time' => $this->now]);
        $groups = ['first' => $first];
        foreach (['services' => '月付服务', 'other' => '其他服务'] as $key => $name) {
            $groups[$key] = DB::table('product_groups')->insertGetId(['gid' => $first, 'name' => $name,
                'headline' => $name, 'tagline' => '', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom',
                'disabled_gateways' => '', 'hidden' => 0, 'create_time' => $this->now, 'update_time' => $this->now]);
        }
        $strings = array_fill_keys(['server_type', 'auto_setup', 'billing_cycle_upgrade', 'overages_enabled'], '');
        $numbers = array_fill_keys(explode(',', 'show_domain_options,stock_control,prorata_billing,prorata_date,prorata_charge_next_month,server_group,recurring_cycles,auto_terminate_days,config_options_upgrade,overages_disk_limit,overages_bw_limit,overages_disk_price,overages_bw_price,tax,affiliateonetime,affiliate_pay_amount,retired,is_featured'), 0);
        $config = array_fill_keys(array_map(static fn ($number) => 'config_option'.$number, range(1, 24)), '');
        $products = [];
        foreach (['monthly_basic' => ['基础月付服务', 'services', 'recurring', 'monthly', '12.34', '6.78'],
            'monthly_plus' => ['进阶月付服务', 'services', 'recurring', 'monthly', '20.66', '8.32'],
            'onetime' => ['一次性服务', 'other', 'onetime', 'onetime', '88.66', '12.34'],
            'free' => ['免费服务', 'other', 'free', 'monthly', '0.00', '0.00']] as $key => [$name, $group, $type, $cycle, $cny, $usd]) {
            $products[$key] = DB::table('products')->insertGetId($strings + $numbers + $config + [
                'gid' => $groups[$group], 'name' => $name, 'description' => $name, 'type' => 'other', 'api_type' => 'normal',
                'pay_type' => json_encode(['pay_type' => $type, 'pay_monthly_cycle' => 1]), 'pay_method' => 'prepayment',
                'host' => '{"show":0}', 'password' => '{"show":0}', 'affiliate_pay_type' => 'none', 'qty' => 100,
                'is_bind_phone' => 0, 'hidden' => 0, 'create_time' => $this->now, 'update_time' => $this->now]);
            foreach (['CNY' => $cny, 'USD' => $usd] as $code => $amount) {
                $price = ['type' => 'product', 'relid' => $products[$key], 'currency' => $currencies[$code],
                    'ontrial' => '-1.00', 'ontrialfee' => '0.00'];
                foreach (config('price_type') as [$field, $setup]) {
                    $price[$field] = '-1.00';
                    $price[$setup] = '0.00';
                }
                $price[$cycle] = $amount;
                DB::table('pricing')->insert($price);
            }
        }
        return [$groups, $products];
    }

    private function billing(array $clients, array $products, string $gateway): array
    {
        $invoices = $orders = $hosts = $accounts = [];
        $cases = [
            'unpaid' => ['cny', 'monthly_plus', '20.66', 'Unpaid', 'Pending', '0.00', '0.00', 30],
            'partial' => ['cny', 'monthly_plus', '20.66', 'Unpaid', 'Pending', '12.34', '0.00', 30],
            'paid' => ['cny', 'monthly_plus', '20.66', 'Paid', 'Active', '17.32', '3.34', 3],
            'cancelled' => ['cny', 'monthly_basic', '12.34', 'Cancelled', 'Suspended', '0.00', '0.00', 30],
            'usd' => ['usd', 'monthly_basic', '6.78', 'Unpaid', 'Pending', '0.00', '0.00', 30],
        ];
        foreach ($cases as $key => [$client, $product, $amount, $status, $hostStatus, $cash, $wallet, $days]) {
            $uid = $clients[$client]['id'];
            $invoices[$key] = $this->invoice($uid, $key, $amount, $status, $gateway, $wallet);
            $orders[$key] = DB::table('orders')->insertGetId(['uid' => $uid, 'invoiceid' => $invoices[$key],
                'ordernum' => 'DEMO-'.strtoupper($key), 'status' => $status === 'Paid' ? 'Active' : ($status === 'Cancelled' ? 'Cancelled' : 'Pending'),
                'amount' => $amount, 'payment' => $gateway, 'promo_type' => '', 'delete_time' => 0,
                'create_time' => $this->now - 86400, 'update_time' => $this->now, 'pay_time' => $status === 'Paid' ? $this->now : 0]);
            $hosts[$key] = $this->host($uid, $products[$product], $orders[$key], $key, $amount, $hostStatus, $gateway, $days);
            DB::table('invoice_items')->insert(['invoice_id' => $invoices[$key], 'uid' => $uid, 'type' => 'host',
                'rel_id' => $hosts[$key], 'description' => '测试服务 - '.$key, 'amount' => $amount, 'taxed' => 0,
                'due_time' => $this->now + 86400 * $days, 'payment' => $gateway, 'notes' => '', 'delete_time' => 0]);
            if (bccomp($cash, '0', 2) > 0) {
                $accounts[$key] = DB::table('accounts')->insertGetId(['uid' => $uid, 'invoice_id' => $invoices[$key],
                    'amount_in' => $cash, 'amount_out' => '0.00', 'fees' => '0.00', 'gateway' => $gateway,
                    'currency' => $client === 'usd' ? 'USD' : 'CNY', 'rate' => '1.00000', 'trans_id' => 'DEMO-RECEIPT-'.$key,
                    'description' => '测试线下入账', 'create_time' => $this->now - 3600, 'update_time' => $this->now,
                    'pay_time' => $this->now - 3600, 'delete_time' => 0]);
            }
        }
        $invoices['empty'] = $this->invoice($clients['cny']['id'], 'empty', '0.00', 'Unpaid', $gateway, '0.00', '');
        $wallet = $this->wallet($clients['cny']['id'], $invoices['paid']);
        return compact('invoices', 'orders', 'hosts', 'accounts', 'wallet');
    }

    private function invoice(int $uid, string $key, string $amount, string $status, string $gateway, string $wallet, string $type = 'product'): int
    {
        return DB::table('invoices')->insertGetId(['uid' => $uid, 'invoice_num' => 'DEMO-'.strtoupper($key),
            'type' => $type, 'status' => $status, 'subtotal' => $amount, 'total' => bcsub($amount, $wallet, 2),
            'credit' => $wallet, 'tax' => '0.00', 'tax2' => '0.00', 'taxrate' => '0.00', 'taxrate2' => '0.00',
            'payment' => $gateway, 'create_time' => $this->now - 86400, 'update_time' => $this->now,
            'due_time' => $this->now + 86400 * 7, 'paid_time' => $status === 'Paid' ? $this->now - 3600 : 0,
            'last_capture_attempt' => 0, 'notes' => '', 'delete_time' => 0]);
    }

    private function host(int $uid, int $product, int $order, string $key, string $amount, string $status, string $gateway, int $days): int
    {
        $text = array_fill_keys(['notes', 'subscriptionid', 'assignedips', 'auto_terminate_reason', 'remark'], '');
        return DB::table('host')->insertGetId($text + ['uid' => $uid, 'productid' => $product, 'orderid' => $order,
            'domain' => 'demo-'.$key.'.example.invalid', 'domainstatus' => $status, 'billingcycle' => 'monthly',
            'payment' => $gateway, 'amount' => $amount, 'firstpaymentamount' => $amount, 'last_settle' => 0,
            'regdate' => $this->now - 86400 * 27, 'create_time' => $this->now - 86400 * 27,
            'nextduedate' => $this->now + 86400 * $days, 'nextinvoicedate' => $this->now + 86400 * $days,
            'dedicatedip' => $status === 'Pending' ? '' : '198.51.100.'.($key === 'paid' ? '10' : '11'),
            'suspendreason' => $status === 'Suspended' ? '测试暂停' : '', 'port' => 0]);
    }

    private function wallet(int $uid, int $invoice): array
    {
        $opening = DB::table('credit')->insertGetId(['uid' => $uid, 'description' => '测试初始余额',
            'amount' => '34.00', 'balance' => '34.00', 'operation_type' => '', 'invoice_id' => 0,
            'relid' => 0, 'notes' => '', 'create_time' => $this->now - 86400 * 2, 'aff_refund' => 0]);
        $applied = DB::table('credit')->insertGetId(['uid' => $uid, 'description' => 'Credit Applied to Invoice #'.$invoice,
            'amount' => '3.34', 'balance' => '30.66', 'operation_type' => 'invoice_apply', 'invoice_id' => $invoice,
            'relid' => $invoice, 'notes' => '', 'create_time' => $this->now - 3600, 'aff_refund' => 0]);
        return compact('opening', 'applied');
    }

    private function tickets(int $uid, int $host, int $department, object $admin): array
    {
        $result = [];
        foreach (['open' => ['测试服务咨询', 1], 'closed' => ['已处理的测试工单', 4]] as $key => [$title, $status]) {
            $id = DB::table('ticket')->insertGetId(['tid' => 'DEMO-'.strtoupper($key), 'uid' => $uid, 'dptid' => $department,
                'host_id' => $host, 'title' => $title, 'content' => '测试工单内容', 'priority' => 'medium', 'status' => $status,
                'attachment' => '', 'service' => '', 'cc' => '', 'create_time' => $this->now - 7200,
                'last_reply_time' => $this->now - 1800, 'update_time' => $this->now - 1800]);
            DB::table('ticket_reply')->insert(['tid' => $id, 'uid' => $uid, 'content' => '测试客户补充信息',
                'attachment' => '', 'create_time' => $this->now - 3600, 'admin' => '', 'admin_id' => 0]);
            DB::table('ticket_reply')->insert(['tid' => $id, 'uid' => 0, 'content' => '测试管理员回复',
                'attachment' => '', 'create_time' => $this->now - 1800, 'admin' => $admin->user_login, 'admin_id' => $admin->id]);
            $result[$key] = $id;
        }
        return $result;
    }

    private function content(int $admin): array
    {
        $result = [];
        foreach (['news' => [1, '测试公告', '测试环境公告'], 'help' => [2, '使用帮助', '测试服务使用帮助']] as $key => [$root, $category, $title]) {
            $categoryId = DB::table('news_type')->insertGetId(['parent_id' => $root, 'title' => $category,
                'hidden' => 0, 'status' => $key === 'news' ? 0 : 1, 'sort' => 0]);
            $articleId = DB::table('news_menu')->insertGetId(['admin_id' => $admin, 'parent_id' => $categoryId,
                'title' => $title, 'keywords' => '测试', 'description' => $title, 'head_img' => '', 'read' => 0,
                'hidden' => '0', 'sort' => 0, 'create_time' => $this->now, 'update_time' => $this->now, 'push_time' => $this->now]);
            DB::table('news')->insert(['relid' => $articleId, 'content' => '<p>'.$title.'</p>']);
            $result[$key] = ['category_id' => $categoryId, 'article_id' => $articleId];
        }
        return $result;
    }
}
