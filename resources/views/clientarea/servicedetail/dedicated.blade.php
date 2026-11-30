<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.cancelrequire', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.includes.pop', ['themeAutoInclude' => false, '__includeAttrs' => []])
<style>
  .server_header_box {
    height: auto;
    background-image: linear-gradient(87deg, #4d83ff 0%, #3656ff 100%);
    border-radius: 15px;
    padding: 20px 25px;
    color: #ffffff;
  }

  .left_wrap_btn {
    display: inline-block;
    width: 80px;
    height: 20px;
    background-color: #5f88fe;
    box-shadow: 0px 6px 14px 2px rgba(6, 31, 179, 0.26);
    border-radius: 4px;
    color: #ffffff;
    text-align: center;
    border: none;
  }

  .custom-button {
    background-color: #6f87fc;
    box-shadow: 0px 6px 14px 2px rgba(6, 31, 179, 0.26);
    border-radius: 4px;
    font-size: 12px;
    color: #fff;
    border: none;
  }

  .box_left_wrap {
    border-left: 1px solid rgba(255, 255, 255, 0.25);
    min-height: 74px;
  }

  .aibiao a {
    width: 100%;
    height: 100%;
    display: inline-block;
  }

  @media screen and (max-width: 1367px) {
    .form-control {
      width: 46%;
    }

    .server_header_box {
      height: auto;
    }

    .power_box {
      max-width: 300px;
    }

    .left_wrap_btn {
      width: 60px !important;
    }

    .bottom-box {
      margin-top: 3rem !important;
    }

    .osbox {
      max-width: 150px;
    }
  }

  @media screen and (max-width: 976px) {
    .server_header_box {
      height: auto;
      padding: 20px;
      margin-top: 10px;
    }

    .domain,
    .box_left_wrap {
      margin-bottom: 20px;
      border-left: none;
    }

    .power_box {
      margin-bottom: 20px;
    }
  }

  .tuxian {
    cursor: pointer;
  }

  .tuxian:hover {
    color: rgba(224, 224, 224, 0.877);
  }

  .alarm {
    display: inline-block;
    font-size: 12px;
    cursor: pointer;
    color: #495057;
    font-weight: 300;
  }

  .fr {
    float: right;
  }

  .restall-btn {
    border-radius: 25px;
    margin-left: 20px;
  }

  .login-info-icon {
    color: #5f88fe;
  }

  .dc {
    color: #5f88fe
  }

  .rsb {
    height: 20px;
    padding: 0px 10px;
  }

  .mg-0 {
    margin: 0;
  }

  .plr-0 {
    padding-left: 0px;
    padding-right: 0px;
    margin-bottom: 0;
  }

  #copyIPContent:hover {
    color: #FCA426
  }

  #copyOneIp:hover {
    color: #FCA426
  }

  .text-nowrap {
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
  }

  .text-right {
    text-align: right;
  }

  .pre-money-box {
    background: url("@themeAsset('assets/images/money.png', '/', 'default')") no-repeat;
    background-position-x: right;
    background-position-y: bottom;
  }

  .w-75 {
    width: 75% !important;
  }

  .ll-flex {
    display: flex;
    align-items: center;
    justify-content: space-between;
  }

  .xf-bg {
    display: none;
    position: absolute;
    background: #fff;
    padding: 10px 15px;
    border-radius: 4px;
    top: -40px;
    left: 0px;
    box-shadow: 0px 3px 5px 0px rgba(0, 28, 144, 0.21);
    font-size: 12px;
  }

  .xf-bg-text {
    color: #333;
    word-break: break-all;
  }

  .flex-wrap {
    display: flex !important;
    flex-flow: wrap;
  }

  .configuration-btn-down {
    width: 100%;

    text-align: center;
    line-height: 36px;
    color: #5F88FE;
  }

  .configuration-btn-down::after {
    content: '';
    display: inline-block;
    width: 8px;
    height: 8px;
    margin-left: 8px;
    background-color: transparent;
    transform: rotate(225deg);
    border: 1px solid #5F88FE;
    border-bottom: none;
    border-right: none;
    transform-origin: 2px;
    transition: all .2s;
  }

  .configuration-btn-down.isClick::after {
    transform: rotate(45deg);
  }
</style>
<script src="@themeAsset('assets/libs/echarts/echarts.min.js', '/', 'default')"></script>
<div class="container-fluid">
  <div class="row mb-4">
    <div class="col-12">
      <div class="row align-items-center server_header_box">

        <div class="mr-3 power_box">

          <div class="text-white d-flex">
            <!-- 电源状态 -->
            <div class="mr-3 pointer">
              @if(($Detail['module_power_status'] ?? null) == '1')
              <div class="powerimg d-flex justify-content-center align-items-center" id="powerBox">
                <span id="powerStatusIcon" class="bx bx-loader" data-toggle="popover" data-trigger="hover" title=""
                  data-html="true" data-content="{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Lang['loading'] ?? null) ?? null))) }}..."></span>
              </div>
              @else
              <div class="powerimg d-flex justify-content-center align-items-center" id="statusBox"></div>
              @endif
            </div>
            <div>
              <section class="d-flex align-items-center mb-2">

                <h4 class="text-white mb-0 font-weight-bold">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['productname'] ?? null) ?? null)) }}</h4>

                <span class="badge badge-pill ml-2 py-1 status-{{ \App\Services\Theme\BladeRenderer::text(strtolower((string)(($Detail['host_data']['domainstatus'] ?? null) ?? null))) }}"
                  style="position: relative;">
                  <div class="xf-bg">
                    <div class="xf-bg-text"><span style="color: #e31519;">暂停原因：</span>{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['suspendreason'] ?? null)
                      ?: ($Detail['host_data']['suspendreason_type'] ?? null) ?? null)) }}</div>
                    <font class="sj"></font>
                  </div>
                  {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domainstatus_desc'] ?? null) ?? null)) }}                </span>

              </section>

              <section>

                <span>{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['domain'] ?? null) ?? null)) }}</span>
                <span class="cancelBtn" id="cancelDcimTask" style="display:none;"
                  onclick="cancelDcimTask('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel_task'] ?? null) ?? null)) }}</span>
              </section>
            </div>

          </div>

        </div>

        <div class="pl-4 mr-3 box_left_wrap osbox">

          <span class="text-white-50 fs-12">{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating_system'] ?? null) ?? null)) }}</span>
          <h5 class="mt-2 font-weight-bold text-white">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['os'] ?? null) ?? null)) }}</h5>

          @if(in_array('reinstall', array_column(($Detail['module_button']['control'] ?? null), 'func')) &&
          ($Detail['host_data']['domainstatus'] ?? null)=="Active")

          <span class="ml-0">

            <button type="button" class="service_module_button left_wrap_btn fs-12 restall-btn" data-func="reinstall"
              data-type="default"
              onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reinstall_system'] ?? null) ?? null)) }}</button>

          </span>

          @endif

        </div>

        @foreach((($Detail['config_options'] ?? null) ?? []) as $item)

        @if(($item['option_type'] ?? null) == '6'||($item['option_type'] ?? null) == '8')

        <div class="pl-4 mr-3 box_left_wrap">

          <span class="text-white-50 fs-12">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</span>
          <h5 class="mt-2 font-weight-bold text-white">{{ \App\Services\Theme\BladeRenderer::text((($item['sub_name'] ?? null) ?? null)) }}</h5>

        </div>

        @endif

        @endforeach

        <div class="pl-4 mr-3 box_left_wrap">
          <span class="text-white-50 fs-12">{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}</span>
          <h5 class="mt-2 font-weight-bold text-white">
            <!-- <span data-toggle="popover" data-trigger="hover" title="" data-html="true" data-content="
          @foreach((($Detail['host_data']['assignedips'] ?? null) ?? []) as $list)
          <div>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText(($list ?? null))) }}</div>
          @endforeach
        "> -->
            <span>
              @if(($Detail['host_data']['dedicatedip'] ?? null))
              @if(($Detail['host_data']['assignedips'] ?? null))
              <span class="tuxian" id="copyIPContent"
                class="pointer">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['dedicatedip'] ?? null) ?? null)) }}({{ \App\Services\Theme\BladeRenderer::text((is_countable((($Detail['host_data']['assignedips'] ?? null) ?? null)) ? count((($Detail['host_data']['assignedips'] ?? null) ?? null)) : count((array)(($Detail['host_data']['assignedips'] ?? null) ?? null)))) }})</span>
              <!-- <span>({{ \App\Services\Theme\BladeRenderer::text((is_countable((($Detail['host_data']['assignedips'] ?? null) ?? null)) ? count((($Detail['host_data']['assignedips'] ?? null) ?? null)) : count((array)(($Detail['host_data']['assignedips'] ?? null) ?? null)))) }})</span> -->
              @else
              <span id="copyOneIp" class="pointer copyOneIp">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['dedicatedip'] ?? null) ?? null)) }}</span>
              @endif
              <!-- <i class="bx bx-copy pointer text-white ml-1 btn-copy" id="btnCopyIP" data-clipboard-action="copy"
          data-clipboard-target="#copyIPContent"></i> -->
              @else
              -
              @endif

            </span>

          </h5>



        </div>

        <!--
<div class="pl-4 mr-3 box_left_wrap">

  <span class="text-white-50 fs-12">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</span>
  <h5 class="mt-2" data-toggle="popover" data-trigger="hover" data-html="true"
    data-content="{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Lang['user_name'] ?? null) ?? null))) }}：{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Detail['host_data']['username'] ?? null) ?? null))) }}<br>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Lang['port'] ?? null) ?? null))) }}：@if(($Detail['host_data']['port'] ?? null) == '0'){{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Lang['defaults'] ?? null) ?? null))) }}@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($Detail['host_data']['port'] ?? null) ?? null))) }}@endif">
    <span id="hidePwdBox" class="text-white">***********</span>
    <span id="copyPwdContent" class="text-white">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['password'] ?? null) ?? null)) }}</span>
    <i class="fas fa-eye pointer ml-2 text-white" onclick="togglePwd()"></i>
    <i class="bx bx-copy pointer ml-1 btn-copy text-white" id="btnCopyPwd" data-clipboard-action="copy"
      data-clipboard-target="#copyPwdContent"></i>
  </h5>

  

  @if(in_array('crack_pass', array_column(($Detail['module_button']['control'] ?? null), 'func')) && ($Detail['host_data']['domainstatus'] ?? null)=="Active")

  <button type="button" class="service_module_button ml-0 left_wrap_btn fs-12" data-func="crack_pass"
    data-type="default"
    onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_password'] ?? null) ?? null)) }}</button>

  @endif

</div>
-->

        <div class="d-flex justify-content-end flex-shrink-1 flex-grow-1">

          @if(($Detail['module_button']['control'] ?? null) && ($Detail['host_data']['domainstatus'] ?? null)=="Active")

          <div class="btn-group ml-2 mr-2 mt-2">

            <button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
              aria-haspopup="true" aria-expanded="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['control'] ?? null) ?? null)) }} <i class="mdi mdi-chevron-down"></i></button>

            <div class="dropdown-menu">

              @foreach((($Detail['module_button']['control'] ?? null) ?? []) as $item)

              @if(($item['func'] ?? null) != 'crack_pass' && ($item['func'] ?? null) != 'reinstall')

              <a class="dropdown-item service_module_button" href="javascript:void(0);"
                onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
                data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}"
                data-desc="{{ \App\Services\Theme\BladeRenderer::text((($item['desc'] ?? null) ?: ($item['name'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>

              @endif

              @endforeach

            </div>

          </div>

          @endif

          @if(($Detail['module_button']['console'] ?? null) && ($Detail['host_data']['domainstatus'] ?? null)=="Active")

          <div class="btn-group ml-2 mr-2 mt-2">
            @if(count((array) ($Detail['module_button']['console'] ?? null)) == 1)
            @foreach((($Detail['module_button']['console'] ?? null) ?? []) as $item)
            <a class="btn btn-primary service_module_button d-flex align-items-center custom-button"
              href="javascript:void(0);"
              onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
              data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}" data-desc="">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>
            @endforeach
            @else
            <button type="button" class="btn btn-primary dropdown-toggle custom-button" data-toggle="dropdown"
              aria-haspopup="true" aria-expanded="false">{{ \App\Services\Theme\BladeRenderer::text((($Lang['console'] ?? null) ?? null)) }} <i class="mdi mdi-chevron-down"></i></button>

            <div class="dropdown-menu">

              @foreach((($Detail['module_button']['console'] ?? null) ?? []) as $item)

              <a class="dropdown-item service_module_button" href="javascript:void(0);"
                onclick="service_module_button($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Detail['host_data']['type'] ?? null) ?? null)) !!}')"
                data-func="{{ \App\Services\Theme\BladeRenderer::text((($item['func'] ?? null) ?? null)) }}" data-type="{{ \App\Services\Theme\BladeRenderer::text((($item['type'] ?? null) ?? null)) }}" data-desc="">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</a>

              @endforeach

            </div>
            @endif

          </div>

          @endif

          <!-- <div class="btn-group ml-2 mr-2 mt-2">

    @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['host_data']['cancel_control'] ?? null))

    <span>

      @if(($Cancel['host_cancel'] ?? null))

      <button class="btn btn-danger mb-1 h-100" id="cancelStopBtn"
        onclick="cancelStop('{!! \think\View::scriptString((($Cancel['host_cancel']['type'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">@if(($Cancel['host_cancel']['type'] ?? null)
        ==
        'Immediate'){{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_now'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_when_due'] ?? null) ?? null)) }}@endif</button>

      @else

      <button class="btn btn-primary mb-1 h-100 custom-button" data-toggle="modal"
        data-target=".cancelrequire">{{ \App\Services\Theme\BladeRenderer::text((($Lang['out_service'] ?? null) ?? null)) }}</button>

      @endif

    </span>

    @endif
  </div> -->

          <!--  20210331 增加产品转移hook输出按钮template_after_servicedetail_suspended.2-->
          <?php $hooks=hook('template_after_servicedetail_suspended',['hostid'=>$Detail['host_data']['id']]); ?>
          @if($hooks)
          @foreach(($hooks ?? []) as $item)
          <div class="btn-group ml-2 mr-2 mt-2">
            <span>
              {{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}            </span>
          </div>
          @endforeach
          @endif
          <!-- 结束 -->
        </div>

      </div>
    </div>
  </div>
  <div class="row">
    <div class="col-md-3">
      <div class="card">
        <div class="card-body">
          <!-- <div class="mb-3 text-center" id="logininfo" style="width: 100px;height: 30px;line-height: 30px;background-color: #ffffff;box-shadow: 0px 4px 20px 2px rgba(6, 75, 179, 0.08);border-radius: 4px;cursor: pointer;">
            {{ \App\Services\Theme\BladeRenderer::text((($Lang['login_information'] ?? null) ?? null)) }}          </div> -->

          <!-- 登录信息start -->
          <div class="row">
            @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active')
            <div class="col-12 mb-2">
              <div class="bg-light card-body bg-gray">
                <p class="text-gray">
                  {{ \App\Services\Theme\BladeRenderer::text((($Lang['login_information'] ?? null) ?? null)) }}                  <i class="bx bx-user login-info-icon"></i>
                </p>
                <p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_name'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['username'] ?? null) ?? null)) }}</p>
                <p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}：
                  <!-- <span id="hidePwdBox" class="text-black">***********</span> -->
                  @if(($Detail['host_data']['password'] ?? null) == '')
                  <span class="text-black btnCopyPwd pointer dc">-</span>
                  @else
                  <span data-toggle="popover" data-placement="top" data-trigger="hover" data-content="复制"
                    id="copyPwdContent" class="text-black btnCopyPwd pointer dc">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['password'] ?? null) ?? null)) }}</span>
                  @endif
                  <!-- <i class="fas fa-eye pointer ml-2 text-black" onclick="togglePwd()"></i> -->
                  <!-- <i class="bx bx-copy pointer ml-1 btn-copy text-black" id="btnCopyPwd" data-clipboard-action="copy"
                    data-clipboard-target="#copyPwdContent"></i> -->

                </p>
                <p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['port'] ?? null) ?? null)) }}：@if(($Detail['host_data']['port'] ?? null) ==
                  '0'){{ \App\Services\Theme\BladeRenderer::text((($Lang['defaults'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['port'] ?? null) ?? null)) }}@endif</p>

              </div>
            </div>
            @endif
            @if(($temp_custom_field_data = array_column(($Detail['custom_field_data'] ?? null), 'value', 'fieldname')) &&
            (isset($temp_custom_field_data['panel_address']) || isset($temp_custom_field_data['面板管理地址']) ||
            isset($temp_custom_field_data['panel_passwd']) || isset($temp_custom_field_data['面板管理密码'])))
            <div class="col-12 mb-2">
              <div class="bg-light card-body bg-gray">
                <p class="text-gray">
                  {{ \App\Services\Theme\BladeRenderer::text((($Lang['panel_manage_info'] ?? null) ?? null)) }}                  <i class="bx bx-receipt dc"></i>
                </p>
                @if(isset($temp_custom_field_data['panel_address']) || isset($temp_custom_field_data['面板管理地址']))
                <p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['panel_manage_address'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($temp_custom_field_data['panel_address'] ?? null) ??
                  ($temp_custom_field_data['面板管理地址'] ?? null) ?? null)) }}</p>
                @endif
                @if(isset($temp_custom_field_data['panel_passwd']) || isset($temp_custom_field_data['面板管理密码']))
                <!-- <p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['panel_manage_password'] ?? null) ?? null)) }}：<span id="hidePanelPasswd">***********</span> -->
                <span data-toggle="popover" data-placement="top" data-trigger="hover" data-content="复制" id="panelPasswd"
                  class="btnCopyPanelPasswd dc pointer">{{ \App\Services\Theme\BladeRenderer::text((($temp_custom_field_data['panel_passwd'] ?? null) ??
                  (($temp_custom_field_data['面板管理密码'] ?? null) ?:'--') ?? null)) }}</span>
                <!-- <i class="fas fa-eye pointer ml-2 text-black" onclick="togglePanelPasswd()"></i>
                  <i class="bx bx-copy pointer ml-1 btn-copy text-black" id="btnCopyPanelPasswd" data-clipboard-action="copy" data-clipboard-target="#panelPasswd"></i> -->
                </p>
                @endif
              </div>
            </div>
            @endif
          </div>
          <!-- 登录信息end -->

          <!-- 流量 -->
          @if((($Detail['host_data']['domainstatus'] ?? null) == 'Active' || (($Detail['host_data']['domainstatus'] ?? null) == 'Suspended' && ($Detail['host_data']['suspendreason_type'] ?? null) == 'flow')) && ($Detail['host_data']['bwlimit'] ?? null) > 0)
            <!-- <div class="d-flex justify-content-end mb-2">
            <button type="button" class="btn btn-success btn-sm waves-effect waves-light"
              id="orderFlowBtn" onclick="orderFlow($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['order_flow'] ?? null) ?? null)) }}</button>
          </div> -->
          <div class="mt-4 mb-3">
            <i class="bx bx-circle" style="color:#f0ad4e"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['used_flow'] ?? null) ?? null)) }}：<span id="usedFlowSpan">-</span>
            <i class="bx bx-circle" style="color:#34c38f"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['residual_flow'] ?? null) ?? null)) }}：<span id="remainingFlow">-</span>
          </div>
          <div class="mb-4 ll-flex">
            <div class="progress w-75">
              <div class="progress-bar progress-bar-striped bg-success" id="totalProgress" role="progressbar"
                style="width: 100%" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100">100%
              </div>
            </div>
            <button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb" id="orderFlowBtn"
              onclick="orderFlow($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['order_flow'] ?? null) ?? null)) }}</button>
          </div>
          @endif
          <!-- 流量end -->


          <!-- 订购价格start -->
          <div class="row">
            <!-- <div class="col-12 my-2">
              <div class="d-flex justify-content-between align-items-center">
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['first_order_price'] ?? null) ?? null)) }}</span>
                @if(($Detail['host_data']['status'] ?? null) == 'Paid')
                @if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
                (($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended'))
                <button type="button" class="btn btn-primary btn-sm waves-effect waves-light" id="renew" onclick="renew($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediate_renewal'] ?? null) ?? null)) }}</button>
                @endif
                @endif
                @if(($Detail['host_data']['status'] ?? null) == 'Unpaid')
                <a href="viewbilling?id={{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['invoice_id'] ?? null) ?? null)) }}">
                  <button type="button" class="btn btn-primary btn-sm waves-effect waves-light" id="renewpay">{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediate_renewal'] ?? null) ?? null)) }}</button>
                </a>
                @endif
              </div>
            </div> -->
            <div class="col-12 mb-2">
              <div class="bg-light card-body bg-gray pre-money-box">
                <p class="text-gray">
                  {{ \App\Services\Theme\BladeRenderer::text((($Lang['first_order_price'] ?? null) ?? null)) }}                  <span class="fr">@if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) ==
                    'onetime')  @else{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['msg'] ?? null) ?? null)) }}@endif</span>
                </p>
                <section class="d-flex align-items-center">
                  <h3 class="mb-0 mr-2 dc">
                    {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['firstpaymentamount_desc'] ?? null)?($Detail['host_data']['firstpaymentamount_desc'] ?? null):'-' ?? null)) }}</h3>

                  <!-- <span class="badge
                      {{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['class'] ?? null) ?? null)) }}">@if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) == 'onetime') - @else{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['format_nextduedate']['msg'] ?? null) ?? null)) }}@endif</span> -->
                </section>

                <section class="d-flex align-items-center flex-wrap">
                  @if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
                  ($Detail['host_data']['status'] ?? null) == 'Paid')
                  <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['automatic_balance_renewal'] ?? null) ?? null)) }}</span>
                  <div class="custom-control custom-switch custom-switch-md mb-4 ml-2" dir="ltr">
                    <input type="checkbox" class="custom-control-input" id="automaticRenewal"
                      onchange="automaticRenewal('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')" @if(($Detail['host_data']['initiative_renew'] ?? null) !=0)checked
                      @endif> <label class="custom-control-label" for="automaticRenewal"></label>
                  </div>
                  @endif
                  @if(($Detail['host_data']['billingcycle'] ?? null) != 'free' && ($Detail['host_data']['billingcycle'] ?? null) != 'onetime' &&
                  (($Detail['host_data']['domainstatus'] ?? null) == 'Active' || ($Detail['host_data']['domainstatus'] ?? null) == 'Suspended'))
                  @if(($Detail['host_data']['status'] ?? null) == 'Paid')
                  <button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb" id="renew"
                    onclick="renew($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['renew'] ?? null) ?? null)) }}</button>
                  @endif
                  @if(($Detail['host_data']['status'] ?? null) == 'Unpaid')
                  <a href="viewbilling?id={{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['invoice_id'] ?? null) ?? null)) }}">
                    <button type="button" class="btn btn-success btn-sm waves-effect waves-light rsb"
                      id="renewpay">{{ \App\Services\Theme\BladeRenderer::text((($Lang['renew'] ?? null) ?? null)) }}</button>
                  </a>
                  @endif
                  @endif

                  @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['host_data']['cancel_control'] ?? null))
                  @if(($Cancel['host_cancel'] ?? null))
                  <!-- <button class="btn btn-primary btn-sm rsb ml-2" id="cancelStopBtn"
                      onclick="cancelStop('{!! \think\View::scriptString((($Cancel['host_cancel']['type'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">@if(($Cancel['host_cancel']['type'] ?? null)
                      ==
                      'Immediate'){{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_now'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['stop_when_due'] ?? null) ?? null)) }}@endif</button> -->
                  <button class="btn btn-primary btn-sm rsb ml-2" id="cancelStopBtn" data-container="body"
                    data-toggle="popover" data-placement="top" data-trigger="hover"
                    data-content="将于{<?php ?>{{ \App\Services\Theme\BladeRenderer::text(date('Y-m-d', is_numeric((($Detail['host_data']['deletedate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['deletedate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['deletedate'] ?? null) ?? null)))) }}}自动删除"
                    onclick="cancelStop('{!! \think\View::scriptString((($Cancel['host_cancel']['type'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel_out'] ?? null) ?? null)) }}</button>
                  @else
                  <button class="btn btn-danger btn-sm rsb ml-2" data-toggle="modal"
                    data-target=".cancelrequire">{{ \App\Services\Theme\BladeRenderer::text((($Lang['apply_out'] ?? null) ?? null)) }}</button>
                  @endif
                  @endif
                </section>

                <section class="text-gray">
                  <p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['subscription_date'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['regdate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['regdate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['regdate'] ?? null) ?? null)))) }}</p>
                  <p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_cycle'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['billingcycle_desc'] ?? null) ?? null)) }}</p>

                  @if(($Detail['host_data']['billingcycle'] ?? null) == 'free' || ($Detail['host_data']['billingcycle'] ?? null) == 'onetime')
                  <p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['due_date'] ?? null) ?? null)) }}：-</p>
                  @else
                  <p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['due_date'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($Detail['host_data']['nextduedate'] ?? null) ?? null)) ? (int)(($Detail['host_data']['nextduedate'] ?? null) ?? null) : (int)strtotime((string)(($Detail['host_data']['nextduedate'] ?? null) ?? null)))) }}</p>
                  @endif
                </section>
              </div>
            </div>
          </div>
          <!-- 订购价格end -->
          <!-- 配置项 -->
          <div class="row">
            @foreach((($Detail['config_options'] ?? null) ?? []) as $item)
            @if(($item['option_type'] ?? null) == '5'||($item['option_type'] ?? null) == '6'||($item['option_type'] ?? null) == '8')
            @else
            <div class="col-md-12 mb-2 configuration configuration_list">
              <div data-toggle="popover" data-placement="top" data-trigger="hover"
                data-content="{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($item['sub_name'] ?? null) ?? null)) }}" class="bg-light card-body bg-gray mg-0 row">
                <p class="text-gray col-md-6 plr-0 text-nowrap">
                  {{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}                </p>
                <p class="mb-0 col-md-6 plr-0 text-nowrap text-right pl-2">
                  @if(($item['option_type'] ?? null)===12)
                  <img src="/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($item['code'] ?? null) ?? null)) }}.png" width="20px">
                  @endif
                  {{ \App\Services\Theme\BladeRenderer::text((($item['sub_name'] ?? null) ?? null)) }}                </p>
              </div>
            </div>
            @endif
            @endforeach

            @foreach((($Detail['custom_field_data'] ?? null) ?? []) as $item)
            @if(($item['showdetail'] ?? null) == 1)
            <div class="col-md-12 mb-2 configuration configuration_list">
              <div data-toggle="popover" data-placement="top" data-trigger="hover"
                data-content="{{ \App\Services\Theme\BladeRenderer::text((($item['fieldname'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($item['value'] ?? null) ?? null)) }}" class="bg-light card-body bg-gray mg-0 row">
                <p class="text-gray col-md-6 plr-0 text-nowrap">{{ \App\Services\Theme\BladeRenderer::text((($item['fieldname'] ?? null) ?? null)) }}</p>
                <p class="mb-0 col-md-6 plr-0 text-nowrap text-right pl-2">
                  {{ \App\Services\Theme\BladeRenderer::text((($item['value'] ?? null) ?? null)) }}                </p>
              </div>
            </div>
            @endif
            @endforeach
            <div onclick="isShowConfiguration()" class="configuration-btn-down isClick">查看更多信息</div>
            <div class="col-12 mb-2">
              <div data-toggle="popover" data-placement="top" data-trigger="hover"
                data-content="{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks_infors'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['remark'] ?? null)?($Detail['host_data']['remark'] ?? null):'-' ?? null)) }}"
                class="bg-light card-body  bg-gray mg-0 row">
                <p class="text-gray col-md-3 plr-0 text-nowrap">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks_infors'] ?? null) ?? null)) }}</p>
                <p class="mb-0 col-md-9 plr-0 text-nowrap">{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['remark'] ?? null)?($Detail['host_data']['remark'] ?? null):'-' ?? null)) }}                  <span class="bx bx-edit-alt pointer ml-2" data-toggle="modal" data-target="#modifyRemarkModal"></span>
                </p>

              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-9">
      <div class="card">
        <div class="card-body ">
          <ul class="nav nav-tabs nav-tabs-custom" role="tablist">
            @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on')
            <li class="nav-item" id="chartLi">
              <a class="nav-link active" data-toggle="tab" href="#home1" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['charts'] ?? null) ?? null)) }}</span>
              </a>
            </li>
            @endif
            @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
            ($Detail['host_data']['allow_upgrade_product'] ?? null)))
            <li class="nav-item">
              <a class="nav-link @if(!(($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on'))active<?php ?>@endif" data-toggle="tab"
                href="#profile1" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</span>
              </a>
            </li>
            @endif
            @if(($Detail['download_data'] ?? null))
            <li class="nav-item">
              <a class="nav-link @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
              ($Detail['host_data']['allow_upgrade_product'] ?? null))))active<?php ?>@endif" data-toggle="tab" href="#messages1" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_download'] ?? null) ?? null)) }}</span>
              </a>
            </li>
            @endif
            @if(($Detail['host_data']['show_traffic_usage'] ?? null))
            <li class="nav-item" id="usedLi">
              <a class="nav-link @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
              ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null))active<?php ?>@endif" data-toggle="tab"
                href="#dosage" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="far fa-envelope"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['consumption'] ?? null) ?? null)) }}</span>
              </a>
            </li>
            @endif
            <li class="nav-item">
              <a class="nav-link @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
              ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null))active<?php ?>@endif"
                data-toggle="tab" href="#settings1" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['journal'] ?? null) ?? null)) }}</span>
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link" data-toggle="tab" href="#finance" role="tab">
                <!-- <span class="d-block d-sm-none"><i class="fas fa-cog"></i></span> -->
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['finance'] ?? null) ?? null)) }}</span>
              </a>
            </li>
          </ul>

          <!-- Tab panes -->
          <div class="tab-content p-3 text-muted">
            @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on')
            <div class="tab-pane active" id="home1" role="tabpanel">
            </div>
            @endif

            @if(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
            ($Detail['host_data']['allow_upgrade_product'] ?? null)))
            <div class="tab-pane @if(!(($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on'))active<?php ?>@endif" id="profile1"
              role="tabpanel">
              <div class="container-fluid">
                @if(($Detail['host_data']['allow_upgrade_product'] ?? null))
                <div class="row mb-3">
                  <div class="col-12">
                    <div class="bg-light  rounded card-body">
                      <div class="row">
                        <div class="col-sm-3">

                          <h5>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</h5>
                        </div>
                        <div class="col-sm-6">

                          <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_two'] ?? null) ?? null)) }}</span>
                        </div>
                        <div class="col-sm-3">
                          <button type="button" class="btn btn-primary waves-effect waves-light float-right"
                            id="upgradeProductBtn"
                            onclick="upgradeProduct($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade'] ?? null) ?? null)) }}</button>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                @endif
                @if(($Detail['host_data']['allow_upgrade_config'] ?? null))
                <div class="row mb-3">
                  <div class="col-12">
                    <div class="bg-light  rounded card-body">
                      <div class="row">
                        <div class="col-sm-3">
                          <h5>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_options'] ?? null) ?? null)) }}</h5>
                        </div>
                        <div class="col-sm-6">
                          <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_description'] ?? null) ?? null)) }}</span>
                        </div>
                        <div class="col-sm-3">
                          <button type="button" class="btn btn-primary waves-effect waves-light float-right"
                            id="upgradeConfigBtn"
                            onclick="upgradeConfig($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_downgrade_options'] ?? null) ?? null)) }}</button>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                @endif
              </div>
            </div>
            @endif
            @if(($Detail['download_data'] ?? null))
            <div class="tab-pane @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
            ($Detail['host_data']['allow_upgrade_product'] ?? null))))active<?php ?>@endif" id="messages1" role="tabpanel">
              @include('clientarea.servicedetail.servicedetail-download', ['themeAutoInclude' => false, '__includeAttrs' => []])
            </div>
            @endif
            <div
              class="tab-pane @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
            ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null) && !($Detail['host_data']['show_traffic_usage'] ?? null))active<?php ?>@endif"
              id="settings1" role="tabpanel">

            </div>

            @if(($Detail['host_data']['show_traffic_usage'] ?? null))
            <div class="tab-pane @if(!(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && ($Detail['dcim'] ?? null) && ($Detail['dcim']['auth']['traffic'] ?? null) == 'on') && !(($Detail['host_data']['domainstatus'] ?? null) == 'Active' && (($Detail['host_data']['allow_upgrade_config'] ?? null) ||
            ($Detail['host_data']['allow_upgrade_product'] ?? null))) && !($Detail['download_data'] ?? null))active<?php ?>@endif" id="dosage"
              role="tabpanel">
              <div class="row d-flex align-items-center">
                <div class="col-md-3">
                  <input class="form-control" type="date" id="startingTime">
                </div>
                <span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['reach'] ?? null) ?? null)) }}</span>
                <div class="col-md-3">
                  <input class="form-control" type="date" id="endTime">
                </div>
              </div>
              <div class="w-100 h-100">
                <div style="height: 500px" class="chart_content_box w-100" id="usedChartBox"></div>
              </div>
            </div>
            @endif
            <div class="tab-pane" id="finance" role="tabpanel">
              <!-- 财务 -->
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- 破解密码弹窗 -->
<div class="modal fade" id="dcimModuleResetPass" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['crack_password'] ?? null) ?? null)) }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form id="crackPsdForm">
        <div class="modal-body">
          <div class="form-group row mb-0">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control getCrackPsd" name="password">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice create_random_pass" onclick="create_random_pass()"></i>
            </div>
          </div>
          <label id="password-error-tip" class="control-label error-tip" for="password"></label>
          <div class="form-group row mb-4">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['crack_other'] ?? null) ?? null)) }}</label>
            <div class="col-md-6">
              <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="dcimModuleResetPassOther" value="1"
                  onchange="dcimModuleResetPassOther($(this))">
                <label class="custom-control-label" for="dcimModuleResetPassOther">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password_will_cracked'] ?? null) ?? null)) }}</label>
              </div>
            </div>
          </div>
          <div class="form-group row mb-4" style="display:none;" id="dcimModuleResetPassOtherUser">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['custom_user'] ?? null) ?? null)) }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control" name="user">
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
        <button type="button" class="btn btn-primary submit"
          onclick="dcimModuleResetPass($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
      </div>
    </div>
  </div>
</div>

<!-- 救援系统弹窗 -->
<div class="modal fade" id="dcimModuleRescue" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['rescue_system'] ?? null) ?? null)) }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form>
        <div class="modal-body">
          <div class="form-group row mb-4">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['system'] ?? null) ?? null)) }}</label>
            <div class="col-md-8">
              <select class="form-control" name="system">
                <option value="1">Linux</option>
                <option value="2">Windows</option>
              </select>
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
        <button type="button" class="btn btn-primary submit"
          onclick="dcimModuleRescue($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
      </div>
    </div>
  </div>
</div>

<!-- 重装系统弹窗 -->
<div class="modal fade" id="dcimModuleReinstall" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reinstall_system'] ?? null) ?? null)) }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form id="rebuildPsdForm">
        <div class="modal-body">
          <div class="row">
            <div class="col-md-2  d-flex align-items-center justify-content-end">
              <label class="float-right mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['system'] ?? null) ?? null)) }}</label>
            </div>
            <div class="col-md-5">
              <div class="form-group mb-0">
                <select class="form-control configoption_os_group selectpicker" data-style="btn-default" name="os_group"
                  onchange="dcimModuleReinstallOsGroup($(this))">
                  @foreach((($Detail['cloud_os_group'] ?? null) ?? []) as $item)
                  @if(strtolower(($item['name'] ?? null))=="windows")
                  <?php $os_svg = '1'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="centos")
                  <?php $os_svg = '2'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="ubuntu")
                  <?php $os_svg = '3'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="debian")
                  <?php $os_svg = '4'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="esxi")
                  <?php $os_svg = '5'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="xenserver")
                  <?php $os_svg = '6'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="freebsd")
                  <?php $os_svg = '7'; ?>
                  @elseif(strtolower(($item['name'] ?? null))=="fedora")
                  <?php $os_svg = '8'; ?>
                  @else
                  <?php $os_svg = '9'; ?>
                  @endif
                  <option
                    data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText(($os_svg ?? null))) }}.svg' height='20'/>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($item['name'] ?? null) ?? null))) }}"
                    value="{{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="col-md-5">
              <div class="form-group">
                <select class="form-control" name="os" data-os='{{ \App\Services\Theme\BladeRenderer::text((\think\View::scriptJson(($Detail['cloud_os'] ?? null)) ?? null)) }}'>
                  @foreach((($Detail['cloud_os'] ?? null) ?? []) as $item)
                  <option value="{{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}" data-group="{{ \App\Services\Theme\BladeRenderer::text((($item['group'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</option>
                  @endforeach
                </select>
              </div>
            </div>
          </div>
          <div class="form-group row mb-0">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control getRebuildPsd" name="password">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice create_random_pass" onclick="create_random_pass()"></i>
            </div>
          </div>
          <label id="password-error-tip-rebuild" class="control-label error-tip ml-8" for="password"></label>
          <div class="row mt-3">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['port'] ?? null) ?? null)) }}</label>
            <div class="col-md-5">
              <input type="text" class="form-control" name="port" value="22">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice module_reinstall_random_port"
                onclick="$('#dcimModuleReinstall input[name=\'port\']').val(parseInt(Math.random() * 65535))"></i>
            </div>
          </div>
          <div class="row" id="dcimModuleReinstallPart">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['partition_type'] ?? null) ?? null)) }}</label>
            <div class="col-md-3">
              <div class="custom-control custom-radio">
                <input type="radio" class="custom-control-input" id="dcimModuleReinstallPart0" name="part_type"
                  onchange="showPartTypeConfirm('{!! \think\View::scriptString((($Detail['host_data']['os'] ?? null) ?? null)) !!}')" value="0" checked="checked">
                <label class="custom-control-label" for="dcimModuleReinstallPart0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['full_format'] ?? null) ?? null)) }}</label>
              </div>
            </div>
            <div class="col-md-3">
              <div class="custom-control custom-radio">
                <input type="radio" class="custom-control-input" id="dcimModuleReinstallPart1" name="part_type"
                  onchange="showPartTypeConfirm('{!! \think\View::scriptString((($Detail['host_data']['os'] ?? null) ?? null)) !!}')" value="1">
                <label class="custom-control-label"
                  for="dcimModuleReinstallPart1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['first_partition_formatting'] ?? null) ?? null)) }}</label>
              </div>
            </div>
            <div class="col-md-3">
              <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="dcimModuleReinstallHigh"
                  onchange="showDcimDisk()">
                <label class="custom-control-label" for="dcimModuleReinstallHigh">{{ \App\Services\Theme\BladeRenderer::text((($Lang['senior'] ?? null) ?? null)) }}</label>
              </div>
            </div>
          </div>
          <div class="row" id="dcimModuleReinstallDisk" style="display:none;">
            <label for="horizontal-firstname-input"
              class="col-md-2 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['disk'] ?? null) ?? null)) }}</label>
            <div class="col-md-6">
              <select class="form-control" name="disk">
                <option value="0">disk0</option>
              </select>
            </div>
          </div>
          <div class="row">
            <div class="col-md-2 offset-md-2 d-flex align-items-center justify-content-end">
              <div class="custom-control custom-checkbox mb-4">
                <input type="checkbox" class="custom-control-input" id="dcimModuleReinstallConfirm" value="1"
                  onchange="dcimReinstallConfirm($(this))">
                <label class="custom-control-label" for="dcimModuleReinstallConfirm">{{ \App\Services\Theme\BladeRenderer::text((($Lang['finished_backup'] ?? null) ?? null)) }}</label>
              </div>
            </div>
          </div>
          <div class="row" id="dcimModuleReinstallPartMsg" style="display:none;">
            <div class="col-md-2"></div>
            <div class="col-md-9">
              <div class="part_error"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-2"></div>
            <div class="col-md-9">
              <div id="dcimModuleReinstallMsg"></div>
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
        <button type="button" class="btn btn-primary submit disabled" style="cursor:not-allowed;"
          onclick="dcimModuleReinstall($(this), '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
      </div>
    </div>
  </div>
</div>
<!-- 电源状态 -->
<script>
  var showPowerStatus = '{!! \think\View::scriptString((($Detail['module_power_status'] ?? null) ?? null)) !!}';
  var powerStatus = {}

  $(function () {
    if (showPowerStatus == '1') {
      dcimGetPowerStatus('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')
    }

    $('#powerBox').on('click', function () {
      dcimGetPowerStatus('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}')
    });
  })



  var timeOut = null
  var timeInterval = null
</script>

<script>
  var showPWd = false
  $(function () {
    $(".nav-tabs-custom").find('.nav-item').find("a").removeClass('active')
    $(".nav-tabs-custom").find('.nav-item').eq(0).find("a").addClass('active')
    // 暂停状态悬浮原因
    $('.container-fluid').on('mouseover', '.status-suspended', function () {
      $('.xf-bg').show();
    })
    $('.container-fluid').on('mouseout', '.status-suspended', function () {
      $('.xf-bg').hide();
    })
    // 查看密码
    // $('#copyPwdContent').hide()

    // 复制IP
    var clipboard = new ClipboardJS('.btn-copy-ip', {
      text: function (trigger) {
        return $('#copyIPContent').text()
      }
    });
    clipboard.on('success', function (e) {
      toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
    })
    // 一个ip时，不弹框，复制ip
    var clipboard = new ClipboardJS('.copyOneIp', {
      text: function (trigger) {
        return $('#copyOneIp').text()
      }
    });
    clipboard.on('success', function (e) {
      toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
    })
    // 复制密码
    var clipboard = new ClipboardJS('.btn-copy-pwd', {
      text: function (trigger) {
        return $('#copyPwdContent').text()
      }
    });
    clipboard.on('success', function (e) {
      toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
    })
  })

  function togglePwd() {
    showPWd = !showPWd

    if (showPWd) {
      $('#copyPwdContent').show()
      $('#hidePwdBox').hide()
    }
    if (!showPWd) {
      $('#copyPwdContent').hide()
      $('#hidePwdBox').show()
    }
  }
  //点击更多信息
  function isShowConfiguration(first = true) {
    let time = 0
    if (first) {
      time = 500
    }
    for (let i = 0; i < 99; i++) {
      if (i > 3) {
        $('.configuration').eq(i).toggle(time)
      }
    }
    $('.configuration-btn-down').toggleClass('isClick')
    $('.configuration-btn-down').html('查看更多信息')
    $('.configuration-btn-down.isClick').html('收起更多信息')
    if($('.configuration_list').length < 4) {
      $('.configuration-btn-down').hide()
    }
  }
  isShowConfiguration(false)
</script>

<script>
  // 图表tabs
  $(document).ready(function () {
    getComponentData()
  });

  let switch_id = []
  let chartsData = []
  let timeArray = []
  let name = []
  let typeArray = []
  let myChart = null

  $('#chartLi').on('click', function () {
    setTimeout(function () {
      myChart.resize()
    }, 0);
  });
  async function getChartDataFn(index) {
    selectTimeTypeFunc(index)
    const queryObj = {
      id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
      switch_id: switch_id[index],
      port_name: name[index],
      start_time: moment(timeArray[index].startTime).valueOf()
    }
    $.ajax({
      type: "post",
      url: '' + '/dcim/traffic',
      data: queryObj,
      success: function (data) {

        var obj = data.data.traffic || []
        var inArray = []
        var outArray = []
        var xName = []
        var inVal = []
        var outVal = []
        for (const item of obj) {
          if (item.type === 'in') {
            inArray.push(item)
            xName.push(moment(item.time).format('MM-DD HH:mm:ss'))
            inVal.push(item.value)
          } else if (item.type === 'out') {
            outArray.push(item)
            outVal.push(item.value)
          }
        }
        chartFunc(index, xName, inVal, outVal, data.data.unit)
        if (data.status === 200) {
          var obj = data.data.traffic
          var inArray = []
          var outArray = []
          var xName = []
          var inVal = []
          var outVal = []
          for (const item of obj) {
            if (item.type === 'in') {
              inArray.push(item)
              xName.push(moment(item.time).format('MM-DD HH:mm:ss'))
              inVal.push(item.value)
            } else if (item.type === 'out') {
              outArray.push(item)
              outVal.push(item.value)
            }
          }
          chartFunc(index, xName, inVal, outVal, data.data.unit)
        }
      }
    });
  }

  async function getComponentData() {
    const obj = {
      id: "{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}"
    }
    $.ajax({
      type: "GET",
      url: '' + '/dcim/detail',
      data: obj,
      success: function (data) {
        if (data.status !== 200) {
          return
        }
        chartsData = data.data.switch ? data.data.switch : []
        let str = ``
        for (let i = 0; i < chartsData.length; i++) {
          const item = chartsData[i];
          timeArray.push({
            startTime: '',
            endTime: ''
          })
          typeArray.push({
            type: '7'
          })
          switch_id.push(chartsData[i].switch_id)
          name.push(chartsData[i].name)
          str += `<div
                    class="w-100 h-100">
                    <select class="form-control" id="chartSelect${i}" class="second_type" name="type" onchange="getChartDataFn(${i})">
                      <option value="24">24{!! \think\View::scriptString(\think\View::escapeText((($Lang['hour'] ?? null) ?? null))) !!}</option>
                      <option value="3">3{!! \think\View::scriptString(\think\View::escapeText((($Lang['day'] ?? null) ?? null))) !!}</option>
                      <option value="7" selected>7{!! \think\View::scriptString(\think\View::escapeText((($Lang['day'] ?? null) ?? null))) !!}</option>
                      <option value="30">30{!! \think\View::scriptString(\think\View::escapeText((($Lang['day'] ?? null) ?? null))) !!}</option>
                      <option value="999">{!! \think\View::scriptString(\think\View::escapeText((($Lang['whole'] ?? null) ?? null))) !!}</option>
                    </select>
                    <div style="height: 500px" class="w-100 h-100 d-flex justify-content-center" id="balanceCharts${i}"></div>
                    </div>`
        }
        $('#home1').append(str);
        for (let j = 0; j < chartsData.length; j++) {
          getChartDataFn(j)
        }
      }
    });
  }

  function selectTimeTypeFunc(index) {
    typeArray[index].type = $(`#chartSelect${index}`).val();

    if (typeArray[index].type === '7') { // 7天
      timeArray[index].startTime = moment(Date.now() - 7 * 24 * 3600 * 1000).format('YYYY-MM-DD')
    } else if (typeArray[index].type === '3') { // 3天
      timeArray[index].startTime = moment(Date.now() - 3 * 24 * 3600 * 1000).format('YYYY-MM-DD')
    } else if (typeArray[index].type === '30') { // 30天
      timeArray[index].startTime = moment(Date.now() - 30 * 24 * 3600 * 1000).format('YYYY-MM-DD')
    } else if (typeArray[index].type === '24') { // 24h
      timeArray[index].startTime = moment(Date.now() - 24 * 3600 * 1000).format('YYYY-MM-DD')
    } else if (typeArray[index].type === '999') { // q全部
      timeArray[index].startTime = ''
    }
  }

  function chartFunc(index, xNameArray, inValArray, outValArray, unitY) {


    var inflow = '{!! \think\View::scriptString((($Lang['inflow_flow'] ?? null) ?? null)) !!}'
    var outflow = '{!! \think\View::scriptString((($Lang['outflow_flow'] ?? null) ?? null)) !!}'
    // 基于准备好的dom，初始化echarts实例
    myChart = echarts.init(document.getElementById('balanceCharts' + index))
    var option = {
      tooltip: {
        show: true,
        backgroundColor: '#fff',
        borderColor: '#eee',
        showContent: true,
        extraCssText: 'box-shadow: 0 1px 9px rgba(0, 0, 0, 0.1);',
        textStyle: {
          color: '#1e1e2d',
          textBorderWidth: 1
        },
        trigger: 'axis',
        axisPointer: {
          color: '#D9DAEA'
        }
      },
      grid: {
        left: '5%',
        right: '5%',
        bottom: '10%',
        top: '8%',
        containLabel: true
      },
      color: ['#007bfc', '#3fbf70'],
      dataZoom: [ // 缩放
        {
          type: 'inside',
          throttle: 50
        }
      ],
      xAxis: {
        splitLine: {
          show: false
        },
        axisLine: {
          lineStyle: {
            color: '#1e1e2d'
          }
        },
        axisTick: {
          show: false
        },
        type: 'category',
        boundaryGap: false,
        data: xNameArray
      },
      yAxis: {
        axisLabel: {
          // formatter: '{value}' + unitY
          formatter: function (value) {
            return value + unitY
          }
        },
        axisLine: {
          show: false
        },
        minorTick: {
          show: false
        },
        axisTick: {
          show: false
        },
        splitLine: {
          lineStyle: {
            color: '#f5f4f8'
          }
        },
        type: 'value'
      },
      series: [{
          name: inflow,
          type: 'line',
          smooth: true,
          data: inValArray
        },
        {
          name: outflow,
          type: 'line',
          smooth: true,
          data: outValArray
        }
      ]
    }
    myChart.setOption(option, true) // true重绘
    window.addEventListener('resize', function () {
      myChart.resize()
    })
  }
</script>

<script>
  // 用量tabs
  let usedChart = null
  let usedStartTime
  let usedEndTime

  $(document).ready(function () {
    if ('{!! \think\View::scriptString((($Detail['host_data']['show_traffic_usage'] ?? null) ?? null)) !!}') {
      chartOption()
    }
    if ($('#startingTime,#endTime').length > 0) getData()
    window.addEventListener('resize', function () {
      usedChart.resize()
    })
  })
  $('#usedLi').on('click', function () {
    setTimeout(function () {
      usedChart.resize()
    }, 0);
  });

  $('#startingTime,#endTime').on('change', function () {
    usedStartTime = $('#startingTime').val()
    usedEndTime = $('#endTime').val()
    getData()
  });
  // 图表配置
  function chartOption() {
    usedChart = echarts.init(document.getElementById('usedChartBox'))
    usedChart.setOption({
      backgroundColor: '#fff',
      title: {
        subtext: '',
        left: 'center',
        textAlign: 'left',
        subtextStyle: {
          lineHeight: 400
        }
      },
      tooltip: {
        backgroundColor: '#fff',
        padding: [10, 20, 10, 8],
        textStyle: {
          color: '#000',
          fontSize: 12
        },
        trigger: 'axis',
        axisPointer: {
          type: 'line',
          lineStyle: {
            color: '#7dcb8f'
          }
        },
        formatter: function (params, ticket, callback) {
          // 
          const res = `
                    <div>
                      <div>` + '{!! \think\View::scriptString((($Lang['traffic_usage'] ?? null) ?? null)) !!}' + `：${params[0].value}GB </div>
                      <div>${params[0].axisValue}</div>
                    </div>
                    `
          return res
        },
        extraCssText: 'box-shadow: 0px 4px 13px 1px rgba(1, 24, 167, 0.1);'
      },
      grid: {
        left: '80',
        top: 20,
        x: 70,
        x2: 50,
        y2: 80
      },
      xAxis: {
        offset: 15,
        type: 'category',
        data: [],
        boundaryGap: false,
        axisTick: {
          show: false
        },
        // 改变x轴颜色
        axisLine: {
          lineStyle: {
            type: 'dashed',
            color: '#ddd',
            width: 1
          }
        },
        axisLabel: {
          show: true,
          textStyle: {
            color: '#999'
          }
        }
      },
      yAxis: {
        type: 'value',
        // 轴网格
        splitLine: {
          show: true,
          lineStyle: {
            color: '#ddd',
            type: 'dashed'
          }
        },
        axisTick: {
          show: false // 轴刻度不显示
        },
        axisLine: {
          show: false
        },
        axisLabel: {
          show: true,
          textStyle: {
            color: '#999'
          },
          formatter: '{value}GB'
        }
      },
      series: [{
        name: '用量',
        type: 'line',
        smooth: true,
        showSymbol: true,
        symbol: 'circle',
        symbolSize: 3,
        // data: ['1200', '1400', '1008', '1411', '1026', '1288', '1300', '800', '1100', '1000', '1118', '123456'],
        data: [],
        areaStyle: {
          normal: {
            color: '#d4d1da',
            opacity: 0.2
          }
        },
        itemStyle: {
          normal: {
            color: '#0061ff' // 主要线条的颜色
          }
        },
        lineStyle: {
          normal: {
            width: 4,
            shadowColor: 'rgba(0,0,0,0.4)',
            shadowBlur: 10,
            shadowOffsetY: 10
          }
        }
      }]
    })
  }

  // 获取数据
  async function getData() {
    usedChart.showLoading({
      text: '{!! \think\View::scriptString((($Lang['data_loading'] ?? null) ?? null)) !!}' + '...',
      color: '#999',
      textStyle: {
        fontSize: 30,
        color: '#444'
      },
      effectOption: {
        backgroundColor: 'rgba(0, 0, 0, 0)'
      }
    })



    const obj = {
      id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
      start: usedStartTime,
      end: usedEndTime
    }
    $.ajax({
      type: "get",
      url: '' + '/dcim/traffic_usage',
      data: obj,
      success: function (data) {

        usedChart.hideLoading()
        if (data.status !== 200) return false
        const xData = []
        const seriesData = [];
        (data.data || []).forEach(item => {
          xData.push(item.time)
          seriesData.push(item.value)
        })
        usedChart.setOption({
          title: {
            subtext: xData.length ? '' : '{!! \think\View::scriptString((($Lang['no_data_available'] ?? null) ?? null)) !!}'
          },
          xAxis: {
            data: xData
          },
          series: [{
            data: seriesData
          }]
        })
        // 如果初始查询没有时间, 则设置默认时间为返回数据的第一个和最后一个时间
        if (!usedStartTime || !usedEndTime) {
          if (data.data.length) {
            usedStartTime = new Date().getFullYear() + '-' + data.data[0].time
            usedEndTime = new Date().getFullYear() + '-' + data.data[data.data.length - 1].time
            $('#startingTime').val(new Date().getFullYear() + '-' + data.data[0].time);
            $('#endTime').val(new Date().getFullYear() + '-' + data.data[data.data.length - 1].time);
          }
        }
      }
    });
  }

  // 分辨率改变, 重绘图表
  function resize() {
    usedChart.resize()
  }

  // 时间选择改变
  function dateChange() {
    const startTimeStamp = new Date(usedStartTime).getTime()
    const endTimeStamp = new Date(usedEndTime).getTime()
    if (usedStartTime && usedEndTime && startTimeStamp < endTimeStamp) {
      getData()
    }
  }
</script>

<script>
  // 获取基础数据
  const obj = {
    host_id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}'
  }
  $.ajax({
    type: "get",
    url: '' + '/host/dedicatedserver',
    data: obj,
    success: function (data) {
      const totalFlow = data.data.host_data.bwlimit // 总流量
      const usedFlow = data.data.host_data.bwusage // 已用流量
      const remainingFlow = (totalFlow - usedFlow).toFixed(1)
      let percentUsed = 100 - parseInt((usedFlow / totalFlow) * 100) || 0
      $('#totalProgress')
        .css('width', percentUsed + '%')
        .attr('aria-valuenow', percentUsed)
        .text(`${percentUsed}%`);

      $('#usedFlowSpan').text(`${usedFlow > 1024 ? ((usedFlow / 1024).toFixed(2) + 'TB') : (usedFlow + 'GB')}`);
      $('#remainingFlow').text(
        `${remainingFlow > 1024 ? ((remainingFlow / 1024).toFixed(2) + 'TB') : (remainingFlow + 'GB')}`);

      // 产品状态
      $('#statusBox').append(`<span class="sprite2 ${data.data.host_data.domainstatus}"></span>`)
    }
  });
</script>

<script>
  const logObj = {
    id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
    action: 'log_page'
  }
  $.ajax({
    type: "get",
    url: '' + '/servicedetail',
    data: logObj,
    success: function (data) {
      $(data).appendTo('#settings1');
    }
  });
  // 财务的append
  const financeObj = {
    id: '{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}',
    action: 'billing_page'
  }
  $.ajax({
    type: "get",
    url: '' + '/servicedetail',
    data: financeObj,
    success: function (data) {
      $(data).appendTo('#finance');
    }
  });
</script>

@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script>
  var getResintallStatusTimer = null;
  $(function () {
    getResintallStatus('{!! \think\View::scriptString((($Think['get']['id'] ?? null) ?? null)) !!}');
  })
</script>

<script>
  var clipboard = null
  var clipboardpoppwd = null
  var ips = {!! (\think\View::scriptJson(($Detail['host_data']['assignedips'] ?? null)) ?? null) !!};
  // console.log('ips: ', ips);
  $(document).on('click', '#copyIPContent', function () {
    $('#popModal').modal('show')
    $('#popTitle').text('IP地址')
    var iplist = ''
    if (clipboard) {
      clipboard.destroy()
    }
    for(let item in ips) {
      iplist += `
        <div>
          <span class="copyIPContent${item}">${ips[item]}</span>
          <i class="bx bx-copy pointer text-primary ml-1 btn-copy btnCopyIP${item}" data-clipboard-action="copy" data-clipboard-target=".copyIPContent${item}"></i>
        </div>
      `

      // 复制IP
      clipboard = new ClipboardJS('.btnCopyIP'+item, {
        text: function (trigger) {
          return $('.copyIPContent'+item).text()
        },
        container: document.getElementById('popModal')
      });
      clipboard.on('success', function (e) {
        toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
      })
    }

    $('#popContent').html(iplist)
  });


  // 复制用户密码
  $(document).on('click', '#logininfo', function () {
    $('#popModal').modal('show')
    $('#popTitle').text('登录信息')

    $('#popContent').html(`
      <div>{!! \think\View::scriptString(\think\View::escapeText((($Lang['user_name'] ?? null) ?? null))) !!}：{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['username'] ?? null) ?? null))) !!}</div>
      <div>
        {!! \think\View::scriptString(\think\View::escapeText((($Lang['password'] ?? null) ?? null))) !!}：<span id="poppwd">{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['password'] ?? null) ?? null))) !!}</span>
        <i class="bx bx-copy pointer text-primary ml-1 btn-copy" id="poppwdcopy" data-clipboard-action="copy" data-clipboard-target="#poppwd"></i>
      </div>
      <div>{!! \think\View::scriptString(\think\View::escapeText((($Lang['port'] ?? null) ?? null))) !!}：@if(($Detail['host_data']['port'] ?? null) == '0'){!! \think\View::scriptString(\think\View::escapeText((($Lang['defaults'] ?? null) ?? null))) !!}@else{!! \think\View::scriptString(\think\View::escapeText((($Detail['host_data']['port'] ?? null) ?? null))) !!}@endif</div>
      
    `)
  });


  $('#popModal').on('shown.bs.modal', function () {
    if (clipboardpoppwd) {
      clipboardpoppwd.destroy()
    }
    clipboardpoppwd = new ClipboardJS('#poppwdcopy', {
      text: function (trigger) {
        return $('#poppwd').text()
      },
      container: document.getElementById('popModal')
    });
    clipboardpoppwd.on('success', function (e) {
      toastr.success('{!! \think\View::scriptString((($Lang['copy_succeeded'] ?? null) ?? null)) !!}');
    })
  })

  // 破解密码
  $(document).on('blur', '.getCrackPsd', function () {
    veriCrackPsd()
  })

  function veriCrackPsd() {
    let result = checkingPwd($(".getCrackPsd").val(), passwordRules.num, passwordRules.upper, passwordRules.lower,
      passwordRules.special)
    if (result.flag) {
      $('#password-error-tip').css('display', 'none');
      $('.getCrackPsd').removeClass("is-invalid");
    } else {
      $("#password-error-tip").html(result.msg);
      $(".getCrackPsd").addClass("is-invalid");
      $('#password-error-tip').css('display', 'block');
    }
  }
  //重装系统
  $(document).on('blur', '.getRebuildPsd', function () {
    veriRebuildPsd()
  })

  function veriRebuildPsd() {
    let result = checkingPwd($(".getRebuildPsd").val(), passwordRules.num, passwordRules.upper, passwordRules.lower,
      passwordRules.special)
    if (result.flag) {
      $('#password-error-tip-rebuild').css('display', 'none');
      $('.getRebuildPsd').removeClass("is-invalid");
    } else {
      $("#password-error-tip-rebuild").html(result.msg);
      $(".getRebuildPsd").addClass("is-invalid");
      $('#password-error-tip-rebuild').css('display', 'block');
    }
  }

  $(function () {
    $("#crackPsdForm").on('click', ".create_random_pass", function (e) {
      veriCrackPsd()
    })
    $("#rebuildPsdForm").on('click', ".create_random_pass", function (e) {
      veriRebuildPsd()
    })
  })
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
