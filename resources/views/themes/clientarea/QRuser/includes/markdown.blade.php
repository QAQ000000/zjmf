<!-- markdown 存在的问题: class名称和项目名称冲突 导致工具栏字体图标无法显示 -->

<!-- <link href="@themeAsset('assets/libs/markdown/css/bootstrap-markdown.min.css')" rel="stylesheet" type="text/css">
<link href="@themeAsset('assets/libs/markdown/css/htmleaf-demo.css')" rel="stylesheet" type="text/css">
<script src="@themeAsset('assets/libs/markdown/js/bootstrap-markdown.js')"></script>
<script src="@themeAsset('assets/libs/markdown/locale/bootstrap-markdown.zh.js')"></script>
<script>
  $(function () {
$(".markdown").markdown({autofocus:false,savable:false, language:'zh'})
  })
</script> -->

<link href="@themeAsset('assets/libs/markdown-editor/dist/css/bootstrap-markdown-editor.css')" rel="stylesheet" type="text/css">

<script src="@themeAsset('assets/libs/markdown-editor/js/ace.js')"></script>
<script src="@themeAsset('assets/libs/markdown-editor/js/marked.min.js')"></script>
<script src="@themeAsset('assets/libs/markdown-editor/dist/js/bootstrap-markdown-editor.js')"></script>
<script>
  $(function () {
    // Only initialise on pages that actually carry a markdown field. Running it
    // unconditionally made the ACE editor throw "Cannot read properties of undefined
    // (reading 'env')" on every page that includes this partial without a .markdown input.
    if (!$(".markdown").length) return;
    $(".markdown").markdownEditor({
      preview: true,
      onPreview: function (content, callback) {
        callback(marked(content));
      }
    })
  })
</script>