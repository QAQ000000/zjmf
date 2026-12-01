@include('clientarea.includes.tablestyle')

@include('clientarea.includes.deleteConfirm')
<style>
body{margin:0;} .table-responsive {
min-height: 385px;
}

.table-container .table td, .table-container .table thead th{padding: .75rem;} .table td, .table thead th, .box_nowrap {
white-space: nowrap;
}

.table tr {
border-bottom: 1px solid #333;
}

.table {
width: 100%;
margin-bottom: 1rem;
color: #495057;
}

.bg-light {
background-color: #eff2f7 !important;
}

.table thead th {
vertical-align: bottom;
border-bottom: 2px solid #eff2f7;
}

button {
display: inline-block;
line-height: 1;
white-space: nowrap;
cursor: pointer;
background: #fff;
border: 1px solid #dcdfe6;
color: #606266;
-webkit-appearance: none;
text-align: center;
box-sizing: border-box;
outline: none;
margin: 0;
transition: .1s;
font-weight: 500;
-moz-user-select: none;
-webkit-user-select: none;
-ms-user-select: none;
padding: 5px 10px;
font-size: 12px;
border-radius: 3px;
}

.table-pageinfo {
text-align: right;
padding-right: 60px;
}
</style>
<div>转出列表</div>
<div class="table-container">
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col>
<col>
<col>
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>

<th class="pointer" prop="id">
<span>商品</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
  </span>
</th>
<th class="pointer" prop="type">
<span>交易方</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
  </span>
</th>
<th class="pointer" prop="subtotal">
<span>费用</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
  </span>
</th>
<th class="pointer" prop="paid_time">
<span>类型</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
  </span>
</th>
<th class="pointer" prop="due_time">
<span>状态</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
  </span>
</th>
<th width="180px">操作</th>
</tr>
</thead>
<tbody>
@if(!empty($product_divert))
@foreach(($product_divert ?? []) as $pro)
<tr>
<td>{{ (($pro['product_name'] ?? null) ?? null) }} {{ (($pro['product_domain'] ?? null) ?? null) }} {{ (($pro['product_ip'] ?? null) ?? null) }}</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
{{ (($pro['pull_username'] ?? null) ?? null) }}@else()
{{ (($pro['push_username'] ?? null) ?? null) }}@endif()
</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
￥{{ (($pro['push_cost'] ?? null) ?? null) }}元
@else()
￥{{ (($pro['pull_cost'] ?? null) ?? null) }}元
@endif()
</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
转出
@else()
转入
@endif()
</td>
<td>{{ (($pro['status'] ?? null) ?? null) }}</td>
@if(($pro['push_userid'] ?? null) == $user_now)
<td>
@if(($pro['push_pay_status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\ThemeOutput::json((($pro['push_invoice_id'] ?? null) ?? null)) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ (($Lang['payment'] ?? null) ?? null) }}</a>
<a href="/product_divert/pushrefuse?id={{ (($pro['id'] ?? null) ?? null) }}" class="text-primary mr-2"><i class="fas fa-check-circle"></i> 取消</a>
@elseif(($pro['push_invoice_id'] ?? null) > 0)
<a href="/viewbilling?id={{ (($pro['push_invoice_id'] ?? null) ?? null) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ (($Lang['see'] ?? null) ?? null) }}</a>
@endif()
</td>
@else()
<td>
@if(empty($pro['pull_invoice_id']) && ($pro['push_pay_status'] ?? null) == 'Paid' && ($pro['status'] ?? null) == '待接收')
<a href="/product_divert/pullserver?id={{ (($pro['id'] ?? null) ?? null) }}" class="text-success mr-2"><i class="fas fa-eye"></i> 操作</a>
@elseif(($pro['pull_pay_status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\ThemeOutput::json((($pro['pull_invoice_id'] ?? null) ?? null)) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ (($Lang['payment'] ?? null) ?? null) }}</a>
<a href="/product_divert/pullrefuse?id={{ (($pro['id'] ?? null) ?? null) }}" class="text-primary mr-2"><i class="fas fa-check-circle"></i> 拒绝</a>
@elseif(($pro['pull_invoice_id'] ?? null) > 0)
<a href="/viewbilling?id={{ (($pro['pull_invoice_id'] ?? null) ?? null) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ (($Lang['see'] ?? null) ?? null) }}</a>
@if(($pro['pull_pay_status'] ?? null) == 'Paid' && ($pro['status'] ?? null) == '待接收')
<a href="/product_divert/verificationResult?id={{ (($pro['id'] ?? null) ?? null) }}" class="text-success mr-2"><i class="fas fa-eye"></i> 手动验证</a>
@endif()
@endif()
</td>
@endif()
</tr>
@endforeach()
@else()
<tr>
<td colspan="8">
<div class="no-data">没有任何内容</div>
</td>
</tr>
@endif()
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools ">
<!-- <button class="btn btn-primary mr-1 " id="readBtn" type="submit">{{ (($Lang['consolidated_payment'] ?? null) ?? null) }}</button>
<span id="pay-combine">{{ (($Lang['you_have'] ?? null) ?? null) }}{{ ($Count ?? null) }}{{ (($Lang['paid_total'] ?? null) ?? null) }}{{ ($Total_money ?? null) }}{{ (($Lang['element'] ?? null) ?? null) }}<span> -->
</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>共 0 条</span>
<span class="mx-2">
每页
<select name="" id="limitSel">
  <option value="10" @if($Limit==10)selected{{ '' }}@endif()>10</option>
  <option value="15" @if($Limit==15)selected{{ '' }}@endif()>15</option>
  <option value="20" @if($Limit==20)selected{{ '' }}@endif()>20</option>
  <option value="50" @if($Limit==50)selected{{ '' }}@endif()>50</option>
  <option value="100" @if($Limit==100)selected{{ '' }}@endif()>100</option>
</select>
条
  </span>
</div>
<ul class="pagination pagination-sm">
{{ ($Pages ?? null) }}</ul>
</div>
</div>
</div>

@include('clientarea.includes.paymodal')


<script>
var _url = '';
var status = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['status'] ?? null) ?? null)) !!}'
// 排序
$('.bg-light .pointer').on('click', function () {
var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
location.href = '/billing?status={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['status'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
// 状态筛选
$('#statusSel').on('change', function () {
location.href = "/billing?status=" + $('#statusSel').val() + "&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}"
});
// 每页数量选择改变
$('#limitSel').on('change', function () {
location.href = '/billing?keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()

})
</script>
<script src="@themeAsset('assets/js/billing.js')"></script>