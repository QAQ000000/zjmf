<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])

@include('clientarea.includes.deleteConfirm', ['themeAutoInclude' => false, '__includeAttrs' => []])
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
<td>{{ \App\Services\Theme\BladeRenderer::text((($pro['product_name'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($pro['product_domain'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($pro['product_ip'] ?? null) ?? null)) }}</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
{{ \App\Services\Theme\BladeRenderer::text((($pro['pull_username'] ?? null) ?? null)) }}@else
{{ \App\Services\Theme\BladeRenderer::text((($pro['push_username'] ?? null) ?? null)) }}@endif
</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
￥{{ \App\Services\Theme\BladeRenderer::text((($pro['push_cost'] ?? null) ?? null)) }}元
@else
￥{{ \App\Services\Theme\BladeRenderer::text((($pro['pull_cost'] ?? null) ?? null)) }}元
@endif
</td>
<td>@if(($pro['push_userid'] ?? null) == $user_now)
转出
@else
转入
@endif
</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($pro['status'] ?? null) ?? null)) }}</td>
@if(($pro['push_userid'] ?? null) == $user_now)
<td>
@if(($pro['push_pay_status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($pro['push_invoice_id'] ?? null) ?? null))) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['payment'] ?? null) ?? null)) }}</a>
<a href="/product_divert/pushrefuse?id={{ \App\Services\Theme\BladeRenderer::text((($pro['id'] ?? null) ?? null)) }}" class="text-primary mr-2"><i class="fas fa-check-circle"></i> 取消</a>
@elseif(($pro['push_invoice_id'] ?? null) > 0)
<a href="/viewbilling?id={{ \App\Services\Theme\BladeRenderer::text((($pro['push_invoice_id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['see'] ?? null) ?? null)) }}</a>
@endif
</td>
@else
<td>
@if(empty($pro['pull_invoice_id']) && ($pro['push_pay_status'] ?? null) == 'Paid' && ($pro['status'] ?? null) == '待接收')
<a href="/product_divert/pullserver?id={{ \App\Services\Theme\BladeRenderer::text((($pro['id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i> 操作</a>
@elseif(($pro['pull_pay_status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($pro['pull_invoice_id'] ?? null) ?? null))) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['payment'] ?? null) ?? null)) }}</a>
<a href="/product_divert/pullrefuse?id={{ \App\Services\Theme\BladeRenderer::text((($pro['id'] ?? null) ?? null)) }}" class="text-primary mr-2"><i class="fas fa-check-circle"></i> 拒绝</a>
@elseif(($pro['pull_invoice_id'] ?? null) > 0)
<a href="/viewbilling?id={{ \App\Services\Theme\BladeRenderer::text((($pro['pull_invoice_id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['see'] ?? null) ?? null)) }}</a>
@if(($pro['pull_pay_status'] ?? null) == 'Paid' && ($pro['status'] ?? null) == '待接收')
<a href="/product_divert/verificationResult?id={{ \App\Services\Theme\BladeRenderer::text((($pro['id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i> 手动验证</a>
@endif
@endif
</td>
@endif
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">没有任何内容</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools ">
<!-- <button class="btn btn-primary mr-1 " id="readBtn" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['consolidated_payment'] ?? null) ?? null)) }}</button>
<span id="pay-combine">{{ \App\Services\Theme\BladeRenderer::text((($Lang['you_have'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($Count ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['paid_total'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($Total_money ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['element'] ?? null) ?? null)) }}<span> -->
</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<span>共 0 条</span>
<span class="mx-2">
每页
<select name="" id="limitSel">
  <option value="10" @if($Limit==10)selected<?php ?>@endif>10</option>
  <option value="15" @if($Limit==15)selected<?php ?>@endif>15</option>
  <option value="20" @if($Limit==20)selected<?php ?>@endif>20</option>
  <option value="50" @if($Limit==50)selected<?php ?>@endif>50</option>
  <option value="100" @if($Limit==100)selected<?php ?>@endif>100</option>
</select>
条
  </span>
</div>
<ul class="pagination pagination-sm">
{{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
</div>
</div>
</div>

@include('clientarea.includes.paymodal', ['themeAutoInclude' => false, '__includeAttrs' => []])


<script>
var _url = '';
var status = '{!! \think\View::scriptString((($Think['get']['status'] ?? null) ?? null)) !!}'
// 排序
$('.bg-light .pointer').on('click', function () {
var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
location.href = '/billing?status={!! \think\View::scriptString((($Think['get']['status'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
// 状态筛选
$('#statusSel').on('change', function () {
location.href = "/billing?status=" + $('#statusSel').val() + "&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}"
});
// 每页数量选择改变
$('#limitSel').on('change', function () {
location.href = '/billing?keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()

})
</script>
<script src="@themeAsset('assets/js/billing.js')"></script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
