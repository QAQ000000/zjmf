<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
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
@include('clientarea.affiliates.unaffiliates', ['themeAutoInclude' => false, '__includeAttrs' => []])
@else
@include('clientarea.affiliates.affiliates', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif
@else
<script type="text/javascript">
location.href = '/404.html';
</script>
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
