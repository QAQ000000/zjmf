<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<div class="table-footer">
<div class="table-tools">

</div>
<div class="table-pagination">
<div class="table-pageinfo mr-2">
<div class="form-inline">
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['common'] ?? null) ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text(($Total ?? null)) }} {{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
<span class="mx-2">
{{ \App\Services\Theme\BladeRenderer::text((($Lang['each_page'] ?? null) ?? null)) }}<select class="form-control selectpicker" data-style="btn-default" name="" id="limitSel">
<option value="10" @if($Limit==10)selected<?php ?>@endif>10</option>
<option value="15" @if($Limit==15)selected<?php ?>@endif>15</option>
<option value="20" @if($Limit==20)selected<?php ?>@endif>20</option>
<option value="50" @if($Limit==50)selected<?php ?>@endif>50</option>
<option value="100" @if($Limit==100)selected<?php ?>@endif>100</option>
</select>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['strips'] ?? null) ?? null)) }}</span>
</div>
</div>
<ul class="pagination pagination-sm">
{{ \App\Services\Theme\BladeRenderer::text(($Pages ?? null)) }}</ul>
</div>
</div>

<script>
$(function () {

// 每页数量选择改变
$('#limitSel').on('change', function () {
if ('{!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}') {
location.href = '[url]?action={!! \think\View::scriptString((($Think['get']['action'] ?? null) ?? null)) !!}&keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
} else {
location.href = '[url]?keywords={!! \think\View::scriptString((($Think['get']['keywords'] ?? null) ?? null)) !!}&sort={!! \think\View::scriptString((($Think['get']['sort'] ?? null) ?? null)) !!}&orderby={!! \think\View::scriptString((($Think['get']['orderby'] ?? null) ?? null)) !!}&page=1&limit=' + $('#limitSel').val()
}

})


})
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
