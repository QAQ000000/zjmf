@if($invoice['partially_refunded'] ?? false)
<div class="text-muted small">{{ $Lang['invoice_partially_refunded'] ?? 'Partially refunded' }} {{ $currency['prefix'] ?? '' }}{{ $invoice['refunded_amount'] ?? '' }}{{ $currency['suffix'] ?? '' }}</div>
@endif
