@use('App\Services\Theme\ThemeOutput', 'Theme')
@use('App\Services\Theme\HomepageMetadata', 'Homepage')
@php
    $meta = Homepage::fromSettings($setting ?? []);
    $homeUrl = Theme::url($setting['web_url'] ?? null, false);
@endphp
@include('webTheme::common.header', [
    'title' => '首页',
    'description' => $meta['description'] ?? '',
    'keywords' => $meta['keywords'] ?? '',
    'canonical' => $meta['canonical'] ?? null,
    'structuredJson' => $meta['structuredJson'] ?? '',
    'modern' => true,
    'styles' => ['assets/css/home.css'],
])

<section class="zj-hero">
    <div class="zj-wrap">
        <div class="zj-hero__inner">
            <div class="zj-hero__copy">
                <span class="zj-hero__brand">{{ $setting['company_name'] ?? '智简魔方' }}</span>
                <h1 class="zj-hero__title" aria-label="服务器租用，30 分钟交付">
                    <span class="zj-title__line" aria-hidden="true">
@foreach(mb_str_split('服务器租用') as $i => $char)
                        <span class="zj-char" style="--i: {{ $i }}">{{ $char }}</span>
@endforeach
                    </span>
                    <span class="zj-title__line zj-title__line--accent" aria-hidden="true">
@foreach(mb_str_split('30 分钟交付') as $i => $char)
                        <span class="zj-char" style="--i: {{ $i + 4 }}">{{ $char }}</span>
@endforeach
                        <span class="zj-caret"></span>
                    </span>
                </h1>
                <p class="zj-hero__desc">服务器托管 · 云服务器 · CDN 加速，一站式开通，按需扩展。</p>
                <div class="zj-hero__actions">
                    <a class="zj-btn zj-btn--primary zj-btn--lg" href="{{ $homeUrl }}/register">免费注册</a>
                    <a class="zj-btn zj-btn--ghost zj-btn--lg" href="#products">查看产品</a>
                </div>
                <div class="zj-stats">
                    <div class="zj-stat"><strong>99.9%</strong><span>服务可用性</span></div>
                    <div class="zj-stat"><strong>30 分钟</strong><span>快速交付</span></div>
                    <div class="zj-stat"><strong>7×24</strong><span>技术支持</span></div>
                </div>
            </div>
            <img class="zj-hero__visual" src="@themeAsset('assets/img/home/server-stack.svg')" width="420" height="420" alt="服务器机架">
        </div>
        <div class="zj-hero__rule" aria-hidden="true"></div>
    </div>
</section>

@php
    $products = [
        [
            'eyebrow' => '01 / 弹性计算',
            'name' => '云服务器',
            'desc' => '弹性计算实例，CPU、内存、带宽按需升降配，支持按量计费与快照备份。',
            'points' => ['按需升降配', '多系统镜像', '快照备份'],
            'href' => 'cloud.html',
            'image' => 'cloud-server.svg',
            'alt' => '云服务器示意图',
        ],
        [
            'eyebrow' => '02 / 物理机',
            'name' => '独立服务器',
            'desc' => '物理机独享全部硬件资源，性能与隔离兼得，支持自定义配置。',
            'points' => ['物理独享', '自定义配置', '高性能网络'],
            'href' => 'server.html',
            'image' => 'dedicated-server.svg',
            'alt' => '独立服务器示意图',
        ],
        [
            'eyebrow' => '03 / 安全防护',
            'name' => '高防服务器',
            'desc' => '大流量 DDoS 清洗与近源防护，保障业务持续在线。',
            'points' => ['高防清洗', '近源防护', '弹性带宽'],
            'href' => 'antiddos.html',
            'image' => 'anti-ddos.svg',
            'alt' => '高防服务器示意图',
        ],
        [
            'eyebrow' => '04 / 内容分发',
            'name' => 'CDN 加速',
            'desc' => '边缘节点就近分发，静态与动态内容加速，显著降低访问时延。',
            'points' => ['全球节点', '动静加速', '智能调度'],
            'href' => 'cdn.html',
            'image' => 'cdn.svg',
            'alt' => 'CDN 加速示意图',
        ],
    ];
@endphp
<section class="zj-products" id="products">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">PRODUCTS</span>
            <h2 class="zj-section-title">产品与服务</h2>
            <p class="zj-section-sub">计算、加速、隔离与防护，按需组合。</p>
        </div>
        <div class="zj-product-list">
@foreach($products as $product)
            <article class="zj-product{{ $loop->even ? ' zj-product--reverse' : '' }}">
                <div class="zj-product__copy">
                    <span class="zj-eyebrow">{{ $product['eyebrow'] }}</span>
                    <h3>{{ $product['name'] }}</h3>
                    <p class="zj-product__desc">{{ $product['desc'] }}</p>
                    <ul class="zj-points">
@foreach($product['points'] as $point)
                        <li>{{ $point }}</li>
@endforeach
                    </ul>
                    <a class="zj-link" href="{{ $product['href'] }}">了解详情<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
                </div>
                <div class="zj-visual">
                    <img src="{{ \App\Services\Theme\BladeRenderer::assetUrl($themeAssetRoot, 'assets/img/home/' . $product['image']) }}" width="640" height="400" alt="{{ $product['alt'] }}" loading="lazy">
                </div>
            </article>
@endforeach
        </div>
    </div>
</section>

@php
    $partners = [
        ['image' => 'telecom.svg', 'name' => '中国电信'],
        ['image' => 'qcloud.svg', 'name' => '腾讯云'],
        ['image' => 'hkix.svg', 'name' => 'HKIX'],
        ['image' => 'kt.svg', 'name' => 'KT'],
        ['image' => 'ntt.png', 'name' => 'NTT'],
        ['image' => 'telia.svg', 'name' => 'Telia'],
    ];
@endphp
<section class="zj-partners" aria-label="合作伙伴">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">PARTNERS</span>
            <h2 class="zj-section-title">合作伙伴</h2>
            <p class="zj-section-sub">与主流云厂商及网络运营商深度合作。</p>
        </div>
    </div>
    <div class="zj-logo-marquee">
        <div class="zj-logo-track">
@for($set = 0; $set < 2; $set++)
            <div class="zj-logo-set"@if($set === 1) aria-hidden="true"@endif>
@foreach($partners as $partner)
                <img class="zj-logo" src="{{ \App\Services\Theme\BladeRenderer::assetUrl($themeAssetRoot, 'assets/img/logo/' . $partner['image']) }}" alt="{{ $set === 0 ? $partner['name'] : '' }}" loading="lazy">
@endforeach
            </div>
@endfor
        </div>
    </div>
</section>

@include('webTheme::common.footer', [])
