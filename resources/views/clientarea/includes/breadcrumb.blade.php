<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<ol class="breadcrumb m-0">
<li class="breadcrumb-item"><a href="javascript: void(0);">{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_clientarea'] ?? null) ?? null)) }}</a></li>
<li class="breadcrumb-item active">{{ \App\Services\Theme\BladeRenderer::text(($Title ?? null)) }}</li>
</ol><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
