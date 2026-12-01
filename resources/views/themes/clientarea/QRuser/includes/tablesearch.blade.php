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
changeStyle()
function changeStyle() {
  $('.bg-light th.pointer').children('.text-black-50.d-inline-flex.flex-column.justify-content-center.ml-1.offset-3').children().css('color',`
  rgba(0, 0, 0, 0.1)`)
   var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
   let index 
   if(sort === 'desc'){
index = 1
   } else if(sort === 'asc') {
index = 0
   }
  
   $('.bg-light th.pointer').children('.text-black-50.d-inline-flex.flex-column.justify-content-center.ml-1.offset-3').children().eq(index).css('color',`
   rgba(0, 0, 0, 0.8)`)
}
// 排序
$('.bg-light th').on('click', function () {
  var sort = '{!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}'
  location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! Theme::jsFragment(($themeQuery['page'] ?? null)) !!}&limit={!! Theme::jsFragment(($themeQuery['limit'] ?? null)) !!}'
})
  })
</script>
<div class="row justify-content-end">
  <div class="col-sm-6">
<div class="search-box">
  <div class="position-relative">
<input type="text" class="form-control" id="searchInp" placeholder="{{ $Lang['search_by_keyword'] ?? '' }}">
<i class="bx bx-search-alt search-icon" id="searchIcon"></i>
  </div>
</div>
  </div>
</div>