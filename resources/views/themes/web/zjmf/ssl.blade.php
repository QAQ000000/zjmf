@php
    $hero = [
        'eyebrow' => 'SSL CERTIFICATE',
        'title' => 'SSL 证书',
        'subtitle' => '为网站与移动应用提供 HTTPS 加密，保护用户与服务器之间的数据传输安全。',
        'plain' => true,
        'points' => ['数据加密', '身份验证', '提升搜索排名'],
        'actions' => [
            ['label' => '立即选购', 'href' => '/cart'],
            ['label' => '咨询方案', 'href' => '/contact.html', 'variant' => 'ghost'],
        ],
    ];
    $features = [
        'eyebrow' => 'FEATURES',
        'title' => 'SSL 证书的特性',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => 'CA 机构', 'text' => 'SSL 证书由国际顶级 CA 机构授权颁发，安全有保障。'],
            ['title' => '数据加密传输', 'text' => '加密保护浏览器 / APP 与服务器之间的数据传输安全。'],
            ['title' => '兼容性', 'text' => '根证书受主流浏览器与移动设备信任，兼容性良好。'],
            ['title' => '搜索排名', 'text' => '采用 HTTPS 有利于提升网站搜索排名与站点可信度。'],
        ],
    ];
    $types = [
        'eyebrow' => 'CERTIFICATE TYPES',
        'title' => '证书类型',
        'subtitle' => '根据验证级别与业务场景选择适合的证书。',
        'columns' => 3,
        'items' => [
            ['title' => 'DV 域名型', 'text' => '仅验证域名所有权，签发快速，适合个人站点与测试环境。', 'link' => '/contact.html', 'linkLabel' => '咨询选购'],
            ['title' => 'OV 组织型', 'text' => '验证域名及企业真实身份，适合企业官网与业务系统。', 'link' => '/contact.html', 'linkLabel' => '咨询选购'],
            ['title' => 'EV 增强型', 'text' => '严格身份验证，提供更高信任级别，适合金融与电商平台。', 'link' => '/contact.html', 'linkLabel' => '咨询选购'],
        ],
    ];
    $scenarios = [
        'eyebrow' => 'SCENARIOS',
        'title' => '应用场景',
        'columns' => 3,
        'items' => [
            ['title' => '部署证书至负载均衡', 'text' => '在负载均衡层统一卸载 HTTPS，简化后端证书管理。'],
            ['title' => '部署证书至 CDN', 'text' => '将证书下发至全网 CDN 节点，实现全链路 HTTPS 加密传输。'],
            ['title' => 'DNS 解析自动验证', 'text' => '通过 DNS 解析验证域名所有权，快速完成证书申请。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => 'SSL 证书',
    'keywords' => 'SSL证书,HTTPS,网站加密,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '为网站与移动应用提供 HTTPS 加密，保护数据传输安全。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-features', ['section' => $types])
@include('webTheme::common.page-features', ['section' => $scenarios])
@include('webTheme::common.page-help', [])
@include('webTheme::common.footer', [])
