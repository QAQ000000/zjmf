<?php
return [
    'apiurl' => [
        'title' => '接口地址',
        'type'  => 'text',
        'value' => '',
        'tip'   => '必须以http://或https://开头，以/结尾',
    ],
    'pid' => [
        'title' => '商户ID',
        'type'  => 'text',
        'value' => '',
        'tip'   => '',
    ],
    'key' => [
        'title' => '商户密钥',
        'type'  => 'text',
        'value' => '',
        'tip'   => '',
    ],
    'paytype' => [
        'title' => '支付方式编码',
        'type'  => 'text',
        'value' => 'usdt',
        'tip'   => '',
    ],
    'return_url' => [
        'title' => '支付完成跳转地址',
        'type'  => 'text',
        'value' => '',
        'tip'   => '留空则返回账单详情页；需跳转到指定页面时填写完整的 http(s) 地址',
    ],
];
