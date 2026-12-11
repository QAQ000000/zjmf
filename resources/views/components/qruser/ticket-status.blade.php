@props(['status' => []])

@php
    $color = trim((string) ($status['color'] ?? ''));
    $badge = $attributes->class(['qr-ticket-status']);
    if (preg_match('~\A(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|[a-z]+|(?:rgba?|hsla?)\([-+0-9.,% /]+\))\z~i', $color)) {
        $badge = $badge->merge(['style' => '--qr-ticket-status-accent: '.$color.';']);
    }
@endphp

<x-qruser.status :attributes="$badge">{{ $status['title'] ?? '' }}</x-qruser.status>
