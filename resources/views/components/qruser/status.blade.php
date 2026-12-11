@props(['variant' => null])

<span {{ $attributes->class(['badge', 'qr-status', 'badge-'.$variant => $variant !== null]) }}>{{ $slot }}</span>
