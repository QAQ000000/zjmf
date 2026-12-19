@if(empty($setting['web_close_mode_message']))
@php
    $meta = \App\Services\Content\ArticleDocuments::metadata($newsContent ?? [], 1);
    $meta['modern'] = true;
    $meta['styles'] = ['assets/css/pages.css'];
@endphp
@include('webTheme::common.header', $meta)
@tagdata('newsContent,newsCate,newsList')
@include('webTheme::common.article-page', [
    'article' => $newsContent ?? [],
    'categories' => $newsCate ?? [],
    'list' => $newsList ?? [],
    'articleBase' => '/newscontent/',
    'categoryBase' => '/newscategory/',
    'searchAction' => '/newssearch.html',
    'sectionTitle' => '新闻中心',
    'sectionHref' => '/news.html',
])
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
