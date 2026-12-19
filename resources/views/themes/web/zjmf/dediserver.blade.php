@php
    $hero = [
        'eyebrow' => 'SERVER CLUSTER',
        'title' => '站群服务器',
        'subtitle' => '香港站群服务器全新多 IP，CN2+BGP 线路，稳定不限流量，适合 SEO 站群与多站点业务。',
        'image' => 'assets/img/home/server-stack.svg',
        'imageAlt' => '站群服务器示意图',
        'points' => ['多 IP 站群', 'CN2+BGP 线路', '稳定不限流量'],
        'actions' => [
            ['label' => '立即选购', 'href' => '#plans'],
            ['label' => '咨询方案', 'href' => '/contact.html', 'variant' => 'ghost'],
        ],
    ];
    $plans = [
        'id' => 'plans',
        'eyebrow' => 'PLANS',
        'title' => '站群服务器套餐',
        'subtitle' => '多 IP 配置，支持按业务规模选择。',
        'surface' => true,
        'columns' => ['套餐', '处理器', '内存', 'SSD', 'IP', '流量', '带宽', '价格', '操作'],
        'rows' => [
            ['name' => '站群入门', 'badge' => '香港', 'values' => ['E3-1230', '16GB', '480G SSD', '125IP', '不限', '5M 独享'], 'price' => '咨询报价', 'unit' => '', 'href' => '/contact.html', 'cta' => '咨询方案'],
            ['name' => '站群标准', 'badge' => '香港', 'values' => ['E3-1230', '16GB', '480G SSD', '253IP', '不限', '5M 独享'], 'price' => '咨询报价', 'unit' => '', 'href' => '/contact.html', 'cta' => '咨询方案'],
            ['name' => '站群进阶', 'badge' => '香港', 'values' => ['E5-2650', '32GB', '2x480G SSD', '250IP', '不限', '5M 独享'], 'price' => '咨询报价', 'unit' => '', 'href' => '/contact.html', 'cta' => '咨询方案'],
            ['name' => '站群旗舰', 'badge' => '香港', 'values' => ['2xE5-2650', '64GB', '2x480G SSD', '244IP', '不限', '5M 独享'], 'price' => '咨询报价', 'unit' => '', 'href' => '/contact.html', 'cta' => '咨询方案'],
        ],
        'note' => 'IP 分配格式以实际交付为准，更多线路请联系客服。',
    ];
    $features = [
        'eyebrow' => 'IP ALLOCATION',
        'title' => 'IP 分配格式说明',
        'subtitle' => '香港站群服务器 HKHS-7/8/9/10 租用说明。',
        'columns' => 4,
        'items' => [
            ['title' => '125IP', 'text' => '5（/29）+ 1/2C（/25）'],
            ['title' => '253IP', 'text' => '5（/29）+ 1C（/24）'],
            ['title' => '250IP', 'text' => '5（/29）+ 2C（/25）'],
            ['title' => '244IP', 'text' => '5（/29）+ 4C（/26）'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '站群服务器',
    'keywords' => '站群服务器,多IP服务器,香港服务器,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '香港站群服务器全新多 IP，CN2+BGP 线路，稳定不限流量。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-plans', ['plans' => $plans])
@include('webTheme::common.page-features', ['section' => $features])
@include('themes.shared.zjmf-product-comparison')
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
