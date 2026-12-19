@php
    $hero = [
        'eyebrow' => 'CONTENT DELIVERY',
        'title' => 'CDN 加速',
        'subtitle' => '通过广泛的网络节点分布，提供快速、稳定、安全的全球内容分发加速服务，让用户就近取得所需内容。',
        'image' => 'assets/img/home/cdn.svg',
        'imageAlt' => 'CDN 加速示意图',
        'points' => ['全球节点', '动静加速', '智能调度'],
        'actions' => [
            ['label' => '立即选购', 'href' => '/cart'],
            ['label' => '产品优势', 'href' => '#features', 'variant' => 'ghost'],
        ],
    ];
    $overview = [
        'eyebrow' => 'OVERVIEW',
        'title' => '产品概述',
        'subtitle' => '内容分发服务',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '覆盖广泛的云服务中心', 'text' => '骨干网络 600G，分布式服务节点 1000+，实现全球全网资源加速。'],
            ['title' => '智能 CDN', 'text' => '智能缓存、传输协议优化、内容优化，提供优质网站加速服务。'],
            ['title' => '安全防护', 'text' => '恶意流量清洗与访问控制，降低带宽成本，保障业务安全。'],
        ],
    ];
    $features = [
        'eyebrow' => 'ADVANTAGES',
        'title' => '产品优势',
        'id' => 'features',
        'columns' => 4,
        'items' => [
            ['title' => '缓存加速设置', 'text' => '将页面缓存到节点上，让访客就近访问，提升网页访问速度。'],
            ['title' => '黑白名单', 'text' => '对特定网址或 IP 进行黑白名单设置，提高安全性，减少误报率。'],
            ['title' => '永久在线', 'text' => '网站无法访问时，自动返回对搜索引擎友好的状态码并提示访客。'],
            ['title' => '页面压缩', 'text' => '自动对页面进行压缩，大幅减少传输大小，加快访问速度。'],
        ],
    ];
    $services = [
        'eyebrow' => 'SERVICE',
        'title' => '产品特色',
        'columns' => 3,
        'items' => [
            ['title' => '7 天内无理由全额退款', 'text' => '从购买之日起 7 天内，若对产品或服务有任何不满意，可申请全额退款。'],
            ['title' => '1 分钟内响应请求', 'text' => '我们保证在 1 分钟内在线回复您的请求，并以最短时间解决难题。'],
            ['title' => '1 对 1 在线服务', 'text' => '专业客服团队，售前售后全程贴心支持。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => 'CDN 加速',
    'keywords' => 'CDN,内容分发,网站加速,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '全球节点就近分发，静态与动态内容加速，显著降低访问时延。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $overview])
@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-features', ['section' => $services])
@include('webTheme::common.footer', [])
