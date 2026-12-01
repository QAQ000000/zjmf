@include('theme::partials.servicedetail.config')

@include('theme::includes.cancelrequire')
@include('theme::includes.pop')
@include('theme::partials.servicedetail.cloud-styles', ['zjmfCloud' => true])

<!--  -->
@include('theme::partials.servicedetail.zjmfcloud-overview')
@include('theme::partials.servicedetail.cloud-tabs', ['zjmfCloud' => true])
@include('theme::partials.servicedetail.cloud-rescue-modal')
<!-- 电源状态 -->
@include('theme::partials.servicedetail.script', ['script' => 'cloud-power'])
@include('theme::partials.servicedetail.script', ['script' => 'zjmfcloud-controls'])

@include('theme::partials.servicedetail.script', ['script' => 'zjmfcloud-charts'])

@include('theme::partials.servicedetail.script', ['script' => 'cloud-traffic'])

@include('theme::partials.servicedetail.script', ['script' => 'tables'])

@include('theme::partials.servicedetail.login-information', ['loginPanel' => 'cloud'])
@include('theme::partials.servicedetail.script', ['script' => 'login', 'showIps' => true])
@include('theme::partials.servicedetail.script', ['script' => 'cloud-nat'])