@php
    $articles = $articles ?? [];
    $articleBase = $articleBase ?? '/newscontent/';
    $emptyTitle = $emptyTitle ?? '暂无文章';
    $emptyText = $emptyText ?? '这里还没有内容，稍后再来看看。';
@endphp
@if(empty($articles))
<div class="zj-empty">
    <h3 class="zj-empty__title">{{ $emptyTitle }}</h3>
    <p>{{ $emptyText }}</p>
</div>
@else
<div class="zj-list">
@foreach($articles as $vo)
    <article class="zj-list__item">
        <h3 class="zj-list__title"><a href="{{ $articleBase }}{{ $vo['id'] ?? '' }}.html">{{ $vo['title'] ?? '' }}</a></h3>
@if(!empty($vo['description']))
        <p class="zj-list__excerpt">{{ $vo['description'] }}</p>
@endif
        <p class="zj-list__meta">
@if(!empty($vo['push_date']) || !empty($vo['create_date']))
            <span>{{ $vo['push_date'] ?? $vo['create_date'] }}</span>
@endif
@if(isset($vo['read']))
            <span>阅读 {{ $vo['read'] }}</span>
@endif
@if(!empty($vo['label']))
            <span class="zj-tag">{{ $vo['label'] }}</span>
@endif
        </p>
    </article>
@endforeach
</div>
@endif
