@include('theme::partials.servicedetail.config')
@include('theme::includes.cancelrequire')
@include('theme::includes.pop')
@include('theme::partials.servicedetail.dcim-styles')
<script src="@themeAsset('assets/legacy-default/libs/echarts/echarts.min.js')"></script>
@include('theme::partials.servicedetail.zjmfdcim-overview')
@include('theme::partials.servicedetail.dcim-tabs', ['zjmfDcim' => true])
@include('theme::partials.servicedetail.dcim-password-modal', ['zjmfDcim' => true])
@include('theme::partials.servicedetail.dcim-rescue-modal')
@include('theme::partials.servicedetail.dcim-reinstall-modal', ['zjmfDcim' => true])
<!-- 电源状态 -->
@include('theme::partials.servicedetail.script', ['script' => 'dcim-power'])

@include('theme::partials.servicedetail.script', ['script' => 'zjmfdcim-controls'])

@include('theme::partials.servicedetail.script', ['script' => 'dcim-charts'])

@include('theme::partials.servicedetail.script', ['script' => 'dcim-usage-charts'])

@include('theme::partials.servicedetail.script', ['script' => 'dcim-traffic'])

@include('theme::partials.servicedetail.script', ['script' => 'tables'])

@include('theme::includes.modal')
@include('theme::partials.servicedetail.script', ['script' => 'dcim-reinstall-status'])

@include('theme::partials.servicedetail.login-information', ['loginPanel' => 'zjmfdcim'])
@include('theme::partials.servicedetail.script', ['script' => 'login', 'showIps' => true])
@include('theme::partials.servicedetail.script', ['script' => 'dcim-password-validation'])