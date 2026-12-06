<?php

use Illuminate\Support\Facades\DB;

return static function (array $input): array {
    if ($input['step'] === 'seed') {
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0, 'rate' => '0.14000']);
        DB::table('user')->insert(['id' => 2, 'user_login' => 'e2e-sale', 'user_nickname' => 'E2E Sales', 'user_status' => 1, 'is_sale' => 1]);
        DB::table('clients')->where('id', 2)->update(['credit' => '3.34', 'sale_id' => 2]);
        DB::table('clients')->insert(['id' => 3, 'username' => 'E2E USD Customer', 'email' => 'usd@example.invalid',
            'currency' => 2, 'status' => 1, 'sale_id' => 2, 'defaultgateway' => DB::table('clients')->where('id', 2)->value('defaultgateway')]);
        DB::table('product_groups')->insert(['id' => 71, 'name' => 'E2E Order Group']);
        foreach ([711 => 'E2E Product A', 712 => 'E2E Product B'] as $id => $name) {
            DB::table('products')->insert(['id' => $id, 'gid' => 71, 'name' => $name, 'type' => 'other',
                'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 0, 'pay_hour_cycle' => 1, 'pay_day_cycle' => 1]),
                'host' => json_encode(['rule' => 'e2e', 'prefix' => 'e2e', 'length' => 8]), 'password' => '{}',
                'auto_setup' => '', 'stock_control' => 0, 'retired' => 0]);
        }
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 711, 'currency' => 1, 'monthly' => '12.34', 'annually' => '123.66', 'msetupfee' => 0, 'asetupfee' => 0],
            ['type' => 'product', 'relid' => 712, 'currency' => 1, 'monthly' => '8.32', 'annually' => '88.66', 'msetupfee' => 0, 'asetupfee' => 0],
            ['type' => 'product', 'relid' => 711, 'currency' => 2, 'monthly' => '6.78', 'annually' => '67.89', 'msetupfee' => 0, 'asetupfee' => 0],
            ['type' => 'product', 'relid' => 712, 'currency' => 2, 'monthly' => '4.56', 'annually' => '45.67', 'msetupfee' => 0, 'asetupfee' => 0],
        ]);
        return ['products' => [711, 712], 'client_id' => 2, 'expected_subtotal' => '20.66', 'wallet' => '3.34', 'cash' => '17.32'];
    }
    if ($input['step'] !== 'snapshot') throw new InvalidArgumentException('Unknown orders scenario step');
    $order = DB::table('orders')->where('uid', 2)->orderByDesc('id')->first();
    return ['order' => $order, 'hosts' => $order ? DB::table('host')->where('orderid', $order->id)->orderBy('id')->get() : [],
        'invoices' => DB::table('invoices')->where('uid', 2)->orderBy('id')->get(),
        'client_credit' => DB::table('clients')->where('id', 2)->value('credit')];
};
