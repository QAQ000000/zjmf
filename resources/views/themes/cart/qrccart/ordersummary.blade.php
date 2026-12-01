@extends($themeLayout ?? 'theme::layouts.fragment')
@push('styles')
@include('cartTheme::partials.summary.styles')
@endpush
@section('content')
@include('cartTheme::partials.summary.totals')
@include('cartTheme::partials.summary.mobile-total')
@endsection
@push('scripts')
@include('cartTheme::partials.page-script', [
    'cartScript' => 'summary',
    'cartConfig' => [
        'discountType' => (string) ($ConfigureTotal['type']['type'] ?? ''),
        'discountRate' => $ConfigureTotal['type']['bates'] ?? null,
    ],
])
@endpush
