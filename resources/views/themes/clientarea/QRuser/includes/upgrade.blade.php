@use('App\Services\Theme\ThemeOutput', 'Theme')

@include('theme::partials.upgrade.product-styles')


@if($ErrorMsg)
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-product-error', 'qrScriptConfig' => [
    'error' => (is_scalar($ErrorMsg ?? null) ? (string) ($ErrorMsg) : ''),
]])
@elseif(($Action ?? null) == "upgrade_page")
@include('theme::partials.upgrade.product-selection')
@else

@include('theme::partials.upgrade.product-settlement')
@endif
