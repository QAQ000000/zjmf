@use('App\Services\Theme\ThemeOutput', 'Theme')
<script>
  $(function () {
// 关键字搜索
$('#searchInp').val('{!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}')

$('#searchInp').on('keydown', function (e) {
  if (e.keyCode == 13) {
location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?keywords=' + $('#searchInp').val() + '&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
  }
})
$('#searchIcon').on('click', function () {
  location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?keywords=' + $('#searchInp').val() + '&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
});

// 排序
$('.bg-light th').on('click', function () {
  var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
  location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
})
  })
</script>