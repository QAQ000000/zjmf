<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if($TplName != 'clientarea')
<div class="subtop-menu-breadcrumb">{{ \App\Services\Theme\BladeRenderer::text(($Title ?? null)) }}</div>
@endif
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
