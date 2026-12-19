@php
    $hero = [
        'eyebrow' => 'NAT CLOUD SERVER',
        'title' => 'NAT 云服务器',
        'subtitle' => '大带宽挂机宝（NAT 云服务器），高速带宽给您不一样的体验，适合网游挂机与轻量应用。',
        'image' => 'assets/img/home/server-stack.svg',
        'imageAlt' => 'NAT 云服务器示意图',
        'points' => ['大带宽接入', '快速开通', '弹性配置'],
        'actions' => [
            ['label' => '立即选购', 'href' => '/cart'],
            ['label' => '产品优势', 'href' => '#features', 'variant' => 'ghost'],
        ],
    ];
    $features = [
        'eyebrow' => 'HIGHLIGHTS',
        'title' => '产品优势',
        'id' => 'features',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => '大带宽接入', 'text' => '高带宽网络，满足挂机与轻量业务持续在线需求。'],
            ['title' => '弹性配置', 'text' => 'CPU、内存与存储按需选择，随业务变化调整。'],
            ['title' => '快速开通', 'text' => '在线下单，分钟级完成部署并开始使用。'],
            ['title' => '稳定在线', 'text' => '企业级硬件与网络，保障服务持续稳定运行。'],
        ],
    ];
    $scenarios = [
        'eyebrow' => 'SCENARIOS',
        'title' => '适用场景',
        'columns' => 3,
        'items' => [
            ['title' => '网游挂机', 'text' => '长时间在线挂机，降低本地设备与电费成本。'],
            ['title' => '轻量应用', 'text' => '部署轻量级应用、脚本与定时任务。'],
            ['title' => '开发测试', 'text' => '用于学习、测试与临时业务验证环境。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => 'NAT 云服务器',
    'keywords' => 'NAT云服务器,大带宽挂机宝,挂机服务器,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '大带宽挂机宝（NAT 云服务器），高速带宽，适合网游挂机与轻量应用。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-features', ['section' => $scenarios])
@include('themes.shared.zjmf-product-comparison')
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
