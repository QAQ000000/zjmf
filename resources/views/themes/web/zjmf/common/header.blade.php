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
<header class="zj-nav">
  <div class="zj-wrap zj-nav__inner">
    <div class="zj-nav__left">
      <a class="zj-brand" href="/">
@if(!empty($brandLogo))
        <img src="{{ \App\Services\Theme\ThemeOutput::url($brandLogo, true) }}" alt="{{ $setting['company_name'] ?? '' }}">
@else
        <span>{{ $setting['company_name'] ?? '' }}</span>
@endif
      </a>
    </div>
    <button type="button" class="zj-nav__toggle" aria-expanded="false" aria-controls="zj-nav-panel" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
      <span></span><span></span><span></span>
    </button>
    <div class="zj-nav__panel" id="zj-nav-panel">
      <nav class="zj-menu" aria-label="{{ $Lang['mainnav'] ?? '主导航' }}">
@foreach(($www_top ?? []) as $menuItem)
@php
    $menuChildren = $menuItem['son'] ?? [];
@endphp
@if(empty($menuChildren))
        <a class="zj-menu__link" href="{{ \App\Services\Theme\ThemeOutput::url($menuItem['url'] ?? null, false) }}"@if(!empty($menuItem['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($menuItem['tag']) !!}@endif>{{ $menuItem['name'] ?? '' }}</a>
@else
        <div class="zj-menu__item">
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
      <div class="zj-nav__actions">
@if(!empty($userInfo))
      <a class="zj-nav__login" href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/clients.html#/user-center">{{ $Lang['clientarea'] ?? '客户中心' }}</a>
      <form class="zj-nav__logout" action="/logout" method="post">@csrf<button type="submit">{{ $Lang['logout'] ?? '退出' }}</button></form>
@else
      <a class="zj-nav__login" href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/login">{{ $Lang['login'] ?? '登录' }}</a>
      <a class="zj-btn zj-btn--primary zj-btn--sm" href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/register">{{ $Lang['register'] ?? '注册' }}</a>
@endif
      </div>
    </div>
  </div>
</header>
