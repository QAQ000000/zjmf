<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

<div class="container-fluid">
<!-- start page title -->
<div class="row">
<div class="col-12">

<div class="page-title-box d-flex align-items-center justify-content-between">
@if($TplName == 'viewbilling')
<h4 class="mb-0 font-size-18">{{ \App\Services\Theme\BladeRenderer::text(($Title ?? null)) }} - {{ \App\Services\Theme\BladeRenderer::text((($Get['id'] ?? null) ?? null)) }}</h4>
@else
<div style="display:flex;">

<a href="javascript:history.go(-1)" class="backBtn" style="display: none;"><i class="bx bx-chevron-left" style="font-size: 32px;margin-top: 1px;color: #555b6d;"></i></a>
<h4 class="mb-0 font-size-18">{{ \App\Services\Theme\BladeRenderer::text(($Title ?? null)) }}</h4>
</div>
@endif
<div class="page-title-right">
@if(!$ShowBreadcrumb)
@include('clientarea.includes.breadcrumb', ['themeAutoInclude' => false, '__includeAttrs' => []])
@endif
</div>

</div>
</div>
</div>
<!-- end page title -->
</div>
<script>
$(function(){
$('.backBtn').hide()
})
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
