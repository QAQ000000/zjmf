<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<div style="border: 1px solid #ddd; padding: 20px; border-radius: 8px; background-color: #f9f9f9; font-family: Arial, sans-serif; line-height: 1.6;">

  <p style="font-size: 18px; color: #333;"><strong>提示：</strong>购买国内服务器需实名，其它地区不要求</p>

  <h3 style="font-size: 20px; color: #333;">实名认证教程：</h3>
  <p style="font-size: 16px; color: #555;">有电脑：在电脑上打开二维码页面，用手机扫描。</p>
  <p style="font-size: 16px; color: #555;">仅手机：<span style="color: #ff0000;">开启小窗模式</span>，截图二维码在支付宝中扫描。<br><span style="color: #ff0000;">勿将浏览器挂后台</span>，否则审核可能失败。</p>
  <p style="font-size: 16px; color: #555;">审核未通过可重试。</p>

  <h3 style="font-size: 20px; color: #333;">我们严格保护用户信息，<span style="color: #ff0000;">从未泄露</span>，<strong>请放心实名认证。</strong></h3>

</div>
<style>
.explanation {
width: 100%;
height: 150px;
background-color: #f5f6f7;
display: flex;
justify-content: space-around;
align-items: center;
}
.explanation_msg {
width: 175px;
height: 85px;
line-height: 24px;
}
.downloadTemplate{
cursor: pointer;
color: #169bd5;
font-size:12px;
padding-top: 5px;
}
.custom-file-label::after{
content: '浏览' !important
}
</style>
<!-- 图片上传 -->
<script src="@themeAsset('assets/libs/dropzone/min/dropzone.min.js')"></script>
<!--二维码-->
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
<!-- 增加支付 -->
<script>
var _url = '';
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>
@include('clientarea.includes.paymodal', ['themeAutoInclude' => false, '__includeAttrs' => []])

<!-- 开始认证页面 新增 20210419 已提交资料-->
@if(($Verified['certifi_message']['status'] ?? null) == '4' && ($Verified['plugin'] ?? null) != 'artificial')
@if($ErrorMsg)@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>@endif
<script>
$(function () {
var url = '{!! \think\View::scriptString(($Url ?? null)) !!}'
var type = '{!! \think\View::scriptString(($CertifiPlugin ?? null)) !!}'
var qrcodeurl =  '{!! \think\View::scriptString(($QrcodeUrl ?? null)) !!}'
if (qrcodeurl){
$('#qrcode').qrcode({
render: "canvas",
width: 200,
height: 200,
text: qrcodeurl
});
$('#qrcodeUrl').attr('href', qrcodeurl);
}
if (url) {
setTimeout(function(){
startInterval(type)
}, 3000);
}
})
</script>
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
<div><b>本次认证免费！</b> <span class="text-muted"> 剩余免费次数： {{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes_use'] ?? null) ?? null)) }}/{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes'] ?? null) ?? null)) }}</span></div>
</div>
<div class="card-body text-center border-top">
@if($CertifiHtml)
{{ \App\Services\Theme\BladeRenderer::text(($CertifiHtml ?? null)) }}@endif
@if($QrcodeUrl) <!-- 支付宝做特殊处理 -->
<h5 class="pt-2 font-weight-bold h5 py-4">请使用支付宝扫描二维码</h5>
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
@endif
</div>
<!-- </div> -->
@else
<div class="card-body text-center d-flex justify-content-center py-5 border-top">
<div>
<b>本次认证需支付:</b>
<span class="h2 font-weight-bold text-primary">{{ \App\Services\Theme\BladeRenderer::text((($Verified['total'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['element'] ?? null) ?? null)) }}</span>
<span class="ml-3">(免费次数 ：{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes_use'] ?? null) ?? null)) }}/{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes'] ?? null) ?? null)) }}）</span>
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($Verified['invoiceid'] ?? null) ?? null))) }},0);" class="btn btn-primary py-1 px-4 ml-3" role="button">去支付</a>
</div>
</div>
@endif
@else
<div class="card-body text-center d-flex justify-content-center py-5 border-top">
<div>
<b>本次认证需支付:</b>
<span class="h2 font-weight-bold text-primary">{{ \App\Services\Theme\BladeRenderer::text((($Verified['total'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['element'] ?? null) ?? null)) }}</span>
<span class="ml-3">(免费次数 ：{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes_use'] ?? null) ?? null)) }}/{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes'] ?? null) ?? null)) }}）</span>
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($Verified['invoiceid'] ?? null) ?? null))) }},0);" class="btn btn-primary py-1 px-4 ml-3" role="button">去支付</a>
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
<div><b>本次认证免费！</b> <span class="text-muted"> 剩余免费次数： {{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes_use'] ?? null) ?? null)) }}/{{ \App\Services\Theme\BladeRenderer::text((($Verified['freetimes'] ?? null) ?? null)) }}</span></div>
</div>
@endif
<div class="card-body text-center border-top">
@if($CertifiHtml)
{{ \App\Services\Theme\BladeRenderer::text(($CertifiHtml ?? null)) }}@endif
@if($QrcodeUrl) <!-- 支付宝做特殊处理 -->
<h5 class="pt-2 font-weight-bold h5 py-4">请使用支付宝扫描二维码</h5>
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
@endif
</div>
@endif
  </div>
<!-- 2、个人认证 -->
@elseif(($Think['get']['action'] ?? null) == 'personal' && ($Think['get']['step'] ?? null) == 'info')
@if($ErrorMsg)@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>@endif
@if($SuccessMsg)
<script>
$(function () {
var url = '{!! \think\View::scriptString(($Url ?? null)) !!}'
var type = '{!! \think\View::scriptString(($CertifiPlugin ?? null)) !!}'
if (url) {
$('#qrcode').qrcode({
render: "canvas",
width: 200,
height: 200,
text: url
});
$('#qrcodeUrl').attr('href', url);
getModal('verified', '{!! \think\View::scriptString((($Lang['personal_certification'] ?? null) ?? null)) !!}');

setTimeout(function(){
startInterval(type)
}, 3000);
} else {
location.href = 'verified'
}

})
</script>
@endif
<script>
$(function () {
var certifi_is_upload={!! \think\View::scriptJson((($Verified['certifi_message']['certifi_is_upload'] ?? null) ?? null)) !!};
$('#bankForm').hide()
$('#phoneForm').hide()
sieldsShow($('#verifiType').find("option:selected").data("key"))


$('#verifiType').on('change', function () {
// console.log('verifiType:', $('#verifiType').val())
//setFieldsShow()
var id=$(this).find("option:selected").data("key");
sieldsShow(id)


})
function sieldsShow(id){
$(".certifi_select").find("input").attr("disabled","disabled");
$(".certifi_select").hide();
$("#certifi_select"+id).find("input").removeAttr("disabled");
$("#certifi_select"+id).show();
if($("#certifi_select"+id).find("select[name='cert_type']").val()){
$(".cert_type").hide();
$("#mainland,#otherarea").prop("checked",false);
$("#mainland").prop("checked",true);
if(certifi_is_upload!==1){
$(".idcardImg").hide();
$(".idcardImg").find("input").attr("disabled","disabled");
}
}else{
$(".cert_type").show();
if(certifi_is_upload!==1){
$(".idcardImg").find("input").removeAttr("disabled");
}
}
}

/*function setFieldsShow() {
var verifType = $('#verifiType').val()
console.log('verifType: ', verifType);
// console.log($(".rzfsSelect option:selected").attr("custom_fields");
$('.selectShow').remove();
var rzfsObj={!! (\think\View::scriptJson(($Verified['certifi_select'] ?? null)) ?? null) !!};
rzfsObj.map(res=>{
if(res.value === verifType){
res.custom_fields.map(cField=>{
if(cField.type=="text"){
$(".idcardLocation").after(`<div class="form-group row mb-4 w-100 selectShow">
<label class="col-md-6 offset-md-3 col-form-label">${cField.title}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" placeholder="${cField.tip}" name="idcard" value="${cField.value}" required>
</div>
</div>`)
}
})
}
})
if (verifType == 'three') {
$('#bankForm').show()
$('#phoneForm').hide()
$('#phoneForm').attr('required', false)
// console.log('$phoneForm: ', $('#phoneForm'));
var three = '{!! \think\View::scriptJson((($Verified['three'] ?? null) ?? null)) !!}'
if (three == 'four') {
$('#phoneForm').show()
$('#phoneForm').attr('required', true)
}
} else if (verifType == 'phonethree') {
$('#phoneForm').show()
$('#bankForm').hide()
$('#bankForm').attr('required', false)
} else if (verifType == 'ali') {
$('#bankForm, #phoneForm').hide()
$('#phoneForm').attr('required', false)
$('#bankForm').attr('required', false)
}
}*/


// ======= 身份证上传 start
// 上传图片 获取图片的宽高 文件大小
$("#personIdFrontCardInp").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
// 没有上传时, 才允许上传
if ($('.personFrontimg').length > 0) {
//toastr.error(''+{!! \think\View::scriptJson((($Lang['card_allowed_front'] ?? null) ?? null)) !!})
//return
$('.personFrontimg').attr('src', objUrl);
return;
}
if (objUrl) {
$('#personFrontImg').append("<img class='personFrontimg' src='" + objUrl +
"' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
$("#personIdBackCardInp").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if ($('.personBackimg').length > 0) {
$('.personBackimg').attr('src', objUrl);
return;
}
if (objUrl) {
$('#personBackImg').append("<img class='personBackimg' src='" + objUrl + "' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
// ======= 身份证上传 end

<!-- 自定义字段 文件 类型 wyh 20210506 新增 -->
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $k2=>$certifi_select_val)
@foreach((($certifi_select_val['custom_fields'] ?? null) ?? []) as $k3=>$custom_fields)
$("#customfieldsImg{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if ($('.customfieldsimgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').length > 0) {
$('.customfieldsimgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').attr('src', objUrl);
return;
}
if (objUrl) {
$('#customfieldsImgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').append("<img class='customfieldsimgArea{!! \think\View::scriptString(\think\View::escapeText(($k2 ?? null))) !!}{!! \think\View::scriptString(\think\View::escapeText(($k3 ?? null))) !!}' src='" + objUrl + "' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
@endforeach
@endforeach

// 提交加载中
$('.submitBtn').on('click', function () {
if ($('.personFrontimg').length > 1) {
toastr.error(''+{!! \think\View::scriptJson((($Lang['card_allowed_front'] ?? null) ?? null)) !!})
return
}
if ($('.personBackimg').length > 1) {
toastr.error(''+{!! \think\View::scriptJson((($Lang['card_allowed_back'] ?? null) ?? null)) !!})
return
}
$('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>')
});

$('input:radio[name="card_type"]').on('change', function () {
// console.log(11)
// console.log('val:', $(this).val())

location.replace('/verified?action={!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}&step=info&type=' + ($(this).val() == '0' ? 'other' : ''))
});
})

// ======= 身份证上传 start
//建立一可存取到file的url
function getObjectURL(file) {
var url = null;
if (window.createObjectURL != undefined) { // basic
url = window.createObjectURL(file);
} else if (window.URL != undefined) { // mozilla(firefox)
url = window.URL.createObjectURL(file);
} else if (window.webkitURL != undefined) { // webkit or chrome
url = window.webkitURL.createObjectURL(file);
}
return url;
}

// ======= 身份证上传 end
</script>
<div class="card">
<div class="card-body p-5">
<h4 class="card-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal_certification'] ?? null) ?? null)) }}</h4>
<div class="container-fluid">
<div class="row">
<form class="needs-validation w-100" novalidate method="post" enctype="multipart/form-data">
@if(count(($Verified['certifi_select'] ?? null)) >= 1)
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_method'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<select id="verifiType" class="form-control select2 rzfsSelect selectpicker" data-style="btn-default" name="certifi_type" data-select2-id="1" tabindex="-1" aria-hidden="true" required>
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $key=>$list)
<option @if(($list['value'] ?? null)==($Post['certifi_type'] ?? null)) selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text((($list['value'] ?? null) ?? null)) }}" data-key="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
</div>
@endif
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $certifi_select_key=>$certifi_select_val)
<div class="certifi_select" id="certifi_select{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}" style="display:none;">
@foreach((($certifi_select_val['custom_fields'] ?? null) ?? []) as $k1=>$custom_fields)
@if(($custom_fields['type'] ?? null) == 'text')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" value="@if(($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Verified['phonenumber'] ?? null) ?? null)) }}@endif" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}" required @if(($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Verified['disabled'] ?? null) ?? null)) }}@endif>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'file')
<div class="form-group row mb-4 w-100" id="customfieldsImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="customfieldsImg{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" id="customfieldsImg{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}">
</div>
</div>
<div id="customfieldsImgArea{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'select')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<select class="form-control select2 selectpicker" data-style="btn-default" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" data-select2-id="1" tabindex="-1"
aria-hidden="true" required>
@foreach((($custom_fields['options'] ?? null) ?? []) as $key=>$item)
<option @if($key==($Post[($custom_fields['field'] ?? null)] ?? null)) selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" >{{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}</option>
@endforeach
</select>
</div>
</div>
@endif
@endforeach
</div>
@endforeach

<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="real_name" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['real_name'] ?? null) ?? null)) }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100 cert_type">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['document_type'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="" value="{{ \App\Services\Theme\BladeRenderer::text((($Lang['resident_identity_card'] ?? null) ?? null)) }}" disabled>
</div>
</div>
<div class="form-group row mb-4 w-100 cert_type">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['type_idcard'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="mainland" name="card_type" value="1" class="custom-control-input" @if(($Think['get']['type'] ?? null)=='other') @else checked @endif> <label class="custom-control-label"
for="mainland">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mainland'] ?? null) ?? null)) }}</label>
</span>
<span>
<input type="radio" id="otherarea" name="card_type" value="0" class="custom-control-input" @if(($Think['get']['type'] ?? null)=='other')checked @else @endif> <label class="custom-control-label"
   for="otherarea">{{ \App\Services\Theme\BladeRenderer::text((($Lang['other_regions'] ?? null) ?? null)) }}</label>
</span>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['identification_number'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="idcard" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['idcard'] ?? null) ?? null)) }}" required>
</div>
</div>
@if(($Verified['certifi_message']['certifi_is_upload'] ?? null) == '1'||($Think['get']['type'] ?? null) == 'other')
<div class="form-group row mb-4 w-100 idcardImg" id="idcardImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['front_idcard'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="personIdFrontCardInp" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="personIdFrontCardInp">
</div>
</div>
<div id="personFrontImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100 idcardImg" id="idcardImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reverse_side_idcard'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="personIdBackCardInp" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="personIdBackCardInp" multiple>
</div>
</div>
<div id="personBackImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>

<div class="form-group row mb-4 idcardImg">
<div class="col-md-6 offset-md-3">
<div class="explanation">
<div class="explanation_msg">{{ \App\Services\Theme\BladeRenderer::text((($Lang['requirement'] ?? null) ?? null)) }}</div>
<img src="@themeAsset('assets_custom/img/upload-id-card-fron.png')" alt="">
<img src="@themeAsset('assets_custom/img/upload-id-card-back.png')" alt="">
</div>
</div>
</div>
@endif
<div class="row">
<div class="col-md-6 offset-md-3">
<button type="submit" class="btn btn-primary w-md submitBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['submit'] ?? null) ?? null)) }}</button>
</div>
</div>
</form>
</div>
</div>
</div>
</div>
<script>
$('input[type=radio][name=card_type]').change(function () {
if (this.value == '2') {
location.replace('verified?action=personal&step=info&type=other')
}
});
</script>
<!-- 弹窗 -->
<div class="verified" style="display: none;">
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
</div>

<!-- 3、企业认证 -->
@elseif(($Think['get']['action'] ?? null) == 'enterprises' && ($Think['get']['step'] ?? null) == 'info')
@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
@if($SuccessMsg)
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
<script>
$(function () {
var url = '{!! \think\View::scriptString(($Url ?? null)) !!}'
var type = '{!! \think\View::scriptString(($CertifiPlugin ?? null)) !!}'
if (url) {
$('#qrcodeEnterprises').qrcode({
render: "canvas",
width: 200,
height: 200,
text: url
});
getModal('verified', '{!! \think\View::scriptString((($Lang['enterprise_certification'] ?? null) ?? null)) !!}');

setTimeout(function(){
startInterval(type)
}, 3000);
} else {
location.href = 'verified'
}
})

</script>
@endif

<script>
$(function () {
$('#bankForm').hide()
$('#phoneForm').hide()
sieldsShow($('#verifiType').find("option:selected").data("key"))


$('#verifiType').on('change', function () {
// console.log('verifiType:', $('#verifiType').val())
//setFieldsShow()
var id=$(this).find("option:selected").data("key");
sieldsShow(id)


})
function sieldsShow(id){
$(".certifi_select").find("input").attr("disabled","disabled");
$(".certifi_select").hide();
$("#certifi_select"+id).find("input").removeAttr("disabled");
$("#certifi_select"+id).show();
}

/*setFieldsShow()
$('#verifiType').on('change', function () {
setFieldsShow()
})

function setFieldsShow() {
var verifType = $('#verifiType').val()
if (verifType == 'three') {
$('#bankForm').show()
$('#phoneForm').hide()
$('#phoneForm').attr('required', false)
var three = '{!! \think\View::scriptJson((($Verified['three'] ?? null) ?? null)) !!}'
if (three == 'four') {
$('#phoneForm').show()
$('#phoneForm').attr('required', true)
}
} else if (verifType == 'phonethree') {
$('#phoneForm').show()
$('#bankForm').hide()
$('#bankForm').attr('required', false)
} else if (verifType == 'ali' || verifType == 'artificial') {
$('#bankForm, #phoneForm').hide()
$('#bankForm').attr('required', false)
$('#phoneForm').attr('required', false)
}
}*/

//企业认证：建立一可存取到file的url
function getObjectURL(file) {
var url = null;
if (window.createObjectURL != undefined) { // basic
url = window.createObjectURL(file);
} else if (window.URL != undefined) { // mozilla(firefox)
url = window.URL.createObjectURL(file);
} else if (window.webkitURL != undefined) { // webkit or chrome
url = window.webkitURL.createObjectURL(file);
}
return url;
}

$("#corporateIdImg").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if (objUrl) {
$('#enterprisesFrontImg').html("<img src='" + objUrl +
"' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
$("#corporateBackIdImg").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if (objUrl) {
$('#enterprisesBackImg').html("<img src='" + objUrl +
"' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
$("#businessLicenseInput").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if (objUrl) {
$('#businessLicenseImg').html("<img src='" + objUrl +
"' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
// 授权书
$("#certifiAuthorInput").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if (objUrl) {
$('#certifiAuthorImg').html("<img src='" + objUrl +
"' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
<!-- 自定义字段 文件 类型 wyh 20210506 新增 -->
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $k2=>$certifi_select_val)
@foreach((($certifi_select_val['custom_fields'] ?? null) ?? []) as $k3=>$custom_fields)
$("#customfieldsImg{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}").change(function (e) {
var objUrl = getObjectURL(this.files[0]); //获取图片的路径，该路径不是图片在本地的路径
if ($('.customfieldsimgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').length > 0) {
$('.customfieldsimgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').attr('src', objUrl);
return;
}
if (objUrl) {
$('#customfieldsImgArea{!! \think\View::scriptString(($k2 ?? null)) !!}{!! \think\View::scriptString(($k3 ?? null)) !!}').append("<img class='customfieldsimgArea{!! \think\View::scriptString(\think\View::escapeText(($k2 ?? null))) !!}{!! \think\View::scriptString(\think\View::escapeText(($k3 ?? null))) !!}' src='" + objUrl + "' width='100px' height='50px'>"); //将图片路径存入src中，显示出图片
}
});
@endforeach
@endforeach

// 提交加载中
$('.submitBtn').on('click', function () {
$('.submitBtn').prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>')
});

})
</script>
<!-- 企业认证表单 -->
<div class="card">
<div class="card-body p-5">
<h4 class="card-title mt-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['enterprise_certification'] ?? null) ?? null)) }}</h4>
<div class="container-fluid">
<div class="row">
<form method="post" enctype="multipart/form-data" class="needs-validation w-100" novalidate>
<!--@if(count(($Verified['certifi_select'] ?? null)) > 1)
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_method'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<select id="verifiType" class="form-control select2 selectpicker" data-style="btn-default" name="certifi_type" data-select2-id="1" tabindex="-1" aria-hidden="true">
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $list)
<option @if(($list['value'] ?? null)==($Post['certifi_type'] ?? null)) selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text((($list['value'] ?? null) ?? null)) }}" data-key="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
</div>
@endif
@if(count(($Verified['certifi_select'] ?? null)) == 1)
<input type="hidden" id="verifiType" name="certifi_type" value="{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_select']['0']['value'] ?? null) ?? null)) }}" />
@endif-->

<!-- 实名认证改变 wyh -->
@if(count(($Verified['certifi_select'] ?? null)) >= 1)
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_method'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<select id="verifiType" class="form-control select2 rzfsSelect selectpicker" data-style="btn-default" name="certifi_type" data-select2-id="1" tabindex="-1" aria-hidden="true" required>
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $key=>$list)
<option @if(($list['value'] ?? null)==($Post['certifi_type'] ?? null)) selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text((($list['value'] ?? null) ?? null)) }}" data-key="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
</div>
@endif
@foreach((($Verified['certifi_select'] ?? null) ?? []) as $certifi_select_key=>$certifi_select_val)
<div class="certifi_select" id="certifi_select{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}" style="display:none;">
@foreach((($certifi_select_val['custom_fields'] ?? null) ?? []) as $k1=>$custom_fields)
@if(($custom_fields['type'] ?? null) == 'text')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" value="@if(($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Verified['phonenumber'] ?? null) ?? null)) }}@endif" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}" required @if(($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Verified['disabled'] ?? null) ?? null)) }}@endif>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'file')
<div class="form-group row mb-4 w-100" id="customfieldsImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="customfieldsImg{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" id="customfieldsImg{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}">
</div>
</div>
<div id="customfieldsImgArea{{ \App\Services\Theme\BladeRenderer::text(($certifi_select_key ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($k1 ?? null)) }}"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'select')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['title'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<select class="form-control select2 selectpicker" data-style="btn-default" name="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['field'] ?? null) ?? null)) }}" data-select2-id="1" tabindex="-1" aria-hidden="true" required>
@foreach((($custom_fields['options'] ?? null) ?? []) as $key=>$item)
<option @if($key==($Post[($custom_fields['field'] ?? null)] ?? null)) selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}" >{{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}</option>
@endforeach
</select>
</div>
</div>
@endif
@endforeach
</div>
@endforeach

<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['enterprise_name'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="company_name" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['company_name'] ?? null) ?? null)) }}"  required>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['business_license_corporation'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="company_organ_code" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['company_organ_code'] ?? null) ?? null)) }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_author'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="real_name" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['real_name'] ?? null) ?? null)) }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100 idcardLocation">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['id_number'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="idcard" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['idcard'] ?? null) ?? null)) }}" required>
</div>
</div>
<!--<div class="form-group row mb-4 w-100" id="bankForm" style="display:none;">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['bank_card_number'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="bank" value="{{ \App\Services\Theme\BladeRenderer::text((($Post['bank'] ?? null) ?? null)) }}" oninput="value=value.replace(/[^\d]/g,'')">
</div>
</div>
<div class="form-group row mb-4 w-100" id="phoneForm" style="display:none;">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="phone"  value="{{ \App\Services\Theme\BladeRenderer::text((($Post['phone'] ?? null) ?? null)) }}"
oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>-->
@if(($Verified['certifi_message']['certifi_is_upload'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['front_idcard'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="corporateIdImg" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="corporateIdImg">
</div>
</div>
<div id="enterprisesFrontImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reverse_side_idcard'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="corporateBackIdImg" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="corporateBackIdImg">
</div>
</div>
<div id="enterprisesBackImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>

@endif
<!-- 营业执照上传 -->
@if(($Setting['certifi_business_is_upload'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['business_license'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="businessLicenseInput" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="business_license[]" id="businessLicenseInput">
</div>
</div>
<div id="businessLicenseImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
@endif

<!-- 授权书上传 -->
@if(($Setting['certifi_business_is_author'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['certificate_of_authorization'] ?? null) ?? null)) }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="certifiAuthorInput" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="certifi_author[]" id="certifiAuthorInput">
</div>
</div>
<div id="certifiAuthorImg"></div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
<a href="/authorDown" target="_blank"><p class="downloadTemplate">{{ \App\Services\Theme\BladeRenderer::text((($Lang['downloadTemplate'] ?? null) ?? null)) }}</p></a>
</div>
</div>
</div>
@endif



<div>
<div class="row">
<div class="col-md-6 offset-md-3">
<button type="submit" class="btn btn-primary w-md submitBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['submit'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
</form>
</div>
</div>
</div>
</div>
<!-- 弹窗 -->
<div class="verified" style="display: none;">
<div id="qrcodeEnterprises" class="d-flex justify-content-center"></div>
</div>

<!-- 4、其他状态 -->
@else

<!-- 已认证 -->
@if(($Verified['certifi_message']['status'] ?? null) == '1')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-0">
<div class="row">
<div class="mx-auto pb-5 col-sm-9 d-flex flex-column justify-content-center align-items-center">
<h3 class="mt-4"><i style="width:48px;" class="mdi mdi-check-circle-outline text-success display-4 mr-4"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['certification_complete'] ?? null) ?? null)) }}</h3>
<span class="text-muet mt-2">{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['type'] ?? null)=="certifi_person" || ($Verified['certifi_message']['show_type'] ?? null) == '1' ? ($Lang['congratulations'] ?? null) :($Lang['enterprisecongratulations'] ?? null) ?? null)) }}</span>
  <div class="border-bottom pt-4"  style="width:60%;margin:0 auto;"></div>
  <h5 class="pt-4 font-weight-bold" style="margin-bottom: 20px;">会员信息</h5>
<div class="mt-4 text-center" style="width: 300px">
<p class="d-flex justify-content-between"><span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['member_id'] ?? null) ?? null)) }}：</span><span>{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_user_id'] ?? null) ?? null)) }}</span></p>
<p class="d-flex justify-content-between"><span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name'] ?? null) ?? null)) }}: </span><span>{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_real_name'] ?? null) ?? null)) }}</span></p>
<p class="d-flex justify-content-between"><span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['id_number'] ?? null) ?? null)) }}: </span><span>{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_card_number'] ?? null) ?? null)) }}</span></p>
@if((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || (isset($Verified['certifi_message']['img_four']) && ($Verified['certifi_message']['img_four'] ?? null))))
<p class="d-flex justify-content-between"><span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['certificate_picture'] ?? null) ?? null)) }}: </span><span>@if((($Verified['certifi_message']['img_one'] ?? null) && ($Verified['certifi_message']['img_two'] ?? null))){{ \App\Services\Theme\BladeRenderer::text((($Lang['uploaded'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['not_uploaded'] ?? null) ?? null)) }}@endif</span></p>
@endif
<p class="d-flex justify-content-between"><span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_type'] ?? null) ?? null)) }}: </span><span>{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['type'] ?? null)=="certifi_person" || ($Think['get']['status'] ?? null) == 'closed' ? ($Lang['personal_certification'] ?? null) :($Lang['enterprise_certification'] ?? null) ?? null)) }}</span></p>
</div>
@if(($Verified['certifi_message']['type'] ?? null) == 'certifi_person' || ($Think['get']['status'] ?? null) == 'closed')
<a id="#go-enterprises" href="verified?action=enterprises&step=info" class="btn btn-primary mt-5 mb-5">{{ \App\Services\Theme\BladeRenderer::text((($Lang['goto_enterprise_certification'] ?? null) ?? null)) }}</a>
@endif
</div>
</div>
</div>
</div>
</div>
<!-- 首页 -->
@elseif(($Think['get']['status'] ?? null) == 'home' || ($Verified['certifi_message']['status'] ?? null) == '0')
<div class="card">
<div class="card-body">
<div class="row justify-content-center">
<div class="col-md-10 col-sm-12">

<div class="verified_not_certified">
<div class="not_certified_title phonehide">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['not_name_authentication'] ?? null) ?? null)) }}</div>
<div class="not_certified_text phonehide">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['chinese_people_method'] ?? null) ?? null)) }}</div>
<div class="row">
<div class="col-xs-6 col-md-6">
<div class="type-item">
<div class="type-icon personal mb-4"></div>
<div class="type-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal_certification'] ?? null) ?? null)) }}</div>
<div class="type-desc">{{ \App\Services\Theme\BladeRenderer::text((($Lang['personal_card'] ?? null) ?? null)) }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['automatic_audit_instant_pass'] ?? null) ?? null)) }}</li>
<li><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['upgrade_enterprise_user'] ?? null) ?? null)) }}</li>
</ul>
<a href="verified?action=personal&step=info" class="btn btn-primary btn-block waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['certification_now'] ?? null) ?? null)) }}</a>
</div>
</div>
<div class="col-xs-6 col-md-6">
<div class="type-item">
<div class="type-icon enterprises mb-4"></div>
<div class="type-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['enterprise_certification'] ?? null) ?? null)) }}</div>
<div class="type-desc">{{ \App\Services\Theme\BladeRenderer::text((($Lang['business_license_corporation'] ?? null) ?? null)) }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['automatic_audit_instant_pass'] ?? null) ?? null)) }}</li>
<li><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['application_enterprise_record'] ?? null) ?? null)) }}</li>
</ul>
<a href="verified?action=enterprises&step=info"
class="btn btn-primary btn-block waves-effect waves-light">{{ \App\Services\Theme\BladeRenderer::text((($Lang['certification_now'] ?? null) ?? null)) }}</a>
</div>
</div>
</div>
</div>

</div>
</div>
</div>
</div>
<!-- 未通过 -->
@elseif(($Verified['certifi_message']['status'] ?? null) == '2')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-5">
<div class="row">
<div class="mx-auto pt-4 pb-5 col-sm-9 border d-flex flex-column justify-content-center align-items-center">
<img class="mt-5" src="@themeAsset('assets_custom/img/Certification_fail.png')" alt="">
<h3 class="mt-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_failed'] ?? null) ?? null)) }}</h3>
<span class="text-muet mt-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_authentication_failed'] ?? null) ?? null)) }}</span>
<div class="mt-5 ">
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['reasons_failure'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_fail'] ?? null) ?? null)) }}</p>
</div>
  <div class="mt-5 mb-5">
  @if($PersonalCertifiStatus)
  <a href="verified?action=enterprises&step=info" style="min-width:80px;" id="resubmit" class="btn btn-primary">{{ \App\Services\Theme\BladeRenderer::text((($Lang['re_submit'] ?? null) ?? null)) }}</a>
  @else
  <a href="/verified?status=home" style="min-width:80px;" id="resubmit" class="btn btn-primary">{{ \App\Services\Theme\BladeRenderer::text((($Lang['re_submit'] ?? null) ?? null)) }}</a>
  @endif

<a href="/verified?status=closed" style="min-width:80px;border-color:#eaeaea;color:#adadad;" id="closedsubmit" class="btn btn-default ml-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['return'] ?? null) ?? null)) }}</a>
  </div>
</div>
</div>
</div>
</div>
</div>
<!-- 待审核 -->
@elseif(($Verified['certifi_message']['status'] ?? null) == '3' || ($Verified['plugin'] ?? null) == 'artificial')
<div class="card ststus-box">
<div class="card-body p-5">
<div class="container-fluid mt-5">
<div class="row">
<div class="mx-auto pt-4 pb-5 col-sm-9 border d-flex flex-column justify-content-center align-items-center">
<img class="mt-5" src="@themeAsset('assets_custom/img/Certification_review.png')" alt="">
<h3 class="mt-4">{{ \App\Services\Theme\BladeRenderer::text((($Lang['under_review'] ?? null) ?? null)) }}</h3>
<span class="text-muet mt-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['wait_for'] ?? null) ?? null)) }}</span>
<div class="mt-5 mb-5">
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['member_id'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_user_id'] ?? null) ?? null)) }}</p>
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name'] ?? null) ?? null)) }}: {{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_real_name'] ?? null) ?? null)) }}</p>
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['id_number'] ?? null) ?? null)) }}: {{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['auth_card_number'] ?? null) ?? null)) }}</p>
@if((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || (isset($Verified['certifi_message']['img_four']) && ($Verified['certifi_message']['img_four'] ?? null))))
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['certificate_picture'] ?? null) ?? null)) }}: @if((($Verified['certifi_message']['img_one'] ?? null) || ($Verified['certifi_message']['img_two'] ?? null) || ($Verified['certifi_message']['img_three'] ?? null) || ($Verified['certifi_message']['img_four'] ?? null))){{ \App\Services\Theme\BladeRenderer::text((($Lang['uploaded'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['not_uploaded'] ?? null) ?? null)) }}@endif</p>
@endif
<p>{{ \App\Services\Theme\BladeRenderer::text((($Lang['authentication_type'] ?? null) ?? null)) }}: {{ \App\Services\Theme\BladeRenderer::text((($Verified['certifi_message']['type'] ?? null)=="certifi_person" ? ($Lang['personal_certification'] ?? null) :($Lang['enterprise_certification'] ?? null) ?? null)) }}</p>
</div>
</div>
</div>
</div>
</div>
</div>
@endif

@endif
<!-- getModal 自定义body弹窗 -->
<div class="modal fade" id="customModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="customTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['alipay_scan_code_real_name_authentication'] ?? null) ?? null)) }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body" id="customBody">

</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>
<button type="button" class="btn btn-primary" id="customSureBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['determine'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
<!-- </div> -->
<script type="text/javascript" src="@themeAsset('assets/js/verified.js')"></script>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
