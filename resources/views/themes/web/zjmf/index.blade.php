@use('App\Services\Catalog\PublicCatalogue', 'Catalogue')
@use('App\Services\Content\ArticleDiscovery', 'Articles')
@use('App\Services\Theme\HomepageMetadata', 'Homepage')
@use('App\Services\Theme\ThemeSelection', 'ThemeSelection')
@php
    $meta = Homepage::fromSettings($setting ?? []);
    $brandName = $meta['brandName'];
    $documentTitle = $meta['title'];
    $description = $meta['description'];
    $keywords = $meta['keywords'] ?? '';
    $canonical = $meta['canonical'] ?? null;
    $structuredJson = $meta['structuredJson'] ?? '';
    $showPublicLinks = $canonical !== null && (int) configuration('main_tenance_mode') !== 1;
    $catalogGroups = $showPublicLinks ? app(Catalogue::class)->homepageGroups() : [];
    $helpArticles = $showPublicLinks ? app(Articles::class)->homepageHelp() : [];
    $modern = true;
    $styles = ['assets/css/home.css'];
    $webTheme = basename((string) ($themeAssetRoot ?? 'zjmf'));
    $livePages = array_flip(array_values(ThemeSelection::webTemplates($webTheme)));
    $isLiveUrl = static function (?string $url) use ($livePages): bool {
        $url = trim((string) $url);
        if ($url === '') {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }
        if (!empty($parts['scheme'])) {
            return true;
        }
        $path = $parts['path'] ?? '';
        if ($path === '' || $path === '/') {
            return true;
        }
        $path = '/'.ltrim($path, '/');
        return !str_ends_with($path, '.html') || isset($livePages[ltrim($path, '/')]);
    };
    $filterMenu = static function (array $items, callable $isLiveUrl) use (&$filterMenu): array {
        $visible = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $children = $item['son'] ?? [];
            if (!empty($children)) {
                $children = $filterMenu($children, $isLiveUrl);
                if ($children === []) {
                    continue;
                }
                $item['son'] = $children;
            } elseif (!$isLiveUrl($item['url'] ?? '')) {
                continue;
            }
            $visible[] = $item;
        }
        return $visible;
    };
    $topMenus = $filterMenu((array) ($www_top ?? []), $isLiveUrl);
    $friendLinks = array_values(array_filter((array) ($f_links ?? []), static fn ($link) => is_array($link) && $isLiveUrl($link['domain'] ?? '')));
    $helpPageLive = $isLiveUrl('/help.html');
    $helpSearchLive = $isLiveUrl('/helpsearch.html');
    $legalLinks = array_values(array_filter([
        ['label' => '法律声明', 'href' => '/tos.html'],
        ['label' => '隐私政策', 'href' => '/privacy.html'],
    ], static fn (array $link): bool => $isLiveUrl($link['href'])));
@endphp

<!DOCTYPE html>
<html lang="zh-CN">
<head>@if(request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}"><script src="/browser-csrf.js"></script>@endif
  @php
    $modern = (bool) ($modern ?? false);
    $extraStyles = (array) ($styles ?? []);
    // The light shell needs the dark logo; the white one only reads on dark surfaces.
    $brandLogo = $setting['web_logo_home'] ?? null;
    if (empty($brandLogo)) {
        $brandLogo = $setting['web_logo'] ?? null;
    }
    $siteUrl = \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false);
  @endphp
  <meta charset="utf-8" />
  <title>{{ $documentTitle }}</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  @if($description !== '')
  <meta name="description" content="{{ $description }}" />
  @endif
  <meta name="keywords" content="{{ $keywords ?? '' }}" />
@if(!empty($brandLogo))
  <link rel="icon" href="{{ \App\Services\Theme\ThemeOutput::url($brandLogo, true) }}">
@endif
  @if(!empty($canonical))
  <link rel="canonical" href="{{ $canonical }}">
  @if($documentTitle !== '')
  <meta property="og:title" content="{{ $documentTitle }}">
  @endif
  @if($description !== '')
  <meta property="og:description" content="{{ $description }}">
  @endif
  <meta property="og:url" content="{{ $canonical }}">
  @endif
  @if(!empty($documentUrl))
  <link rel="alternate" type="text/markdown" href="{{ $documentUrl }}">
  @endif
  @if(!empty($structuredJson))
  <script type="application/ld+json">{!! $structuredJson !!}</script>
  @endif
  <link href="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/css/theme-web.css') }}" rel="stylesheet">
  <link href="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/css/qrweb.css') }}" rel="stylesheet">
@if(!$modern)
  <link href="@themeAsset('assets/css/all.min.css')" rel="stylesheet">
  <link href="@themeAsset('assets/css/base.css')" rel="stylesheet">
  <link href="@themeAsset('assets/css/fontawesome.css')" rel="stylesheet">
@endif
@foreach($extraStyles as $extraStyle)
  <link href="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, $extraStyle) }}" rel="stylesheet">
@endforeach
@if(!$modern)
  <script src="@themeAsset('assets/js/jquery.min.js')"></script>
  <script src="@themeAsset('assets/js/scripts.min.js')"></script>
@endif
  <script defer src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/theme-web.js') }}"></script>
  <script defer src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/home-terminal.js') }}"></script>
</head>

<body class="zj-shell">
<header class="zj-nav qr-header">
  <div class="qr-header__inner">
    <a class="qr-header__logo" href="/" aria-label="{{ $setting['company_name'] ?? '' }}首页">
@if(!empty($brandLogo))
      <img src="{{ \App\Services\Theme\ThemeOutput::url($brandLogo, true) }}" alt="{{ $setting['company_name'] ?? '' }}">
@else
      <span>{{ $setting['company_name'] ?? '' }}</span>
@endif
    </a>
@if($helpSearchLive)
    <button type="button" class="qr-mobile-icon qr-search-trigger" aria-label="搜索" aria-expanded="false" aria-controls="qr-search" data-qr-search-toggle>
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
    </button>
@endif
    <a class="qr-mobile-icon qr-mobile-user{{ $helpSearchLive ? '' : ' qr-mobile-user--push' }}" href="{{ $siteUrl }}/{{ !empty($userInfo) ? 'clientarea' : 'login' }}" aria-label="{{ !empty($userInfo) ? '客户中心' : '登录' }}">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
    </a>
    <button type="button" class="zj-nav__toggle qr-menu-toggle" aria-expanded="false" aria-controls="zj-nav-panel" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
      <span></span><span></span><span></span>
    </button>
    <div class="zj-nav__panel qr-header__panel" id="zj-nav-panel">
      <nav class="zj-menu qr-menu" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
@foreach($topMenus as $menuItem)
@php
    $menuChildren = $menuItem['son'] ?? [];
@endphp
@if(empty($menuChildren))
        <div class="zj-menu__item qr-menu__item">
          <a class="zj-menu__link" href="{{ \App\Services\Theme\ThemeOutput::url($menuItem['url'] ?? null, false) }}"@if(!empty($menuItem['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($menuItem['tag']) !!}@endif>{{ $menuItem['name'] ?? '' }}</a>
        </div>
@else
        <div class="zj-menu__item qr-menu__item">
          <button type="button" class="zj-menu__link zj-menu__toggle" aria-expanded="false" aria-controls="zj-menu-{{ $loop->index }}">
            {{ $menuItem['name'] ?? '' }}
            <svg class="zj-menu__caret" viewBox="0 0 12 12" aria-hidden="true"><path d="M2.5 4.5 6 8l3.5-3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </button>
          <div class="zj-menu__drop" id="zj-menu-{{ $loop->index }}">
@foreach($menuChildren as $menuChild)
@php
    $menuGrand = $menuChild['son'] ?? [];
@endphp
@if(empty($menuGrand))
            <a href="{{ \App\Services\Theme\ThemeOutput::url($menuChild['url'] ?? null, false) }}"@if(!empty($menuChild['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($menuChild['tag']) !!}@endif>{{ $menuChild['name'] ?? '' }}</a>
@else
            <div class="zj-menu__group">
              <span>{{ $menuChild['name'] ?? '' }}</span>
@foreach($menuGrand as $menuSub)
              <a href="{{ \App\Services\Theme\ThemeOutput::url($menuSub['url'] ?? null, false) }}"@if(!empty($menuSub['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($menuSub['tag']) !!}@endif>{{ $menuSub['name'] ?? '' }}</a>
@endforeach
            </div>
@endif
@endforeach
          </div>
        </div>
@endif
@endforeach
      </nav>
      <div class="qr-tools">
@if($helpSearchLive)
        <button type="button" class="qr-tools__search qr-search-trigger" aria-label="搜索" aria-expanded="false" aria-controls="qr-search" data-qr-search-toggle>
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
        </button>
@endif
@if($helpPageLive)
        <a class="qr-tools__link" href="/help.html">文档</a>
@endif
        <a class="qr-tools__link" href="{{ $siteUrl }}/clientarea">控制台</a>
        <a class="qr-tools__cart" href="/cart?action=viewcart" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 2-1.6L21 8H7"/><circle cx="10" cy="20" r="1.2"/><circle cx="18" cy="20" r="1.2"/></svg>
          <span>购物车</span>
        </a>
@if(!empty($userInfo))
        <a class="qr-tools__auth" href="{{ $siteUrl }}/clientarea">{{ $Lang['clientarea'] ?? '客户中心' }}</a>
        <form class="qr-tools__logout" action="/logout" method="post">@csrf<button type="submit">{{ $Lang['logout'] ?? '退出' }}</button></form>
@else
        <a class="qr-tools__auth" href="{{ $siteUrl }}/login">{{ $Lang['login'] ?? '登录' }}</a>
        <a class="qr-tools__auth qr-tools__auth--primary" href="{{ $siteUrl }}/register">{{ $Lang['register'] ?? '注册' }}</a>
@endif
      </div>
    </div>
@if($helpSearchLive)
    <div class="qr-search" id="qr-search">
      <form class="qr-search__form" action="/helpsearch.html" method="get">
        <input class="qr-search__input" type="search" name="search" placeholder="输入您想要搜索的关键词" aria-label="搜索帮助中心" autocomplete="off">
        <button class="qr-search__submit" type="submit" aria-label="搜索">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
        </button>
      </form>
    </div>
@endif
  </div>
</header>

<main class="qr-home">
    <section class="qr-banner"@if($brandName !== '') aria-label="{{ $brandName }}"@endif>
        <div class="qr-banner__bg" style="background-image:url('@themeAsset('assets/img/qrweb/bannerdd.png')')"></div>
        <div class="qr-container qr-banner__content">
            <div class="qr-banner__intro">
                @if($brandName !== '')
                <h1 class="qr-banner__title">{{ $brandName }}</h1>
                @endif
                @if($description !== '')
                <p class="qr-banner__subtitle">{{ \Illuminate\Support\Str::limit($description, 240, '…') }}</p>
                @elseif($brandName !== '')
                <p class="qr-banner__subtitle">欢迎来到{{ $brandName }}</p>
                @endif
                <div class="qr-banner__actions">
                    <a class="qr-btn qr-btn--primary" href="/cart">购买产品</a>
                    <a class="qr-btn qr-btn--second" href="/clientarea">控制台</a>
                </div>
            </div>
        </div>
    </section>

    @if($catalogGroups || $helpArticles)
    <div class="qr-container qr-discover">
        @if($catalogGroups)
        <section aria-labelledby="qr-plans">
            <div class="qr-discover__heading">
                <h2 id="qr-plans">产品选购</h2>
                <a href="/cart">全部产品 <span aria-hidden="true">→</span></a>
            </div>
            <div class="qr-discover__plans">
                @foreach($catalogGroups as $group)
                <article class="qr-discover__plan">
                    <h3><a href="{{ $group['catalog_url'] }}">{{ $group['name'] }}</a></h3>
                    <p>{{ \Illuminate\Support\Str::limit($group['description'], 112, '…') }}</p>
                    <a class="qr-discover__buy" href="{{ $group['url'] }}" aria-label="立即选购 {{ $group['name'] }}">立即选购 <span aria-hidden="true">→</span></a>
                </article>
                @endforeach
            </div>
        </section>
        @endif
        @if($helpArticles)
        <section aria-labelledby="qr-guides">
            <h2 id="qr-guides">帮助中心</h2>
            <div class="qr-discover__guides">
                @foreach($helpArticles as $article)
                <a href="{{ $article['url'] }}">{{ $article['title'] }}<span aria-hidden="true">→</span></a>
                @endforeach
            </div>
        </section>
        @endif
    </div>
    @endif

    <section class="qr-terminal" aria-label="SSH 登录演示">
        <p class="qr-sr-only">终端演示：通过 SSH 登录弹性云服务器，登录后显示系统负载、内存与磁盘使用情况。</p>
        <div class="qr-container">
            <div class="qr-ssh is-connected" data-qr-ssh>
                <div class="qr-ssh__bar">
                    <span class="qr-ssh__dots" aria-hidden="true"><span></span><span></span><span></span></span>
                    <span class="qr-ssh__title" aria-hidden="true"><span class="qr-ssh__title-host">ssh root@154.12.**.***</span><span class="qr-ssh__title-port"> -p 30097</span></span>
                    <span class="qr-ssh__status" aria-hidden="true"><span class="qr-ssh__status-dot"></span><span class="qr-ssh__status-text">connected</span></span>
                    <button class="qr-ssh__pause" type="button" aria-label="暂停终端动画" aria-pressed="false" data-qr-ssh-pause>
                        <svg class="qr-ssh__icon-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6v12M15 6v12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <svg class="qr-ssh__icon-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6l9 6-9 6Z" fill="currentColor"/></svg>
                    </button>
                </div>
                <div class="qr-ssh__log" aria-hidden="true">
                    <div class="qr-ssh__viewport">
                        <div class="qr-ssh__track" data-qr-ssh-track>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text"><span class="qr-ssh__prompt">$ </span><span class="qr-ssh__type" data-qr-ssh-type="cmd"><span class="qr-ssh__type-text qr-ssh__cmd">ssh root@154.12.**.*** -p 30097</span><span class="qr-ssh__type-cursor"></span></span></span></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">The authenticity of host '[154.12.**.***]:30097 ([154.12.**.***]:30097)' can't be established.</span></div>
                            <div class="qr-ssh__line qr-ssh__line--fingerprint"><span class="qr-ssh__line-text">ED25519 key fingerprint is: SHA256:ha12YfT8WVN9PgMhoBkPTVie4/mIEWOKYpsDZp4TeTU</span></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">Are you sure you want to continue connecting (yes/no/[fingerprint])? <span class="qr-ssh__type" data-qr-ssh-type="yes"><span class="qr-ssh__type-text">yes</span><span class="qr-ssh__type-cursor"></span></span></span></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">root@154.12.**.***'s password: <span class="qr-ssh__type" data-qr-ssh-type="pw"><span class="qr-ssh__type-text">••••••••</span><span class="qr-ssh__type-cursor"></span></span></span></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">Welcome to Ubuntu 22.04.5 LTS (GNU/Linux 5.15.0-91-generic x86_64)</span></div>
                            <div class="qr-ssh__line"></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">  System information as of Sun Dec 20 11:56:11 UTC 2026</span></div>
                            <div class="qr-ssh__line"></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">  System load:  0.21              Memory usage:  23%</span></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">  Usage of /:   16.3% of 57.97GB  Processes:     308</span></div>
                            <div class="qr-ssh__line"></div>
                            <div class="qr-ssh__line"><span class="qr-ssh__line-text">Last login: Sat Sep 12 06:57:46 2026 from 127.0.0.1</span></div>
                            <div class="qr-ssh__line qr-ssh__line--prompt"><span class="qr-ssh__line-text"><span class="qr-ssh__user">root@ecs12482</span><span class="qr-ssh__punct">:</span><span class="qr-ssh__path">~</span><span class="qr-ssh__punct"># </span><span class="qr-ssh__cursor"></span></span></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

@php
    $companyName = trim((string) ($setting['company_name'] ?? ''));
    $companyPhone = trim((string) ($setting['company_phone'] ?? ''));
    $companyPhoneDigits = preg_replace('/\D+/', '', $companyPhone);
    $companyEmail = trim((string) ($setting['company_email'] ?? ''));
    $companyRecord = trim((string) ($setting['company_record'] ?? ''));
    $bottomGroups = (array) ($www_bottom ?? []);
    $footerGroups = !empty($bottomGroups) ? $bottomGroups : [
        ['name' => '热门产品', 'son' => [
            ['name' => '云服务器', 'url' => '/cloud.html'],
            ['name' => '独立服务器', 'url' => '/server.html'],
            ['name' => '高防服务器', 'url' => '/antiddos.html'],
            ['name' => 'CDN 加速', 'url' => '/cdn.html'],
            ['name' => 'SSL 证书', 'url' => '/ssl.html'],
        ]],
        ['name' => '支持与服务', 'son' => [
            ['name' => '帮助中心', 'url' => '/help.html'],
            ['name' => '服务保障', 'url' => '/safeguard.html'],
            ['name' => '管家服务', 'url' => '/management.html'],
            ['name' => '新闻资讯', 'url' => '/news.html'],
            ['name' => '联系我们', 'url' => '/contact.html'],
        ]],
        ['name' => '实用工具', 'son' => [
            ['name' => '域名注册', 'url' => '/domain.html'],
            ['name' => '服务器托管', 'url' => '/colocation.html'],
            ['name' => 'NAT 云服务器', 'url' => '/nat.html'],
            ['name' => '网站目录', 'url' => '/catalog'],
            ['name' => '服务网络', 'url' => '/map.html'],
        ]],
        ['name' => '关于我们', 'son' => [
            ['name' => '关于我们', 'url' => '/about.html'],
            ['name' => '服务条款', 'url' => '/tos.html'],
            ['name' => '隐私政策', 'url' => '/privacy.html'],
            ['name' => '生态合作', 'url' => '/relation.html'],
            ['name' => '可接受使用政策', 'url' => '/aup.html'],
        ]],
        ['name' => '快速链接', 'son' => [
            ['name' => '官网', 'url' => '/'],
            ['name' => '客户中心', 'url' => '/clientarea'],
            ['name' => '购物车', 'url' => '/cart'],
            ['name' => '登录', 'url' => '/login'],
            ['name' => '注册', 'url' => '/register'],
            ['name' => '服务条款', 'url' => '/tos.html'],
        ]],
    ];
    $footerGroups = $filterMenu($footerGroups, $isLiveUrl);
    if (!empty($friendLinks)) {
        $toolsGroup = null;
        foreach ($footerGroups as $groupIndex => $footerGroup) {
            if (trim((string) ($footerGroup['name'] ?? '')) === '实用工具') {
                $toolsGroup = $groupIndex;
                break;
            }
        }
        if ($toolsGroup === null) {
            $footerGroups[] = ['name' => '实用工具', 'son' => []];
            $toolsGroup = array_key_last($footerGroups);
        }
        $toolsGroupLinks = (array) ($footerGroups[$toolsGroup]['son'] ?? []);
        foreach ($friendLinks as $friendLink) {
            $toolsGroupLinks[] = [
                'name' => $friendLink['name'] ?? '',
                'url' => $friendLink['domain'] ?? null,
                'tag' => $friendLink['link_tag'] ?? null,
            ];
        }
        $footerGroups[$toolsGroup]['son'] = $toolsGroupLinks;
    }
@endphp
<footer class="zj-footer qr-footer">
  <div class="qr-footer__hots">
    <h2>热门产品</h2>
    <ul>
      <li><a href="/cart" target="_blank" rel="noopener">云服务器</a></li>
      <li><a href="/">云速邮箱</a></li>
@if($isLiveUrl('/domain.html'))
      <li><a href="/domain.html">域名注册</a></li>
@endif
@if($isLiveUrl('/hosting.html'))
      <li><a href="/hosting.html">云速建站</a></li>
@endif
    </ul>
  </div>

  <div class="qr-footer__nav">
    <div class="qr-container qr-footer__nav-inner">
      <div class="qr-footer__contact">
        <h2>售前咨询热线</h2>
@if($companyPhone !== '')
        <a class="qr-footer__phone" href="tel:{{ $companyPhoneDigits }}">{{ $companyPhone }}</a>
@endif
        <ul class="qr-footer__services">
@if($isLiveUrl('/contact.html'))
          <li><a href="/contact.html">技术服务咨询</a></li>
@endif
@if($companyEmail !== '')
          <li><a href="mailto:{{ $companyEmail }}">售前咨询</a></li>
          <li><a href="mailto:{{ $companyEmail }}">备案服务</a></li>
          <li><a href="mailto:{{ $companyEmail }}">商务合作</a></li>
@endif
        </ul>
        <a class="qr-footer__official" href="/">官网</a>
@if($companyPhone !== '')
        <a class="qr-footer__phone-mb" href="tel:{{ $companyPhoneDigits }}">
          <i class="qr-service__icon qr-service__icon--contact" aria-hidden="true"></i>
          <span>售前咨询：</span><em>{{ $companyPhone }}</em>
        </a>
@endif
@if(!empty($legalLinks))
        <ul class="qr-footer__law-mobile">
@foreach($legalLinks as $legalLink)
          <li><a href="{{ $legalLink['href'] }}">{{ $legalLink['label'] }}</a></li>
@endforeach
        </ul>
@endif
      </div>
      <div class="qr-footer__menus">
@foreach($footerGroups as $footerGroup)
        <dl>
          <dt>{{ $footerGroup['name'] ?? '' }}</dt>
@foreach(($footerGroup['son'] ?? []) as $footerLink)
          <dd><a class="qr-footer__link" href="{{ \App\Services\Theme\ThemeOutput::url($footerLink['url'] ?? null, false) }}"@if(!empty($footerLink['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($footerLink['tag']) !!}@endif>{{ $footerLink['name'] ?? '' }}</a></dd>
@endforeach
        </dl>
@endforeach
      </div>
    </div>
  </div>

  <div class="qr-copyright">
    <div class="qr-container qr-copyright__inner">
      <div class="qr-copyright__copy">
        <span>©{{ date('Y') }} {{ $companyName }} 版权所有</span>
@if($companyRecord !== '')
        <a href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener">{{ $companyRecord }}</a>
@endif
      </div>
@if(!empty($legalLinks))
      <ul class="qr-copyright__links">
@foreach($legalLinks as $legalLink)
        <li><a href="{{ $legalLink['href'] }}">{{ $legalLink['label'] }}</a></li>
@endforeach
      </ul>
@endif
    </div>
  </div>
</footer>

<aside class="qr-float" aria-label="快捷服务">
@if($isLiveUrl('/antiddos.html'))
  <a class="qr-float__ad" href="/antiddos.html" aria-label="高防云服务器"></a>
@endif
@if($isLiveUrl('/contact.html'))
  <a class="qr-float__service" href="/contact.html">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5c1.3-1.3 2.6-1.5 3.4-.7l1.4 1.4c.8.8.7 1.9-.2 2.8l-.6.6a13 13 0 0 0 5.4 5.4l.6-.6c.9-.9 2-1 2.8-.2l1.4 1.4c.8.8.6 2.1-.7 3.4-1.4 1.4-3 1.5-4.7.8-4.3-1.7-7.7-5.1-9.4-9.4-.7-1.7-.6-3.3.8-4.7Z"/></svg>
    <span>在线客服</span>
  </a>
@endif
  <button class="qr-float__top" type="button" aria-label="回到顶部" data-qr-top>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
  </button>
</aside>
</body>
</html>
