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
changeStyle()
function changeStyle() {
  $('.bg-light th.pointer').children('.text-black-50.d-inline-flex.flex-column.justify-content-center.ml-1.offset-3').children().css('color',`
  rgba(0, 0, 0, 0.1)`)
   var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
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
  var sort = '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}'
  location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort=' + (sort == 'desc' ? 'asc' : 'desc') + '&orderby=' + $(this).attr('prop') + '&page={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['page'] ?? null) ?? null)) !!}&limit={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['limit'] ?? null) ?? null)) !!}'
})
  })
</script>
<div class="row justify-content-end">
  <div class="col-sm-6">
<div class="search-box">
  <div class="position-relative">
<input type="text" class="form-control" id="searchInp" placeholder="{{ (($Lang['search_by_keyword'] ?? null) ?? null) }}">
<i class="bx bx-search-alt search-icon" id="searchIcon"></i>
  </div>
</div>
  </div>
</div>