@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')

@include('theme::includes.tablestyle')

@include('theme::includes.deleteConfirm')
<style>
  .pb-md-36, .py-md-36 {
padding-bottom: 9rem!important;
  }
  .pt-md-36, .py-md-36 {
padding-top: 9rem!important;
  }
  .pb-md-30, .py-md-30 {
padding-bottom: 7.5rem!important;
  }
  .pt-md-30, .py-md-30 {
padding-top: 7.5rem!important;
  }
  .text-dark-50 {
color: #7e8299!important;
  }
  .mb-10, .my-10 {
margin-bottom: 2.5rem!important;
  }
  .border-right-md {
border-right: 1px solid #ebedf3!important;
  }

  .pl-md-5, .px-md-5 {
padding-left: 1.25rem!important;
  }

  .pb-9, .py-9 {
  padding-bottom: 2.25rem!important;
  }
  .pt-1, .py-1 {
  padding-top: .25rem!important;
  }
  .table.noborr thead th{
border: none;
  }
  .box{
width:100%;
height: auto;
background:#fff;
border-radius:6px;
padding: 1.25rem;
font-size:.875rem;
  }
  .head-img {
height:4.4rem;
  }
  .btnWidth{
width: 7rem
  }
  .text-style{
text-align: center;
display: inline-block;
font-weight: bold
  }
  .text-img-center{
padding-top: 1.25rem
  }
</style>
@include('theme::partials.invoice.bill-document')
@include('theme::includes.paymodal')
<script src="@themeAsset('assets/libs/html2canvas/html2canvas.min.js')"></script>
<script src="@themeAsset('assets/libs/jspdf/jspdf.umd.min.js')"></script>
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-pdf', 'qrScriptConfig' => [
    'please_wait_while_building' => (is_scalar($Lang['please_wait_while_building'] ?? null) ? (string) ($Lang['please_wait_while_building']) : ''),
    'bill' => (is_scalar($Lang['bill'] ?? null) ? (string) ($Lang['bill']) : ''),
    'queryId' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
]])
@include('theme::partials.page-script', ['qrScript' => 'qruser-invoice-payment-status', 'qrScriptConfig' => [
    'status' => (is_scalar($ViewBilling['detail']['status'] ?? null) ? (string) ($ViewBilling['detail']['status']) : ''),
    'invoiceId' => (is_scalar($Pay['invoiceid'] ?? null) ? (string) ($Pay['invoiceid']) : ''),
    'returnUrl' => Theme::url($ReturnUrl ?? null, false),
    'invoiceUrl' => Theme::url($ViewBilling['detail']['url'] ?? null, false),
    'hostId' => (is_scalar($ViewBilling['invoice_items']['0']['hid'] ?? null) ? (string) ($ViewBilling['invoice_items']['0']['hid']) : ''),
    'groupId' => (is_scalar($ViewBilling['invoice_items']['0']['groupid'] ?? null) ? (string) ($ViewBilling['invoice_items']['0']['groupid']) : ''),
]])
<script src="@themeAsset('assets/js/billing.js')"></script>

@endsection
