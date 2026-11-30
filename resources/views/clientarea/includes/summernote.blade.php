<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<link href="@themeAsset('assets/libs/summernote/summernote-bs4.min.css')" rel="stylesheet" type="text/css">
<script src="@themeAsset('assets/libs/summernote/summernote-bs4.min.js')"></script>
<script src="@themeAsset('assets/libs/summernote/lang/summernote-zh-CN.min.js')"></script>
<script>
$(document).ready(function(){
$(".summernote").summernote({
placeholder: '请输入您的问题',
height: [height],
lang: 'zh-CN',
tabsize: 4,
minHeight: null,
maxHeight: null,
focus: !0,
toolbar: [//工具栏配置
['style', ['bold', 'italic', 'underline', 'clear']],
['para', ['ul', 'ol', 'paragraph']],
],
})
});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
