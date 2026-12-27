<?php

return [
    'amount' => [
        'title' => '认证费用',
        'type' => 'text',
        'value' => 0,
        'tip' => '单次实名认证费用；0 表示免费，账单由原生实名认证流程处理',
    ],
    'free' => [
        'title' => '免费认证次数',
        'type' => 'text',
        'value' => 0,
        'tip' => '每个客户可免收的认证次数',
    ],
    'ali_liveness_code' => [
        'title' => '阿里云活体检测 AppCode',
        'type' => 'text',
        'value' => '',
        'tip' => '仅保存在后台插件配置中，不会下发到客户浏览器',
    ],
    'ali_face_code' => [
        'title' => '阿里云人脸比对 AppCode',
        'type' => 'text',
        'value' => '',
        'tip' => '仅保存在后台插件配置中，不会下发到客户浏览器',
    ],
    'threshold' => [
        'title' => '人脸相似度阈值',
        'type' => 'text',
        'value' => '0.3',
        'tip' => '有效范围 0.1–1.0；无效值使用 0.3',
    ],
];
