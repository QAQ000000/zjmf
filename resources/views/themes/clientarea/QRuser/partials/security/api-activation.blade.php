@use('App\Services\Theme\ThemeOutput', 'Theme')

<div class="card">
<div class="card-body api-apply-center">
<div class="api-apply">
<div class="no-check-pro alert alert-danger alert-dismissible" style="width:500px;display: none;" role="alert">
<i class="glyphicon glyphicon-remove-sign"></i>
<button type="button" class="close no-check-pro-close" aria-label="Close"><span
aria-hidden="true">&times;</span></button>
{{ $Lang['api_pro_no_checked'] ?? '' }}</div>
<img src="@themeAsset('assets/images/api0.png')">
@if($api_open_total==0)
<h4>{{ $Lang['api_no_open_title_total'] ?? '' }}</h4>
@elseif($need_bind_phone==1 || $need_certify==1)
@if($need_bind_phone==1)
<p class="need-bind-phone-certify">使用API功能需要绑定手机<a href="security" >去绑定手机</a></p>
@endif
@if($need_certify==1)
<p class="need-bind-phone-certify">使用API功能需要实名认证<a href="verified" >去实名认证</a></p>
@endif
@else
<h4>{{ $Lang['api_no_open_title'] ?? '' }}</h4>
<p>{{ $Lang['api_no_open_sub_title'] ?? '' }}</p>
<button type="button" class="apiOn btn btn-primary">{{ $Lang['api_open_now'] ?? '' }}</button>
<p class="agree"><input class="agreeOn" type="checkbox"> <span>{{ $Lang['api_read_pro'] ?? '' }} <a href="{{ Theme::url(($server_clause_url ?? null), false) }}" target="_blank" class="apiProtocolDisable">《{{ $Lang['api_protocol'] ?? '' }}》</a></span>
@endif
</div>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-api-open', 'qrScriptConfig' => [
    'activationText' => array_intersect_key($Lang ?? [], array_flip(['api_open_confirm'])),
]])
<!-- 已开启或已锁定-->
