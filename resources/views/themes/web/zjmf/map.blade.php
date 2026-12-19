@php
    $hero = [
        'eyebrow' => 'NETWORK',
        'title' => '服务网络',
        'subtitle' => '多地域节点与数据中心，就近接入，为业务提供稳定、低延迟的网络体验。',
        'plain' => true,
        'actions' => [
            ['label' => '联系我们', 'href' => '/contact.html'],
        ],
    ];
    $regions = [
        'eyebrow' => 'LOCATIONS',
        'title' => '节点分布',
        'subtitle' => '覆盖亚太、北美、欧洲等区域，按业务需要选择部署位置。',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => '亚太节点', 'text' => '覆盖东南亚及周边地区，为区内用户提供低延迟访问体验。'],
            ['title' => '北美节点', 'text' => '面向北美业务与跨境电商场景，提供稳定网络与弹性计算资源。'],
            ['title' => '欧洲节点', 'text' => '服务欧洲区域客户，满足当地业务部署与访问需求。'],
            ['title' => '中国大陆节点', 'text' => '多线 BGP 接入，覆盖全国主要地区，保障国内访问质量。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '服务网络',
    'keywords' => '服务网络,数据中心,节点分布,' . ($setting['company_name'] ?? ''),
    'description' => '多地域节点与数据中心，就近接入，为业务提供稳定、低延迟的网络体验。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])

@include('webTheme::common.page-features', ['section' => $regions])

<section class="zj-section">
    <div class="zj-wrap">
        <div class="zj-panel">
            <div class="zj-section-head" style="margin-bottom:18px">
                <span class="zj-eyebrow">ADDRESS</span>
                <h2 class="zj-section-title" style="font-size:26px">公司位置</h2>
            </div>
            @if(!empty($setting['company_address']))
            <p style="margin:0;color:var(--zj-color-muted);font-size:15px;line-height:1.8">{{ $setting['company_address'] }}</p>
            @else
            <p style="margin:0;color:var(--zj-color-muted);font-size:15px;line-height:1.8">如需了解公司地址或预约到访，请通过<a href="/contact.html">联系我们</a>页面与我们取得联系。</p>
            @endif
        </div>
    </div>
</section>

@include('webTheme::common.footer', [])
