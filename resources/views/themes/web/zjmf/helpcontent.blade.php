@if(empty($setting['web_close_mode_message']))
@php
    $meta = \App\Services\Content\ArticleDocuments::metadata($helpContent ?? [], 2);
    $meta['modern'] = true;
    $meta['styles'] = ['assets/css/pages.css'];
@endphp
@include('webTheme::common.header', $meta)
@tagdata('helpContent,helpCate,newsCate,newsList,helpList')
@include('webTheme::common.article-page', [
    'article' => $helpContent ?? [],
    'categories' => $helpCate ?? [],
    'list' => $helpList ?? [],
    'articleBase' => '/helpcontent/',
    'categoryBase' => '/helpcategory/',
    'searchAction' => '/helpsearch.html',
    'sectionTitle' => '帮助中心',
    'sectionHref' => '/help.html',
])
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
