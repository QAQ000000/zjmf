@use('App\Services\Theme\ThemeOutput', 'Theme')
@use('App\Services\Theme\HomepageMetadata', 'Homepage')
@php
    $meta = Homepage::fromSettings($setting ?? []);
    $homeUrl = Theme::url($setting['web_url'] ?? null, false);
    $brandName = trim((string) ($setting['company_name'] ?? ''));
    $brandName = $brandName !== '' ? $brandName : '清软云互联';
    $promos = [
        ['title' => '2核2G云服务器29元起', 'text' => '每日限量，抢完即止', 'href' => '/cloud.html'],
        ['title' => '企业专区低至2折起', 'text' => 'C7算力升级，企业享钜惠', 'href' => '/server.html'],
        ['title' => '新老用户同享', 'text' => '精选产品满足一站式上云需求', 'href' => '/cart'],
        ['title' => '认证付费抽好礼', 'text' => '100%中奖，赢华为手机', 'href' => '/news.html'],
    ];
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

<main class="qr-home">
    <section class="qr-banner" aria-label="{{ $brandName }}">
        <div class="qr-banner__bg" style="background-image:url('@themeAsset('assets/img/qrweb/bannerdd.png')')"></div>
        <div class="qr-container qr-banner__content">
            <div class="qr-banner__intro">
                <h1 class="qr-banner__title">{{ $brandName }}</h1>
                <p class="qr-banner__subtitle">欢迎来到{{ $brandName }}</p>
                <div class="qr-banner__actions">
                    <a class="qr-btn qr-btn--primary" href="/cart">购买产品</a>
                    <a class="qr-btn qr-btn--second" href="/clientarea">控制台</a>
                </div>
            </div>
            <div class="qr-banner__promos">
@foreach($promos as $promo)
                <a class="qr-banner__promo" href="{{ $promo['href'] }}">
                    <strong>{{ $promo['title'] }}</strong>
                    <span>{{ $promo['text'] }}</span>
                </a>
@endforeach
            </div>
        </div>
    </section>

    <section class="qr-cta">
        <div class="qr-container">
            <h2 class="qr-cta__title">即刻开启<br>您的<span>一站式上云</span>之旅</h2>
            <a class="qr-btn qr-btn--primary" href="/cart">购买产品</a>
        </div>
    </section>
</main>

@include('webTheme::common.footer', [])