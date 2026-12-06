<?php

use Illuminate\Support\Facades\DB;

// Called only by the owned scratch application's CLI scenario dispatcher.
return static function (array $input): array {
    if (($input['step'] ?? 'seed') === 'snapshot') {
        return ['host_count' => DB::table('host')->where('uid', 2)->count(),
            'foreign_host_count' => DB::table('host')->where('uid', 3)->count(),
            'current' => DB::table('host')->where('id', 100001)->first(['id', 'uid', 'domainstatus']),
            'switched' => DB::table('host')->where('id', 100007)->first(['id', 'uid', 'domainstatus']),
            'invoice_types' => DB::table('invoices')->where('uid', 2)->orderBy('id')->get(['id', 'type', 'subtotal', 'status'])];
    }
    if (($input['step'] ?? 'seed') !== 'seed') throw new RuntimeException('Unknown hosts scenario step');
    DB::table('clients')->insert(['id' => 3, 'username' => 'E2E Foreign Customer', 'currency' => 1, 'status' => 1, 'sale_id' => 0]);
    DB::table('product_groups')->insert(['id' => 900001, 'name' => 'E2E Local Services']);
    DB::table('products')->insert(['id' => 900001, 'gid' => 900001, 'type' => 'other',
        'name' => 'E2E Local Service', 'api_type' => 'normal', 'server_type' => '', 'auto_setup' => '',
        'pay_type' => json_encode(['pay_type' => 'free']), 'host' => '{}', 'password' => '{}']);
    $now = time();
    for ($offset = 0; $offset < 11112; $offset += 500) {
        $rows = [];
        for ($number = $offset + 1; $number <= min(11112, $offset + 500); $number++) {
            $id = 100000 + $number;
            $rows[] = ['id' => $id, 'uid' => 2, 'productid' => 900001, 'domain' => 'host-'.$number.'.example.invalid',
                'payment' => 'e2e_manual', 'billingcycle' => 'free', 'domainstatus' => 'Active',
                'regdate' => $now, 'create_time' => $now, 'nextduedate' => $now + 86400 * 30,
                'dedicatedip' => $id === 100007 ? '198.51.100.77' : '203.0.113.'.($number % 254 + 1)];
        }
        DB::table('host')->insert($rows);
    }
    DB::table('host')->insert(['id' => 999999, 'uid' => 3, 'productid' => 900001,
        'domain' => 'foreign.example.invalid', 'billingcycle' => 'free', 'domainstatus' => 'Active', 'dedicatedip' => '198.51.100.99']);
    DB::table('invoices')->insert([
        ['id' => 900001, 'uid' => 2, 'type' => '', 'status' => 'Unpaid', 'subtotal' => '0.00', 'total' => '0.00', 'payment' => 'e2e_manual'],
        ['id' => 900002, 'uid' => 2, 'type' => 'legacy_removed_type', 'status' => 'Paid', 'subtotal' => '0.00', 'total' => '0.00', 'payment' => 'e2e_manual'],
    ]);
    return ['candidates' => DB::table('host')->where('uid', 2)->count(), 'client_id' => 2,
        'current_host' => 100001, 'switch_host' => 100007, 'foreign_host' => 999999,
        'product_id' => 900001, 'search_ip' => '198.51.100.77', 'product_name' => 'E2E Local Service'];
};
