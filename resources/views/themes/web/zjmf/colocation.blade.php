@php
    $hero = [
        'eyebrow' => 'COLOCATION',
        'title' => '服务器托管',
        'subtitle' => 'T3+ 级别数据中心，完善的机房设施与网络环境，让系统安全、可靠、稳定、高效运行。',
        'image' => 'assets/img/home/dedicated-server.svg',
        'imageAlt' => '服务器托管示意图',
        'points' => ['T3+ 数据中心', '多线 BGP', '7×24 运维'],
        'actions' => [
            ['label' => '立即选购', 'href' => '#plans'],
            ['label' => '咨询方案', 'href' => '/contact.html', 'variant' => 'ghost'],
        ],
    ];
    $plans = [
        'id' => 'plans',
        'eyebrow' => 'PLANS',
        'title' => '产品套餐',
        'subtitle' => '根据业务规模选择合适的托管配置。',
        'surface' => true,
        'columns' => ['套餐', 'CPU', '内存', '硬盘', '带宽', '流量', 'IPs', '防御', '金额', '操作'],
        'rows' => [
            ['name' => '入门型', 'badge' => '配置一', 'values' => ['I3-2核', '8GB', '1T HDD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥1,800', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '标准型', 'badge' => '配置二', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥2,100', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '性能型', 'badge' => '配置三', 'values' => ['E3-4核', '16GB', '1T HDD', '100M(20M CN2)', '不限', '2', '无'], 'price' => '¥4,200', 'unit' => '/ 每月', 'href' => '/cart'],
            ['name' => '旗舰型', 'badge' => '配置四', 'values' => ['E5-16核', '32GB', '2x480G SSD', '100M(10M CN2)', '不限', '2', '无'], 'price' => '¥3,500', 'unit' => '/ 每月', 'href' => '/cart'],
        ],
        'note' => '配置与价格仅供参考，实际以订购页面为准。',
    ];
    $features = [
        'eyebrow' => 'ADVANTAGES',
        'title' => '产品优势',
        'columns' => 3,
        'items' => [
            ['title' => '高防保护', 'text' => '具备实时分布式 DDoS 流量与 CC 攻击清洗服务。'],
            ['title' => '全国加速', 'text' => '全国多地数据中心 BGP 线路，低延迟应用加速。'],
            ['title' => '定制策略', 'text' => '根据不同业务应用的具体需求定制专属防护策略。'],
            ['title' => '专家服务', 'text' => '一对一安全专家全天 24 小时待命为您服务。'],
            ['title' => '自由升降', 'text' => '自由升降防护总量，优化节省防御成本。'],
            ['title' => '机房环境', 'text' => 'T3+ 级别数据中心，完善的机房设施与带宽资源。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '服务器托管',
    'keywords' => '服务器托管,IDC托管,机房托管,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => 'T3+ 级别数据中心，完善的机房设施与网络环境，让系统安全、可靠、稳定、高效运行。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-plans', ['plans' => $plans])
@include('webTheme::common.page-features', ['section' => $features])
@include('themes.shared.zjmf-product-comparison')
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
