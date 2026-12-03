@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

@if(!empty($ErrorMsg))@include('theme::error.alert', ['value' => $ErrorMsg])
@endif
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-pending', 'qrScriptConfig' => [
    'pollUrl' => !empty($Url) ? '1' : '',
    'provider' => (is_scalar($CertifiPlugin ?? null) ? (string) ($CertifiPlugin) : ''),
    'qrUrl' => Theme::url($QrcodeUrl ?? null, false),
]])
<div class="card">
<div class="card-body text-center">
</div>
<!-- 需要支付 -->
@if(($Verified['invoiceid'] ?? null))
<!-- 未支付 -->
@if(($Verified['freetimes'] ?? null)>0)
@if(($Verified['freetimes_use'] ?? null)>0)
<!-- <div class="card"> -->
<div class="card-body text-center">
<div><b>本次认证免费！</b> <span class="text-muted"> 剩余免费次数： {{ $Verified['freetimes_use'] ?? '' }}/{{ $Verified['freetimes'] ?? '' }}</span></div>
</div>
<div class="card-body text-center border-top">
@if(!empty($CertifiHtml))
{!! Theme::installedPluginHtml($CertifiHtml) !!}
@endif
@if(!empty($QrcodeUrl)) <!-- 支付宝做特殊处理 -->
<h5 class="pt-2 font-weight-bold h5 py-4">请使用支付宝扫描二维码</h5>
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
@endif
</div>
<!-- </div> -->
@else
<div class="card-body text-center d-flex justify-content-center py-5 border-top">
<div>
<b>本次认证需支付:</b>
<span class="h2 font-weight-bold text-primary">{{ $Verified['total'] ?? '' }}{{ $Lang['element'] ?? '' }}</span>
<span class="ml-3">(免费次数 ：{{ $Verified['freetimes_use'] ?? '' }}/{{ $Verified['freetimes'] ?? '' }}）</span>
<a href="javascript: payamount({{ Js::encode(($Verified['invoiceid'] ?? null)) }},0);" class="btn btn-primary py-1 px-4 ml-3" role="button">去支付</a>
</div>
</div>
@endif
@else
<div class="card-body text-center d-flex justify-content-center py-5 border-top">
<div>
<b>本次认证需支付:</b>
<span class="h2 font-weight-bold text-primary">{{ $Verified['total'] ?? '' }}{{ $Lang['element'] ?? '' }}</span>
<span class="ml-3">(免费次数 ：{{ $Verified['freetimes_use'] ?? '' }}/{{ $Verified['freetimes'] ?? '' }}）</span>
<a href="javascript: payamount({{ Js::encode(($Verified['invoiceid'] ?? null)) }},0);" class="btn btn-primary py-1 px-4 ml-3" role="button">去支付</a>
</div>
</div>
@endif
@else
@if(($Verified['paid'] ?? null)) <!-- 已经支付 -->
<div class="card-body text-center h4 font-weight-bold text-success ">
<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" class="bi bi-check-circle" viewBox="0 0 16 16">
<path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/>
<path d="M10.97 4.97a.235.235 0 0 0-.02.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-1.071-1.05z"/>
</svg> 支付成功！
</div>
@elseif(($Verified['freetimes'] ?? null)>0 && ($Verified['freetimes_use'] ?? null)>0)
<div class="card-body  text-center">
<div><b>本次认证免费！</b> <span class="text-muted"> 剩余免费次数： {{ $Verified['freetimes_use'] ?? '' }}/{{ $Verified['freetimes'] ?? '' }}</span></div>
</div>
@endif
<div class="card-body text-center border-top">
@if(!empty($CertifiHtml))
{!! Theme::installedPluginHtml($CertifiHtml) !!}
@endif
@if(!empty($QrcodeUrl)) <!-- 支付宝做特殊处理 -->
<h5 class="pt-2 font-weight-bold h5 py-4">请使用支付宝扫描二维码</h5>
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
@endif
</div>
@endif
  </div>
<!-- 2、个人认证 -->
