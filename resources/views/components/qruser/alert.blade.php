@props(['variant' => 'danger'])

<div {{ $attributes->class(['alert', 'alert-'.$variant, 'qr-alert'])->merge(['role' => 'alert']) }}>
    {{ $slot }}
</div>
