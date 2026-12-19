@php
    $hero = [
        'eyebrow' => 'DOMAIN NAME',
        'title' => '域名注册',
        'subtitle' => '注册一个域名，实现更多可能。支持常见顶级域名的注册、转入与续费咨询。',
        'plain' => true,
        'actions' => [
            ['label' => '咨询域名注册', 'href' => '/contact.html'],
            ['label' => '查看帮助', 'href' => '/help.html', 'variant' => 'ghost'],
        ],
    ];
    $tlds = [
        'eyebrow' => 'TLD',
        'title' => '域名推荐',
        'subtitle' => '域名注册 / 续费 / 转入，按业务需要选择合适的后缀。',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '.com', 'text' => '全球注册量第一的域名，com 是 company 的简称，适合公司企业。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
            ['title' => '.online', 'text' => '英文自然含义为“在线”，适合互联网与在线服务类站点。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
            ['title' => '.net', 'text' => '国际广泛流行的通用域名，常用于网络服务机构或公司。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
            ['title' => '.club', 'text' => '含义为“俱乐部”，适用于各类会所、社团与社区网站。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
            ['title' => '.pro', 'text' => 'professional 的缩写，面向具有特定从业资质的专业人士和组织。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
            ['title' => '.org', 'text' => '适用于各类组织机构，包括非盈利团体。', 'link' => '/contact.html', 'linkLabel' => '咨询注册'],
        ],
    ];
    $services = [
        'eyebrow' => 'SERVICE',
        'title' => '域名服务',
        'columns' => 3,
        'items' => [
            ['title' => '域名注册', 'text' => '选择合适后缀，快速完成域名注册与解析配置。'],
            ['title' => '域名转入', 'text' => '支持将已有域名转入统一管理，续费更省心。'],
            ['title' => '域名续费', 'text' => '到期提醒与续费服务，避免域名过期带来的业务风险。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '域名注册',
    'keywords' => '域名注册,域名转入,域名续费,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '注册一个域名，实现更多可能。支持常见顶级域名的注册、转入与续费咨询。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $tlds])
@include('webTheme::common.page-features', ['section' => $services])
@include('webTheme::common.footer', [])
