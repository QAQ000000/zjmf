@extends($themeLayout ?? 'theme::layouts.fragment')
@push('styles')
@include('cartTheme::partials.summary.styles')
@endpush
@section('content')
@if(!empty($ErrorMsg))
<div class="alert alert-danger" role="alert">{{ $ErrorMsg }}</div>
@else
@include('cartTheme::partials.summary.totals')
@include('cartTheme::partials.summary.mobile-total')
@endif
@endsection
@if(empty($ErrorMsg))
@push('scripts')
@include('cartTheme::partials.page-script', [
    'cartScript' => 'summary',
    'cartConfig' => [
        'discountType' => (string) ($ConfigureTotal['type']['type'] ?? ''),
        'discountRate' => $ConfigureTotal['type']['bates'] ?? null,
    ],
])
@endpush
@endif
