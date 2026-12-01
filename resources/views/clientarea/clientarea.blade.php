@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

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
    title: '{!! Theme::jsFragment(($Setting['company_name'] ?? null)) !!}{!! Theme::jsFragment(($Lang['gongg'] ?? null)) !!}',
    content: '<b>{!! Theme::jsFragment(e(($CustomDepot['ClientareaGG'] ?? null))) !!}</b><br>本站唯一域名：{!! Theme::jsFragment(e(($CustomDepot['YM'] ?? null))) !!}<br>客服在线时间：{!! Theme::jsFragment(e(($CustomDepot['KFZX'] ?? null))) !!}<br>其它：{!! Theme::jsFragment(e(($CustomDepot['QT'] ?? null))) !!}',
  
    type: '{!! Theme::jsFragment(($CustomDepot['confirmcolor'] ?? null) ?: 'default') !!}',
    buttons: {
        omg: {
            text: '{!! Theme::jsFragment(($Lang['closeit'] ?? null)) !!}',
            btnClass: 'btn-{!! Theme::jsFragment(($CustomDepot['confirmcolor'] ?? null) ?: 'default') !!}',
        },
    }
});
</script>
@else()@endif()
<script>
    $(function () {
    var credit = '{!! Theme::jsFragment(($ClientArea['index']['client']['credit'] ?? null)) !!}' // 余额
    var unpaid = '{!! Theme::jsFragment(($ClientArea['index']['invoice_unpaid'] ?? null)) !!}' // 未支付
    var creditNum = parseFloat(credit.replace('{!! Theme::jsFragment(($Lang['element'] ?? null)) !!}', ''))
    var unpaidNum = parseFloat(unpaid.replace('{!! Theme::jsFragment(($Lang['element'] ?? null)) !!}', ''))
    var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)
    if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
    percentage = 0
    }
    var myChart = echarts.init(document.getElementById("balanceCharts"));
    var
    option = {
    title: {
    text: '{a|' + credit + '}\n\n{c|' + '{!! Theme::jsFragment(($Lang['current_balance'] ?? null)) !!}' + '}',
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
    color: '{{ ($Night) ? ('#8c909a') : ('#000000') }}',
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
    $('#sourceListBox').html(`<div class="h-100 d-flex align-items-center justify-content-center">{!! Theme::jsFragment(e(($Lang['data_loading'] ?? null))) !!}......</div>`)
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
                {{ $Lang['opening_time'] ?? '' }}：{{ date("Y-m-d H:i:s", is_numeric(($Userinfo['user']['create_time'] ?? null)) ? (int)($Userinfo['user']['create_time'] ?? null) : (int)strtotime((string)($Userinfo['user']['create_time'] ?? null))) }} 
                <a href="loginlog" class="btn btn-sm btn-primary">
                    <i class="bx bx-paper-plane"></i>{{ $Lang['log_in'] ?? '' }}
                </a>
                <br /><br />
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1 || ($Userinfo['user']['phonenumber'] ?? null) != ($ClientArea['index']['client']['phonenumber'] ?? null))
                <a href="security">
                    {{ $Lang['name_no'] ?? '' }}（
@if(($Userinfo['user']['certifi']['status'] ?? null)!=1)
                    {{ $Lang['name_real'] ?? '' }}@else()
@endif()
@if(!($Userinfo['user']['email'] ?? null))
                    {{ $Lang['name_email'] ?? '' }} @else()@endif()
@if(($Userinfo['user']['phonenumber'] ?? null))
@else(){{ $Lang['phone_number'] ?? '' }}@endif()
                    ）{{ $Lang['name_travel'] ?? '' }}！
                </a>
@else()
                {{ $Lang['name_yes'] ?? '' }}@endif()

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
                                    <div class="d-flex align-items-center justify-content-center user-center_header">@if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr(($Userinfo['user']['username'] ?? null),0,1))){{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}@elseif(preg_match("/^[\x7f-\xff]*$/", substr(($Userinfo['user']['username'] ?? null),0,3))){{ substr((string)($Userinfo['user']['username'] ?? null), 0,3) }}@else(){{ strtoupper((string)substr((string)($Userinfo['user']['username'] ?? null), 0,1)) }}@endif()</div>
                                </div>
                            </div>
                            <div class="ml-3 zduxx">
                                <div class="zduserxx">
                                    <span><b>{{ $Lang['welcomeyoubeback'] ?? '' }}</b></span>
                                    <span class="user-center_name">
                                        <a href="/details">{{ $Userinfo['user']['username'] ?? '' }}</a>
                                    </span>
                                    <span>
                                        <a data-toggle="tooltip" data-original-title="{{ $Lang['usergroup'] ?? '' }}{{ (($Userinfo['client_group']['group_name'] ?? null)) ? (($Userinfo['client_group']['group_name'] ?? null)) : (($Lang['ptyh'] ?? null)) }}" class="zdyhz" style="background:{{ (($Userinfo['client_group']['group_colour'] ?? null) !== null && ($Userinfo['client_group']['group_colour'] ?? null) !== '' ? ($Userinfo['client_group']['group_colour'] ?? null) : " #666") }};">
                                            <i class="bx bxs-user-detail"></i>{{ (($Userinfo['client_group']['group_name'] ?? null)) ? (($Userinfo['client_group']['group_name'] ?? null)) : (($Lang['ptyh'] ?? null)) }}
                                        </a>
                                    </span>
                                    @if(($Userinfo['user']['phonenumber'] ?? null))<span>{{ $Lang['login_account'] ?? '' }}：{{ (($Userinfo['user']['phonenumber'] ?? null)) ? (substr((string)($Userinfo['user']['phonenumber'] ?? null), 0,3)) . ('****') . (substr((string)($Userinfo['user']['phonenumber'] ?? null), 7)) : '' }}</span>@else()<span>{{ $Lang['login_account'] ?? '' }}：{{ $Userinfo['user']['email'] ?? '' }}</span>@endif()

                                    <span>{{ $Lang['account_id'] ?? '' }}:{{ $Userinfo['user']['id'] ?? '' }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="funds-item-other">
                            <a href="addfunds" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['current_balance'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['client']['credit'] ?? '' }}</div>
                            </a>
                            <a href="supporttickets" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['pending_work_order'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['ticket_count'] ?? '' }}</div>
                            </a>
                            <a href="billing" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['unpaid_order'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['order_count'] ?? '' }}</div>
                            </a>
                            <a href="service?groupid=340" class="funds-item">
                                <div class="funds-item-header">{{ $Lang['number_of_products'] ?? '' }}</div>
                                <div class="funds-num">{{ $ClientArea['index']['host'] ?? '' }}</div>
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
                    <h4 class="card-title mt-0">{{ $Lang['safety_center'] ?? '' }}</h4>
                    <div class=" align-items-center justify-content-between zduserlj mt-020">
                        <div class="app-overview-card__content">
                            <div class="app-overview-row app-overview-grid _ov-history">
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="/verified" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['certifi']['status'] ?? null)!=1) ? (($Lang['mybd'] ?? null)) . (($Lang['smrz'] ?? null)) : (($Lang['yj'] ?? null)) . (($Lang['smrz'] ?? null)) }}">
                                            <i class="bx bx-id-card"></i>
                                            {{ (($Userinfo['user']['certifi']['status'] ?? null)!=1) ? (($Lang['mybd'] ?? null)) . (($Lang['smrz'] ?? null)) : (($Lang['yj'] ?? null)) . (($Lang['smrz'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['certifi']['status'] ?? null)==1) ? (($Lang['yj'] ?? null)) . (($Lang['setpwd'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['setpwd'] ?? null)) }}">
                                            <i class="bx bx-check-shield"></i>
                                            {{ (($Userinfo['user']['certifi']['status'] ?? null)==1) ? (($Lang['yj'] ?? null)) . (($Lang['setpwd'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['setpwd'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['phonenumber'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindphone'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindphone'] ?? null)) }}">
                                            <i class="bx bx-phone-call"></i>
                                            {{ (($Userinfo['user']['phonenumber'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindphone'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindphone'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['email'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindemail'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindemail'] ?? null)) }}">
                                            <i class="bx bx-mail-send"></i>
                                            {{ (($Userinfo['user']['email'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindemail'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindemail'] ?? null)) }}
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
                    <h4 class="card-title mb-4">{{ $Lang['products_launched_all'] ?? '' }}</h4>
                    <div class="user-center_product_grid user-center_product_grid-d mt-3 mb-2" style="overflow-y: auto;width:100%">
@foreach(($ClientArea['index']['host_nav'] ?? []) as $list)
                        <a href="service?groupid=340" class="user-center_product">
                            <span>
                                <i class="bx bxs-grid-alt"></i>
                                {{ $list['groupname'] ?? '' }}                            </span>
                            <span>({{ $list['count'] ?? '' }})</span>
                        </a>
@endforeach()
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body" id="sourceListBox">
                </div>
            </section>
            <section class="col-md-6 col-xl-6">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ $Lang['rebate'] ?? '' }}</h4>
                    <div class="app-overview-card__content">
                        <div class="_ov-disk-snapshot" style="background-image: url(&quot;@themeAsset('assets/static/images/cm.svg')&quot;);">
                            <div class="_ov-disk-snapshot__inner">
                                <h5 class="app-overview-mb-3n">{{ $Lang['consumptiony'] ?? '' }}</h5>
                                <p class="_ov-disk-snapshot__info">{{ $Lang['Become'] ?? '' }}{{ $Setting['company_name'] ?? '' }}{{ $Lang['messenger'] ?? '' }}，{{ $Lang['register_through_promotion'] ?? '' }}{{ $Lang['successful_promotion'] ?? '' }}</p>
                                <div class="_ov-disk-snapshot__op">
                                    <a class="app-overview-link-external" href="affiliates">{{ (($ClientArea['aff_msg']['affStatus'] ?? null) == 1) ? (($Lang['affyes'] ?? null)) : (($Lang['promoter_immediately'] ?? null)) }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-md-6 col-xl-6">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ $Lang['tjserve'] ?? '' }}</h4>
                    <div class="app-overview-card__content">
                        <div class="app-overview-row app-overview-grid _ov-history">
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="news" target="_self" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_news'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="knowledgebase" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_knowledgebase'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="{{ Theme::url(($Setting['web_tos_url'] ?? null), false) }}" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['terms_service'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="downloads" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['file_download'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="affiliates" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_affiliates'] ?? '' }}：({{ (($ClientArea['aff_msg']['affStatus'] ?? null) == 1) ? (($Lang['isactive'] ?? null)) : (($Lang['noactive'] ?? null)) }})
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="apimanage" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['API_management'] ?? '' }}：({{ (($Userinfo['user']['api_open'] ?? null) == 1) ? (($Lang['isactive'] ?? null)) : (($Lang['noactive'] ?? null)) }})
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
                    <h4 class="card-title mb-4">{{ $Lang['daiban'] ?? '' }}</h4>
                    <div class="user-center_product_grid justify-content-around align-items-center zddbsx mt-3 mb-2">
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_num_day_7'] ?? '' }}</div>
                            <span>{{ $Lang['7day'] ?? '' }}</span>
                        </a>
                        <a class="std-1" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_num_day_30'] ?? '' }}</div>
                            <span>{{ $Lang['30day'] ?? '' }}</span>
                        </a>
                        <a class="std-2" href="service?groupid=340">
                            <div class="text-center text-warning">{{ $ClientArea['product_money_day_30'] ?? '' }}</div>
                            <span>{{ $Lang['30day2'] ?? '' }}</span>
                        </a>
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="card-title mb-4">{{ $Lang['billinfo'] ?? '' }}</h4>
                    <div class="d-flex h100p">
                        <div class="d-flex flex-column align-items-center justify-content-center flex1">
                            <div class="w-100 h-100 d-flex justify-content-center" id="balanceCharts"></div>
                        </div>
                        <div class="d-flex flex-column justify-content-center flex1">
                            <span class="d-inline-flex fz-12 text-black-50 mb-2">{{ $Lang['records_of_consumption'] ?? '' }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ $Lang['consumption_this_month'] ?? '' }}：{{ $ClientArea['index']['intotal'] ?? '' }}</span>
                            <span class="d-inline-flex fz-12 text-black-50 mt-4 mb-2">{{ $Lang['order_records'] ?? '' }}</span>
                            <span class="d-inline-flex fz-14 text-black-80">{{ $Lang['unpaid'] ?? '' }}：{{ $ClientArea['index']['invoice_unpaid'] ?? '' }}</span>
@if(($ClientArea['index']['allow_recharge'] ?? null) == '1')
                            <a href="/addfunds" class="btn btn-primary mt-5 w-50">{{ $Lang['recharge'] ?? '' }}</a>
@endif()
                        </div>
                    </div>
                </div>
            </section>
            <section class="col-md-12 col-xl-12">
                <div class="card card-body">
                    <h4 class="mb-4 card-title d-flex justify-content-between">
                        <span>{{ $Lang['announcement'] ?? '' }}</span>
                        <a href="news" class="fs-12 font-weight-normal app-overview-b">{{ $Lang['view_more'] ?? '' }}</a>
                    </h4>
@if(($ClientArea['index']['news'] ?? null))
                    <ul class="verti-timeline list-unstyled">
@foreach(($ClientArea['index']['news'] ?? []) as $list)
                        <li class="event-list active" href="newsview?id={{ $list['id'] ?? '' }}">
                            <div class="event-timeline-dot">
                                <i class="bx bx-right-arrow-circle font-size-18"></i>
                            </div>
                            <div class="d-flex">
                                <div class="flex-shrink-0 me-3">
                                    <h5 href="newsview?id={{ $list['id'] ?? '' }}" class="font-size-14">{{ date("Y-m-d H:i", is_numeric(($list['push_time'] ?? null)) ? (int)($list['push_time'] ?? null) : (int)strtotime((string)($list['push_time'] ?? null))) }} <i class="bx bx-right-arrow-alt font-size-16 text-primary align-middle ms-2"></i>
                                    </h5>
                                </div>
                                <div class="flex-grow-1">
                                    <div>
                                        <a href="newsview?id={{ $list['id'] ?? '' }}">
                                            {{ $list['title'] ?? '' }}                                        </a>
                                    </div>
                                </div>
                            </div>
                        </li>
@endforeach()
@else()
                        <tr>
                            <td colspan="2">
                                <div class="no-data">
                                <div class="empty">
                                <img src="data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGcgZmlsbD0ibm9uZSIgZmlsbC1ydWxlPSJldmVub2RkIj48Y2lyY2xlIGN4PSI0MCIgY3k9IjQwIiByPSI0MCIgZmlsbD0iI0VCRUZGNSIvPjxwYXRoIGZpbGw9IiNGRkYiIGQ9Ik0yMCA1NlYyNGg0MHYzMnoiLz48cGF0aCBmaWxsPSIjQzFDQ0REIiBkPSJNMjYgMzdoMjh2MkgyNnptMCA3aDIwdjJIMjZ6bS02LTIwaDQwdjdIMjB6Ii8+PGcgdHJhbnNmb3JtPSJ0cmFuc2xhdGUoNDggNDQpIj48Y2lyY2xlIGZpbGw9IiNGRkYiIGN4PSIxMCIgY3k9IjEwIiByPSI3Ii8+PHBhdGggZD0iTTEwIDJhOCA4IDAgMTEwIDE2IDggOCAwIDAxMC0xNnptMSAxMEg5djJoMnYtMnptMC02SDl2NWgyVjZ6IiBmaWxsPSIjMDA2RUZGIi8+PC9nPjwvZz48L3N2Zz4=">
                                <b><p style="text-align:center;"><br>{{ $Lang['nothing'] ?? '' }}</p></b>
                                </div>
                                </div>
                            </td>
                        </tr>
@endif()
                    </ul>
                </div>
            </section>
        </div>
    </div>
</div>
</div>
@endsection
