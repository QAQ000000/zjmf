@include('cartTheme::partials.catalog.assets')
@include('cartTheme::partials.catalog.notice')
@include('cartTheme::partials.catalog.navigation')
@if(($CustomDepot['ConfirmGG'] ?? null) == '1')
@include('cartTheme::partials.page-script', [
    'cartScript' => 'catalog-notice',
    'cartConfig' => [
        'title' => ($Setting['company_name'] ?? '').($Lang['gongg'] ?? ''),
        'notice' => $CustomDepot['GG'] ?? '',
        'color' => ($CustomDepot['confirmcolor'] ?? null) ?: 'default',
    ],
])
@endif
