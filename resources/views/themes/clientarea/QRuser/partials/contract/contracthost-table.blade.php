@use('Illuminate\Support\Js', 'Js')

<div class="card">
  <div class="card-body">
<!-- 顶部提示start -->
<div class="alert alert-info" role="alert">
  <div>
已激活和已暂停的产品才可以创建合同
  </div>
</div>
<!-- 顶部提示end -->
<div class="table-container">
  <div class="table-header">
<div class="table-search afc-table-search-flex">
  <div>
请选择需要生成合同的订单
  </div>
  <div class="ml-5 d-flex-center">
<div style="position: relative;">
  <input type="text" class="form-control w-150" id="keywords" placeholder="请输入">
  <i class="bx bx-search-alt search-icon" id="searchIcon"></i>
</div>
<span class="search-label ml-5">
时间筛选：
  </span>
<select class="form-control" id="statusSel" title="请选择时间" style="width: 150px" onchange="searchAll()">
  <option value="nextduedate">产品到期时间</option>
  <option value="create_time">下单时间</option>
</select>
<input class="form-control w-150 ml-5" id="startTime" type="date" onchange="searchAll()">
<span class="ml-5 mr-5">到</span>
<input class="form-control w-150" id="endTime" type="date" onchange="searchAll()">
<button class="btn btn-default clear-search">重置</button>
  </div>
</div>

  </div>
  <div class="table-responsive">
<table class="table tablelist">
  <thead class="bg-light">
  <tr>
<th prop="id">
  <span>产品ID</span>
</th>
<th>
  <span>产品详情</span>
</th>
<th prop="subtotal">
  <span>金额</span>
</th>
<th prop="paid_time">
  <span>下单时间</span>
</th>
<th prop="due_time">
  <span>产品到期时间</span>
</th>
<!-- <th prop="status">
  <span>关联合同</span>
</th> -->
<th prop="status">
  <span>付款状态</span>
</th>
<th width="180px">
  <span>操作</span>
</th>
  </tr>
  </thead>
  <tbody>
  @foreach(($pageInfo['hosts'] ?? []) as $item)
<tr>
  <td><a href="/servicedetail?id={{ $item['id'] ?? '' }}"><span class="badge badge-light">{{ $item['id'] ?? '' }}</span></a></td>
  <td>{{ $item['name'] ?? '' }}{{ (($item['domain'] ?? null)) ? ('-') . (($item['domain'] ?? null)) : '' }}{{ (($item['dedicatedip'] ?? null)) ? ('-') . (($item['dedicatedip'] ?? null)) : '' }}</td>
  <td>{{ $pageInfo['currency']['prefix'] ?? '' }}{{ $item['amount'] ?? '' }}</td>
  <td>{{ (($item['create_time'] ?? null)) ? (date("Y-m-d", is_numeric(($item['create_time'] ?? null)) ? (int)($item['create_time'] ?? null) : (int)strtotime((string)($item['create_time'] ?? null)))) : ('-') }}</td>
  <td>{{ (($item['nextduedate'] ?? null)) ? (date("Y-m-d", is_numeric(($item['nextduedate'] ?? null)) ? (int)($item['nextduedate'] ?? null) : (int)strtotime((string)($item['nextduedate'] ?? null)))) : ('-') }}</td>
  <!-- <td>
<span class="badge relatedContract">{{ $item['pdf_num'] ?? '' }}</span>
  </td> -->
  <td>
<span class="badge" style="color: {{ $item['status_zh']['color'] ?? '' }}">{{ $item['status_zh']['name'] ?? '' }}</span>
  </td>
  <td>
@if(($item['pdf_num'] ?? null) && ($item['pdf_status'] ?? null)!=0)
  <button class="btn btn-default btn-sm" disabled>创建合同</button>
@else
  <button onclick="createContract({{ Js::encode(($item['id'] ?? null)) }})" class="btn btn-primary btn-sm">创建合同</button>
@endif
  </td>
</tr>
  @endforeach
  </tbody>
</table>
  </div>
  <!-- 表单底部调用开始 -->
  <div class="table-footer">
<div class="table-tools ">
</div>
<div class="table-pagination">
  <div class="table-pageinfo mr-2">
<span>共 {{ $pageInfo['count'] ?? '' }} 条</span>
<span class="mx-2">每页
  <select name="limit" id="limitSel" style="width: 60px;border-color:#ddd;border-radius:4px;background:#fff">
<option value="10" @selected(($pageInfo['limit'] ?? null)==10)>10</option>
<option value="15" @selected(($pageInfo['limit'] ?? null)==15)>15</option>
<option value="20" @selected(($pageInfo['limit'] ?? null)==20)>20</option>
<option value="50" @selected(($pageInfo['limit'] ?? null)==50)>50</option>
<option value="100" @selected(($pageInfo['limit'] ?? null)==100)>100</option>
  </select>
条</span>
  </div>
  <ul class="pagination pagination-sm">
{{ $pageInfo['pages'] ?? '' }}  </ul>
</div>
  </div>
</div>
