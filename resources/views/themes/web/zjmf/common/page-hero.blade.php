@php
    $heroImage = $hero['image'] ?? null;
    $heroModifiers = [];
    if (!empty($hero['plain'])) $heroModifiers[] = 'zj-page-hero--plain';
    if (!empty($hero['compact'])) $heroModifiers[] = 'zj-page-hero--compact';
@endphp
<section class="zj-page-hero {{ implode(' ', $heroModifiers) }}">
    <div class="zj-wrap zj-page-hero__inner">
        <div class="zj-page-hero__copy">
@if(!empty($hero['crumbs']))
            <nav aria-label="面包屑">
                <ol class="zj-crumbs">
@foreach($hero['crumbs'] as $crumb)
                    <li>@if(!empty($crumb['href']))<a href="{{ $crumb['href'] }}">{{ $crumb['label'] }}</a>@else{{ $crumb['label'] }}@endif</li>
@endforeach
                </ol>
            </nav>
@endif
@if(!empty($hero['eyebrow']))
            <span class="zj-eyebrow">{{ $hero['eyebrow'] }}</span>
@endif
            <h1 class="zj-page-hero__title">{{ $hero['title'] }}</h1>
@if(!empty($hero['subtitle']))
            <p class="zj-page-hero__sub">{{ $hero['subtitle'] }}</p>
@endif
@if(!empty($hero['points']))
            <ul class="zj-points zj-page-hero__points">
@foreach($hero['points'] as $point)
                <li>{{ $point }}</li>
@endforeach
            </ul>
@endif
@if(!empty($hero['actions']))
            <div class="zj-page-hero__actions">
@foreach($hero['actions'] as $action)
                <a class="zj-btn {{ ($action['variant'] ?? 'primary') === 'ghost' ? 'zj-btn--ghost' : 'zj-btn--primary' }}{{ !empty($action['large']) ? ' zj-btn--lg' : '' }}" href="{{ $action['href'] }}">{{ $action['label'] }}</a>
@endforeach
            </div>
@endif
@if(!empty($hero['stats']))
            <ul class="zj-stat-row">
@foreach($hero['stats'] as $stat)
                <li><strong>{{ $stat['value'] }}</strong><span>{{ $stat['label'] }}</span></li>
@endforeach
            </ul>
@endif
        </div>
@if($heroImage)
        <div class="zj-page-hero__visual">
            <img src="@themeAsset($heroImage)" alt="{{ $hero['imageAlt'] ?? '' }}" width="640" height="400">
        </div>
@endif
    </div>
</section>
