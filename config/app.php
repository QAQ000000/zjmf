<?php

return [
    // Keep the ThinkPHP deployment's day boundaries for billing and cron windows.
    'timezone' => env('APP_TIMEZONE', 'Asia/Shanghai'),
    // Stable trigger names documented by the original client_care.trigger schema.
    'client_care_trigger' => [
        ['name' => 'product_after_order', 'name_zh' => '产品订购后XX天'],
        ['name' => 'product_before_order_due', 'name_zh' => '产品到期前XX天'],
        ['name' => 'register_no_order', 'name_zh' => '注册用户但未下单XX天'],
        ['name' => 'register_order_no_pay', 'name_zh' => '注册用户下单未支付XX天'],
        ['name' => 'register_surpass', 'name_zh' => '注册用户超过XX天未登录'],
    ],
];
