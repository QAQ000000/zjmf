@if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => '新闻中心', 'keywords' => data_get(get_defined_vars(), 'setting.company_name', ''), 'description' => data_get(get_defined_vars(), 'setting.company_profile', '') ?: '新闻中心，了解行业动态与产品资讯。', 'modern' => true, 'styles' => ['assets/css/pages.css']])
@tagdata('newsCate,newsList')
@include('webTheme::common.page-hero', ['hero' => [
    'eyebrow' => 'NEWS',
    'title' => '新闻中心',
    'subtitle' => '点燃计算与数据的价值，了解最新的行业动态与产品资讯。',
    'plain' => true,
]])
<section class="zj-section">
    <div class="zj-wrap zj-article-layout">
        <div class="zj-article">
            <div class="zj-section-head" style="margin-bottom:24px">
                <span class="zj-eyebrow">CATEGORIES</span>
                <h2 class="zj-section-title" style="font-size:28px">新闻分类</h2>
            </div>
@if(!empty($newsCate))
            <div class="zj-grid zj-grid--3" style="margin-bottom:36px">
@foreach($newsCate as $category)
                <a class="zj-card" href="/newscategory/{{ $category['id'] ?? '' }}.html">
                    <span class="zj-card__index">{{ sprintf('%02d', $loop->index + 1) }}</span>
                    <h3>{{ $category['title'] ?? '' }}</h3>
                    <p>共 {{ $category['count'] ?? 0 }} 篇文章</p>
                    <span class="zj-card__link">查看全部 →</span>
                </a>
@endforeach
            </div>
@endif
            <div class="zj-section-head" style="margin-bottom:16px">
                <h2 class="zj-section-title" style="font-size:24px">最新资讯</h2>
            </div>
            @include('webTheme::common.article-list', [
                'articles' => $newsList['list'] ?? [],
                'articleBase' => '/newscontent/',
                'emptyTitle' => '新闻中心暂无内容',
                'emptyText' => '稍后再来看看，或通过搜索查找相关内容。',
            ])
        </div>
        @include('webTheme::common.article-sidebar', [
            'categories' => $newsCate ?? [],
            'categoryBase' => '/newscategory/',
            'searchAction' => '/newssearch.html',
            'latest' => [],
        ])
    </div>
</section>
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
