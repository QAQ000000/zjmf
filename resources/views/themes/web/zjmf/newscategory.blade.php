@if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'newsListCate.catename', '新闻中心'), 'keywords' => data_get(get_defined_vars(), 'newsListCate.catename', ''), 'description' => data_get(get_defined_vars(), 'newsListCate.catename', ''), 'modern' => true, 'styles' => ['assets/css/pages.css']])
@tagdata('newsListCate,newsCate,newsList')
@include('webTheme::common.category-list', [
    'categoryData' => $newsListCate ?? [],
    'categories' => $newsCate ?? [],
    'sectionTitle' => '新闻中心',
    'sectionHref' => '/news.html',
    'articleBase' => '/newscontent/',
    'categoryBase' => '/newscategory/',
    'listBase' => '/newscategory/',
    'searchAction' => '/newssearch.html',
])
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
