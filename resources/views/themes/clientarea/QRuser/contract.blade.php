@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::includes.paymodal')
<!DOCTYPE html>
<html lang="zh-CN">

<head>@if(empty($themeLayout))@include('theme::includes.csrf')@endif
  <meta charset="utf-8" />
  <title>{{ $title ?? '' }}</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta content="香港主机性价比低" name="description" />
  <meta content="idc,香港主机" name="keywords" />
  <meta content="顺戴财务" name="author" />


  <script type="text/javascript" src="@themeAsset('assets/js/jSignature.js')"></script>
  <script src="@themeAsset('assets/libs/moment/moment.js')"></script>

  @include('theme::partials.contract.contract-styles')

</head>

<body>@include('theme::partials.contract.contract-table')
@include('theme::partials.contract.contract-attachments')
@include('theme::partials.contract.delivery-details')
@include('theme::partials.contract.delivery-form')
@include('theme::partials.contract.void-modal')
@include('theme::partials.contract.delete-modal')
@include('theme::partials.contract.cancel-delivery-modal')
@include('theme::partials.contract.contract-signing')
@include('theme::partials.contract.contract-signature')
@include('theme::partials.contract.base-contract-warning')
@include('theme::partials.page-script', ['qrScript' => 'qruser-contract-actions'])

  @include('theme::partials.page-script', ['qrScript' => 'qruser-contract-filters', 'qrScriptConfig' => [
    'status' => (is_scalar($themeQuery['status'] ?? null) ? (string) ($themeQuery['status']) : ''),
    'sort' => (is_scalar($themeQuery['sort'] ?? null) ? (string) ($themeQuery['sort']) : ''),
    'domainstatus' => (is_scalar($themeQuery['domainstatus'] ?? null) ? (string) ($themeQuery['domainstatus']) : ''),
    'page' => (is_scalar($themeQuery['page'] ?? null) ? (string) ($themeQuery['page']) : ''),
    'limit' => (is_scalar($themeQuery['limit'] ?? null) ? (string) ($themeQuery['limit']) : ''),
    'order' => (is_scalar($themeQuery['order'] ?? null) ? (string) ($themeQuery['order']) : ''),
]])
  <script src="@themeAsset('assets/js/billing.js')"></script>


  @include('theme::partials.page-script', ['qrScript' => 'qruser-contract-delivery'])


</body>

</html>
@endsection
