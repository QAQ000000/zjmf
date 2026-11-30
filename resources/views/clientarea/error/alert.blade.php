<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<!-- <div class="alert alert-danger mb-4">
<div class="alert-body">[value]</div>
</div> -->
<script type="text/javascript">
$(function () {
toastr.error('[value]' , '{!! \think\View::scriptString((($Lang['alert'] ?? null) ?? null)) !!}');
});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
