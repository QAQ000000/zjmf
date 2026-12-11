@use('Illuminate\Support\Js', 'Js')

@include('theme::includes.tablestyle')
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-list', 'qrScriptConfig' => [
    'status' => (is_scalar($themeQuery['status'] ?? null) ? (string) ($themeQuery['status']) : ''),
    'sort' => (is_scalar($themeQuery['sort'] ?? null) ? (string) ($themeQuery['sort']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
    'orderby' => (is_scalar($themeQuery['orderby'] ?? null) ? (string) ($themeQuery['orderby']) : ''),
]])
@include('theme::partials.finance-assets', ['financeSort' => true])
<x-qruser.card>
<div class="card-body">
<x-qruser.button href="invoicelist?action=invoiceapply" variant="success" size="sm" class="waves-effect waves-light mb-2">{{ $Lang['invoice_application'] ?? '' }}</x-qruser.button>
<div class="table-container qr-finance-table">

<div class="table-responsive">
<table class="table tablelist">
<colgroup>
<col>
<col>
<col>
<col>
<col>
<col>
<col width="15%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="pointer" prop="create_time">
<span>{{ $Lang['application_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>
<span>{{ $Lang['invoice_title'] ?? '' }}</span>
</th>
<th class="pointer" prop="amount">
<span>{{ $Lang['total_invoice_amount'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="status">
<span>{{ $Lang['invoice_status'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ $Lang['mailing_address'] ?? '' }}</th>
<th>
<span>{{ $Lang['express'] ?? '' }}</span>
</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if(!empty($Invoicelist))
@foreach(($Invoicelist ?? []) as $list)
<tr>
<td>{{ (($list['create_time'] ?? null)) ? (date("Y-m-d H:i", is_numeric(($list['create_time'] ?? null)) ? (int)($list['create_time'] ?? null) : (int)strtotime((string)($list['create_time'] ?? null)))) : ('-') }}</td>
<td>{{ $list['title'] ?? '' }}</td>
<td>
@if(($list['invoices_subtotal'] ?? null))
{{ $Currency['prefix'] ?? '' }}{{ $list['invoices_subtotal'] ?? '' }}{{ $Currency['suffix'] ?? '' }}@else-
@endif
</td>
<td>{{ $list['status_zh'] ?? '' }}</td>
<td>{{ $list['province'] ?? '' }}{{ $list['city'] ?? '' }}{{ $list['region'] ?? '' }}{{ $list['detail'] ?? '' }}</td>
<td>{{ $list['name'] ?? '' }}</td>
<td>
<a href="invoicelist?action=check&id={{ $list['id'] ?? '' }}" class="text-success mr-2"><i class="fas fa-eye"></i>
{{ $Lang['see'] ?? '' }}</a>
@if(($list['status'] ?? null) == 'Unpaid')
<a href="javascript: payamount({{ Js::encode(($list['invoice_id'] ?? null)) }});" class="text-primary mr-2"><i
class="fas fa-check-circle"></i> {{ $Lang['payment'] ?? '' }}</a>
@endif
</td>
</tr>
@endforeach
@else
<tr>
<td colspan="12">
<x-qruser.empty>{{ $Lang['nothing'] ?? '' }}</x-qruser.empty>
</td>
</tr>
@endif
</tbody>
</table>
</div>
<!-- 表单底部调用开始 -->
@include('theme::includes.tablefooter', ['url' => 'invoicelist'])
</div>
</div>
</x-qruser.card>
