<?php

use Illuminate\Support\Facades\DB;

// CLI-only scenario in an owned scratch application. No HTTP setup endpoint.
return static function (array $input): array {
    if ($input['step'] === 'seed') {
        foreach (['shd_allow_email_send' => '0', 'shd_allow_sms_send' => '0', 'cron_host_unsuspend' => '0', 'upgrade_down_product_config' => '1'] as $setting => $value) {
            DB::table('configuration')->updateOrInsert(compact('setting'), compact('value'));
        }
        DB::table('plugin')->whereIn('module', ['mail', 'sms'])->update(['status' => 0]);
        DB::table('product_groups')->insert(['id' => 881, 'name' => 'E2E lifecycle local']);
        foreach ([8811 => ['E2E Monthly Service', 'recurring'], 8812 => ['E2E Original Lifetime', 'onetime'], 8813 => ['E2E Upgraded Lifetime', 'onetime']] as $id => [$name, $type]) {
            DB::table('products')->insert(['id' => $id, 'gid' => 881, 'name' => $name, 'type' => 'other', 'api_type' => 'normal',
                'server_type' => '', 'server_group' => 0, 'auto_setup' => '', 'pay_method' => 'prepayment',
                'pay_type' => json_encode(['pay_type' => $type, 'pay_monthly_cycle' => 1]), 'host' => '{}', 'password' => '{}']);
        }
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 8811, 'currency' => 1, 'monthly' => '12.34', 'onetime' => '0.00', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'product', 'relid' => 8812, 'currency' => 1, 'monthly' => '0.00', 'onetime' => '12.34', 'msetupfee' => 0, 'osetupfee' => 0],
            ['type' => 'product', 'relid' => 8813, 'currency' => 1, 'monthly' => '0.00', 'onetime' => '20.66', 'msetupfee' => 0, 'osetupfee' => 0],
        ]);
        DB::table('product_upgrade_products')->insert([['product_id' => 8812, 'upgrade_product_id' => 8813], ['product_id' => 8813, 'upgrade_product_id' => 8812]]);
        $due = strtotime('2027-01-15 12:00:00 Asia/Shanghai');
        foreach ([88101 => [8811, 'monthly', $due], 88102 => [8812, 'onetime', 0], 88103 => [8813, 'onetime', 0]] as $id => [$product, $cycle, $next]) {
            DB::table('host')->insert(['id' => $id, 'uid' => 2, 'productid' => $product, 'domainstatus' => 'Active',
                'domain' => 'lifecycle-'.$id.'.example.invalid', 'amount' => $id === 88103 ? '20.66' : '12.34', 'firstpaymentamount' => $id === 88103 ? '20.66' : '12.34',
                'billingcycle' => $cycle, 'payment' => 'e2e_manual', 'regdate' => time() - 86400,
                'nextduedate' => $next, 'nextinvoicedate' => $next]);
        }
        return ['renew_host' => 88101, 'upgrade_host' => 88102, 'original_due' => $due,
            'expected_due' => strtotime('2027-02-15 12:00:00 Asia/Shanghai'), 'renew_amount' => '12.34',
            'upgrade_amount' => '8.32', 'new_product' => 8813, 'downgrade_host' => 88103];
    }
    if (in_array($input['step'], ['upgrade', 'quote', 'downgrade', 'downgrade_quote'], true)) {
        // Exercise the production quote/order writer; admin upgrade_product is an
        // explicitly unimplemented legacy route, so this step is CLI use-case coverage.
        $request = App\Http\LegacyRequest::create('/upgrade/upgrade_product', 'POST');
        $request->attributes->set('uid', 2);
        app()->instance('request', $request);
        $downgrade = str_starts_with($input['step'], 'downgrade');
        $result = (new App\Services\Logic\Upgrade())->upgradeProductCommon($downgrade ? 88103 : 88102, $downgrade ? 8812 : 8813, 'onetime', 1, '', 'e2e_manual', in_array($input['step'], ['upgrade', 'downgrade'], true));
        return $result;
    }
    if ($input['step'] !== 'snapshot') throw new InvalidArgumentException('Unknown lifecycle scenario step');
    return ['hosts' => DB::table('host')->whereIn('id', [88101, 88102, 88103])->orderBy('id')->get(),
        'renewals' => DB::table('renew_cycle')->orderBy('id')->get(), 'upgrades' => DB::table('upgrades')->orderBy('id')->get(),
        'dispatches' => DB::table('paid_invoice_dispatches')->orderBy('id')->get(),
        'effects' => DB::table('paid_invoice_effects')->orderBy('dispatch_id')->orderBy('item_id')->orderBy('action')->get(),
        'jobs' => DB::table(config('queue.connections.database.table'))->count(),
        'failed_jobs' => DB::table('failed_jobs')->count(), 'client_credit' => DB::table('clients')->where('id', 2)->value('credit'),
        'credit' => DB::table('credit')->where('uid', 2)->orderBy('id')->get(),
        'accounts' => DB::table('accounts')->where('uid', 2)->orderBy('id')->get(),
        'invoices' => DB::table('invoices')->where('uid', 2)->orderBy('id')->get(),
        'operations' => DB::table('run_maping')->whereIn('host_id', [88101, 88102, 88103])->orderBy('id')->get()];
};
