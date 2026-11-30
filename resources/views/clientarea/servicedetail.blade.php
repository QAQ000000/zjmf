<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<!-- 客服联系信息 -->
<div style="border: 1px solid rgba(224, 224, 224, 0.8); padding: 20px; border-radius: 12px; background: linear-gradient(145deg, #f9fbfd, #f0f4f8); font-family: 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif; line-height: 1.6; box-shadow: 0 4px 6px rgba(0,0,0,0.05), inset 0 1px 0 rgba(255,255,255,0.5); backdrop-filter: blur(2px); margin-bottom: 15px;">
  <p style="font-size: 14px; color: #444; margin: 0;">
    <strong style="color: #3b82f6; font-size: 15px; display: block; margin-bottom: 10px;">联系客服</strong>
    <span style="display: block; margin-bottom: 8px;">客服联系方式：</span>
    
    <span style="display: flex; align-items: center; margin: 8px 0;">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" style="margin-right: 8px;">
        <path d="M8 5H16V7H8V5ZM9 9H15V11H9V9ZM5.999 2C4.894 2 4 2.898 4 4V20C4 21.102 4.894 22 5.999 22H18.001C19.106 22 20 21.102 20 20V4C20 2.898 19.106 2 18.001 2H5.999ZM18 4V14H6V4H18ZM6 16H18V20H6V16Z" fill="#3B82F6"/>
      </svg>
      <a href="https://qm.qq.com/q/1mzWqYKfWM&personal_qrcode_source=3" 
         style="color: #2563eb; text-decoration: none; font-weight: 500; padding: 4px 8px; border-radius: 4px; transition: all 0.2s;" 
         target="_blank" rel="noopener" onmouseover="this.style.backgroundColor='#e0e7ff'" onmouseout="this.style.backgroundColor='transparent'">QQ 3228696300</a>
    </span>
    
    <span style="display: flex; align-items: center; margin: 8px 0 12px;">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" style="margin-right: 8px;">
        <path d="M22 6C22 4.9 21.1 4 20 4H4C2.9 4 2 4.9 2 6V18C2 19.1 2.9 20 4 20H20C21.1 20 22 19.1 22 18V6ZM20 6L12 11L4 6H20ZM12 13L4 8V18H20V8L12 13Z" fill="#3B82F6"/>
      </svg>
      <a href="mailto:admin@sakuraidc.cc" 
         style="color: #2563eb; text-decoration: none; font-weight: 500; padding: 4px 8px; border-radius: 4px; transition: all 0.2s;" 
         target="_blank" rel="noopener" onmouseover="this.style.backgroundColor='#e0e7ff'" onmouseout="this.style.backgroundColor='transparent'">邮箱 admin@sakuraidc.cc</a>
    </span>
    
    <span style="color: #666; font-size: 13px; display: block; margin-top: 12px; background: rgba(0,0,0,0.03); padding: 8px 10px; border-radius: 6px; line-height: 1.5;">
      以上方式均能快速联系客服，客服基本全天在线<br>
      (微信客服系统有问题，收不到通知，建议优先使用QQ或邮箱)<br>
      客服在线时间：上午11点～凌晨1点
    </span>
  </p>
</div>
<div style="border: 1px solid rgba(224, 224, 224, 0.8); padding: 20px; border-radius: 12px; background: linear-gradient(145deg, #f9fbfd, #f0f4f8); font-family: 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif; line-height: 1.6; box-shadow: 0 4px 6px rgba(0,0,0,0.05), inset 0 1px 0 rgba(255,255,255,0.5); backdrop-filter: blur(2px); margin-bottom: 15px;">
  <div style="font-size: 14px; color: #444; margin: 0;">
    <div style="color: #3b82f6; font-size: 15px; font-weight: bold; display: block; margin-bottom: 10px;">系统重要提示</div>
    
    <div style="margin-bottom: 16px;">
      <div style="font-weight: bold; margin-bottom: 8px; color: #1e40af;">1. 新开的海外机器无法连接</div>
      <div style="color: #374151; margin-left: 8px;">
        仅限海外新开的，因为是随机端口，请检查端口是否填写正确，如果填写正确，也连接不上就重装系统，端口会自动还原为默认的，重装完，然后刷新页面即可。
      </div>
    </div>
    
    <div>
      <div style="font-weight: bold; margin-bottom: 8px; color: #1e40af;">2. 服务器密码安全</div>
      <div style="color: #374151; margin-left: 8px;">
        服务器上部署的所有服务，请勿使用弱密码，例如:
        <span style="background: rgba(0,0,0,0.03); padding: 2px 6px; border-radius: 4px; margin: 0 2px; color: #dc2626;">123456</span>、
        <span style="background: rgba(0,0,0,0.03); padding: 2px 6px; border-radius: 4px; margin: 0 2px; color: #dc2626;">admin</span>、
        <span style="background: rgba(0,0,0,0.03); padding: 2px 6px; border-radius: 4px; margin: 0 2px; color: #dc2626;">admin123</span>
        我们建议使用密码管理器，随机生成密码，
      </div>
    </div>
    
    <div style="color: #666; font-size: 13px; display: block; margin-top: 16px; background: rgba(0,0,0,0.03); padding: 8px 10px; border-radius: 6px; line-height: 1.5;">
      注意：请务必遵循上述安全建议，以确保您的服务器安全可靠。
    </div>
  </div>
</div>
<style>
    .error-tip{
        color: #f46a6a;
        margin: 0;
        padding: 0;
        line-height: 36px;
        margin-left:13rem;
        display: none;
    }
    .ml-8{
        margin-left:8.3rem
    }
    .contract_mc{
        width: 100%;
        height: 100%;
        position: fixed;
        right: 0px;
        top: 0px;
        background: #000;
        z-index: 999999;
        opacity: 0.4;
    }
    .pt-9{
        padding-top:9px;
    }
    .must-reinstall-check:before{
        content: '*';
        color: red;
    }
    .d-flex-cl{
        flex-direction: column;
    }
    .d-flex-cl .reinstallAgreeCheckbox{
        color: #ff0000;
    }
</style>
<script src="@themeAsset('assets/libs/moment/moment.js', '/', 'default')"></script>
<script src="@themeAsset('assets/libs/clipboard/clipboard.min.js', '/', 'default')"></script>
<!-- select -->
<link rel="stylesheet" href="@themeAsset('assets/libs/bootstrap-select/css/bootstrap-select.min.css', '/', 'default')">
<script src="@themeAsset('assets/libs/bootstrap-select/js/bootstrap-select.min.js', '/', 'default')"></script>
<script src="@themeAsset('assets/js/public.js', '/', 'default')"></script>
<!-- <link rel="stylesheet" href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Request['domain'] ?? null) ?? null), false)) }}{{ \App\Services\Theme\BladeRenderer::text((($Request['rootUrl'] ?? null) ?? null)) }}/vendor/dcimcloud/css/layui.css"> 隐藏layui把用到layui样式的地方改成bootstrap的样式 -->
<link rel="stylesheet" href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Request['domain'] ?? null) ?? null), false)) }}{{ \App\Services\Theme\BladeRenderer::text((($Request['rootUrl'] ?? null) ?? null)) }}/vendor/dcimcloud/css/selectFilter.css">
<script src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Request['domain'] ?? null) ?? null), false)) }}{{ \App\Services\Theme\BladeRenderer::text((($Request['rootUrl'] ?? null) ?? null)) }}/vendor/dcimcloud/js/sweetAlert2.min.js"></script>
<script src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Request['domain'] ?? null) ?? null), false)) }}{{ \App\Services\Theme\BladeRenderer::text((($Request['rootUrl'] ?? null) ?? null)) }}/vendor/dcimcloud/js/selectFilter.js"></script>
<script src="@themeAsset('assets/libs/echarts/echarts.min.js', '/', 'default')"></script>
@if(($Detail['host_data']['type'] ?? null) == "hostingaccount")
    @include('clientarea.servicedetail.hosting', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "server")
    @include('clientarea.servicedetail.dedicated', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "cloud")
    @include('clientarea.servicedetail.cloud', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "dcimcloud")
    @include('clientarea.servicedetail.zjmfcloud', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "dcim")
    @include('clientarea.servicedetail.zjmfdcim', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "software")
    @include('clientarea.servicedetail.software', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "cdn")
    @include('clientarea.servicedetail.cdn', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "other")
    @include('clientarea.servicedetail.general', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Detail['host_data']['type'] ?? null) == "ssl")
    @include('clientarea.servicedetail.ssl', ['themeAutoInclude' => false, '__includeAttrs' => []])
@else
@endif
@if($ErrorMsg)@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>@endif
@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.servicedetail.upgrade', ['themeAutoInclude' => false, '__includeAttrs' => []])
@include('clientarea.servicedetail.upgrade-configoptions', ['themeAutoInclude' => false, '__includeAttrs' => []])
<!-- 合同蒙层 -->
@if($ForceContract)
<div class="contract_mc"></div>
<div class="modal" style="display: block;z-index:999999;width: 100%">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title">合同签订提示</h5>
			</div>
			<div class="modal-body">
                <span>该产品需要签订, 请 @if(($ForceContract['base'] ?? null) || ($ForceContract['has_contract'] ?? null))<a href="/contract">前往签订</a>@else<a href="/contracthost?keywords={{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['id'] ?? null) ?? null)) }}">前往签订</a>@endif
                    @if(($ForceContract['force'] ?? null))，逾期{{ \App\Services\Theme\BladeRenderer::text((($ForceContract['suspended'] ?? null) ?? null)) }}天未签订会@if(($ForceContract['suspended_type'] ?? null)=='suspended')暂停产品服务@else无法访问产品内页@endif</span>
                @endif
			</div>
			<div class="modal-footer">
                @if(($ForceContract['base'] ?? null) || ($ForceContract['has_contract'] ?? null))
                    <button type="button" class="btn btn-primary" onclick="javascript: location.href='/contract'">确定</button>
                @else
                    <button type="button" class="btn btn-primary" onclick="javascript: location.href='/contracthost?keywords={!! \think\View::scriptString((($Detail['host_data']['id'] ?? null) ?? null)) !!}'">确定</button>
                @endif
                @if(($ForceContract['regdated'] ?? null) == 0 || ($ForceContract['force'] ?? null) == 0)
				<button type="button" class="btn btn-outline-light qd_cancel">取消</button>
                @endif
			</div>
		</div>
	</div>
</div>
@endif
<!-- 服务器内页 修改备注 弹窗 -->
<div class="modal fade" id="modifyRemarkModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
	aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<h5 class="modal-title" id="exampleModalCenterTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['modify_remarks'] ?? null) ?? null)) }}</h5>
				<button type="button" class="close" data-dismiss="modal" aria-label="Close">
					<span aria-hidden="true">&times;</span>
				</button>
			</div>
			<div class="modal-body">
				<form>
					<div class="form-group row">
						<label class="col-sm-2 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remarks'] ?? null) ?? null)) }}</label>
						<div class="col-sm-9">
							<div class="input-group">
								<input id="remarkInp" type="text" value="{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['remark'] ?? null) ?? null)) }}" class="form-control api_password"
									placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_input'] ?? null) ?? null)) }}" />
							</div>
						</div>
					</div>
				</form>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
				<button type="button" class="btn btn-primary" onclick="modifyRemarkSubmit({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($Think['get']['id'] ?? null) ?? null))) }})">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
			</div>
		</div>
	</div>
</div>
<!-- 重置密码弹窗 --> 
<div class="modal fade" id="moduleResetPass" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_password'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="resetPassword">
                <div class="modal-body">
                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}</label>
                        <div class="col-md-6">
                            <input type="text" class="form-control getPassword" name="password">
                        </div>
                        <div class="col-md-1 fs-18 d-flex align-items-center">
                            <i class="fas fa-dice create_random_pass pointer" onclick="create_random_pass()"></i>
                        </div>
                        <label id="password-error-tip" class="control-label error-tip" for="password"></label>
                    </div>
                    <div class="alert alert-danger" role="alert">
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_pwd_tip_one'] ?? null) ?? null)) }}<br>
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_pwd_tip_two'] ?? null) ?? null)) }}<br>
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['reset_pwd_tip_three'] ?? null) ?? null)) }}           
                    </div>
                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end">强制关机</label>
                        <div class="col-md-6 pt-9">
                            <label>
                                <input type="checkbox" class="mr-1 getForce" id="force" name="force">同意强制关机
                            </label>
                        </div>
                        <label id="force-error-tip" class="control-label error-tip" for="force">请同意强制关机</label>
                    </div>
                </div>
                <input type="hidden" name="func" value="crack_pass">
                <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}">
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-primary submit" onclick="moduleResetPass($(this))">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<!-- 重装系统弹窗 -->
<div class="modal fade" id="moduleReinstall" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reinstall_system'] ?? null) ?? null)) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-2  d-flex align-items-center justify-content-end">
                            <label class="float-right mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['system'] ?? null) ?? null)) }}</label>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group mb-0">

                                <select class="form-control configoption_os_group selectpicker" data-style="btn-default" name="os_group" onchange="moduleReinstallOsGroupChange($(this))">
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
                                    <option  data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText(($os_svg ?? null))) }}.svg' height='20'/>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($item['name'] ?? null) ?? null))) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</option>
                                  @endforeach
                                </select>
                            </div>
                        </div>
						
                        <div class="col-md-5">
                            <div class="form-group">
                                <select class="form-control" name="os" data-os='{{ \App\Services\Theme\BladeRenderer::text((\think\View::scriptJson(($Detail['cloud_os'] ?? null)) ?? null)) }}'>
                                    @foreach((($Detail['cloud_os'] ?? null) ?? []) as $item)
                                       
                                        
                                          <option value="{{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}" data-group="{{ \App\Services\Theme\BladeRenderer::text((($item['group'] ?? null) ?? null)) }}" @if(($item['group'] ?? null) != ($Detail['cloud_os_group'][0]['id'] ?? null))style="display:none;"@endif >{{ \App\Services\Theme\BladeRenderer::text((($item['name'] ?? null) ?? null)) }}</option>
                                        
                                    @endforeach
                                    
                                </select>
                                
                            </div>
                        </div>
                    </div>
                    @if(($Detail['reinstall_random_port'] ?? null))
                        <div class="form-group row">
                            <label for="horizontal-firstname-input" class="col-md-2 col-form-label d-flex justify-content-end">{{ \App\Services\Theme\BladeRenderer::text((($Lang['port'] ?? null) ?? null)) }}</label>
                            <div class="col-md-5">
                                <input type="text" class="form-control" name="port" value="22">
                            </div>
                            <div class="col-md-1 fs-18 d-flex align-items-center">
                                <i class="fas fa-dice module_reinstall_random_port" onclick="module_reinstall_random_port()"></i>
                            </div>
                        </div>
                    @endif
                    @if(($Detail['reinstall_format_data_disk'] ?? null))
                    <div class="row">
                        <label class="col-md-2 col-form-label d-flex align-items-center justify-content-end" for="moduleReinstallFormatDataDisk">{{ \App\Services\Theme\BladeRenderer::text((($Lang['format_data_disk'] ?? null) ?? null)) }}</label>
                        <div class="custom-control custom-switch custom-switch-md mb-4 ml-2" dir="ltr">
                            <input type="checkbox" class="custom-control-input" id="moduleReinstallFormatDataDisk" name="format_data_disk" value="1">
                            <label class="custom-control-label" for="moduleReinstallFormatDataDisk"></label>
                        </div>
                    </div>
                    @endif
                    <div class="row">
                        <div class="col-md-3 offset-md-2 d-flex d-flex-cl justify-content-end">
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="moduleReinstallConfirm" value="1" onchange="reinstallConfirm($(this))">
                                <label class="custom-control-label" for="moduleReinstallConfirm">{{ \App\Services\Theme\BladeRenderer::text((($Lang['finished_backup'] ?? null) ?? null)) }}</label>
                            </div>
                            <div class="reinstallAgreeCheckbox" id="reinstallAgreeCheckbox"></div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-2"></div>
                        <div class="col-md-9">
                            <div id="moduleReinstallMsg"></div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="func" value="reinstall">
                <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}">
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
                <button type="button" class="btn btn-primary submit"  onclick="moduleReinstall($(this))">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
            </div>
        </div>
    </div>
</div>

<!-- 升降级商品 -->
<div id="upgradeProductDiv"></div>
<div id="upgradeConfigDiv"></div>
<div id="orderFlowDiv"></div>
<div id="renewDiv"></div>

<script>
    // 重置密码密码校验规则
    var passwordRules =  {!! (\think\View::scriptJson(($Detail['host_data']['password_rule']['rule'] ?? null)) ?? null) !!};
    var setting_web_url = '';
    //console.log('passwordRules',passwordRules)
    $(document).on('blur', '.getPassword', function(){
		veriPassword()
    })
    function veriPassword(){
      
        let result = checkingPwd1($(".getPassword").val(), passwordRules.num, passwordRules.upper, passwordRules.lower, passwordRules.special)
      
		if(result.flag) {
			$('#password-error-tip').css('display','none');
			$('.getPassword').removeClass("is-invalid");
		}else{
			$("#password-error-tip").html(result.msg);
			$(".getPassword").addClass("is-invalid");
			$('#password-error-tip').css('display','block');
		}
    }
    $(function(){
        $("#resetPassword").on('click',".create_random_pass",function(e){
            veriPassword()
        })
        $('.qd_cancel').on('click',function(){
            $('.contract_mc,.modal').hide()
        })
    })

    $(".getForce").change(function () {
        if($(this).is(':checked')){
            $('#force-error-tip').css('display', 'none');
        }else{
            $("#force-error-tip").html('请勾选同意强制关机');
            $('#force-error-tip').css('display', 'block');
        }
    });
</script>
<script src="@themeAsset('assets/js/servicedetail.js', '/', 'default')"></script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
