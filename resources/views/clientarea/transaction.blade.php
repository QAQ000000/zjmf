<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script>
$(function () {
var action = '{!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}'
$('#accountsRecordSel').val(action == 'credit_record' ? 'credit_record' : (action == 'credit_limit' ? 'credit_limit' : 'accounts_record'))
// $('input[name="expenseRecord"]').on('change', function () {
// location.href = 'transaction?action=' + $("input[name='expenseRecord']:checked").val()
// })
$('#accountsRecordSel').on('change', function () {
location.href = 'transaction?action=' + $('#accountsRecordSel').val()
});

// 排序
var action = '{!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = 'transaction?action=' + (action || 'accounts_record') + '&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
//排序样式
changeStyle()
function changeStyle() {
$('.bg-light th.pointer').children().children().css('color','rgba(0, 0, 0, 0.1)')
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
let orderby = '{!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}'
let index,
n
if(orderby === 'id') {
n = 0
} else if(orderby === 'invoice_id' || orderby === 'num') {
n = 1
} else if(orderby === 'amount_in'|| orderby === 'amount_out' || orderby === 'create_time'){
n = 2
} else if(orderby === 'transaction_time' || orderby === 'pay_time') {
n = 3
} else if(orderby === 'trans_id') {
n = 4
}
if (sort === 'desc') {
index = 1 + 2 * n
} else if(sort === 'asc'){
index = 0 + 2 * n
}
$('.bg-light th.pointer').children().children().eq(index).css('color','rgba(0, 0, 0, 0.8)')
}
})
</script>
<div class="card">
<div class="card-body">

<div class="table-container">
<ul class="nav nav-tabs" role="tablist">
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($Think['get']['action'] ?? null)=='accounts_record' or ($Think['get']['action'] ?? null)=='credit_record' or ($Think['get']['action'] ?? null)=='credit_limit' or !($Think['get']['action'] ?? null))active<?php ?>@endif"
href="transaction?action=accounts_record&sort={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['sort'] ?? null) ?? null)) }}&orderby={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['orderby'] ?? null) ?? null)) }}&page={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['page'] ?? null) ?? null)) }}&limit={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['limit'] ?? null) ?? null)) }}"
role="tab">{{ \App\Services\Theme\BladeRenderer::text((($Lang['records_of_consumption'] ?? null) ?? null)) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($Think['get']['action'] ?? null)=='recharge_record')active<?php ?>@endif"
href="transaction?action=recharge_record&sort={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['sort'] ?? null) ?? null)) }}&orderby={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['orderby'] ?? null) ?? null)) }}&page={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['page'] ?? null) ?? null)) }}&limit={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['limit'] ?? null) ?? null)) }}"
role="tab">{{ \App\Services\Theme\BladeRenderer::text((($Lang['recharge_record'] ?? null) ?? null)) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($Think['get']['action'] ?? null)=='refund_record')active<?php ?>@endif"
href="transaction?action=refund_record&sort={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['sort'] ?? null) ?? null)) }}&orderby={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['orderby'] ?? null) ?? null)) }}&page={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['page'] ?? null) ?? null)) }}&limit={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['limit'] ?? null) ?? null)) }}"
role="tab">{{ \App\Services\Theme\BladeRenderer::text((($Lang['refund_record'] ?? null) ?? null)) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($Think['get']['action'] ?? null)=='withdraw_record')active<?php ?>@endif"
href="transaction?action=withdraw_record&sort={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['sort'] ?? null) ?? null)) }}&orderby={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['orderby'] ?? null) ?? null)) }}&page={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['page'] ?? null) ?? null)) }}&limit={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['limit'] ?? null) ?? null)) }}"
role="tab">{{ \App\Services\Theme\BladeRenderer::text((($Lang['withdrawal_record'] ?? null) ?? null)) }}</a>
</li>

</ul>
<div class="table-header">
<div class="table-filter">

</div>
<div class="table-search d-flex justify-content-end">
@if(($Think['get']['action'] ?? null)=='accounts_record' || ($Think['get']['action'] ?? null)=='credit_record' || ($Think['get']['action'] ?? null)=='credit_limit' || !($Think['get']['action'] ?? null))
<select class="selectpicker mt-2" id="accountsRecordSel" name="accountsRecordSel" data-style="btn-default" style="width: 150px">
<option value="accounts_record">{{ \App\Services\Theme\BladeRenderer::text((($Lang['transaction_flow'] ?? null) ?? null)) }}</option>
<option value="credit_record">{{ \App\Services\Theme\BladeRenderer::text((($Lang['balance'] ?? null) ?? null)) }}</option>
@if(($Userinfo['user']['is_open_credit_limit'] ?? null)==1)
<option value="credit_limit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['credit_amount'] ?? null) ?? null)) }}</option>
@endif
</select>
@endif
</div>
</div>

<div class="table-responsive">
@if(($Think['get']['action'] ?? null)=='accounts_record' or !($Think['get']['action'] ?? null))
@include('clientarea.transaction.accounts_record', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Think['get']['action'] ?? null)=='credit_record')
@include('clientarea.transaction.credit_record', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Think['get']['action'] ?? null)=='credit_limit')
@include('clientarea.transaction.credit_limit', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Think['get']['action'] ?? null)=='recharge_record')
@include('clientarea.transaction.recharge_record', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Think['get']['action'] ?? null)=='refund_record')
@include('clientarea.transaction.refund_record', ['themeAutoInclude' => false, '__includeAttrs' => []])
@elseif(($Think['get']['action'] ?? null)=='withdraw_record')
@include('clientarea.transaction.withdraw_record', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif
</div>
<!-- 表单底部调用开始 -->
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'url' => 'transaction',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.tablefooter', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
</div>
</div>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
