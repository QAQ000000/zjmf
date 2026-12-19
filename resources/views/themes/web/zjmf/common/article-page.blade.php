@php
    $article = $article ?? [];
    $categories = $categories ?? [];
    $articleBase = $articleBase ?? '/newscontent/';
    $categoryBase = $categoryBase ?? '/newscategory/';
    $searchAction = $searchAction ?? '/newssearch.html';
    $sectionTitle = $sectionTitle ?? '新闻中心';
    $sectionHref = $sectionHref ?? '/news.html';
    $list = $list ?? [];
    $title = $article['title'] ?? '';
    $cateId = $article['parent_id'] ?? null;
    $cateName = $article['cate_name'] ?? '';
    $body = \App\Services\Theme\ThemeOutput::html($article['content'] ?? '');
    $cover = $article['head_img'] ?? '';
    $latest = array_values(array_filter($list['list'] ?? [], static fn ($item) => (string) ($item['id'] ?? '') !== (string) ($article['id'] ?? '')));
    $latest = array_slice($latest, 0, 5);
    $tags = array_filter(array_map('trim', explode(',', (string) ($article['label'] ?? ''))));
    $dateText = '';
    $timestamp = $article['push_time'] ?? $article['create_time'] ?? null;
    if (is_numeric($timestamp) && (int) $timestamp > 0) {
        $dateText = date('Y-m-d H:i', (int) $timestamp);
    } elseif (!empty($article['push_date'])) {
        $dateText = $article['push_date'];
    } elseif (!empty($article['create_date'])) {
        $dateText = $article['create_date'];
    }
@endphp
<section class="zj-section" style="padding-top:48px">
    <div class="zj-wrap">
        <nav aria-label="面包屑" style="margin-bottom:20px">
            <ol class="zj-crumbs">
                <li><a href="/">首页</a></li>
                <li><a href="{{ $sectionHref }}">{{ $sectionTitle }}</a></li>
@if($cateName !== '')
                <li>@if($cateId)<a href="{{ $categoryBase }}{{ $cateId }}.html">{{ $cateName }}</a>@else{{ $cateName }}@endif</li>
@endif
                <li>{{ $title }}</li>
            </ol>
        </nav>
        <div class="zj-article-layout">
            <article class="zj-article">
                <div class="zj-article__title"><h3>{{ $title }}</h3></div>
                <ul class="zj-meta">
@if($dateText !== '')
                    <li>{{ $dateText }}</li>
@endif
@if(isset($article['read']))
                    <li>阅读 {{ $article['read'] }}</li>
@endif
@if($cateName !== '')
                    <li>{{ $cateName }}</li>
@endif
@foreach($tags as $tag)
                    <li><span class="zj-tag">{{ $tag }}</span></li>
@endforeach
                </ul>
@if($cover !== '')
                <div class="zj-article__cover">
                    <img src="{{ \App\Services\Theme\ThemeOutput::url($cover, true) }}" alt="{{ $title }}" loading="lazy">
                </div>
@endif
                <div class="zj-prose zj-article__body">{!! $body !!}</div>
            </article>
            @include('webTheme::common.article-sidebar', [
                'categories' => $categories,
                'categoryBase' => $categoryBase,
                'searchAction' => $searchAction,
                'activeId' => $cateId,
                'latest' => $latest,
                'articleBase' => $articleBase,
            ])
        </div>
    </div>
</section>
