<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<style>
.ordersummary td {
border:none!important;
padding: 5px!important;
}
.mobile-bottom-total{
display: none;
position: fixed;
width: 100%;
height: 4rem;
text-align: right;
line-height: 4rem;
padding-right: 1.25rem;
background: #FFFFFF;
box-shadow: 0px 0px 10px 0px rgba(0, 0, 0, 0.1);
z-index: 99999;
bottom: 0;
left: 0;
-webkit-overflow-scrolling: auto;
}
.mobile-bottom-total .total {
font-size: 18px;
font-weight: 400;
color: #333333;
margin-right: 0.5rem;
}
.btn.active { 
z-index: 0 !important; 
}
</style>

<table class="table mb-5 mt-2 ordersummary">
<tbody>
<tr>
<td class="color-999 mw-250">{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['product_name'] ?? null) ?? null)) }}:</td>
<td class="text-right">{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['product_price'] ?? null) ?? null)) }}@if(($ConfigureTotal['product_setup_fee'] ?? null)>0)
+{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['product_setup_fee'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['initial_installation_fee'] ?? null) ?? null)) }}@endif
</td>
</tr>
@foreach((($ConfigureTotal['child'] ?? null) ?? []) as $configure)
<tr>
<td class="mw-250">
<span class="color-999">{{ \App\Services\Theme\BladeRenderer::text((($configure['option_name'] ?? null) ?? null)) }}:</span>
@if(($configure['option_type'] ?? null) == '12')
@if(($configure['icon_flag'] ?? null))
<img class='mr-1' src='/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($configure['icon_flag'] ?? null) ?? null)) }}.png' height='15'/>
@endif
@elseif(($configure['option_type'] ?? null) == '5')
@if(($configure['icon_os'] ?? null))
<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\BladeRenderer::text((($configure['icon_os'] ?? null) ?? null)) }}.svg' height='20'/>
@endif
@endif
<span style="word-break: break-all;white-space: normal;">
@if(($configure['qty'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($configure['qty'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($configure['sub_name'] ?? null) ?? null)) }}@endif
</span>
</td>
<td class="text-right">{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($configure['suboption_price'] ?? null) ?? null)) }}@if(($configure['suboption_setup_fee'] ?? null) > 0) + {{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($configure['suboption_setup_fee'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['initial_installation_fee'] ?? null) ?? null)) }}@endif</td>
</tr>
@endforeach

<tr>
<td class="pr-0">
<hr class="my-2">
</td>
<td class="pl-0">
<hr class="my-2">
</td>
</tr>
<!-- 有折扣时， 才显示总价 -->
@if(($ConfigureTotal['type'] ?? null))
<tr>
<td class="color-999">{{ \App\Services\Theme\BladeRenderer::text((($Lang['price'] ?? null) ?? null)) }}:</td>
<td class="text-dark text-right">
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['total'] ?? null) ?? null)) }}</td>
</tr>
@endif

@if(($ConfigureTotal['type'] ?? null))
<tr>
<td class="color-999">
@if(($ConfigureTotal['type']['type'] ?? null) == '1')
<span class="">{{ \App\Services\Theme\BladeRenderer::text((($Lang['customer_discount_price'] ?? null) ?? null)) }}(<span class="discount-num"></span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['fracture'] ?? null) ?? null)) }}):
</span>
@elseif(($ConfigureTotal['type']['type'] ?? null) == '2')
<span class="">{{ \App\Services\Theme\BladeRenderer::text((($Lang['customer_discount_province'] ?? null) ?? null)) }}<span class="discount-num">{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['type']['bates'] ?? null) ?? null)) }}):</span>
</span>
@endif
</td>
<td class="text-dark text-right">-
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((bcsub(bcsub(($ConfigureTotal['total'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)),($ConfigureTotal['sale_signal_price'] ?? null)) ?? null)) }}</td>
</tr>

@endif

<tr class="mobile-hide">
<td class="color-999">{{ \App\Services\Theme\BladeRenderer::text((($Lang['total_price'] ?? null) ?? null)) }}:</td>
<td class="font-weight-bold text-dark text-right">
@if(!($ConfigureTotal['type'] ?? null))
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((bcadd(($ConfigureTotal['signal_price'] ?? null),($ConfigureTotal['signal_setupfee'] ?? null)) ?? null)) }}@else
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((bcadd(($ConfigureTotal['sale_signal_price'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)) ?? null)) }}@endif
</td>
</tr>
</tbody>
</table>

<div class="text-sm-right mt-4 mt-sm-0 mobile-hide" style="position: absolute;bottom: 20px;right: 20px;">
<button type="button" style="cursor: pointer;" class="btn btn-primary" id="addToCartBtn"><i class="mdi mdi-cart-arrow-right mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_cart'] ?? null) ?? null)) }}</button>
</div>

<!-- 移动端底部价格展示 -->
<div class="mobile-bottom-total">
 <span class="total" style="position: fixed;left: 25px;color: #0064ff">{{ \App\Services\Theme\BladeRenderer::text((($Lang['total_price'] ?? null) ?? null)) }}：@if(!($ConfigureTotal['type'] ?? null))
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((bcadd(($ConfigureTotal['signal_price'] ?? null),($ConfigureTotal['signal_setupfee'] ?? null)) ?? null)) }}@else
{{ \App\Services\Theme\BladeRenderer::text((($ConfigureTotal['currency']['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((bcadd(($ConfigureTotal['sale_signal_price'] ?? null),($ConfigureTotal['sale_setupfee_total'] ?? null)) ?? null)) }}@endif</span>
 <button type="button" style="cursor: pointer;border-radius: 0px;" class="btn btn-primary" id="addToCartBtnTwo"><i class="mdi mdi-cart-arrow-right mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_cart'] ?? null) ?? null)) }}</button>
</div>
<script>
$(function() {
if(navigator.userAgent.match(/mobile/i)) {
$('.mobile-bottom-total').show()
$('.mobile-hide').remove()
}else{
$('.mobile-bottom-total').remove()
}
console.log('2',$(".getPassword"))
console.log('val', $(".getPassword").val())
console.log('showPassword2',showPassword)
// 产品信息
var products = {!! (\think\View::scriptJson($ConfigureTotal) ?? null) !!};
// 订单折扣量
if ('{!! \think\View::scriptString((($ConfigureTotal['type']['type'] ?? null) ?? null)) !!}' == '1') {
if (parseFloat(products.type.bates) % 10 == 0) {
$('.discount-num').text(parseFloat(parseFloat(products.type.bates) / 10))
} else {
$('.discount-num').text(parseFloat(parseFloat(products.type.bates) / 10).toFixed(2))
}
}
if (!!window.ActiveXObject || "ActiveXObject" in window){
console.log('ie');
$('#addToCartBtn,#addToCartBtnTwo').click(function () {
let result = {flag:true}
if(passwordRules != null && showPassword == 1) {
result = checkingPwd1($(".getPassword").val(), passwordRules.num, passwordRules.upper, passwordRules.lower, passwordRules.special)
}
if(result.flag) {
$('#addCartForm').submit()
}
else {
toastr.error($('.is-invalid').parents('.form-group').find('.error-tip').html())
}
// $('#addCartForm').submit()
})
}else{
// console.log('不是ie');
$('#addToCartBtn,#addToCartBtnTwo').click(function () {
let result = {flag:true}
if(passwordRules != null && showPassword == 1) {
result = checkingPwd1($(".getPassword").val(), passwordRules.num, passwordRules.upper, passwordRules.lower, passwordRules.special)
}
if(result.flag) {
$('#addCartForm').submit()
}
else {
toastr.error($('.is-invalid').parents('.form-group').find('.error-tip').html())
}
// $('#addCartForm').submit()
 })
// 加入购物车 提交按钮
// $(document).on('click', '#addToCartBtn', function () {
// if($(this).data("disabled")) return false;
// var InpCheck = $( "input[name^='customfield']")
// var textareaCheck = $( "textarea[name^='customfield']")
// if (checkListFormVerify([...InpCheck, ...textareaCheck])){
// var position = $(".is-invalid:first").offset();
// scrolltop = position.top-70;
// $("html,body").animate({scrollTop:scrolltop}, 1000);
// return false;
// }
// $(this).prepend('<i class="bx bx-loader bx-spin font-size-16 align-middle mr-2"></i>')
// $(this).data("disabled",true);
// // debugger
// $('#addCartForm').submit()
// })
}
})
</script>