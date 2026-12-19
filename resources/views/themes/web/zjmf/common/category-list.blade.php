@php
    $categoryData = $categoryData ?? [];
    $categories = $categories ?? [];
    $cateId = $categoryData['cateid'] ?? null;
    $cateName = $categoryData['catename'] ?? '';
    $articles = $categoryData['list'] ?? [];
    $search = $categoryData['search'] ?? '';
    $currentPage = max(1, (int) ($categoryData['page'] ?? 1));
    $totalPage = max(1, (int) ($categoryData['total_page'] ?? 1));
    $sectionTitle = $sectionTitle ?? '新闻中心';
    $sectionHref = $sectionHref ?? '/news.html';
    $articleBase = $articleBase ?? '/newscontent/';
    $categoryBase = $categoryBase ?? '/newscategory/';
    $listBase = $listBase ?? '/newscategory/';
    $searchAction = $searchAction ?? '/newssearch.html';
    $sectionSubtitle = $sectionSubtitle ?? '汇聚行业动态与产品资讯，了解最新的服务与活动信息。';
    $hero = [
        'eyebrow' => $sectionTitle,
        'title' => $cateName !== '' ? $cateName : $sectionTitle,
        'subtitle' => $sectionSubtitle,
        'plain' => true,
        'compact' => true,
        'crumbs' => [
            ['label' => '首页', 'href' => '/'],
            ['label' => $sectionTitle, 'href' => $sectionHref],
            ['label' => $cateName !== '' ? $cateName : $sectionTitle],
        ],
    ];
@endphp
@include('webTheme::common.page-hero', ['hero' => $hero])
<section class="zj-section">
    <div class="zj-wrap zj-article-layout">
        <div class="zj-article">
            <div class="zj-section-head" style="margin-bottom:24px">
                <span class="zj-eyebrow">{{ $sectionTitle }}</span>
                <h2 class="zj-section-title" style="font-size:28px">{{ $cateName !== '' ? $cateName : $sectionTitle }}</h2>
            </div>
            @include('webTheme::common.article-list', [
                'articles' => $articles,
                'articleBase' => $articleBase,
                'emptyTitle' => '暂无文章',
                'emptyText' => '该分类下还没有内容，稍后再来看看。',
            ])
            @if($cateId)
            @include('webTheme::common.pagination', [
                'total' => $totalPage,
                'current' => $currentPage,
                'url' => static fn ($page) => $listBase.$cateId.'/'.$page.'.html',
            ])
            @endif
        </div>
        @include('webTheme::common.article-sidebar', [
            'categories' => $categories,
            'categoryBase' => $categoryBase,
            'searchAction' => $searchAction,
            'searchValue' => $search,
            'activeId' => $cateId,
            'latest' => [],
        ])
    </div>
</section>
