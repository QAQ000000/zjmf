@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@include('theme::partials.clientarea.product-chart-styles')

@include('theme::partials.clientarea.product-chart-grid')
@include('theme::partials.page-script', ['qrScript' => 'qruser-product-charts', 'qrScriptConfig' => [
    'charts' => array_values(array_map(static fn ($chart) => array_intersect_key($chart, array_flip(['type', 'title'])), $Detail['module_chart'] ?? [])),
    'id' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
]])
