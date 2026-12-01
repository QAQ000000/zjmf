@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<script src="@themeAsset('assets/legacy-default/libs/echarts/echarts.min.js')?v={{ ($Ver ?? null) }}"></script>
<script>
  $(function () {
    var credit = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ClientArea['index']['client']['credit'] ?? null) ?? null)) !!}' // 余额
    var unpaid = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($ClientArea['index']['invoice_unpaid'] ?? null) ?? null)) !!}' // 未支付
    var creditNum = parseFloat(credit.replace('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['element'] ?? null) ?? null)) !!}', ''))
    var unpaidNum = parseFloat(unpaid.replace('{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['element'] ?? null) ?? null)) !!}', ''))

    var percentage = parseFloat(creditNum / (creditNum + unpaidNum)).toFixed(2)

    if (creditNum === 0 || (creditNum === 0 && unpaidNum === 0)) {
      percentage = 0
    }
    var myChart = echarts.init(document.getElementById("balanceCharts"));
    var
      option = {
        title: {
          text: '{a|' + credit + '}\n\n{c|' + '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['current_balance'] ?? null) ?? null)) !!}' + '}',
          x: 'center',
          y: 'center',
          textStyle: {
            rich: {
              a: {
                fontSize: 18,
                color: '#007bfc'
              },
              c: {
                fontSize: 12,
                color: '#000000',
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

    // 资源列表
    getSourceList()
  })

  function getSourceList() {
    $('#sourceListBox').html('<div class="h-100 d-flex align-items-center justify-content-center">{!! \App\Services\Theme\ThemeOutput::jsFragment(e((($Lang['data_loading'] ?? null) ?? null))) !!}......</div>')
    $.ajax({
      type: "get",
      url: '' + '/clientarea',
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
  <!-- start：个人信息 -->
  <section class="col-md-12 col-xl-4">
    <div class="card card-body user-center_h300 p-0 pb-3">
      <!-- old -->

      <!-- old -->
      <div class="h-75">
        <div class="h-75 d-flex align-items-center justify-content-around flex-column" style="margin-top:20px">
          <div class=" d-flex align-items-center justify-content-center" style="">
            <div
              style="background-color: #fff;position: relative;left:-15px;top: 8px; width: 62px;height: 62px;border-radius: 50%;padding: 3px">
              <div class="mr-4 d-flex align-items-center justify-content-center user-center_header">
                @if(preg_match("/^[0-9]*[A-Za-z]+$/is", substr((string)($Userinfo['user']['username'] ?? ''),0,1)))
                  {{ strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1)) }}
                @elseif(preg_match("/^[\x7f-\xff]*$/", substr((string)($Userinfo['user']['username'] ?? ''),0,3)))
                  {{ substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,3) }}                @else()
                  {{ strtoupper((string)substr((string)(($Userinfo['user']['username'] ?? null) ?? null), 0,1)) }}
                @endif()
              </div>
            </div>
            <div class="ml-20">
              <div>
                <span class="user-center_name">{{ (($Userinfo['user']['username'] ?? null) ?? null) }}</span>
                <span>ID:{{ (($Userinfo['user']['id'] ?? null) ?? null) }}</span>
              </div>
              <span>@if(($Userinfo['user']['phonenumber'] ?? null)){{ substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 0,3) }}***{{ substr((string)(($Userinfo['user']['phonenumber'] ?? null) ?? null), 7) }}@endif()</span>
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-around user-center_safety_wrapper" style="margin-bottom:-25px">
            <a href="security" class="user-center_safety" @if(($Userinfo['user']['certifi']['status'] ?? null)!=1)
              style="background-color:#aaa;" @endif()>
              <i class="bx bx-check-shield"></i>
            </a>
            <a href="security" class="user-center_safety" @if(!($Userinfo['user']['phonenumber'] ?? null))
              style="background-color:#aaa;" @endif()>
              <i class="bx bx-phone-call"></i>
            </a>
            <a href="security" class="user-center_safety" @if(!($Userinfo['user']['email'] ?? null)) style="background-color:#aaa;"
              @endif()>
              <i class="bx bx-mail-send"></i>
            </a>
          </div>
        </div>
      </div>
      <hr>
      <div class="d-flex justify-content-around align-items-center h-25">
        <a href="supporttickets" class="text-dark">
          <div class="text-center text-warning">{{ (($ClientArea['index']['ticket_count'] ?? null) ?? null) }}</div>
          <span>{{ (($Lang['pending_work_order'] ?? null) ?? null) }}</span>
        </a>
        <a href="billing" class="text-dark">
          <div class="text-center text-primary">{{ (($ClientArea['index']['order_count'] ?? null) ?? null) }}</div>
          <span>{{ (($Lang['unpaid_order'] ?? null) ?? null) }}</span>
        </a>
        <div>
          <div class="text-center text-danger">{{ (($ClientArea['index']['host'] ?? null) ?? null) }}</div>
          <span>{{ (($Lang['number_of_products'] ?? null) ?? null) }}</span>
        </div>
      </div>
    </div>
  </section>

  <!-- start：财务信息 -->
  <section class="col-md-12 col-xl-4">
    <div class="card card-body user-center_h300">
      <div class="d-flex h100p">
        <div class="d-flex flex-column align-items-center justify-content-center flex1">
          <div class="w-100 h-100 d-flex justify-content-center" id="balanceCharts"></div>
        </div>
        <div class="d-flex flex-column justify-content-center flex1">
          <span class="d-inline-flex fz-12 text-black-50 mb-2">{{ (($Lang['records_of_consumption'] ?? null) ?? null) }}</span>
          <span class="d-inline-flex fz-14 text-black-80">{{ (($Lang['consumption_this_month'] ?? null) ?? null) }}：{{ (($ClientArea['index']['intotal'] ?? null) ?? null) }}</span>
          <span class="d-inline-flex fz-12 text-black-50 mt-4 mb-2">{{ (($Lang['order_records'] ?? null) ?? null) }}</span>
          <span class="d-inline-flex fz-14 text-black-80">{{ (($Lang['unpaid'] ?? null) ?? null) }}：{{ (($ClientArea['index']['invoice_unpaid'] ?? null) ?? null) }}</span>
          @if(($ClientArea['index']['allow_recharge'] ?? null) == '1')
          <a href="/addfunds" class="btn btn-primary mt-5 w-50">{{ (($Lang['recharge'] ?? null) ?? null) }}</a>
          @endif()
        </div>
      </div>
    </div>
  </section>

  <!-- start：已开通产品 -->
  <section class="col-md-12 col-xl-4">
    <div class="card card-body user-center_h300">
      <h4 class="card-title mt-0">{{ (($Lang['products_launched_all'] ?? null) ?? null) }}</h4>
      <div class="user-center_product_grid mt-3">
        @foreach((($ClientArea['index']['host_nav'] ?? null) ?? []) as $list)
        <a href="service?groupid={{ (($list['id'] ?? null) ?? null) }}" class="user-center_product">
          <span>
            <i class="bx bxs-grid-alt"></i>
            {{ (($list['groupname'] ?? null) ?? null) }}          </span>
          <span>({{ (($list['count'] ?? null) ?? null) }})</span>
        </a>
        @endforeach()
      </div>
    </div>
  </section>


  <!-- start：资源列表 -->
  <section class="col-md-12 col-xl-8">

    <div class="card card-body user-center_calc" id="sourceListBox">
		测试子主题，本主题其它内容，会自动引用QRuser主题内容
    </div>
  </section>


  <!-- start：公告通知 -->
  <section class="col-md-12 col-xl-4">
    <div class="card card-body user-center_calc">
      <h4 class="mb-4 card-title d-flex justify-content-between">
        <span>{{ (($Lang['announcement'] ?? null) ?? null) }}</span>
        <a href="news" class="fs-12 font-weight-normal">{{ (($Lang['view_more'] ?? null) ?? null) }}</a>
      </h4>
      <div class="user-center_notice h100p">
        <ul class="user-center_notice_ul pl-0">
          @if(($ClientArea['index']['news'] ?? null))
          @foreach((($ClientArea['index']['news'] ?? null) ?? []) as $list)
          <li class="user-center_notice_item">
            <span class="notice_item_time text-black-50">{{ date("Y-m-d H:i", is_numeric((($list['create_time'] ?? null) ?? null)) ? (int)(($list['create_time'] ?? null) ?? null) : (int)strtotime((string)(($list['create_time'] ?? null) ?? null))) }}</span>
            <a href="newsview?id={{ (($list['id'] ?? null) ?? null) }}" class="notice_item_title">{{ (($list['title'] ?? null) ?? null) }}</a>
          </li>
          @endforeach()
          @else()
          <tr>
            <td colspan="2">
              <div class="no-data">{{ (($Lang['nothing'] ?? null) ?? null) }}</div>
            </td>
          </tr>
          @endif()
        </ul>
      </div>
    </div>
  </section>
</div>
@endsection
