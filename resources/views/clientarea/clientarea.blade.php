<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

<script src="@themeAsset('assets/libs/echarts/echarts.min.js')"></script>
<style type="text/css">
    .card {
    margin-bottom: 22px;
    border: 0px solid #f1f2f3;
    position: relative;
    display: -ms-flexbox;
    display: flex;
    -ms-flex-direction: column;
    flex-direction: column;
    min-width: 0;
    word-wrap: break-word;
    background-clip: border-box;
    border: 1px solid rgba(0,0,0,.125);
    }
    .card-body-info {
    display: flex;
    align-items: center;
    background-image: url(../);
    background-position: 110px 14px;
    background-repeat: no-repeat;
    background-size: auto 100%;
    padding: 1.5rem;
    }
    .funds-items {
    display: flex;
    align-items: center;
    width: 100%;
    }
    .funds-item-info {
    width: 30%;
    display: flex;
    }
    .avatar-md {
    width: 48px;
    height: 48px;
    }
    .avatar {
    border-radius: 50%;
    overflow: hidden;
    }
    .text-muted {
    color: #6c757d!important;
    }
    .d-block {
    display: block!important;
    }
    .funds-item-other {
    display: flex;
    width: 70%;
    }
    .card .card-body a, .clientarea-home .card .card-body a:hover {
    text-decoration: none;
    }
    .funds-item {
    flex: 1;
    padding: 0px 20px;
    font-size: 28px;
    color: #000;
    cursor: pointer;
    text-decoration: none;
    border-left: 1px solid #e6e8ee;
    }
    .funds-item-header {
    font-size: 12px;
    color: #888;
    line-height: 1.5;
    }
    .funds-item .funds-num {
    font-family: TCloudNumber;
    }
    .mr-2, .mx-2 {
    margin-right: 0.5rem!important;
    }
    @media (max-width: 800px){
    .card-body-info {
    background-image: none;
    }
    .funds-items {
    flex-direction: column;
    }
    .funds-item-info {
    width: 100%;
    display: flex;
    border-bottom: 1px solid #e8e9f0;
    }
    .funds-item-other {
    width: 100%;
    display: grid;
    grid-gap: 0rem;
    grid-template-columns: repeat(2, auto);
    }
    .funds-item {
    width: 100%;
    font-size: 18px;
    padding: 1rem 1.5rem 1rem 0;
    border-left: none;
    border-bottom: 1px solid #e8e9f0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    }
    }
</style>
@if(($CustomDepot['ClientareaGG'] ?? null))
<script>
$.confirm({
    title: '{!! \think\View::scriptString((($Setting['company_name'] ?? null) ?? null)) !!}{!! \think\View::scriptString((($Lang['gongg'] ?? null) ?? null)) !!}',
    content: '<b>{!! \think\View::scriptString(\think\View::escapeText((($CustomDepot['ClientareaGG'] ?? null) ?? null))) !!}</b><br>本站唯一域名：{!! \think\View::scriptString(\think\View::escapeText((($CustomDepot['YM'] ?? null) ?? null))) !!}<br>客服在线时间：{!! \think\View::scriptString(\think\View::escapeText((($CustomDepot['KFZX'] ?? null) ?? null))) !!}<br>其它：{!! \think\View::scriptString(\think\View::escapeText((($CustomDepot['QT'] ?? null) ?? null))) !!}',
  
    type: '@if(($CustomDepot['confirmcolor'] ?? null)){!! \think\View::scriptString((($CustomDepot['confirmcolor'] ?? null) ?? null)) !!}@else<?php ?>default<?php ?>@endif',
    buttons: {
        omg: {
            text: '{!! \think\View::scriptString((($Lang['closeit'] ?? null) ?? null)) !!}',
            btnClass: 'btn-@if(($CustomDepot['confirmcolor'] ?? null)){!! \think\View::scriptString((($CustomDepot['confirmcolor'] ?? null) ?? null)) !!}@else<?php ?>default<?php ?>@endif',
        },
    }
});
</script>
@else<?php ?>@endif
<script>
    $(function () {
    var credit = '{!! \think\View::scriptString((($ClientArea['index']['client']['credit'] ?? null) ?? null)) !!}' // 余额
    var unpaid = '{!! \think\View::scriptString((($ClientArea['index']['invoice_unpaid'] ?? null) ?? null)) !!}' // 未支付
    var creditNum = parseFloat(credit.replace('{!! \think\View::scriptString((($Lang['element'] ?? null) ?? null)) !!}', ''))
    var unpaidNum = parseFloat(unpaid.replace('{!! \think\View::scriptString((($Lang['element'] ?? null) ?? null)) !!}', ''))
    var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)
    if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
    percentage = 0
    }
    var myChart = echarts.init(document.getElementById("balanceCharts"));
    var
    option = {
    title: {
    text: '{a|' + credit + '}\n\n{c|' + '{!! \think\View::scriptString((($Lang['current_balance'] ?? null) ?? null)) !!}' + '}',
    x: 'center',
    y: 'center',
    textStyle: {
    rich: {
    a: {
    fontSize: 16,
    color: '#007bfc'
    },
    c: {
    fontSize: 12,
    color: '@if($Night)#8c909a<?php ?>@else#000000<?php ?>@endif',
    padding: [5, 0]
    },
    }
    }
    },
    series: [
    {
    type: 'gauge',
    radius: '80%',
    clockwise: true,
    startAngle: '270',
    endAngle: '-89.9999',
    //调整间隔距离
    splitNumber: 0,
    detail: {
    offsetCenter: [0, -20],
    formatter: ' '
    },
    pointer: {
    show: false
    },
    axisLine: {
    show: true,
    lineStyle: {
    color: [
    [0, '#228cfc'],
    //计算比例
    [percentage, '#228cfc'],
    [1, '#efefef']
    ],
    width: 9
    }
    },
    axisTick: {
    show: false
    },
    splitLine: {
    show: false,
    length: 32,
    lineStyle: {
    color: '#fff',
    width: 6
    }
    },
    axisLabel: {
    show: false
    }
    }
    ]
    };
    myChart.setOption(option, true);
    // echarts 随屏幕大小改变大小
    window.addEventListener("resize",function () {
    myChart.resize();
    });
    // 资源列表
    getSourceList()
    })
    function getSourceList() {
    $('#sourceListBox').html(`<div class="h-100 d-flex align-items-center justify-content-center">{!! \think\View::scriptString(\think\View::escapeText((($Lang['data_loading'] ?? null) ?? null))) !!}......</div>`)
    $.ajax({
    type: "get",
    url: '/clientarea',
    data: {
    action: 'list'
    },
    success: function (data) {
    $('#sourceListBox').html(data)
    }
    });
    }
</script>
<div class="row">
    <div class="col-sm-12 dnhider">
        <div class="app-expense-alert">
            <span class="app-expense-alert__decoration">
                <i class="app-expense-icon app-expense-icon-infoblue" role="img" aria-label="infoblue">
                </i>
            </span>
            <div class="app-expense-alert__info">
                {{ \App\Services\Theme\BladeRenderer::text((($Lang['opening_time'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i:s", is_numeric((($Userinfo['user']['create_time'] ?? null) ?? null)) ? (int)(($Userinfo['user']['create_time'] ?? null) ?? null) : (int)strtotime((string)(($Userinfo['user']['create_time'] ?? null) ?? null)))) }} 
                <a href="loginlog" class="btn btn-sm btn-primary">
                    <i class="bx bx-paper-plane"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['log_in'] ?? null) ?? null)) }}
                </a>
                <br /><br />
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1 || ($Userinfo['user']['phonenumber'] ?? null) != ($ClientArea['index']['client']['phonenumber'] ?? null))
                <a href="security">
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['name_no'] ?? null) ?? null)) }}（
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1)
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['name_real'] ?? null) ?? null)) }}@else
@endif
@if(!($Userinfo['user']['email'] ?? null))
                    {{ \App\Services\Theme\BladeRenderer::text((($Lang['name_email'] ?? null) ?? null)) }} @else<?php ?>@endif
@if(($Userinfo['user']['phonenumber'] ?? null))
@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}@endif
                    ）{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_travel'] ?? null) ?? null)) }}！
                </a>
@else
                {{ \App\Services\Theme\BladeRenderer::text((($Lang['name_yes'] ?? null) ?? null)) }}@endif

            </div>
        </div>
    </div>
    <div class="col-sm-12">
        <div class="card">
            <div class="card-body p-0">
                <div class="card-body-info">
                    <div class="funds-items">
                        <div class="funds-item-info">
                            <div>
                                <div class="zdusertx">
                                    <div class="d-flex align-items-center justify-content-center user-center_header">@if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr(($Userinfo['user']['username'] ?? null),0,1))){{ \App\Services\Theme\BladeRenderer::text(strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1))) }}@elseif(preg_match("/^[\x7f-\xff]*$/", substr(($Userinfo['user']['username'] ?? null),0,3))){{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,3)) }}@else{{ \App\Services\Theme\BladeRenderer::text(strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1))) }}@endif</div>
                                </div>
                            </div>
                            <div class="ml-3 zduxx">
                                <div class="zduserxx">
                                    <span><b>{{ \App\Services\Theme\BladeRenderer::text((($Lang['welcomeyoubeback'] ?? null) ?? null)) }}</b></span>
                                    <span class="user-center_name">
                                        <a href="/details">{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}</a>
                                    </span>
                                    <span>
                                        <a data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['usergroup'] ?? null) ?? null)) }}@if(($Userinfo['client_group']['group_name'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Userinfo['client_group']['group_name'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['ptyh'] ?? null) ?? null)) }}@endif" class="zdyhz" style="background:{{ \App\Services\Theme\BladeRenderer::text(((($Userinfo['client_group']['group_colour'] ?? null) ?? null) !== null && (($Userinfo['client_group']['group_colour'] ?? null) ?? null) !== '' ? (($Userinfo['client_group']['group_colour'] ?? null) ?? null) : " #666")) }};">
                                            <i class="bx bxs-user-detail"></i>@if(($Userinfo['client_group']['group_name'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Userinfo['client_group']['group_name'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['ptyh'] ?? null) ?? null)) }}@endif

                                        </a>
                                    </span>
                                    @if(($Userinfo['user']['phonenumber'] ?? null))<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['login_account'] ?? null) ?? null)) }}：@if(($Userinfo['user']['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 0,3)) }}****{{ \App\Services\Theme\BladeRenderer::text(substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 7)) }}@endif</span>@else<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['login_account'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}</span>@endif

                                    <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['account_id'] ?? null) ?? null)) }}:{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['id'] ?? null) ?? null)) }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="funds-item-other">
                            <a href="addfunds" class="funds-item">
                                <div class="funds-item-header">{{ \App\Services\Theme\BladeRenderer::text((($Lang['current_balance'] ?? null) ?? null)) }}</div>
                                <div class="funds-num">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['client']['credit'] ?? null) ?? null)) }}</div>
                            </a>
                            <a href="supporttickets" class="funds-item">
                                <div class="funds-item-header">{{ \App\Services\Theme\BladeRenderer::text((($Lang['pending_work_order'] ?? null) ?? null)) }}</div>
                                <div class="funds-num">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['ticket_count'] ?? null) ?? null)) }}</div>
                            </a>
                            <a href="billing" class="funds-item">
                                <div class="funds-item-header">{{ \App\Services\Theme\BladeRenderer::text((($Lang['unpaid_order'] ?? null) ?? null)) }}</div>
                                <div class="funds-num">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['order_count'] ?? null) ?? null)) }}</div>
                            </a>
                            <a href="service?groupid=340" class="funds-item">
                                <div class="funds-item-header">{{ \App\Services\Theme\BladeRenderer::text((($Lang['number_of_products'] ?? null) ?? null)) }}</div>
                                <div class="funds-num">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['host'] ?? null) ?? null)) }}</div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-8 col-xl-8">
        <div class="row">
            <section class="col-md-12 col-xl-12 b-1">
                <div class="card card-body">
                    <h4 class="card-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['safety_center'] ?? null) ?? null)) }}</h4>
                    <div class=" align-items-center justify-content-between zduserlj mt-020">
                        <div class="app-overview-card__content">
                            <div class="app-overview-row app-overview-grid _ov-history">
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="/verified" data-toggle="tooltip" data-original-title="@if(($Userinfo['user']['certifi']['status'] ?? null)!=1){{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['smrz'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['smrz'] ?? null) ?? null)) }}@endif">
                                            <i class="bx bx-id-card"></i>
                                            @if(($Userinfo['user']['certifi']['status'] ?? null)!=1){{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['smrz'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['smrz'] ?? null) ?? null)) }}@endif

                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="@if(($Userinfo['user']['certifi']['status'] ?? null)==1){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['setpwd'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['setpwd'] ?? null) ?? null)) }}@endif">
                                            <i class="bx bx-check-shield"></i>
                                            @if(($Userinfo['user']['certifi']['status'] ?? null)==1){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['setpwd'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['setpwd'] ?? null) ?? null)) }}@endif

                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="@if(($Userinfo['user']['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindphone'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindphone'] ?? null) ?? null)) }}@endif">
                                            <i class="bx bx-phone-call"></i>
                                            @if(($Userinfo['user']['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindphone'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindphone'] ?? null) ?? null)) }}@endif

                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="@if(($Userinfo['user']['email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindemail'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindemail'] ?? null) ?? null)) }}@endif">
                                            <i class="bx bx-mail-send"></i>
                                            @if(($Userinfo['user']['email'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['yj'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindemail'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['mybd'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['bindemail'] ?? null) ?? null)) }}@endif

                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['products_launched_all'] ?? null) ?? null)) }}</h4>
                    <div class="user-center_product_grid user-center_product_grid-d mt-3 mb-2" style="overflow-y: auto;width:100%">
@foreach((($ClientArea['index']['host_nav'] ?? null) ?? []) as $list)
                        <a href="service?groupid=340" class="user-center_product">
                            <span>
                                <i class="bx bxs-grid-alt"></i>
                                {{ \App\Services\Theme\BladeRenderer::text((($list['groupname'] ?? null) ?? null)) }}                            </span>
                            <span>({{ \App\Services\Theme\BladeRenderer::text((($list['count'] ?? null) ?? null)) }})</span>
                        </a>
@endforeach
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body" id="sourceListBox">
                </div>
            </section>
            <section class="col-md-6 col-xl-6">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['rebate'] ?? null) ?? null)) }}</h4>
                    <div class="app-overview-card__content">
                        <div class="_ov-disk-snapshot" style="background-image: url(&quot;@themeAsset('assets/static/images/cm.svg')&quot;);">
                            <div class="_ov-disk-snapshot__inner">
                                <h5 class="app-overview-mb-3n">{{ \App\Services\Theme\BladeRenderer::text((($Lang['consumptiony'] ?? null) ?? null)) }}</h5>
                                <p class="_ov-disk-snapshot__info">{{ \App\Services\Theme\BladeRenderer::text((($Lang['Become'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['messenger'] ?? null) ?? null)) }}，{{ \App\Services\Theme\BladeRenderer::text((($Lang['register_through_promotion'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['successful_promotion'] ?? null) ?? null)) }}</p>
                                <div class="_ov-disk-snapshot__op">
                                    <a class="app-overview-link-external" href="affiliates">@if(($ClientArea['aff_msg']['affStatus'] ?? null) == 1){{ \App\Services\Theme\BladeRenderer::text((($Lang['affyes'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['promoter_immediately'] ?? null) ?? null)) }}@endif</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-md-6 col-xl-6">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['tjserve'] ?? null) ?? null)) }}</h4>
                    <div class="app-overview-card__content">
                        <div class="app-overview-row app-overview-grid _ov-history">
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="news" target="_self" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_news'] ?? null) ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="knowledgebase" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_knowledgebase'] ?? null) ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="downloads" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_download'] ?? null) ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="affiliates" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_affiliates'] ?? null) ?? null)) }}：(@if(($ClientArea['aff_msg']['affStatus'] ?? null) == 1){{ \App\Services\Theme\BladeRenderer::text((($Lang['isactive'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['noactive'] ?? null) ?? null)) }}@endif)
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="apimanage" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ \App\Services\Theme\BladeRenderer::text((($Lang['API_management'] ?? null) ?? null)) }}：(@if(($Userinfo['user']['api_open'] ?? null) == 1){{ \App\Services\Theme\BladeRenderer::text((($Lang['isactive'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['noactive'] ?? null) ?? null)) }}@endif)
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>
    <div class="col-md-4 col-xl-4 b-2">
        <div class="row">
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['daiban'] ?? null) ?? null)) }}</h4>
                    <div class="user-center_product_grid justify-content-around align-items-center zddbsx mt-3 mb-2">
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['product_num_day_7'] ?? null) ?? null)) }}</div>
                            <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['7day'] ?? null) ?? null)) }}</span>
                        </a>
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['product_num_day_30'] ?? null) ?? null)) }}</div>
                            <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['30day'] ?? null) ?? null)) }}</span>
                        </a>
                        <a class="std-2" href="service?groupid=340">
                            <div class="text-center text-warning">{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['product_money_day_30'] ?? null) ?? null)) }}</div>
                            <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['30day2'] ?? null) ?? null)) }}</span>
                        </a>
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['billinfo'] ?? null) ?? null)) }}</h4>
                    <div class="d-flex h100p">
                        <div class="d-flex flex-column align-items-center justify-content-center flex1">
                            <div class="w-100 h-100 d-flex justify-content-center" id="balanceCharts"></div>
                        </div>
                        <div class="d-flex flex-column justify-content-center flex1">
                            <span class="d-inline-flex fz-12 text-black-50 mb-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['records_of_consumption'] ?? null) ?? null)) }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ \App\Services\Theme\BladeRenderer::text((($Lang['consumption_this_month'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['intotal'] ?? null) ?? null)) }}</span>
                            <span class="d-inline-flex fz-12 text-black-50 mt-4 mb-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['order_records'] ?? null) ?? null)) }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ \App\Services\Theme\BladeRenderer::text((($Lang['unpaid'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($ClientArea['index']['invoice_unpaid'] ?? null) ?? null)) }}</span>
@if(($ClientArea['index']['allow_recharge'] ?? null) == '1')
                            <a href="/addfunds" class="btn btn-primary mt-5 w-50">{{ \App\Services\Theme\BladeRenderer::text((($Lang['recharge'] ?? null) ?? null)) }}</a>
@endif
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="mb-4 card-title d-flex justify-content-between">
                        <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['announcement'] ?? null) ?? null)) }}</span>
                        <a href="news" class="fs-12 font-weight-normal app-overview-b">{{ \App\Services\Theme\BladeRenderer::text((($Lang['view_more'] ?? null) ?? null)) }}</a>
                    </h4>
@if(($ClientArea['index']['news'] ?? null))
                    <ul class="verti-timeline list-unstyled">
@foreach((($ClientArea['index']['news'] ?? null) ?? []) as $list)
                        <li class="event-list active" href="newsview?id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">
                            <div class="event-timeline-dot">
                                <i class="bx bx-right-arrow-circle font-size-18"></i>
                            </div>
                            <div class="d-flex">
                                <div class="flex-shrink-0 me-3">
                                    <h5 href="newsview?id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}" class="font-size-14">{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($list['push_time'] ?? null) ?? null)) ? (int)(($list['push_time'] ?? null) ?? null) : (int)strtotime((string)(($list['push_time'] ?? null) ?? null)))) }} <i class="bx bx-right-arrow-alt font-size-16 text-primary align-middle ms-2"></i>
                                    </h5>
                                </div>
                                <div class="flex-grow-1">
                                    <div>
                                        <a href="newsview?id={{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}">
                                            {{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}                                        </a>
                                    </div>
                                </div>
                            </div>
                        </li>
@endforeach
@else
                        <tr>
                            <td colspan="2">
                                <div class="no-data">
                                <div class="empty">
                                <img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMCA1NlYyNGg0MHYzMnoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMjYgMzdoMjh2MkgyNnptMCA3aDIwdjJIMjZ6bS02LTIwaDQwdjdIMjB6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
                                <b><p style="text-align:center;"><br>{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</p></b>
                                </div>
                                </div>
                            </td>
                        </tr>
@endif
                    </ul>
                </div>
            </section>
        </div>
    </div>
</div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
