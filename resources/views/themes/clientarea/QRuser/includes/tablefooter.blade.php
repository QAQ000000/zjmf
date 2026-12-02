@use('App\Services\Theme\ThemeOutput', 'Theme')
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<div class="form-inline">
<span>{{ $Lang['common'] ?? '' }} {{ $Total ?? '' }} {{ $Lang['strips'] ?? '' }}</span>
<span class="mx-2">
{{ $Lang['each_page'] ?? '' }}<select class="form-control selectpicker" data-style="btn-default" name="" id="limitSel">
<option value="10" @selected(($Limit ?? null)==10)>10</option>
<option value="15" @selected(($Limit ?? null)==15)>15</option>
<option value="20" @selected(($Limit ?? null)==20)>20</option>
<option value="50" @selected(($Limit ?? null)==50)>50</option>
<option value="100" @selected(($Limit ?? null)==100)>100</option>
</select>
{{ $Lang['strips'] ?? '' }}</span>
</div>
</div>
<ul class="pagination pagination-sm">
{{ $Pages ?? '' }}</ul>
</div>
</div>

<script>
$(function () {

// 每页数量选择改变
$('#limitSel').on('change', function () {
if ('{!! Theme::jsFragment(($themeQuery['action'] ?? null)) !!}') {
location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?action={!! Theme::jsFragment(($themeQuery['action'] ?? null)) !!}&keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
} else {
location.href = '{!! Theme::jsFragment($url ?? '[url]') !!}?keywords={!! Theme::jsFragment(($themeQuery['keywords'] ?? null)) !!}&sort={!! Theme::jsFragment(($themeQuery['sort'] ?? null)) !!}&orderby={!! Theme::jsFragment(($themeQuery['orderby'] ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
}

})


})
</script>