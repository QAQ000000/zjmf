<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<link rel="stylesheet" href="@themeAsset('assets/libs/bootstrap-select/css/bootstrap-select.min.css')">
<script src="@themeAsset('assets/libs/bootstrap-select/js/bootstrap-select.min.js')"></script>
<script type="text/javascript">
$(function(){

});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
