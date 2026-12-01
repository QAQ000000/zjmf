<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<div class="form-inline">
<span>{{ (($Lang['common'] ?? null) ?? null) }} {{ ($Total ?? null) }} {{ (($Lang['strips'] ?? null) ?? null) }}</span>
<span class="mx-2">
{{ (($Lang['each_page'] ?? null) ?? null) }}<select class="form-control selectpicker" data-style="btn-default" name="" id="limitSel">
<option value="10" @if($Limit==10)selected{{ '' }}@endif()>10</option>
<option value="15" @if($Limit==15)selected{{ '' }}@endif()>15</option>
<option value="20" @if($Limit==20)selected{{ '' }}@endif()>20</option>
<option value="50" @if($Limit==50)selected{{ '' }}@endif()>50</option>
<option value="100" @if($Limit==100)selected{{ '' }}@endif()>100</option>
</select>
{{ (($Lang['strips'] ?? null) ?? null) }}</span>
</div>
</div>
<ul class="pagination pagination-sm">
{{ ($Pages ?? null) }}</ul>
</div>
</div>

<script>
$(function () {

// 每页数量选择改变
$('#limitSel').on('change', function () {
if ('{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['action'] ?? null) ?? null)) !!}') {
location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?action={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['action'] ?? null) ?? null)) !!}&keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
} else {
location.href = '{!! \App\Services\Theme\ThemeOutput::jsFragment($url ?? '[url]') !!}?keywords={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['keywords'] ?? null) ?? null)) !!}&sort={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['sort'] ?? null) ?? null)) !!}&orderby={!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
}

})


})
</script>