@php
    $hero = [
        'eyebrow' => 'DDoS PROTECTION',
        'title' => '高防服务器',
        'subtitle' => '大流量 DDoS 清洗与近源防护，保障业务持续在线。',
        'image' => 'assets/img/home/anti-ddos.svg',
        'imageAlt' => '高防服务器示意图',
        'points' => ['DDoS 清洗', '近源防护', '弹性带宽'],
        'actions' => [
            ['label' => '立即选购', 'href' => '#plans'],
            ['label' => '咨询方案', 'href' => '/contact.html', 'variant' => 'ghost'],
        ],
    ];
    $plans = [
        'id' => 'plans',
        'eyebrow' => 'PLANS',
        'title' => '高防服务器套餐',
        'subtitle' => '根据业务防护需求选择合适的配置。',
        'surface' => true,
        'columns' => ['套餐', 'CPU', '内存', '硬盘', '带宽', '流量', 'IPs', '防御', '金额', '操作'],
        'rows' => [
            ['name' => '入门型', 'badge' => '配置一', 'values' => ['I3-2核', '8GB', '1T HDD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥1,800', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '标准型', 'badge' => '配置二', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥2,100', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '性能型', 'badge' => '配置三', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(20M CN2)', '不限', '2', '无'], 'price' => '¥4,200', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '旗舰型', 'badge' => '配置四', 'values' => ['E5-16核', '32GB', '2x480G SSD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥3,500', 'unit' => '/ 每月', 'href' => '/cart'],
        ],
        'note' => '防御规格与线路可按业务需求定制，实际以订购页面为准。',
    ];
    $features = [
        'eyebrow' => 'PROTECTION',
        'title' => '高防能力',
        'columns' => 3,
        'items' => [
            ['title' => 'DDoS 清洗', 'text' => '实时分布式 DDoS 流量清洗，过滤恶意流量。'],
            ['title' => 'CC 防护', 'text' => '针对应用层攻击进行识别与拦截，保障业务可用。'],
            ['title' => '专家服务', 'text' => '安全专家团队 7×24 小时待命，快速响应安全事件。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '高防服务器',
    'keywords' => '高防服务器,DDoS防护,高防IP,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '大流量 DDoS 清洗与近源防护，保障业务持续在线。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-plans', ['plans' => $plans])
@include('webTheme::common.page-features', ['section' => $features])
@include('themes.shared.zjmf-product-comparison')
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
