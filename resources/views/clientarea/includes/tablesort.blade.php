<script>
  $(function () {
// 关键字搜索
$('#searchInp').val('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
  if (e.keyCode == 13) {
location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?keywords=' + $('#searchInp').val() + '&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
  }
})
$('#searchIcon').on('click', function () {
  location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?keywords=' + $('#searchInp').val() + '&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
});

// 排序
$('.bg-light th').on('click', function () {
  var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
  location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
  })
</script>