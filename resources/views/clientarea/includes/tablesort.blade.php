<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<script>
  $(function () {
// 关键字搜索
$('#searchInp').val('{!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
  if (e.keyCode == 13) {
location.href = '[url]?keywords=' + $('#searchInp').val() + '&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
  }
})
$('#searchIcon').on('click', function () {
  location.href = '[url]?keywords=' + $('#searchInp').val() + '&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
});

// 排序
$('.bg-light th').on('click', function () {
  var sort = '{!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}'
  location.href = '[url]?keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \think\View::scriptString((($Think['get']['page'] ?? null) ?? null)) !!}&limit={!! \think\View::scriptString((($Think['get']['limit'] ?? null) ?? null)) !!}'
})
  })
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
