@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('theme::includes.tablestyle')
@include('theme::partials.finance-assets', ['financeSort' => true])
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-address-filters', 'qrScriptConfig' => [
    'status' => (is_scalar($themeQuery['status'] ?? null) ? (string) ($themeQuery['status']) : ''),
    'sort' => (is_scalar($themeQuery['sort'] ?? null) ? (string) ($themeQuery['sort']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
    'orderby' => (is_scalar($themeQuery['orderby'] ?? null) ? (string) ($themeQuery['orderby']) : ''),
]])
<div class="card">
<div class="card-body">
<div class="table-container qr-finance-table">

<div class="table-header">
<div class="table-tools">
<a href="invoiceaddress?action=add" class="btn btn-primary btn-sm">{{ $Lang['add_shipping_address'] ?? '' }}</a>
</div>
<div class="table-tools">
</div>
</div>

<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col width="15%">
<col>
<col>
<col>
<col width="20%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="id">
<span>ID</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ $Lang['recipient_name'] ?? '' }}</th>
<th>
<span>{{ $Lang['telephone_number'] ?? '' }}</span>
</th>
<th>{{ $Lang['address'] ?? '' }}</th>
<th>{{ $Lang['postcode'] ?? '' }}</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>

<tbody>
@if(!empty($Invoiceaddress))
@foreach(($Invoiceaddress ?? []) as $list)
<tr>
<td>
{{ $list['id'] ?? '' }}@if(($list['default'] ?? null)=='1')
<span class="text-warning">
<i class="fas fa-star"></i>
</span>
@endif
</td>
<td>{{ $list['username'] ?? '' }}</td>
<td>{{ $list['phone'] ?? '' }}</td>
<td>{{ $list['province'] ?? '' }}{{ $list['city'] ?? '' }}{{ $list['region'] ?? '' }}{{ $list['detail'] ?? '' }}</td>
<td>{{ $list['post'] ?? '' }}</td>
<td>
<a href="#" class="text-{{ (($list['default'] ?? null) == '1'?'warning not-allowed':'muted' ?? null) }}"
onclick="defaultShippingAddress({{ Js::encode(($list['id'] ?? null)) }},'{!! Theme::jsFragment(($list['default'] ?? null)) !!}')"><i
class="fas fa-star"></i> {{ $Lang['as_default'] ?? '' }}</a>
<a href="invoiceaddress?action=edit&id={{ $list['id'] ?? '' }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ $Lang['edit'] ?? '' }}</a>
<a href="#" class="text-danger" onclick="deleteShippingAddress({{ Js::encode(($list['id'] ?? null)) }})"><i
class="fas fa-times-circle"></i> {{ $Lang['delete'] ?? '' }}</a>
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="8">
<div class="no-data">{{ $Lang['nothing'] ?? '' }}</div>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@include('theme::includes.tablefooter', ['url' => 'invoiceaddress'])
</div>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-address-actions'])
