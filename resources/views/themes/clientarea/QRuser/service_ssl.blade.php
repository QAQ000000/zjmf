@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.paymodal')
@include('theme::includes.tablestyle')
@include('theme::includes.pop')
<style>
.main-content {
    overflow: visible!important;
}
</style>

<div class="card">
<div class="card-body">
<div class="table-container">
@include('theme::partials.service-list-filters', ['sslList' => true])
<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col width="50px">
<col>
<col>
<col>
<col>
<col>
<col>
<col width="8%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="checkbox">
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" name="headCheckbox" class="custom-control-input" id="customCheck">
<label class="custom-control-label" for="customCheck"></label>
</div>
</th>
<th class="pointer" prop="domainstatus">
<span>{{ $Lang['state'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>证书名称</th>

<th>证书类型</th>
<th>域名</th>
<th class="pointer" prop="nextduedate">
<span>{{ $Lang['due_date'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>

<th>{{ $Lang['remarks'] ?? '' }}</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody id="serviceTbody">
@if(($Service['list'] ?? null))
@foreach(($Service['list'] ?? []) as $list)
<tr>
<td>
<div class="custom-control custom-checkbox mb-3">
<input type="checkbox" class="custom-control-input row-checkbox" id="customCheck{{ $list['id'] ?? '' }}"
   data-status="{{ $list['domainstatus'] ?? '' }}">
<label class="custom-control-label" for="customCheck{{ $list['id'] ?? '' }}"></label>
</div>
</td>
<td style="position:relative">

<div class="dots" id="service{{ $list['id'] ?? '' }}" style="display:none" data-toggle="tooltip" data-placement="top"
 title="{{ $Lang['please_wait_a_moment'] ?? '' }}..." data-host-id="{{ $list['id'] ?? '' }}" onclick="getSingleStatus(this.dataset.hostId)">

</div>

<span class="badge badge-pill font-size-12
status-{{ strtolower((string)($list['domainstatus'] ?? null)) }}"">{{ (($Service['domainstatus'][($list['domainstatus'] ?? null)]['name'] ?? null) ?? null) }}</span>
</td>
<td>
<a href=" servicedetail?id={{ $list['id'] ?? '' }}" class="text-dark">
<strong>{{ $list['productname'] ?? '' }}</strong>
</a><br />
<small class="text-muted">{{ $list['domain'] ?? '' }}</small>
</td>

<td>
<span class="badge badge-pill font-size-12" style="padding:0">{{ (($list['certssl_cert_type'] ?? null) ?? '-' ?? null) }}</span>
</td>
<td>
@if((($list['domainNames_arr'] ?? null)))
<span data-toggle="popover" data-trigger="hover" title="" data-html="true" data-content="

@foreach(($list['domainNames_arr'] ?? []) as $kd => $vd)
<div>{{ e(($vd ?? null)) }}</div>
@endforeach
" data-original-title="">
<span class="badge badge-pill font-size-12" style="padding:0">
{{ (($list['used_domainNames'] ?? null) ?? '-' ?? null) }}({{ (count(($list['domainNames_arr'] ?? null)) ?? null) }})
</span>
</span>
@endif

@if((!($list['domainNames_arr'] ?? null)))
<span class="badge badge-pill font-size-12" style="padding:0">
{{ (($list['used_domainNames'] ?? null) ?? '-' ?? null) }}</span>
@endif

</td>
<td>
<span class="badge badge-pill font-size-12" style="padding:0">{{ (($list['cycle_desc'] ?? null) ?? '-' ?? null) }}</span>
</td>

<td>{{ (($list['notes'] ?? null)) ? (($list['notes'] ?? null)) : ('-') }}<i class="bx bx-edit-alt pointer text-primary"
   data-host-id="{!! Theme::attribute(($list['id'] ?? null)) !!}" data-note="{!! Theme::attribute(($list['notes'] ?? null)) !!}" onclick="editNotesHandleClick(this.dataset.hostId, this.dataset.note)"></i>
</td>
<td>
<a href="servicedetail?id={{ $list['id'] ?? '' }}" class="btn btn-sm btn-primary w-xs">查看</a>
@if(($list['domainstatus'] ?? null) == 'Pending')
<!-- 去付款 -->
<a href="#" class="btn btn-sm btn-primary w-xs" onclick="payamount({{ Js::encode(($list['invoice_id'] ?? null)) }})">去付款</a>
@endif
@if(($list['domainstatus'] ?? null) == 'Active')
<!-- 签发-->
<a href="#" class="btn btn-sm btn-primary w-xs issueCertBtn" data-hostid="{{ $list['id'] ?? '' }}">签发</a>
@endif
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
<div class="table-footer">
<div class="table-tools">

</div>
@include('theme::partials.service-list-pagination')
</div>
</div>
</div>
</div>
@include('themes.shared.qruser-service-ssl.certificate-dialogs')

@include('themes.shared.qruser-service-ssl.styles')

@include('theme::partials.service-list-notes')

@include('themes.shared.qruser-service-ssl.scripts')
<script src="@themeAsset('assets/js/billing.js')"></script>
@include('theme::partials.service-list-scripts', ['sslList' => (bool) ($isSslPage ?? false), 'classifiedList' => true])
@endsection
