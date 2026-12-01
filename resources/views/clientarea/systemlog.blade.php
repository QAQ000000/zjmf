@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@include('clientarea.includes.tablestyle')


<div class="card">
<div class="card-body">
<ul class="nav nav-tabs" role="tablist">
<li class="nav-item">
<a class="nav-link active">
<!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->
<span">{{ (($Lang['system_log'] ?? null) ?? null) }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="loginlog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ (($Lang['log_in'] ?? null) ?? null) }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="apilog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ (($Lang['api_log'] ?? null) ?? null) }}</span>
</a>
</li>
</ul>



<div class="table-container mt-3">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col-sm-6">
</div>
</div>
</div>
<div class="table-search">
@include('clientarea.includes.tablesearch', ['url' => 'systemlog'])
</div>
</div>
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col width="50%">
<col>
<col>
<col>
</colgroup>
<thead class="bg-light">
<tr>
<!--<th class="pointer" prop="description">
<span>{{ (($Lang['operation_details'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ (($Lang['operation_details'] ?? null) ?? null) }}</span>
</th>
<th class="pointer" prop="create_time">
<span>{{ (($Lang['operation_time'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<!--<th class="pointer" prop="ipaddr">
<span>{{ (($Lang['ip_address'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ (($Lang['ip_address'] ?? null) ?? null) }}</span>
</th>
<!--<th class="pointer" prop="user">
<span>{{ (($Lang['operator'] ?? null) ?? null) }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>-->
<th>
<span>{{ (($Lang['operator'] ?? null) ?? null) }}</span>
</th>
</tr>
</thead>
<tbody>
@foreach(($SystemLog ?? []) as $list)
<tr>
<td class="d-flex">{{ (($list['description'] ?? null) ?? null) }}</td>
<td>{{ date("Y-m-d H:i", is_numeric((($list['create_time'] ?? null) ?? null)) ? (int)(($list['create_time'] ?? null) ?? null) : (int)strtotime((string)(($list['create_time'] ?? null) ?? null))) }}</td>
<td>{{ (($list['ipaddr'] ?? null) ?? null) }}</td>
<td>{{ (($list['user'] ?? null) ?? null) }}</td>
</tr>
@endforeach()
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@include('clientarea.includes.tablefooter', ['url' => 'systemlog'])
</div>
</div>
</div>
@endsection
