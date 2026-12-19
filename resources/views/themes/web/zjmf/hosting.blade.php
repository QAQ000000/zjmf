@php
    $hero = [
        'eyebrow' => 'WEB HOSTING',
        'title' => '虚拟主机',
        'subtitle' => '预装运行环境、开箱即用，适合企业官网、小型电商与个人站点。',
        'image' => 'assets/img/home/server-stack.svg',
        'imageAlt' => '虚拟主机示意图',
        'points' => ['开箱即用', '稳定可靠', '成本可控'],
        'actions' => [
            ['label' => '立即选购', 'href' => '/cart'],
            ['label' => '适用场景', 'href' => '#scenarios', 'variant' => 'ghost'],
        ],
    ];
    $features = [
        'eyebrow' => 'WHY HOSTING',
        'title' => '为什么选择虚拟主机',
        'subtitle' => '省去服务器运维，把精力放在业务上。',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => '开箱即用', 'text' => '预装常用运行环境，开通后即可上传部署网站。'],
            ['title' => '稳定可靠', 'text' => '企业级硬件与网络环境，保障站点稳定访问。'],
            ['title' => '安全隔离', 'text' => '主机环境隔离，提供基础安全防护与监控。'],
            ['title' => '成本可控', 'text' => '按需选择套餐，无需采购硬件与承担机房成本。'],
        ],
    ];
    $scenarios = [
        'eyebrow' => 'SCENARIOS',
        'title' => '适用场景',
        'id' => 'scenarios',
        'columns' => 4,
        'items' => [
            ['title' => '企业官网', 'text' => '展示型企业网站，访问稳定、管理简单。'],
            ['title' => '个人博客', 'text' => '快速搭建个人站点与内容博客。'],
            ['title' => '小型电商', 'text' => '适合中小流量商城与产品展示站点。'],
            ['title' => '开发测试', 'text' => '用于开发、测试与临时演示环境。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '虚拟主机',
    'keywords' => '虚拟主机,网站空间,建站,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '预装运行环境、开箱即用的虚拟主机，适合企业官网、小型电商与个人站点。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-features', ['section' => $scenarios])
@include('themes.shared.zjmf-product-comparison')
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
