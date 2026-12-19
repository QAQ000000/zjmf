@php
    $qq = trim((string) ($setting['company_qq'] ?? ''));
    $phone = trim((string) ($setting['company_phone'] ?? ''));
    $email = trim((string) ($setting['company_email'] ?? ''));
    $address = trim((string) ($setting['company_address'] ?? ''));
    $ticketLink = ['label' => '登录后提交工单', 'href' => '/login'];
    $contactItems = [
        [
            'title' => '售前咨询',
            'text' => '了解产品与方案，获取选购建议。',
            'links' => [],
        ],
        [
            'title' => '售后技术',
            'text' => '提供 7×24 小时技术支持服务，全方位保障业务稳定运行。',
            'links' => [],
        ],
        [
            'title' => 'OEM 合作',
            'text' => '寻求更多认同同行业合作伙伴，共同拓展业务。',
            'links' => [],
        ],
    ];
    if ($qq !== '') {
        $contactItems[0]['links'][] = ['label' => 'QQ 咨询', 'href' => 'https://wpa.qq.com/msgrd?v=3&uin=' . rawurlencode($qq) . '&site=qq&menu=yes'];
    }
    if ($email !== '') {
        $contactItems[0]['links'][] = ['label' => '邮件咨询', 'href' => 'mailto:' . $email];
    }
    if ($contactItems[0]['links'] === []) {
        $contactItems[0]['links'][] = $ticketLink;
    }
    if ($phone !== '') {
        $contactItems[1]['links'][] = ['label' => '服务热线', 'href' => 'tel:' . preg_replace('/[^0-9+]/', '', $phone)];
    }
    if ($email !== '') {
        $contactItems[1]['links'][] = ['label' => '邮件支持', 'href' => 'mailto:' . $email];
    }
    if ($contactItems[1]['links'] === []) {
        $contactItems[1]['links'][] = $ticketLink;
    }
    if ($phone !== '') {
        $contactItems[2]['links'][] = ['label' => '商务合作', 'href' => 'tel:' . preg_replace('/[^0-9+]/', '', $phone)];
    }
    if ($email !== '') {
        $contactItems[2]['links'][] = ['label' => '发送邮件', 'href' => 'mailto:' . $email];
    }
    if ($contactItems[2]['links'] === []) {
        $contactItems[2]['links'][] = $ticketLink;
    }
    $hero = [
        'eyebrow' => 'CONTACT US',
        'title' => '联系我们',
        'subtitle' => '质量为本、客户为根、勇于拼搏、务实创新。',
        'plain' => true,
    ];
    $features = [
        'eyebrow' => 'GET IN TOUCH',
        'title' => '联系方式',
        'subtitle' => '选择适合的方式与我们取得联系。',
        'surface' => true,
        'columns' => 3,
        'items' => $contactItems,
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '联系我们',
    'keywords' => '联系我们,' . ($setting['company_name'] ?? ''),
    'description' => '联系我们，获取产品咨询、技术支持与商务合作。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $features])

<section class="zj-section zj-section--tint">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">COMPANY</span>
            <h2 class="zj-section-title">公司信息</h2>
        </div>
        <div class="zj-panel">
            @if($phone !== '' || $email !== '' || $address !== '')
            <ul class="zj-check-list">
                @if($phone !== '')<li>电话：{{ $phone }}</li>@endif
                @if($email !== '')<li>邮箱：{{ $email }}</li>@endif
                @if($address !== '')<li>地址：{{ $address }}</li>@endif
            </ul>
            @else
            <p style="margin:0;color:var(--zj-color-muted);font-size:14px">联系方式可在后台站点设置中完善，您也可以通过在线工单联系我们。</p>
            @endif
        </div>
    </div>
</section>

@include('webTheme::common.footer', [])
