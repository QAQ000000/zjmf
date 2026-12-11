@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('theme::includes.tablestyle')
@include('theme::partials.finance-assets', ['financeSort' => true])

@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-company-filters', 'qrScriptConfig' => [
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
<a href="invoicecompany?action=add" class="btn btn-primary btn-sm waves-effect waves-light">{{ $Lang['add_invoice_information'] ?? '' }}</a>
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
<col width="15%">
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
<th>
<span>{{ $Lang['header_information'] ?? '' }}</span>
</th>
<th>
<span>{{ $Lang['issue_type'] ?? '' }}</span>
</th>
<th>
<span>{{ $Lang['invoice_type'] ?? '' }}</span>
</th>
<th class="pointer" prop="tax_id">
<span>{{ $Lang['tax_registration_number'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if(!empty($Invoicecompany))
@foreach(($Invoicecompany ?? []) as $list)
<tr>
<td>{{ $list['id'] ?? '' }}</td>
<td>{{ $list['title'] ?? '' }}</td>
<td>{{ $list['issue_type_zh'] ?? '' }}</td>
<td>{{ $list['voucher_type_zh'] ?? '' }}</td>
<td>{{ $list['tax_id'] ?? '' }}</td>
<td>
<a href="invoicecompany?action=edit&id={{ $list['id'] ?? '' }}" class="text-primary mr-2"><i
class="bx bx-edit-alt"></i> {{ $Lang['modify'] ?? '' }}</a>
<a href="javascript:void(0)" class="text-danger" onclick="delTitle('{!! Theme::jsFragment(($list['id'] ?? null)) !!}')"><i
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
@include('theme::includes.tablefooter', ['url' => 'invoicecompany'])
</div>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-company-actions'])
