@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<script type="text/javascript">
$(function () {
$('.activation').click(function () {
$.get("activation", function (data) {
if (data.status == '200') {
toastr.success(data.msg);
setTimeout(function () {
location.reload();
}, 1000);
}
});
});
});
</script>
@if(($Affiliates['is_open'] ?? null) == 1)
@if(!($Affiliates['aff'] ?? null))
@include('theme::affiliates.unaffiliates')
@else
@include('theme::affiliates.affiliates')
@endif
@else
<script type="text/javascript">
location.href = '/clientarea';
</script>
@endif
@endsection
