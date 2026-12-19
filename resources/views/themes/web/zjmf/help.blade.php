@if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => '帮助中心', 'keywords' => data_get(get_defined_vars(), 'setting.company_name', ''), 'description' => data_get(get_defined_vars(), 'setting.company_profile', '') ?: '帮助中心，快速找到常见问题与使用指南。', 'modern' => true, 'styles' => ['assets/css/pages.css']])
@tagdata('helpCate,helpList,newsCate,newsList')
@php
    $phone = trim((string) ($setting['company_phone'] ?? ''));
    $email = trim((string) ($setting['company_email'] ?? ''));
    $salesLinks = [];
    if ($phone !== '') $salesLinks[] = ['label' => '电话咨询', 'href' => 'tel:' . preg_replace('/[^0-9+]/', '', $phone)];
    if ($email !== '') $salesLinks[] = ['label' => '邮件咨询', 'href' => 'mailto:' . $email];
    if ($salesLinks === []) $salesLinks[] = ['label' => '提交工单', 'href' => '/login'];
    $helpService = [
        'eyebrow' => 'SUPPORT',
        'title' => '获取帮助',
        'subtitle' => '售前咨询、在线支持与自助服务，快速解决您的问题。',
        'columns' => 3,
        'items' => [
            ['title' => '售前咨询', 'text' => '立即联系销售人员进行购买咨询，或预约技术架构师获取技术方案。', 'links' => $salesLinks],
            ['title' => '在线支持', 'text' => '智能诊断，即时回复，为您提供快速便捷的服务体验。', 'links' => [['label' => '提交工单', 'href' => '/submitticket']]],
            ['title' => '自助服务', 'text' => '多样化自助工具，可自助解决账号、财务、备案、定价等问题。', 'links' => [['label' => '查看帮助文档', 'href' => '#categories']]],
        ],
    ];
@endphp
@include('webTheme::common.page-hero', ['hero' => [
    'eyebrow' => 'HELP CENTER',
    'title' => '帮助中心',
    'subtitle' => '专业服务，快人一步。在这里查找常见问题与产品使用指南。',
    'plain' => true,
]])
@include('webTheme::common.page-features', ['section' => $helpService])
<section class="zj-section" id="categories">
    <div class="zj-wrap zj-article-layout">
        <div class="zj-article">
            <div class="zj-section-head" style="margin-bottom:24px">
                <span class="zj-eyebrow">CATEGORIES</span>
                <h2 class="zj-section-title" style="font-size:28px">帮助分类</h2>
            </div>
@if(!empty($helpCate))
            <div class="zj-grid zj-grid--2" style="margin-bottom:36px">
@foreach($helpCate as $category)
                <a class="zj-card" href="/helpcategory/{{ $category['id'] ?? '' }}.html">
                    <span class="zj-card__index">{{ sprintf('%02d', $loop->index + 1) }}</span>
                    <h3>{{ $category['title'] ?? '' }}</h3>
                    <p>共 {{ $category['count'] ?? 0 }} 篇文章</p>
                    <span class="zj-card__link">查看全部 →</span>
                </a>
@endforeach
            </div>
@endif
            <div class="zj-section-head" style="margin-bottom:16px">
                <h2 class="zj-section-title" style="font-size:24px">最新文章</h2>
            </div>
            @include('webTheme::common.article-list', [
                'articles' => $helpList['list'] ?? [],
                'articleBase' => '/helpcontent/',
                'emptyTitle' => '帮助中心暂无内容',
                'emptyText' => '稍后再来看看，或通过搜索查找相关内容。',
            ])
        </div>
        @include('webTheme::common.article-sidebar', [
            'categories' => $helpCate ?? [],
            'categoryBase' => '/helpcategory/',
            'searchAction' => '/helpsearch.html',
            'latest' => [],
        ])
    </div>
</section>
@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
@include('webTheme::common.footer', [])
