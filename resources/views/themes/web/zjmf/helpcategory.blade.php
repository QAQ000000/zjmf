@if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'helpListCate.catename', '帮助中心'), 'keywords' => data_get(get_defined_vars(), 'helpListCate.catename', ''), 'description' => data_get(get_defined_vars(), 'helpListCate.catename', ''), 'modern' => true, 'styles' => ['assets/css/pages.css']])
@tagdata('newsCate,newsList,helpCate,helpListCate')
@include('webTheme::common.category-list', [
    'categoryData' => $helpListCate ?? [],
    'categories' => $helpCate ?? [],
    'sectionTitle' => '帮助中心',
    'sectionHref' => '/help.html',
    'articleBase' => '/helpcontent/',
    'categoryBase' => '/helpcategory/',
    'listBase' => '/helpcategory/',
    'searchAction' => '/helpsearch.html',
    'sectionSubtitle' => '查找常见问题与产品使用指南。',
])
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
