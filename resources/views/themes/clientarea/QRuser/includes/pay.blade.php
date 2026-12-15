@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

@if(!empty($ErrorMsg))
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

<div>
@include('theme::partials.pay.invoice-amount-and-gateway')


@include('theme::partials.pay.wallet-controls')
</div>
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/qrcode.min.js')"></script>
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>

@php
    $gatewayType = $Pay['pay_html']['type'] ?? '';
    $gatewayTarget = in_array($gatewayType, ['url', 'jump'], true) ? ($Pay['pay_html']['data'] ?? '') : '';
@endphp
@if($gatewayTarget !== '')
<template id="qruser-payment-gateway" data-qruser-gateway>{{ $gatewayTarget }}</template>
@endif
@include('theme::partials.page-script', ['qrScript' => 'qruser-payment', 'qrScriptConfig' => [
    'invoiceId' => (string) ($Pay['invoiceid'] ?? $Post['invoiceid'] ?? ''),
    'invoiceStatus' => $ViewBilling['detail']['status'] ?? '',
    'paymentStatus' => $Pay['PayStatus'] ?? '',
    'action' => $Action ?? '',
    'gatewayType' => $gatewayType,
    'useCredit' => (bool) ($Pay['use_credit'] ?? false),
    'creditEnough' => (bool) ($Pay['credit_enough'] ?? false),
    'returnUrl' => Theme::url($ReturnUrl ?? null, false),
    'invoiceUrl' => Theme::url($ViewBilling['detail']['url'] ?? null, false),
    'groupId' => (string) ($ViewBilling['invoice_items'][0]['groupid'] ?? ''),
    'hostId' => (string) ($ViewBilling['invoice_items'][0]['hid'] ?? ''),
]])

@include('theme::partials.pay.styles')
