@props(['type' => 'text', 'label' => null, 'value' => null])

@if($label !== null)
    <label class="qr-field-label" for="{{ $attributes->get('id') }}">{{ $label }}</label>
@endif
@php($field = $attributes->class(['qr-field', 'form-control' => !$attributes->has('class')]))
@if($type === 'textarea')
    <textarea {{ $field }}>{{ $value }}</textarea>
@else
    <input {{ $field }} type="{{ $type }}" @if($value !== null) value="{{ $value }}" @endif>
@endif
