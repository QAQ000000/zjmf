<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<script>
var _url = '';
$(function(){
// 购物车返回按钮
// $('.backBtn').show();
$(".checkbox").on('change','.payment-checkbox',function(){
if($(this).parent().siblings(".checkboxDiv").length!=0){
if($(this).parent().siblings(".checkboxDiv").hasClass('checkboxSelect')==true) $(this).parent().siblings(".checkboxDiv").removeClass("checkboxSelect")
}
if($(this).prop('checked')){
$(this).parent().addClass("checkboxSelect");
if($(this).parent().siblings(".checkboxDiv").length!=0){
$(this).parent().siblings(".checkboxDiv").find('input').prop("checked",false)
}
// 移除支付方式选中
$(".addfunds-payment").removeClass("active").find(".hidden").removeAttr("checked")
}else{
$(this).parent().removeClass("checkboxSelect");
}
})
$(".addfunds-payment").click(function(){
$(this).find(".hidden").attr("checked","checked");
$(this).addClass('active').parent().siblings('.addfunds').find(".addfunds-payment").removeClass("active").find(".hidden").removeAttr("checked");
$('input[name="paymt"]').prop('checked', false).parent().removeClass("checkboxSelect");
})
// 配置详情展开折叠
$('.card-body').on('click','.goods_info .title',function(){
$(this).find('font').toggleClass('zk');
$(this).siblings('.info').slideToggle();
})
$('.card-body').on('click','.all_checkbox',function(_this){

let arr=$('.son_check') //所有商品
//总价
let price = '0.00'
,len = 0;
if(arr.length!=0)
{
if(_this.target.checked) {
for (var i = 0; i < arr.length; i++) {
arr[i].checked = _this.target.checked
price = (parseFloat($(arr[i]).data('price').trim()) + parseFloat(price)).toFixed(2);
len++;
}
}else{
for (var i = 0; i < arr.length; i++) {
arr[i].checked = _this.target.checked
}
}
}
$('.len-num').text(len);
$('.price-num').text(price);
})
$('.card-body').on('click','.son_check',function(_this){

if(!_this.target.checked) $('.all_checkbox')[0].checked=false
let arr=$('.son_check') //所有商品
//总价
let price = '0.00'
,len = 0;
for (var i = 0; i < arr.length; i++) {
if(arr[i].checked)
{
price = (parseFloat($(arr[i]).data('price').trim()) + parseFloat(price)).toFixed(2);
len++;
}
}

if((arr.filter((index,item)=> item.checked==true).length) == arr.length) $('.all_checkbox')[0].checked=true

$('.len-num').text(len);
$('.price-num').text(price);
})
$('.administrationBtn').click(function(){
$('.administrationBtn').hide()
$('.completeBtn').show()
$('.payDiv').hide()
$('.deleteBtn').show()
})
$('.completeBtn').click(function(){
$('.administrationBtn').show()
$('.completeBtn').hide()
$('.payDiv').show()
$('.deleteBtn').hide()
})
//删除按钮点击时
$('.deleteBtn > button').click(function() {
let arr = $('.son_check') //所有商品
if(arr.length == 0)
{
return;
}
var is = [];
for(var i=0;i<arr.length;i++){
if(arr[i].checked)
{
is.push($(arr[i]).data('val'));
}
}
if(is.length <= 0)
{
//提示框
toastr.error('请选择要删除的商品！')
return false;
}
removeItem('cart?action=viewcart&statuscart=remove', '{!! \think\View::scriptString((($Lang['delete_item'] ?? null) ?? null)) !!}', '您确定要删除这'+ is.length +'种商品吗？', {i: is});
})
//立即结账按钮
// $('.submit-btn').click(function(){
// let arr=$('.son_check:checked');
// if(arr.length <= 0)
// {
// //提示框
// toastr.error('请至少选择一个商品！')
// return false;
// }
// })
})
</script>
<link type="text/css" href="@themeAsset('assets/js/toastr/build/toastr.min.css')"
rel="stylesheet" />
<script src="@themeAsset('assets/js/toastr/build/toastr.min.js')"></script>
<script src="@themeAsset('assets/js/viewcart.js')"></script>
<style>
@media (min-width: 560px) and (max-width: 1355px) {
.addfunds-payment img{
height: 16px;
}
}
.modal-body{
-moz-box-sizing: border-box;
 -webkit-box-sizing: border-box; 
 -o-box-sizing: border-box; 
 -ms-box-sizing: border-box; 
}
.goods_info{
width:100%;
padding: 10px 0px;
}
.goods_info span {
display: block;
}
.goods_info .title{
text-indent: 10px;
color: #409eff;
cursor: pointer;
}
.goods_info .title font {
float: left;
color: #666;
font-family: cursive;
font-size: 12px;
margin-top: 1px;
}
.goods_info .title .zk {
transform: rotate(90deg);
margin-top: -4px;
}
.goods_info .info{
width: 100%;
color: #333;
text-indent: 27px;
line-height: 24px;
}
.custom-controlTwo{
position: relative;
z-index: 1;
display: block;
min-height: 1.21875rem;
padding-left: 1.5rem;
-webkit-print-color-adjust: exact;
}
.completeBtn{
display:none;
}
.deleteBtn{
display:none;
}
.mobile-bottom-total{
display: none;
position: fixed;
width: 100%;
padding-right: 1.25rem;
background: #FFFFFF;
box-shadow: 0px 0px 10px 0px rgba(0, 0, 0, 0.1);
z-index: 99999;
bottom: 0;
left: 0;
}
.mobile-flex{
display: flex;
align-items: center;
justify-content: space-between;
padding-left: 1rem;
}
.input-group-append .btn-primary{
height:40px;
}
.form-control{
height:40px;
border-radius: 0!important;
}
.card-body .mb-0 {
color:#000;
border-left:3px solid #006eff;
font-weight:700;
padding-left:14px;
}
</style>

<form id="submit-form" method="post" action="cart?action=viewcart&statuscart=checkout">
<input type="hidden" name="register_or_login" value="register">
<div class="row">
<div class="col-md-8">
@if($ErrorMsg)
<div class="alert alert-danger">
<a href="#" class="close" data-dismiss="alert">
&times;
</a>
<strong>{{ \App\Services\Theme\BladeRenderer::text(($ErrorMsg ?? null)) }}</strong>
</div>
@endif
<div class="card">
<div class="card-body">
<h5 class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_order'] ?? null) ?? null)) }}</h5>
</div>
<hr class="mb-0 mt-0" />
<div class="card-body">
@if($Userinfo)
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['dear_customers'] ?? null) ?? null)) }}：</span>
@if(($Userinfo['user']['username'] ?? null))
{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}@else
{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}@endif
,{{ \App\Services\Theme\BladeRenderer::text((($Lang['hello'] ?? null) ?? null)) }}!
</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">手机： </span>
@if(($Userinfo['user']['phonenumber'] ?? null)) {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['phonenumber'] ?? null) ?? null)) }} @else - @endif
</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">邮箱： </span>
@if(($Userinfo['user']['email'] ?? null)) {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }} @else - @endif
</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">地址： </span>
@if(($Userinfo['user']['address1'] ?? null)) {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['address1'] ?? null) ?? null)) }} @else - @endif
</div>
<div class="col-sm-12 mb-3 mt-4">
<span style="color:#979699;">销售： </span>
@if(($Userinfo['sale_name'] ?? null)) {{ \App\Services\Theme\BladeRenderer::text((($Userinfo['sale_name'] ?? null) ?? null)) }} @else - @endif
</div>
@else
<div class="d-flex justify-content-between align-items-center">
<p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['registration_login'] ?? null) ?? null)) }}</p>
<span class="btn btn-sm btn-primary old-user" onClick="changeType('old')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_click_here'] ?? null) ?? null)) }}</span>
<span class="btn btn-sm btn-warning new-user" onClick="changeType('new')">{{ \App\Services\Theme\BladeRenderer::text((($Lang['new_account'] ?? null) ?? null)) }}</span>
</div>
<div class="old-user">
<div class="row mt-4">
@if(($Register['allow_register_phone'] ?? null)==1 && ($Register['allow_register_email'] ?? null)==1)
<div class="col-sm-12 mb-3">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0 cart-register" data-toggle="buttons" id="register">
<label class="btn btn-primary btn-sm active"><input type="radio" class="input_active" checked=""
value="phone">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_registration'] ?? null) ?? null)) }}</label>
<label class="btn btn-primary btn-sm"><input type="radio" value="email">{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_registration'] ?? null) ?? null)) }}</label>

</div>
</div>
@endif
@if(($Register['allow_register_phone'] ?? null)==1)
<div class="col-sm-6 mb-3 registerphone">
<div style="float:left;padding:0px;" class="col-sm-3" id="register_phone_code">
<select class="form-control selectpicker" data-style="btn-default" name="phone_code" id="phoneCodeSel">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($list['phone_code'] ?? null) ?? null)) }}" @if(($list['phone_code'] ?? null)=="+86") selected<?php ?>@endif>
{{ \App\Services\Theme\BladeRenderer::text((($list['link'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
<input class="form-control col-sm-9" name="phone" id="register_phone" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}" />
</div>
@if(($Register['is_captcha'] ?? null)==1 && ($Register['allow_register_phone_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 registerphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['graphic_verification_code'] ?? null) ?? null)) }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_register_phone_captcha')"
src="/verify?name=allow_register_phone_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
<div class="col-sm-6 mb-3 registerphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="phone_code" name="code" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_verification_code'] ?? null) ?? null)) }}" />
</div>
<div class="input-group-append">
<button id="register_phone_get_code" class="btn btn-primary" type="button"
onclick="getCode('phone',this)">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_mobile_phone_verification_code'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
@endif
@if(($Register['allow_register_email'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="email" id="register_email" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_address'] ?? null) ?? null)) }}" />
</div>
</div>
</div>
@if(($Register['is_captcha'] ?? null)==1 && ($Register['allow_register_email_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['graphic_verification_code'] ?? null) ?? null)) }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_register_email_captcha')"
src="/verify?name=allow_register_email_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
@if(($Register['allow_email_register_code'] ?? null)==1)
<div class="col-sm-6 mb-3 registeremail" @if(($Register['allow_register_phone'] ?? null)==1 &&
($Register['allow_register_email'] ?? null)==1) style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="email_code" name="code" placeholder="邮箱验证码" />
</div>
<div class="input-group-append">
<button id="register_email_get_code" class="btn btn-primary" type="button"
onclick="getCode('email',this)">{{ \App\Services\Theme\BladeRenderer::text((($Lang['get_email_verification_code'] ?? null) ?? null)) }}</button>
</div>
</div>
</div>
@endif
@endif
<div class="col-sm-6 mb-3">
<input name="password" type="password" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}" />
</div>
<div class="col-sm-6 mb-3">
<input name="repassword" type="password" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['confirm_password'] ?? null) ?? null)) }}" />
</div>
@foreach((($Register['login_register_custom_require'] ?? null) ?? []) as $list)
<div class="col-sm-6 mb-3">
<input name="{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}" class="form-control"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Register['login_register_custom_require_list'][($list['name'] ?? null)] ?? null) ?? null)) }}" />
</div>
@endforeach

@foreach((($Register['fields'] ?? null) ?? []) as $k => $list)
<div class="col-sm-6 mb-3">
@if(($list['fieldtype'] ?? null) == 'dropdown')
<!-- 下拉 -->
<select name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" class="form-control selectpicker" data-style="btn-default">
@foreach((($list['dropdown_option'] ?? null) ?? []) as $key => $val)
<option value="{{ \App\Services\Theme\BladeRenderer::text(($key ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text(($val ?? null)) }}</option>
@endforeach
</select>
@elseif(($list['fieldtype'] ?? null) == 'password')
<!-- 密码 -->
<input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="password" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'text')
<!-- 文本框 -->
<input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="text" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'link')
<!-- 链接输入框 -->
<input name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" type="text" class="form-control" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}" />
@elseif(($list['fieldtype'] ?? null) == 'tickbox')
<!-- 选项框 -->
<input type="checkbox" name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]">{{ \App\Services\Theme\BladeRenderer::text((($list['fieldname'] ?? null) ?? null)) }}@elseif(($list['fieldtype'] ?? null) == 'textarea')
<!-- 文本域 -->
<textarea name="fields[{{ \App\Services\Theme\BladeRenderer::text((($list['id'] ?? null) ?? null)) }}]" cols="30" rows="10" class="form-control"></textarea>
@endif
</div>
@endforeach


<!--销售-->
@if($setsaler == '2')
<div class="col-sm-12 mb-3" style="color:#979699;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sales_representative'] ?? null) ?? null)) }}</div>
<div class="col-sm-6">
<select name="sale_id" class="form-control selectpicker" data-style="btn-default">
<option value="0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing'] ?? null) ?? null)) }}</option>
@foreach(($saler ?? []) as $saler)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($saler['id'] ?? null) ?? null)) }}" @if(($sale && $sale == ($saler['id'] ?? null))) selected @endif>{{ \App\Services\Theme\BladeRenderer::text((($saler['user_nickname'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
@endif
</div>
</div>

<div class="new-user">
<div class="row mt-4">
@if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
<div class="col-sm-12 mb-3">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0 cart-login" data-toggle="buttons" id="login">
<label class="btn btn-primary btn-sm active"><input type="radio" class="input_active" checked=""
value="phone">{{ \App\Services\Theme\BladeRenderer::text((($Lang['mobile_login'] ?? null) ?? null)) }}</label>
<label class="btn btn-primary btn-sm"><input type="radio" value="email">{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_login'] ?? null) ?? null)) }}</label>

</div>
</div>
@endif
@if(($Login['allow_login_phone'] ?? null)==1)
<div class="col-sm-6 mb-3 loginphone">
<div style="float:left;padding:0px;" class="col-sm-3" id="register_phone_code">
<select class="form-control selectpicker" name="phone_code" id="phoneCodeSel" data-style="btn-default">
@foreach(($SmsCountry ?? []) as $list)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($list['phone_code'] ?? null) ?? null)) }}" @if(($list['phone_code'] ?? null)=="+86") selected<?php ?>@endif>
{{ \App\Services\Theme\BladeRenderer::text((($list['link'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
<input class="form-control col-sm-9" name="phone" id="register_phone" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}" />
</div>
@if(($Login['is_captcha'] ?? null)==1 && ($Login['allow_login_phone_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 loginphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['graphic_verification_code'] ?? null) ?? null)) }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_login_phone_captcha')"
src="/verify?name=allow_login_phone_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
<!--<div class="col-sm-6 mb-3 loginphone">
<div class="input-group">
<div class="custom-file">
<input class="form-control" id="phone_code" name="code" placeholder="手机验证码" />
</div>
<div class="input-group-append">
<button id="register_phone_get_code" class="btn btn-primary" type="button" >获取手机验证码</button>
</div>
</div>
</div>-->
@endif
@if(($Login['allow_login_email'] ?? null)==1 || ($Login['allow_id'] ?? null))
<div class="col-sm-6 mb-3 loginemail" @if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="email"
placeholder="@if(($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['input_email_id'] ?? null) ?? null)) }}@elseif(($Login['allow_login_email'] ?? null) && !($Login['allow_id'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['input_email'] ?? null) ?? null)) }}@elseif(!($Login['allow_login_email'] ?? null) && ($Login['allow_id'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($Lang['input_id'] ?? null) ?? null)) }}@endif" />
</div>
</div>
</div>
@if(($Login['is_captcha'] ?? null)==1 && ($Login['allow_login_email_captcha'] ?? null)==1)
<div class="col-sm-6 mb-3 loginemail" @if(($Login['allow_login_phone'] ?? null)==1 && ($Login['allow_login_email'] ?? null)==1)
style="display:none;" @endif>
<div class="input-group">
<div class="custom-file">
<input class="form-control" name="captcha" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['graphic_verification_code'] ?? null) ?? null)) }}" />
</div>
<div class="input-group-append ml-2">
<img onclick="reloadcode(this,'allow_login_email_captcha')"
src="/verify?name=allow_login_email_captcha" alt="" height="36px">

</div>
</div>
</div>
@endif
@endif


@if(($Login['allow_login_email'] ?? null) || ($Login['allow_login_phone'] ?? null) || ($Login['allow_id'] ?? null))
<div class="col-sm-6 mb-3">
<input class="form-control" name="password" type="password" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['password'] ?? null) ?? null)) }}" />
</div>
@else
{{ \App\Services\Theme\BladeRenderer::text((($Lang['login_not_open'] ?? null) ?? null)) }}@endif
</div>

</div>
@endif
@if(($Setting['cart_product_description'] ?? null))
<div class="alert alert-success alert-dismissable mt-5">{{ \App\Services\Theme\BladeRenderer::text((($Setting['cart_product_description'] ?? null) ?? null)) }}</div>
@endif
<!--销售-->
@if($Userinfo && ($Userinfo['user']['sale_id'] ?? null) == '0' && $sale_setting == '2')
<div class="col-sm-12 mb-3" style="color:#979699;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['sales_representative'] ?? null) ?? null)) }}</div>
<div class="col-sm-6">
<select name="sale_id" class="form-control selectpicker"  data-style="btn-default">
<option value="0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_two'] ?? null) ?? null)) }}</option>
@foreach(($saler ?? []) as $saler)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($saler['id'] ?? null) ?? null)) }}" @if(($sale && $sale == ($saler['id'] ?? null))) selected @endif>{{ \App\Services\Theme\BladeRenderer::text((($saler['user_nickname'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
@endif

<div class="col-sm-12 mb-3" style="color:#979699;margin-top:16px;">客户备注</div>
<div class="col-sm-6">
<input type="text" class="form-control remarksInput" placeholder="选填，请先和商家协商一致" value="" maxLength="200" name="notes">
</div>

<p class="mt-5">{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</p>

<div class="col-sm-12 mb-3 checkbox checkDiv" style="display: flex;align-items: center;">
<!-- 其他方式：
<input type="radio" name="paymt" data-name="switch" value="" id="paymt"> -->
@if(($Userinfo['user']['credit'] ?? null) > 0)
<div class="checkboxDiv">
<input class="payment-checkbox" type="checkbox" name="paymt" data-name="switch" value="credit" id="paymt" style="margin-right:5px"
@if((isset($ShopData['total_price']) && ($ShopData['total_price'] ?? null) <= ($Userinfo['user']['credit'] ?? null))) checked @endif > 使用余额支付
<span class="mr-1" style="margin-left: 35px;">
<img width="20" src="@themeAsset('assets/img/gold.svg')" alt="">
</span>
{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['credit'] ?? null) ?? null)) }}</div>

@endif

@if(!empty($client['is_open_credit_limit']) && ($client['credit_limit_balance'] ?? null) >= ($ShopData['total_price'] ?? null) && $is_open_shd_credit_limit)
<div class="checkboxDiv">
<input class="payment-checkbox" type="checkbox" name="paymt" data-name="switch" value="credit_limit" id="paymt" style="margin-right:5px;"> 使用信用额支付
<span class="mr-1" style="margin-left: 35px;padding-bottom:5px;">
<img width="20" src="@themeAsset('assets/img/CreditCard.png')" alt="">
</span>
{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($client['credit_limit_balance'] ?? null) ?? null)) }}</div>
@endif
</div>

<div class="row">
@foreach((($ShopData['gateway_list'] ?? null) ?? []) as $list)
<div class="col-sm-3 addfunds">

<div class="addfunds-payment @if(($list['name'] ?? null)==($ShopData['default_gateway'] ?? null))active<?php ?>@endif"
data-payment="{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}" title="" data-toggle="tooltip" data-placement="bottom"
data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}">
<input type="radio" name="payment" class="hidden" value="{{ \App\Services\Theme\BladeRenderer::text((($list['name'] ?? null) ?? null)) }}" @if(($list['name'] ?? null)==($ShopData['default_gateway'] ?? null))checked="checked" @endif>
@if(($list['author_url'] ?? null))
<img src="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($list['author_url'] ?? null) ?? null), true)) }}" />
@else
{{ \App\Services\Theme\BladeRenderer::text((($list['title'] ?? null) ?? null)) }}@endif
</div>
</div>
@endforeach
</div>

<p class="mt-5">{{ \App\Services\Theme\BladeRenderer::text((($Lang['discount_code'] ?? null) ?? null)) }}</p>

@if(($ShopData['promo'] ?? null))
<div class="input-group">
{{ \App\Services\Theme\BladeRenderer::text((($ShopData['promo']['promo_desc_str'] ?? null) ?? null)) }}<a href="javascript:;" style="margin-left:20px;" id="removepromo">{{ \App\Services\Theme\BladeRenderer::text((($Lang['remove'] ?? null) ?? null)) }}</a>
</div>
@else
<div class="input-group" id="promo">
<div class="custom-file">
<input style="border-radius:0px;" type="text" class="form-control" name="promo" value="{{ \App\Services\Theme\BladeRenderer::text(($promocode ?? null)) }}" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['discount_code'] ?? null) ?? null)) }}">
</div>
<div class="input-group-append">
<button class="btn btn-primary" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['application'] ?? null) ?? null)) }}</button>
</div>
</div>
@endif
</div>
</div>
</div>


<div class="col-md-4">
<div class="card">
<div class="card-body">
<h5 class="mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['products_purchased'] ?? null) ?? null)) }}</h5>
</div>
<hr class="mb-0 mt-0">
<div class="card-body">
<div style="max-height: 50vh; overflow: auto; padding:0px 20px">
@foreach((($ShopData['cart_products'] ?? null) ?? []) as $cart_val=>$cart)
<address>
<div class="d-flex justify-content-between">
<div style="display:flex;">

<strong>{{ \App\Services\Theme\BladeRenderer::text((($cart['productsname'] ?? null) ?? null)) }}:</strong>
</div>
@if(($cart['allow_qty'] ?? null)==1)
<div class="cart_qty form-inline">
<input type="hidden" name="i" value="{{ \App\Services\Theme\BladeRenderer::text(($cart_val ?? null)) }}">
<input type="number" name="qty" class="number form-control" value="{{ \App\Services\Theme\BladeRenderer::text((($cart['qty'] ?? null) ?? null)) }}" style="width: 70px;height:33.33px">
<button type="button" class="btn btn-sm" style="background: #efefef;" onclick="cartQtyBtn(this)">{{ \App\Services\Theme\BladeRenderer::text((($Lang['to_update'] ?? null) ?? null)) }}</button>
</div>
@endif
<div>
<a href="cart?action=configureproduct&pid={{ \App\Services\Theme\BladeRenderer::text((($cart['productid'] ?? null) ?? null)) }}&i={{ \App\Services\Theme\BladeRenderer::text(($cart_val ?? null)) }}"><i
class="fas fa-pen mr-1"></i></a>
<a href="javascript:;" onclick="removeItem('cart?action=viewcart&statuscart=remove', '{!! \think\View::scriptString((($Lang['delete_item'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Lang['sure_delete'] ?? null) ?? null)) !!}', {i: {{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson(($cart_val ?? null))) }}})">
<i class="fas fa-times-circle"></i>
</a>
</div>
</div>
<div class="goods_info">
<span class="title"><font class="zk"> &gt; </font>{{ \App\Services\Theme\BladeRenderer::text((($cart['conf']['host'] ?? null) ?? null)) }}</span>
@foreach((($cart['conf_child'] ?? null) ?? []) as $son_v)
<div class="info">{{ \App\Services\Theme\BladeRenderer::text((($son_v['name'] ?? null) ?? null)) }}：<font>{{ \App\Services\Theme\BladeRenderer::text((($son_v['sub_name'] ?? null) ?? null)) }}</font></div>
@endforeach

</div>
@foreach((($cart['configoptions'] ?? null) ?? []) as $configoptions_key=>$configoptions_val)
<p class="mb-0">{{ \App\Services\Theme\BladeRenderer::text(($configoptions_key ?? null)) }} : <span class="font-weight-medium">{{ \App\Services\Theme\BladeRenderer::text((($configoptions_val['value'] ?? null) ?? null)) }}</span>
</p>
@endforeach

</address>
@if(($cart['type'] ?? null))
<div class="font-size-16 mt-2 d-flex justify-content-between" style=""><span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['price'] ?? null) ?? null)) }}:</span>
@if(($ShopData['cart_products'] ?? null))
<span style="color:#666">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($cart['product_pricing'] ?? null) ?? null)) }}</span>
@else
0.00
@endif
</div>


<div class="font-size-16 mt-2 d-flex justify-content-between" style="">
@if(($cart['type']['type'] ?? null)== '1')
<span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['customer_discount_price'] ?? null) ?? null)) }}(<span class="discount-num">{{ \App\Services\Theme\BladeRenderer::text((($cart['type']['bates'] ?? null) ?? null)) }}</span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['fracture'] ?? null) ?? null)) }}):
</span>
@elseif(($cart['type']['type'] ?? null)== '2')
<span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['customer_discount_province'] ?? null) ?? null)) }}<span class="discount-num">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($cart['type']['bates'] ?? null) ?? null)) }}):</span>
</span>
@endif

<span style="color:#666">-{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($cart['saleproducts'] ?? null) ?? null)) }}</span>
</div>
@endif
<div class="font-size-16 mt-2 d-flex justify-content-between"><span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($Lang['subtotal'] ?? null) ?? null)) }}:</span>
@if(($ShopData['cart_products'] ?? null))
@if(($cart['type'] ?? null))
<span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}<strong
class="font-size-18">{{ \App\Services\Theme\BladeRenderer::text((bcmul(($cart['_sale_price'] ?? null),($cart['qty'] ?? null),2) ?? null)) }}</strong></span>
@else
<span style="font-size: 12px;">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}<strong
class="font-size-18">{{ \App\Services\Theme\BladeRenderer::text((bcmul(($cart['product_pricing'] ?? null),($cart['qty'] ?? null),2) ?? null)) }}</strong></span>
@endif
@else
0.00
@endif
</div>
<!-- 优惠码 -->
<!-- <div class="font-size-16 mt-2 d-flex justify-content-between" style="padding-bottom: 10px;margin-bottom: 20px;border-bottom: #ddd 1px solid;">
<span style="font-size: 12px;">优惠：</span>

<span class="font-size-18">-$120</span>
</div> -->
@endforeach

</div>
<hr style="border-top: 13px solid #F8F8FB;" />
<div class="font-size-16 mt-2 d-flex justify-content-between mobile-hide" style="padding:0px 20px">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['total'] ?? null) ?? null)) }}:</span>
@if(($ShopData['cart_products'] ?? null))
<span style="color:#999999; font-size:12px">共<span class="len-num">{{ \App\Services\Theme\BladeRenderer::text((count(($ShopData['cart_products'] ?? null)) ?? null)) }}</span>件<strong
class="font-size-18 text-primary" style="margin-left: 10px;">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}<span class="price-num">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['total_price'] ?? null) ?? null)) }}</span></strong></span>
@else
0.00
@endif
</div>
<div class="d-print-none mobile-hide">
<div class="payDiv">
<div class="custom-control custom-checkboxalign-items-end mr-2">
<input type="checkbox" class="custom-control-input" id="terms" name="terms" value="1" required>
<label class="custom-control-label" for="terms">{{ \App\Services\Theme\BladeRenderer::text((($Lang['agree'] ?? null) ?? null)) }}<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" target="blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}</a></label>
<!-- <div class="invalid-feedback">你在提交之前必须同意。</div> -->

<!-- <input type="checkbox" class="custom-control-input" id="terms" name="terms" value="1">
<label class="custom-control-label" for="terms">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['agree'] ?? null) ?? null)) }}<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" target="blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}</a>
</label>-->
</div>
<div class="text-sm-right mt-2">
<button class="btn btn-primary w-100 submit-btn" type="submit" @if(!($ShopData['cart_products'] ?? null))disabled<?php ?>@endif><i
class="mdi mdi-truck-fast mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['check_out_now'] ?? null) ?? null)) }}</button>
</div>
</div>
<!-- <div class="text-sm-right mt-2 deleteBtn">
<button class="btn btn-danger w-100" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['delete'] ?? null) ?? null)) }}</button>
</div> -->

</div>

</div>

</div>
</div>
<!-- 移动端底部价格展示 -->
<div class="mobile-bottom-total">
<div class="font-size-16 mt-2 d-flex justify-content-between" style="padding:0px 20px">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['total'] ?? null) ?? null)) }}:</span>
@if(($ShopData['cart_products'] ?? null))
<span style="color:#999999; font-size:12px">共<span class="len-num">{{ \App\Services\Theme\BladeRenderer::text((count(($ShopData['cart_products'] ?? null)) ?? null)) }}</span>件<strong
class="font-size-18 text-primary" style="margin-left: 10px;">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['currency']['prefix'] ?? null) ?? null)) }}<span class="price-num">{{ \App\Services\Theme\BladeRenderer::text((($ShopData['total_price'] ?? null) ?? null)) }}</span></strong></span>
@else
0.00
@endif
</div>
<div class="d-print-none">
<div class="payDiv mobile-flex">
<div class="custom-control custom-checkboxalign-items-end mr-2">
<input type="checkbox" class="custom-control-input"id="terms" name="terms" value="1" required>
<label class="custom-control-label" for="terms">{{ \App\Services\Theme\BladeRenderer::text((($Lang['agree'] ?? null) ?? null)) }}<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" target="blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}</a></label>
<!-- <div class="invalid-feedback">你在提交之前必须同意。</div> -->

<!-- <input type="checkbox" class="custom-control-input" id="terms" name="terms" value="1">
<label class="custom-control-label" for="terms">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['agree'] ?? null) ?? null)) }}<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_tos_url'] ?? null) ?? null), false)) }}" target="blank">{{ \App\Services\Theme\BladeRenderer::text((($Lang['terms_service'] ?? null) ?? null)) }}</a>
</label>-->
</div>
<div class="text-sm-right mt-2">
<button class="btn btn-primary w-100" type="submit" @if(!($ShopData['cart_products'] ?? null))disabled<?php ?>@endif><i
class="mdi mdi-truck-fast mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['check_out_now'] ?? null) ?? null)) }}</button>
</div>
</div>
<!-- <div class="text-sm-right mt-2 deleteBtn">
<button class="btn btn-danger w-100" type="button">{{ \App\Services\Theme\BladeRenderer::text((($Lang['delete'] ?? null) ?? null)) }}</button>
</div> -->
</div>
</div>
</div>
</form>


<script>
$(function() {
if(navigator.userAgent.match(/mobile/i)) {
$('.mobile-bottom-total').show()
$('.mobile-hide').remove()
}else{
$('.mobile-bottom-total').remove()
}
})
</script>
<!-- 删除确认 -->
<div class="modal fade" id="customModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="customTitle">{{ \App\Services\Theme\BladeRenderer::text((($Lang['prompt'] ?? null) ?? null)) }}</h5>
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
</div>

<style>
.list-inline-item .icon {
width: 2rem;
height: 2rem;
}

.social-list-item {
border: none;
}
</style>



<style>
.checkboxDiv{
width: 50%;
border-radius: 0.25rem;
height: 40px;
display: flex;
align-items: center;
padding-left:10px;
border: 1px solid #fff;
}
.checkboxSelect{
border-color:#007bfc;
}
@media screen and (max-width: 755px) {
.checkboxDiv {
width: 100% !important;
}
.checkDiv{
display:block !important;
}
}
.payType {
cursor: pointer;
}

.payType.active,
.payType:hover {
border-color: #2948df !important;
}

.new-user {
display: none;
}

.fas {
cursor: pointer;
}

.number {
width: 50px;
}

.remarksInput::-webkit-input-placeholder{
color: #CACACA;
}
</style>

<script>
function init_tpl()
{
var checkbox = $('.payment-checkbox');
checkbox.map(function (k, v) {
if($(v).prop('checked'))
{
// 移除支付方式选中
$(".addfunds-payment").removeClass("active").find(".hidden").removeAttr("checked")
}
})
}
init_tpl();
</script>