<!DOCTYPE html>
<html lang="zh-CN">
<head>@include('themes.shared.csrf')
  @php
    $modern = (bool) ($modern ?? false);
    $extraStyles = (array) ($styles ?? []);
    // The light shell needs the dark logo; the white one only reads on dark surfaces.
    $brandLogo = $setting['web_logo_home'] ?? null;
    if (empty($brandLogo)) {
        $brandLogo = $setting['web_logo'] ?? null;
    }
    $siteUrl = \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false);
    $documentTitle = ($title ?? '').' - '.($setting['company_name'] ?? '');
  @endphp
  <meta charset="utf-8" />
  <title>{{ $documentTitle }}</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="{{ $description ?? '' }}" />
  <meta name="keywords" content="{{ $keywords ?? '' }}" />
@if(!empty($brandLogo))
  <link rel="icon" href="{{ \App\Services\Theme\ThemeOutput::url($brandLogo, true) }}">
@endif
  @if(!empty($canonical))
  <link rel="canonical" href="{{ $canonical }}">
  <meta property="og:title" content="{{ $documentTitle }}">
  <meta property="og:description" content="{{ $description ?? '' }}">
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
    <button type="button" class="qr-mobile-icon qr-search-trigger" aria-label="搜索" aria-expanded="false" aria-controls="qr-search" data-qr-search-toggle>
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
    </button>
    <a class="qr-mobile-icon qr-mobile-user" href="{{ $siteUrl }}/{{ !empty($userInfo) ? 'clientarea' : 'login' }}" aria-label="{{ !empty($userInfo) ? '客户中心' : '登录' }}">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
    </a>
    <button type="button" class="zj-nav__toggle qr-menu-toggle" aria-expanded="false" aria-controls="zj-nav-panel" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
      <span></span><span></span><span></span>
    </button>
    <div class="zj-nav__panel qr-header__panel" id="zj-nav-panel">
      <nav class="zj-menu qr-menu" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
@foreach(($www_top ?? []) as $menuItem)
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
        <button type="button" class="qr-tools__search qr-search-trigger" aria-label="搜索" aria-expanded="false" aria-controls="qr-search" data-qr-search-toggle>
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
        </button>
        <a class="qr-tools__link" href="/help.html">文档</a>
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
    <div class="qr-search" id="qr-search">
      <form class="qr-search__form" action="/helpsearch.html" method="get">
        <input class="qr-search__input" type="search" name="search" placeholder="输入您想要搜索的关键词" aria-label="搜索帮助中心" autocomplete="off">
        <button class="qr-search__submit" type="submit" aria-label="搜索">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 4.5 4.5"/></svg>
        </button>
      </form>
    </div>
  </div>
</header>
