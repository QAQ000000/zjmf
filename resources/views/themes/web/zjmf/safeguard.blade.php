@php
    $hero = [
        'eyebrow' => 'SERVICE GUARANTEE',
        'title' => '服务保障',
        'subtitle' => '专业品质，卓越服务。以客户满意度为根本，全程提供高标准的售前、售中、售后服务。',
        'plain' => true,
    ];
    $quick = [
        'eyebrow' => 'COMMITMENT',
        'title' => '服务承诺',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '多渠道服务支持', 'text' => '如您在使用时遇到问题，可以通过工单、电话、QQ 等方式进行咨询，我们将竭诚为您服务。'],
            ['title' => '及时响应您的请求', 'text' => '我们保证在 1 分钟内在线回复您的请求，并以最短时间解决您遇到的难题。'],
            ['title' => '7 天内无理由退款', 'text' => '从购买之日起 7 天内，若对产品或服务有任何不满意，可申请全额退款。'],
        ],
    ];
    $service = [
        'eyebrow' => '24/7 SUPPORT',
        'title' => '24 小时在线，为您提供优质服务',
        'subtitle' => '将客户满意度作为根本的出发点和落脚点，全程提供高标准服务。',
        'columns' => 3,
        'items' => [
            ['title' => '售前', 'text' => '从咨询到交付，全心全意为客户提供“保驾式”服务，确保设备正常运行。'],
            ['title' => '售中', 'text' => '优质的客服团队、高效的专业服务、领先行业的标准规范，让您百分百满意。'],
            ['title' => '售后', 'text' => '专业的售后服务体系，客服 24 小时在线为您服务，让您用得放心。'],
        ],
    ];
    $refund = [
        'eyebrow' => 'REFUND',
        'title' => '退款流程',
        'subtitle' => '7 天内对产品或服务有任何不满意，可申请全额退款。',
        'surface' => true,
        'steps' => true,
        'columns' => 3,
        'items' => [
            ['title' => '提交退款申请', 'text' => '7 天内对产品或服务有任何不满意即可申请，并在后台填写退款详情。'],
            ['title' => '客服审核确认', 'text' => '客服在 2 小时内进行审核，确认退款详细信息，并通知财务进行转账。'],
            ['title' => '退款到余额', 'text' => '款项将在退款发起的 24 小时转入客户提供的账户。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '服务保障',
    'keywords' => '服务保障,售后支持,退款,' . ($setting['company_name'] ?? ''),
    'description' => '专业品质，卓越服务。多渠道支持、及时响应、7 天无理由退款。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $quick])
@include('webTheme::common.page-features', ['section' => $service])
@include('webTheme::common.page-features', ['section' => $refund])
@include('webTheme::common.footer', [])
