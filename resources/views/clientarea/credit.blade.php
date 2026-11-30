<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<script src="@themeAsset('assets/libs/echarts/echarts.min.js')"></script>
@include('clientarea.includes.tablestyle', ['themeAutoInclude' => false, '__includeAttrs' => []])
<style>
  .height_edu{
  height: 120px;
  border-radius: 6px;
  }
  .fontws{
font-weight: bold;
  }
  .befoestl{position: relative;}
  .befoestl::before{
content: "";
position: absolute;
width: 8px;
height: 54px;
background-color: rgba(255,255,255,.1);
left: 16px;
-webkit-transform: rotate(32deg);
transform: rotate(32deg);
top: -5px;
-webkit-transition: all .4s;
transition: all .4s;
  }
  .fontws div i{
display: block;
width: 5px;
height: 5px;
margin-top: 6px;
border-radius: 50%;
margin-right: 15px;
  }
  
@media screen and (max-width:  1700px) {
  .xianys{
  height: auto;
  }
}
@media screen and (max-width:  992px) {
.marg_il{
  margin-bottom: 10px;
}
}

.prepayment{
  display: inline-block;
  min-width: 59px;
  height: 20px;
  line-height: 16px;
  border: 1px solid #6064FF;
  border-radius: 100px;
  font-size: 12px;
  font-weight: 400;
  color: #6064FF;
  text-align: center;
  cursor: pointer;
  margin-left: 5px;
}

</style>
<script>
  $(function () {
var percentNum = `{!! \think\View::scriptString((($Credit['credit_limit_used_percent'] ?? null) ?? null)) !!}`
var myChart = echarts.init(document.getElementById("MyCharts"));
var placeHolderStyle = {
normal: {
label: {
show: false
},
labelLine: {
show: false
},
color: "rgba(0,0,0,0)",
borderWidth: 0
},
emphasis: {
color: "rgba(0,0,0,0)",
borderWidth: 0
}
};


var dataStyle = {
normal: {
formatter: '已用'+'{c}%',
position: 'center',
show: true,
textStyle: {
fontSize: '12',
fontWeight: 'normal',
color: '#34374E'
}
}
};


option = {
title: [{
left: 'center',
top: 'center',
textAlign: 'center',
textStyle: {
fontWeight: 'normal',
fontSize: '12',
color: '#AAAFC8',
textAlign: 'center',
},
}],

//第一个图表
series: [{
type: 'pie',
hoverAnimation: false, //鼠标经过的特效
radius: ['85%', '100%'],
center: ['48%', '50%'],
startAngle: 225,
labelLine: {
normal: {
show: false
}
},
label: {
normal: {
position: 'center'
}
},
data: [{
value: 100,
itemStyle: {
normal: {
color: '#E1E8EE'
}
},
}, {
value: 35,
itemStyle: placeHolderStyle,
},

]
},
//上层环形配置
{

type: 'pie',
hoverAnimation: false, //鼠标经过的特效
radius: ['85%', '100%'],
center: ['48%', '50%'],
startAngle: 225,
labelLine: {
normal: {
show: false
}
},
label: {
normal: {
position: 'center'
}
},
data: [{
value: percentNum,
itemStyle: {
normal: {
color: '#556ee6'
}
},
label: dataStyle,
}, {
value: 35,
itemStyle: placeHolderStyle,
},

]
},


]
};
myChart.setOption(option, true);

  })

</script>
<div class="card">  
<div class="card-body">
<div class="row">
  <div class="col-lg-4 col-md-12">
 <div class="clearfix height_edu shadow p-3 mb-5 bg-white rounded xianys">
<div class="float-left">
  <div style="width: 200px;height: 100px;" id="MyCharts"></div>
</div>
<div class="float-left fontws">
<div class="clearfix mt-2"><i class="float-left bg-light"></i> 剩余可用额度：<span>{{ \App\Services\Theme\BladeRenderer::text((($Credit['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['credit_limit_balance'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['suffix'] ?? null) ?? null)) }}</span></div>
<div class="clearfix mt-2"><i class="float-left bg-primary"></i>已&nbsp;&nbsp;用&nbsp;&nbsp;额&nbsp;&nbsp;&nbsp;度：<span>{{ \App\Services\Theme\BladeRenderer::text((($Credit['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['credit_limit_used'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['suffix'] ?? null) ?? null)) }}</span></div>
<div class="clearfix mt-2"><i class="float-left bg-light"></i>总&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;额&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;度：<span>{{ \App\Services\Theme\BladeRenderer::text((($Credit['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['credit_limit'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['suffix'] ?? null) ?? null)) }}</span></div>
</div>
 </div>
  </div>
  <div class="col-lg-4 col-md-6 marg_il"> 
<div class="d-flex justify-content-between bg-light height_edu">
  <div class="px-3 py-3" style="width: 100%;">
<div class="float-left pt-2">
  <div class="fontws">{{ \App\Services\Theme\BladeRenderer::text((($Lang['bill_this_month'] ?? null) ?? null)) }}</div>
  <div class="mt-2">
@if(($Credit['this_month_bill']['status'] ?? null) == 'Paid')
-
@else
<span class="fontws font-size-14">
{{ \App\Services\Theme\BladeRenderer::text((($Credit['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((isset($Credit['this_month_bill']['subtotal']) ? ($Credit['this_month_bill']['subtotal'] ?? null) : '0.00' ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['suffix'] ?? null) ?? null)) }}</span>
<span class="badge badge-warning">{{ \App\Services\Theme\BladeRenderer::text((($Lang['to_repaid'] ?? null) ?? null)) }}</span>
@endif
  </div>
   <!--   <div class="fontws mt-2 text-primary">{{ \App\Services\Theme\BladeRenderer::text((($Credit['username'] ?? null) ?? null)) }}</div>-->
</div>
<div class="float-right pt-3">
<div class="avatar-sm rounded-circle bg-primary align-self-center befoestl">
  <span class="avatar-title rounded-circle bg-primary"><i class="bx bx-file font-size-24"></i></span>
</div>
</div>

  </div>
  <div></div>
</div>
  </div>
  <div class="col-lg-4 col-md-6 marg_il">
<div class="d-flex justify-content-between bg-light height_edu">
  <div class="px-3 py-3" style="width: 100%;">
<div class="float-left pt-2">
  <div class="fontws">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_settled'] ?? null) ?? null)) }}<a  href="javascript: prepayment();">
  <span class="prepayment">{{ \App\Services\Theme\BladeRenderer::text((($Lang['prepayment'] ?? null) ?? null)) }}</span>
</a>
  </div>
  <div class="fontws mt-2 font-size-14">{{ \App\Services\Theme\BladeRenderer::text((($Credit['prefix'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['amount_to_be_settled'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Credit['suffix'] ?? null) ?? null)) }}</div>
  <div class="mt-2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['next_month'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($Credit['bill_generation_date'] ?? null) ?? null)) }}日</div>
</div>
<div class="float-right pt-3">
  <div class="avatar-sm rounded-circle bg-primary align-self-center befoestl">
<span class="avatar-title rounded-circle bg-primary"><i class="bx bx-yen font-size-24"></i></span>
  </div>
</div>

  </div>
  <div></div>
</div>
  </div>
</div>

<h4 class="mt-1">{{ \App\Services\Theme\BladeRenderer::text((($Lang['credit_bill'] ?? null) ?? null)) }}</h4>
<div class="table-container">
<div class="table-header">
<div class="table-filter">

</div>
<div class="table-search d-flex justify-content-end">

</div>
</div>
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
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['credit_id'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="type">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_money'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['generation_date'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['expected_date_bill'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['payment_method'] ?? null) ?? null)) }}</span>
</th>
<th class="pointer" prop="status">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['state'] ?? null) ?? null)) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i> 
</span>
</th>
<th width="180px">{{ \App\Services\Theme\BladeRenderer::text((($Lang['operating'] ?? null) ?? null)) }}</th>
</tr>
</thead>
<tbody>
@if($Invoices)
@foreach(($Invoices ?? []) as $index => $item)
<tr>
<td><a href="creditdetail?id={{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}"><span class="badge badge-light">#{{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}</span></a></td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['subtotal'] ?? null) ?? null)) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d", is_numeric((($item['create_time'] ?? null) ?? null)) ? (int)(($item['create_time'] ?? null) ?? null) : (int)strtotime((string)(($item['create_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d", is_numeric((($item['due_time'] ?? null) ?? null)) ? (int)(($item['due_time'] ?? null) ?? null) : (int)strtotime((string)(($item['due_time'] ?? null) ?? null)))) }}</td>
<td>{{ \App\Services\Theme\BladeRenderer::text((($item['payment'] ?? null) ?? null)) }}</td>
  @if(($item['status'] ?? null) == 'Paid')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['paid'] ?? null) ?? null)) }}</td>@endif
  @if(($item['status'] ?? null) == 'Unpaid')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['unpaid'] ?? null) ?? null)) }}</td>@endif
  @if(($item['status'] ?? null) == 'Draft')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['completed'] ?? null) ?? null)) }}</td>@endif
  @if(($item['status'] ?? null) == 'Overdue')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['overdue'] ?? null) ?? null)) }}</td>@endif
  @if(($item['status'] ?? null) == 'Cancelled')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['paid'] ?? null) ?? null)) }}cancelled</td>@endif
  @if(($item['status'] ?? null) == 'Refunded')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['refunded'] ?? null) ?? null)) }}</td>@endif
  @if(($item['status'] ?? null) == 'Collections')<td>{{ \App\Services\Theme\BladeRenderer::text((($Lang['collected'] ?? null) ?? null)) }}</td>@endif
<td>
@if(($item['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($item['id'] ?? null) ?? null))) }});" class="text-primary mr-2"><i class="fas fa-check-circle"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['payment'] ?? null) ?? null)) }}</a>
@endif
<a href="creditdetail?id={{ \App\Services\Theme\BladeRenderer::text((($item['id'] ?? null) ?? null)) }}" class="text-success mr-2"><i class="fas fa-eye"></i> {{ \App\Services\Theme\BladeRenderer::text((($Lang['detailed'] ?? null) ?? null)) }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ \App\Services\Theme\BladeRenderer::text((($Lang['nothing_content'] ?? null) ?? null)) }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools " >
  <!-- <button class="btn btn-primary mr-1 " id="readBtn" type="submit">{{ \App\Services\Theme\BladeRenderer::text((($Lang['consolidated_payment'] ?? null) ?? null)) }}</button>
  <span id="pay-combine">{{ \App\Services\Theme\BladeRenderer::text((($Lang['you_have'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($Count ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['paid_total'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text(($Total_money ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['element'] ?? null) ?? null)) }}<span> -->
</div>
<div class="table-pagination">
  <div class="table-pageinfo mr-2">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
<span class="mx-2">
  {{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}  <select name="" id="limitSel">
<option value="10" @if($Limit==10)selected<?php ?>@endif>10</option>
<option value="15" @if($Limit==15)selected<?php ?>@endif>15</option>
<option value="20" @if($Limit==20)selected<?php ?>@endif>20</option>
<option value="50" @if($Limit==50)selected<?php ?>@endif>50</option>
<option value="100" @if($Limit==100)selected<?php ?>@endif>100</option>
  </select>
  {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
  </div>
  <ul class="pagination pagination-sm">
{{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}  </ul>
</div>
  </div>
</div>

</div>
</div>
<script>
var _url = '';
</script> 
@include('clientarea.includes.paymodal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<script src="@themeAsset('assets/js/billing.js')"></script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
