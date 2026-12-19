@php
    $sectionClasses = ['zj-section'];
    if (!empty($section['surface'])) $sectionClasses[] = 'zj-section--surface';
    if (!empty($section['tint'])) $sectionClasses[] = 'zj-section--tint';
    if (!empty($section['tight'])) $sectionClasses[] = 'zj-section--tight';
    $columns = (int) ($section['columns'] ?? 4);
    $columns = in_array($columns, [2, 3, 4, 5], true) ? $columns : 4;
@endphp
<section class="{{ implode(' ', $sectionClasses) }}"@if(!empty($section['id'])) id="{{ $section['id'] }}"@endif>
    <div class="zj-wrap">
@if(!empty($section['title']))
        <div class="zj-section-head{{ !empty($section['center']) ? ' zj-section-head--center' : '' }}">
@if(!empty($section['eyebrow']))
            <span class="zj-eyebrow">{{ $section['eyebrow'] }}</span>
@endif
            <h2 class="zj-section-title">{{ $section['title'] }}</h2>
@if(!empty($section['subtitle']))
            <p class="zj-section-sub">{{ $section['subtitle'] }}</p>
@endif
        </div>
@endif
        <div class="{{ !empty($section['steps']) ? 'zj-steps' : 'zj-grid zj-grid--' . $columns }}">
@foreach(($section['items'] ?? []) as $item)
            <article class="zj-card{{ !empty($item['accent']) ? ' zj-card--accent' : '' }}{{ !empty($item['plain']) ? ' zj-card--plain' : '' }}">
@if(!empty($item['image']))
                <img class="zj-card__image" src="@themeAsset($item['image'])" alt="{{ $item['imageAlt'] ?? '' }}" loading="lazy">
@endif
@if(empty($section['steps']))
                <span class="zj-card__index">{{ sprintf('%02d', $loop->index + 1) }}</span>
@endif
                <h3>{{ $item['title'] ?? '' }}</h3>
@if(!empty($item['text']))
                <p>{{ $item['text'] }}</p>
@endif
@if(!empty($item['list']))
                <ul class="zj-check-list">
@foreach($item['list'] as $line)
                    <li>{{ $line }}</li>
@endforeach
                </ul>
@endif
@if(!empty($item['links']))
                <ul class="zj-check-list">
@foreach($item['links'] as $link)
                    <li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a></li>
@endforeach
                </ul>
@endif
@if(!empty($item['link']))
                <a class="zj-card__link" href="{{ $item['link'] }}">{{ $item['linkLabel'] ?? '了解详情' }} →</a>
@endif
            </article>
@endforeach
        </div>
@if(!empty($section['after']))
        <div class="zj-section__after">{{ $section['after'] }}</div>
@endif
    </div>
</section>
