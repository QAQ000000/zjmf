@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-apply-filters', 'qrScriptConfig' => [
    'keywords' => (is_scalar($themeQuery['keywords'] ?? null) ? (string) ($themeQuery['keywords']) : ''),
    'sort' => (is_scalar($themeQuery['sort'] ?? null) ? (string) ($themeQuery['sort']) : ''),
    'orderby' => (is_scalar($themeQuery['orderby'] ?? null) ? (string) ($themeQuery['orderby']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
]])
@include('theme::includes.tablestyle')
@include('theme::partials.finance-assets', ['financeSort' => true])
<div class="card">
<div class="card-body">
<div class="table-container qr-finance-table">
<div class="table-header">
<div class="table-filter">
<div class="row">
<div class="col">
</div>
</div>
</div>
<div class="table-search">
<div class="row justify-content-end">
<div class="col-sm-6">
<div class="search-box">
<div class="position-relative">
<input type="text" class="form-control" id="searchInp" placeholder="{{ $Lang['search_by_keyword'] ?? '' }}">
<i class="bx bx-search-alt search-icon" id="searchIcon"></i>
</div>
</div>
</div>
</div>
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
<col width="10%">
</colgroup>
<thead class="bg-light">
<tr>
<th class="checkbox"><input type="checkbox" name="invoiceCheckHead" /></th>
<th class="pointer" prop="id">
<span>{{ $Lang['bill_no'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="subtotal">
<span>{{ $Lang['amount_money'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="type">
<span>{{ $Lang['type'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th class="pointer" prop="paid_time">
<span>{{ $Lang['payment_time'] ?? '' }}</span>
<span class="text-black-50 d-inline-flex flex-column justify-content-center ml-1 offset-3">
<i class="bx bx-caret-up"></i>
<i class="bx bx-caret-down"></i>
</span>
</th>
<th>{{ $Lang['operating'] ?? '' }}</th>
</tr>
</thead>
<tbody>
@if(!empty($Invoiceapply))
@foreach(($Invoiceapply ?? []) as $list)
<tr>
<td><input class="row-checkbox" type="checkbox" name="invoiceCheckRow" value="{{ $list['id'] ?? '' }}" /></td>
<td><span class="badge badge-light"># {{ $list['id'] ?? '' }}</span></td>
<td>{{ $Currency['prefix'] ?? '' }}{{ $list['subtotal'] ?? '' }}</td>
<td>{{ $list['type_zh'] ?? '' }}</td>
<td>{{ (($list['paid_time'] ?? null)) ? (date("Y-m-d H:i", is_numeric(($list['paid_time'] ?? null)) ? (int)($list['paid_time'] ?? null) : (int)strtotime((string)($list['paid_time'] ?? null)))) : ('-') }}</td>
<td>
<a href="invoicelist?action=invoiceapply&type=issue&invoice_ids={{ $list['id'] ?? '' }}"
class="text-primary mr-2">{{ $Lang['invoice'] ?? '' }}</a>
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
<button class="btn btn-primary btn-sm" id="issueBtn">{{ $Lang['invoice'] ?? '' }}</button>
</div>
<!-- 表单底部调用开始 -->
@include('theme::includes.tablefooter', ['url' => 'invoicelist'])
</div>
</div>
</div>
