@php
    $hero = [
        'eyebrow' => 'DEDICATED SERVER',
        'title' => '独立服务器',
        'subtitle' => '物理机独享全部硬件资源，性能与隔离兼得，支持自定义配置。',
        'image' => 'assets/img/home/dedicated-server.svg',
        'imageAlt' => '独立服务器示意图',
        'points' => ['物理独享', '自定义配置', '高性能网络'],
        'actions' => [
            ['label' => '立即选购', 'href' => '#plans'],
            ['label' => '产品亮点', 'href' => '#features', 'variant' => 'ghost'],
        ],
    ];
    $plans = [
        'id' => 'plans',
        'eyebrow' => 'PLANS',
        'title' => '产品套餐',
        'subtitle' => '根据业务规模选择合适的配置，支持按需定制。',
        'surface' => true,
        'columns' => ['套餐', 'CPU', '内存', '硬盘', '带宽', '流量', 'IPs', '防御', '金额', '操作'],
        'rows' => [
            ['name' => '入门型', 'badge' => '配置一', 'values' => ['E3-4核', '8GB', '1T HDD', '100M(10M CN2)', '不限', '2', '—'], 'price' => '¥1,800', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '标准型', 'badge' => '配置二', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(10M CN2)', '不限', '2', '—'], 'price' => '¥2,100', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '性能型', 'badge' => '配置三', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(20M CN2)', '不限', '2', '—'], 'price' => '¥4,200', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '旗舰型', 'badge' => '配置四', 'values' => ['E5-16核', '32GB', '2x480G SSD', '100M(10M CN2)', '不限', '2', '—'], 'price' => '¥3,500', 'unit' => '/ 每月', 'href' => '/cart'],
        ],
        'note' => '配置与价格仅供参考，实际以订购页面为准。',
    ];
    $features = [
        'eyebrow' => 'HIGHLIGHTS',
        'title' => '产品亮点',
        'id' => 'features',
        'columns' => 4,
        'items' => [
            ['title' => '性价比高', 'text' => '支持 CPU 核数与内存灵活组合，支持在线配置变更，资源不浪费。'],
            ['title' => '安全稳定', 'text' => '独享物理资源，避免邻居干扰，保障业务稳定运行。'],
            ['title' => '高性能', 'text' => 'NVMe SSD 本地盘，高 IOPS 与高吞吐，满足高负载业务需求。'],
            ['title' => '管理便捷', 'text' => '控制台集中管理，多维度监控预警，提前发现问题减少损失。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '独立服务器',
    'keywords' => '独立服务器,物理机,服务器租用,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '物理机独享全部硬件资源，性能与隔离兼得，支持自定义配置。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-plans', ['plans' => $plans])
@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
