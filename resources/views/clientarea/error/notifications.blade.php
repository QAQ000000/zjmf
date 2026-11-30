<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<script type="text/javascript">
$(function () {
toastr.success('[value]' , '{!! \think\View::scriptString((($Lang['alert'] ?? null) ?? null)) !!}');
setTimeout(function () {
var url = '[url]'
if (url) {
location.href = url
}
}, 500);
});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
