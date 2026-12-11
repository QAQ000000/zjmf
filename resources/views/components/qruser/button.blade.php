@props(['variant' => 'primary', 'size' => null, 'type' => 'button', 'href' => null, 'disabled' => false])

@php($button = $attributes->class([
    'qr-button',
    'btn' => (bool) $variant,
    'btn-'.$variant => (bool) $variant,
    'btn-'.$size => $size !== null,
]))

@if($href !== null)
    @php($target = \App\Services\Theme\ThemeOutput::url($href))
    <a {{ $button }}
        @if($disabled || $target === '') aria-disabled="true" role="link" tabindex="-1"
        @else href="{{ $target }}" @endif>{{ $slot }}</a>
@else
    <button {{ $button }} type="{{ $type }}" @disabled($disabled)>{{ $slot }}</button>
@endif
