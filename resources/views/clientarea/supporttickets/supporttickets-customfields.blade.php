<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

<link href="@themeAsset('assets/libs/dropzone/min/dropzone.min.css')" rel="stylesheet"
  type="text/css" />
<script src="@themeAsset('assets/libs/dropzone/min/dropzone.min.js')"></script>
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="inputAttachment1" data-default="Choose file">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['select_file'] ?? null) ?? null)) }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="inputAttachment1">
</div>
<div class="input-group-append">
<button class="btn btn-secondary" type="button" id="btnTicketAttachmentsAdd">
<i class="fas fa-plus"></i>
   {{ \App\Services\Theme\BladeRenderer::text((($Lang['add_more'] ?? null) ?? null)) }}</button>
</div>
</div>
<div class="text-muted">
<small>{{ \App\Services\Theme\BladeRenderer::text((($Lang['allowed_suffixes'] ?? null) ?? null)) }}: .jpg、.gif、.jpeg、.png</small>
</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
