@php
    $categories = $categories ?? [];
    $categoryBase = $categoryBase ?? '/newscategory/';
    $searchAction = $searchAction ?? '/newssearch.html';
    $searchValue = $searchValue ?? '';
    $activeId = $activeId ?? null;
    $latest = $latest ?? [];
    $articleBase = $articleBase ?? '/newscontent/';
    $latestTitle = $latestTitle ?? '最新文章';
@endphp
<aside class="zj-sidebar">
    <div class="zj-widget">
        <h3 class="zj-widget__title">搜索</h3>
        @include('webTheme::common.search-form', ['action' => $searchAction, 'placeholder' => '输入关键词搜索', 'value' => $searchValue])
    </div>
@if(!empty($categories))
    <div class="zj-widget">
        <h3 class="zj-widget__title">分类目录</h3>
        <ul>
@foreach($categories as $category)
            <li><a href="{{ $categoryBase }}{{ $category['id'] ?? '' }}.html"@if((string) $activeId === (string) ($category['id'] ?? '')) class="is-active" aria-current="page"@endif>{{ $category['title'] ?? '' }}</a></li>
@endforeach
        </ul>
    </div>
@endif
@if(!empty($latest))
    <div class="zj-widget">
        <h3 class="zj-widget__title">{{ $latestTitle }}</h3>
        <ul>
@foreach($latest as $item)
            <li><a href="{{ $articleBase }}{{ $item['id'] ?? '' }}.html">{{ $item['title'] ?? '' }}</a></li>
@endforeach
        </ul>
    </div>
@endif
</aside>
