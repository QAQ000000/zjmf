@if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'newsSearch.search', '新闻搜索'), 'keywords' => data_get(get_defined_vars(), 'newsSearch.search', ''), 'description' => '新闻搜索结果', 'modern' => true, 'styles' => ['assets/css/pages.css']])
@tagdata('newsCate,newsSearch,newsList')
@php
    $searchData = $newsSearch ?? [];
    $term = (string) ($searchData['search'] ?? '');
    $articles = $searchData['list'] ?? [];
    $count = (int) ($searchData['count'] ?? count($articles));
    $currentPage = max(1, (int) ($searchData['page'] ?? 1));
    $totalPage = max(1, (int) ($searchData['total_page'] ?? 1));
    $hero = [
        'eyebrow' => 'NEWS SEARCH',
        'title' => '搜索结果',
        'subtitle' => $term !== '' ? '包含“' . $term . '”的文章' : '输入关键词搜索新闻。',
        'plain' => true,
        'compact' => true,
        'crumbs' => [
            ['label' => '首页', 'href' => '/'],
            ['label' => '新闻中心', 'href' => '/news.html'],
            ['label' => '搜索'],
        ],
    ];
@endphp
@include('webTheme::common.page-hero', ['hero' => $hero])
<section class="zj-section">
    <div class="zj-wrap zj-article-layout">
        <div class="zj-article">
            @include('webTheme::common.search-form', ['action' => '/newssearch.html', 'placeholder' => '输入关键词搜索新闻', 'value' => $term])
            <div class="zj-section-head" style="margin:24px 0 16px">
                <span class="zj-eyebrow">RESULT</span>
                <h2 class="zj-section-title" style="font-size:24px">@if($count > 0)找到 {{ $count }} 篇文章@else没有找到相关文章@endif</h2>
            </div>
            @include('webTheme::common.article-list', [
                'articles' => $articles,
                'articleBase' => '/newscontent/',
                'emptyTitle' => '没有找到相关文章',
                'emptyText' => '换个关键词试试，或浏览新闻分类。',
            ])
            @include('webTheme::common.pagination', [
                'total' => $totalPage,
                'current' => $currentPage,
                'url' => static fn ($page) => '/newssearch.html?search=' . rawurlencode($term) . '&page=' . $page,
            ])
        </div>
        @include('webTheme::common.article-sidebar', [
            'categories' => $newsCate ?? [],
            'categoryBase' => '/newscategory/',
            'searchAction' => '/newssearch.html',
            'searchValue' => $term,
            'latest' => [],
        ])
    </div>
</section>
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
