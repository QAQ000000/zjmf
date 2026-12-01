@include('theme::partials.servicedetail.config')
@include('theme::includes.cancelrequire')
@include('theme::includes.pop')
<script src="@themeAsset('assets/legacy-default/libs/echarts/echarts.min.js')"></script>
@include('theme::partials.servicedetail.cloud-styles')

  @include('theme::partials.servicedetail.cloud-overview')
@include('theme::partials.servicedetail.cloud-tabs')
<!-- 电源状态 -->
@include('theme::partials.servicedetail.script', ['script' => 'cloud-power'])
@include('theme::partials.servicedetail.script', ['script' => 'cloud-controls'])

@include('theme::partials.servicedetail.script', ['script' => 'cloud-charts'])

@include('theme::partials.servicedetail.script', ['script' => 'cloud-traffic'])

@include('theme::partials.servicedetail.script', ['script' => 'tables'])

@include('theme::partials.servicedetail.login-information', ['loginPanel' => 'cloud'])
@include('theme::partials.servicedetail.script', ['script' => 'login', 'showIps' => true])
