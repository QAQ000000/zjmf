@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@include('clientarea.includes.tablestyle')
<script>
$(function () {
var action = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['action'] ?? null) ?? null)) !!}'
$('#accountsRecordSel').val(action == 'credit_record' ? 'credit_record' : (action == 'credit_limit' ? 'credit_limit' : 'accounts_record'))
// $('input[name="expenseRecord"]').on('change', function () {
// location.href = 'transaction?action=' + $("input[name='expenseRecord']:checked").val()
// })
$('#accountsRecordSel').on('change', function () {
location.href = 'transaction?action=' + $('#accountsRecordSel').val()
});

// 排序
var action = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['action'] ?? null) ?? null)) !!}'
$('.bg-light th').on('click', function () {
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
location.href = 'transaction?action=' + (action || 'accounts_record') + '&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
//排序样式
changeStyle()
function changeStyle() {
$('.bg-light th.pointer').children().children().css('color','rgba(0, 0, 0, 0.1)')
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
let orderby = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}'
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
<a class="nav-link @if(($themeQuery['action'] ?? null)=='accounts_record' or ($themeQuery['action'] ?? null)=='credit_record' or ($themeQuery['action'] ?? null)=='credit_limit' or !($themeQuery['action'] ?? null))active{{ '' }}@endif()"
href="transaction?action=accounts_record&sort={{ (($themeQuery['sort'] ?? null) ?? null) }}&orderby={{ (($themeQuery['orderby'] ?? null) ?? null) }}&page={{ (($themeQuery['page'] ?? null) ?? null) }}&limit={{ (($themeQuery['limit'] ?? null) ?? null) }}"
role="tab">{{ (($Lang['records_of_consumption'] ?? null) ?? null) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($themeQuery['action'] ?? null)=='recharge_record')active{{ '' }}@endif()"
href="transaction?action=recharge_record&sort={{ (($themeQuery['sort'] ?? null) ?? null) }}&orderby={{ (($themeQuery['orderby'] ?? null) ?? null) }}&page={{ (($themeQuery['page'] ?? null) ?? null) }}&limit={{ (($themeQuery['limit'] ?? null) ?? null) }}"
role="tab">{{ (($Lang['recharge_record'] ?? null) ?? null) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($themeQuery['action'] ?? null)=='refund_record')active{{ '' }}@endif()"
href="transaction?action=refund_record&sort={{ (($themeQuery['sort'] ?? null) ?? null) }}&orderby={{ (($themeQuery['orderby'] ?? null) ?? null) }}&page={{ (($themeQuery['page'] ?? null) ?? null) }}&limit={{ (($themeQuery['limit'] ?? null) ?? null) }}"
role="tab">{{ (($Lang['refund_record'] ?? null) ?? null) }}</a>
</li>
<li class="nav-item waves-effect waves-light">
<a class="nav-link @if(($themeQuery['action'] ?? null)=='withdraw_record')active{{ '' }}@endif()"
href="transaction?action=withdraw_record&sort={{ (($themeQuery['sort'] ?? null) ?? null) }}&orderby={{ (($themeQuery['orderby'] ?? null) ?? null) }}&page={{ (($themeQuery['page'] ?? null) ?? null) }}&limit={{ (($themeQuery['limit'] ?? null) ?? null) }}"
role="tab">{{ (($Lang['withdrawal_record'] ?? null) ?? null) }}</a>
</li>

</ul>
<div class="table-header">
<div class="table-filter">

</div>
<div class="table-search d-flex justify-content-end">
@if(($themeQuery['action'] ?? null)=='accounts_record' || ($themeQuery['action'] ?? null)=='credit_record' || ($themeQuery['action'] ?? null)=='credit_limit' || !($themeQuery['action'] ?? null))
<select class="selectpicker mt-2" id="accountsRecordSel" name="accountsRecordSel" data-style="btn-default" style="width: 150px">
<option value="accounts_record">{{ (($Lang['transaction_flow'] ?? null) ?? null) }}</option>
<option value="credit_record">{{ (($Lang['balance'] ?? null) ?? null) }}</option>
@if(($Userinfo['user']['is_open_credit_limit'] ?? null)==1)
<option value="credit_limit">{{ (($Lang['credit_amount'] ?? null) ?? null) }}</option>
@endif()
</select>
@endif()
</div>
</div>

<div class="table-responsive">
@if(($themeQuery['action'] ?? null)=='accounts_record' or !($themeQuery['action'] ?? null))
@include('clientarea.transaction.accounts_record')
@elseif(($themeQuery['action'] ?? null)=='credit_record')
@include('clientarea.transaction.credit_record')
@elseif(($themeQuery['action'] ?? null)=='credit_limit')
@include('clientarea.transaction.credit_limit')
@elseif(($themeQuery['action'] ?? null)=='recharge_record')
@include('clientarea.transaction.recharge_record')
@elseif(($themeQuery['action'] ?? null)=='refund_record')
@include('clientarea.transaction.refund_record')
@elseif(($themeQuery['action'] ?? null)=='withdraw_record')
@include('clientarea.transaction.withdraw_record')
@endif()
</div>
<!-- 表单底部调用开始 -->
@include('clientarea.includes.tablefooter', ['url' => 'transaction'])
</div>
</div>
</div>
@endsection
