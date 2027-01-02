@include('theme::partials.servicedetail.config')

@include('theme::partials.servicedetail.ssl-styles')

@include('theme::includes.paymodal')
@include('theme::partials.servicedetail.ssl-summary')
@include('theme::partials.servicedetail.upstream-info')
@include('theme::partials.servicedetail.ssl-verification-modal')
@include('theme::partials.servicedetail.ssl-issue-modal')
@include('theme::partials.servicedetail.ssl-remark-modal')
@include('theme::partials.servicedetail.ssl-domains-modal')
  <script src="@themeAsset('assets/legacy-default/js/billing.js')"></script>
  @include('theme::partials.servicedetail.script', ['script' => 'certificate-order'])
@include('theme::partials.servicedetail.script', ['script' => 'certificate-verification'])
@include('theme::partials.servicedetail.script', ['script' => 'certificate-fields'])

</body>

</html>