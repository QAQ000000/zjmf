@use('Illuminate\Support\Js', 'Js')

</div>
  <div class="card">
<div class="card-body">
@if(($data['bases'] ?? null))
  <div class="alert alert-info" role="alert">
<div>
  您有尚未签订的基础合同，未保证您的正常使用，请尽快签订
  <span id="signNowBtn" class="text-primary pointer">立即签订</span>
</div>
  </div>
@endif
  <form action="combinebilling">
<div class="table-container">
  <div class="table-header">
<div class="table-tools">
  <a>
<button type="button" class="btn btn-primary waves-effect waves-light mb-2" data-toggle="modal"
  data-target="#afcModal">甲方信息管理</button>
  </a>
  <a href="contracthost">
<button type="button" class="btn btn-primary waves-effect waves-light mb-2">签订合同</button>
  </a>
</div>
<div class="table-tools">
  <div class="table-search select_Div">
<div class="d-flex align-items-center ml-2">
  <span>产品状态：</span>
  <select class="form-control" id="domainstatusSel" title="请选择状态" style="width: 150px">
@foreach(($data['domainstatus'] ?? []) as $k => $v)
<option value="{{ ($k != 'All') ? (($k ?? null)) : '' }}"
@selected($k == ($themeQuery['domainstatus'] ?? null))>{{ $v ?? '' }}</option>
@endforeach
  </select>
</div>
<div class="d-flex align-items-center ml-2">
  <span>合同状态：</span>
  <select class="form-control" id="statusSel" title="请选择状态" style="width: 150px">
@foreach(($data['status'] ?? []) as $k => $v)
  <option value="{{ ((string)$k != 'All') ? (($k ?? null)) : '' }}"
  @selected((string)$k == ($themeQuery['status'] ?? null))  >{{ $v ?? '' }}</option>
@endforeach
  </select>
</div>
  </div>
</div>
  </div>
  <div class="table-responsive">
<table class="table tablelist">
  <thead class="bg-light">
<tr>
  <th>
<span>ID</span>
  </th>
  <th>
<span>合同编号</span>
  </th>
  <th>
<span>产品名称</span>
  </th>
  <th>
<span>金额</span>
  </th>
  <th>
<span>下单时间</span>
  </th>
  <th>
<span>产品到期时间</span>
  </th>
  <th>
<span>产品状态</span>
  </th>
  <th>
<span>合同状态</span>
  </th>
  <th width="180px">操作</th>
</tr>
  </thead>
  <tbody>
  @if(!empty($data['lists']))
  @foreach(($data['lists'] ?? []) as $vco)
<tr>
  <td>{{ $vco['id'] ?? '' }}</td>
  <td>
@if(($vco['status'] ?? null) == 2)
  <a class="text-primary mr-2" style="cursor: pointer;" onclick="generatePdf({{ Js::encode(($vco['id'] ?? null)) }})">{{ $vco['pdf_num'] ?? '' }}</a>
@else
  <a class="text-primary mr-2" style="cursor: pointer;" onclick="downloadPdf({{ Js::encode(($vco['id'] ?? null)) }})">{{ $vco['pdf_num'] ?? '' }}</a>
@endif
  </td>
  <td>
@if(empty($vco['host_id']))
  -
@else
  {{ $vco['name'] ?? '' }}{{ (($vco['domain'] ?? null)) ? ('-') . (($vco['domain'] ?? null)) : '' }}{{ (($vco['dedicatedip'] ?? null)) ? ('-') . (($vco['dedicatedip'] ?? null)) : '' }}@endif
  </td>
  <td>
@if(empty($vco['host_id']))
-
@else
  {{ $data['currency']['prefix'] ?? '' }}{{ $vco['amount'] ?? '' }}@endif
  </td>
  <td>
@if(empty($vco['host_id']))
-
@else
  {{ $vco['create_time'] ?? '' }}@endif
  </td>
  <td>
@if(empty($vco['host_id']))
-
@else
  {{ $vco['nextduedate'] ?? '' }}@endif
  </td>
  <td>
@if(empty($vco['host_id']))
-
@else
  {{ $vco['domainstatus_zh']['name'] ?? '' }}@endif
  </td>
  <td>{{ $vco['status_zh'] ?? '' }}</td>
  <td>
@if(($vco['status'] ?? null) == 0)
  <a class="text-danger click-btn" style="cursor: pointer;" data-toggle="modal" data-contract-pdf-id="{{ $vco['id'] ?? '' }}" data-target="#deleteContract">删除</a>
@elseif(($vco['status'] ?? null) == 1)
  <a class="text-success mr-2" target="_blank" style="cursor: pointer;" onclick="downloadPdf({{ Js::encode(($vco['id'] ?? null)) }})">查看下载</a>
  <a class="text-success mr-2 click-btn" style="cursor: pointer;" data-toggle="modal" data-contract-pdf-id="{{ $vco['id'] ?? '' }}" data-target="#applicationMailing">申请邮寄</a>
@elseif(($vco['status'] ?? null) == 2)
  <a class="text-success mr-2" target="_blank" onclick="generatePdf({{ Js::encode(($vco['id'] ?? null)) }})" style="cursor: pointer;">查看下载</a>
  <a class="text-primary mr-2" style="cursor: pointer;" data-toggle="modal" data-target="#signContract" onclick="nowSign({{ Js::encode(($vco['id'] ?? null)) }})">立即签订</a>
  @if(($vco['force'] ?? null))
<a style="cursor: not-allowed; color:#999">作废</a>
  @else
<a class="text-danger" onclick="contract_cancel({{ Js::encode(($vco['id'] ?? null)) }})" style="cursor: pointer;" data-toggle="modal" data-target="#toVoidDialog">作废</a>
  @endif
@elseif(($vco['status'] ?? null) == 3)
  <a class="text-success mr-2" target="_blank" onclick="downloadPdf({{ Js::encode(($vco['id'] ?? null)) }})" style="cursor: pointer;">查看下载</a>
  <a class="text-success mr-2 seeInformationBtn" data-id="{{ $vco['id'] ?? '' }}" style="cursor: pointer;" >邮寄信息</a>
@elseif(($vco['status'] ?? null) == 4)
  <a class="text-success mr-2" target="_blank" onclick="downloadPdf({{ Js::encode(($vco['id'] ?? null)) }})" style="cursor: pointer;">查看下载</a>
  <a class="text-success mr-2 seeInformationBtn" data-id="{{ $vco['id'] ?? '' }}" style="cursor: pointer;">邮寄信息</a>
@endif
  </td>
</tr>
  @endforeach
  @else
<tr>
  <td colspan="12">
<div class="no-data">{{ $Lang['nothing_content'] ?? '' }}</div>
  </td>
</tr>
  @endif
  </tbody>
</table>
  </div>
  <div class="table-footer">
<div class="table-tools "></div>
<div class="table-pagination">
  <div class="table-pageinfo mr-2">
<span>{{ $Lang['common'] ?? '' }} {{ $page_data['Count'] ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
<span class="mx-2">
{{ $Lang['each_page'] ?? '' }}<select name="" id="limitSel">
  <option value="10" @selected(($page_data['Limit'] ?? null)==10)>10</option>
  <option value="15" @selected(($page_data['Limit'] ?? null)==15)>15</option>
  <option value="20" @selected(($page_data['Limit'] ?? null)==20)>20</option>
  <option value="50" @selected(($page_data['Limit'] ?? null)==50)>50</option>
  <option value="100" @selected(($page_data['Limit'] ?? null)==100)>100</option>
</select>
条
  </span>
  </div>
  <ul class="pagination pagination-sm">
{{ $page_data['Pages'] ?? '' }}  </ul>
</div>
  </div>
</div>
  </form>
</div>
  </div>
