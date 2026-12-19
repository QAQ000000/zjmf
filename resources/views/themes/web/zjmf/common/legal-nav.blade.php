@php
    $legalLinks = [
        'tos' => ['label' => '服务条款', 'href' => '/tos.html'],
        'aup' => ['label' => '可接受使用政策', 'href' => '/aup.html'],
        'privacy' => ['label' => '隐私政策', 'href' => '/privacy.html'],
    ];
@endphp
<nav class="zj-legal-nav" aria-label="条款与政策">
@foreach($legalLinks as $key => $link)
    <a href="{{ $link['href'] }}"@if(($active ?? '') === $key) class="is-active" aria-current="page"@endif>{{ $link['label'] }}</a>
@endforeach
</nav>
