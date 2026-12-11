@php($label = match ($LanguageCheck['display_flag'] ?? 'CN') {
    'US', 'GB' => 'Dark mode',
    'HK', 'TW' => '深色模式',
    'JP' => 'ダークモード',
    default => '深色模式',
})
<button type="button" @class(['btn', 'header-item', 'qr-theme-toggle', 'qr-theme-toggle-standalone' => $standalone ?? false])
    data-theme-toggle aria-label="{{ $label }}" aria-pressed="{{ $isDark ? 'true' : 'false' }}" title="{{ $label }}">
    <i class="bx {{ $isDark ? 'bx-sun' : 'bx-moon' }}" aria-hidden="true"></i>
</button>
