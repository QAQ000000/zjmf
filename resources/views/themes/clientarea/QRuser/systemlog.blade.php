@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.tablestyle')


<div class="card">
<div class="card-body">
<ul class="nav nav-tabs" role="tablist">
<li class="nav-item">
<a class="nav-link active">
<!-- <span class="d-block d-sm-none"><i class="fas fa-home"></i></span> -->
<span">{{ $Lang['system_log'] ?? '' }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="loginlog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ $Lang['log_in'] ?? '' }}</span>
</a>
</li>
<li class="nav-item">
<a class="nav-link " href="apilog">
<!-- <span class="d-block d-sm-none"><i class="far fa-user"></i></span> -->
<span">{{ $Lang['api_log'] ?? '' }}</span>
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
@include('theme::includes.tablesearch', ['url' => 'systemlog'])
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
@include('themes.shared.qruser-log-table-content', ['logRows' => $SystemLog ?? [], 'logKind' => 'system'])
</table>
</div>
<!-- 表单底部调用开始 -->
@include('theme::includes.tablefooter', ['url' => 'systemlog'])
</div>
</div>
</div>
@endsection
