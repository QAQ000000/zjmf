@php
    $profileHtml = \App\Services\Theme\ThemeOutput::html($setting['company_profile'] ?? '');
    $profileText = trim(str_replace("\xc2\xa0", ' ', strip_tags($profileHtml)));
    $hero = [
        'eyebrow' => 'ABOUT US',
        'title' => '关于我们',
        'subtitle' => '专注云计算、服务器租用、服务器托管与互联网解决方案服务。',
        'points' => ['云计算服务', '服务器租用与托管', '互联网解决方案'],
        'stats' => [
            ['value' => '99.9%', 'label' => '服务可用性'],
            ['value' => '30 分钟', 'label' => '快速交付'],
            ['value' => '7×24', 'label' => '技术支持'],
        ],
    ];
    $culture = [
        'eyebrow' => 'CULTURE',
        'title' => '企业文化',
        'subtitle' => '以客户为中心，以结果为导向，坚持化繁为简，追求极致，赢得客户的信赖。',
        'columns' => 4,
        'items' => [
            ['title' => '技术驱动', 'text' => '始终坚持以客户价值为导向，快速迭代，努力让用户获得体验最简、品质最高的产品与服务。'],
            ['title' => '深挖本源', 'text' => '专注匠心，怀抱纯粹之心，专注价值实现，朝着目标不断迈进，深耕技术发展。'],
            ['title' => '客户第一', 'text' => '坚持以客户需求为导向，坚持客户利益第一，诚信为本，为广大客户提供优质服务。'],
            ['title' => '不忘初心', 'text' => '坚持诚信，以社会责任为己任，赢得社会信赖；打造赋能型组织，为每一位员工提供舞台。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '关于我们',
    'keywords' => '关于我们,' . ($setting['company_name'] ?? ''),
    'description' => '专注云计算、服务器租用、服务器托管与互联网解决方案服务。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])

<section class="zj-section zj-section--surface">
    <div class="zj-wrap">
        <div class="zj-split">
            <div class="zj-split__copy">
                <span class="zj-eyebrow">PROFILE</span>
                <h2>公司简介</h2>
                @if($profileText !== '')
                <div class="zj-prose">{!! $profileHtml !!}</div>
                @else
                <p>我们专注于提供云计算、网站建设、服务器租用、服务器托管、网络安全、大数据等互联网解决方案服务。</p>
                @endif
                <ul class="zj-points">
                    <li>云计算服务</li>
                    <li>服务器租用与托管</li>
                    <li>网络安全与解决方案</li>
                </ul>
            </div>
            <div class="zj-split__visual">
                <img src="@themeAsset('assets/img/home/server-stack.svg')" alt="公司业务示意图" loading="lazy">
            </div>
        </div>
    </div>
</section>

<section class="zj-section zj-section--tight">
    <div class="zj-wrap">
        <div class="zj-panel zj-panel--accent">
            <h2 class="zj-section-title" style="font-size:26px">公司全面建设“忠实诚信、高效执行、务实创新、和谐共赢”的企业文化</h2>
        </div>
    </div>
</section>

@include('webTheme::common.page-features', ['section' => $culture])
@include('webTheme::common.footer', [])
