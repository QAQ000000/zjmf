<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>

@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => '',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@include('clientarea.includes.modal', ['themeAutoInclude' => false, '__includeAttrs' => []])
<link href="@themeAsset('assets/libs/bootstrap-rating/bootstrap-rating.css')"
rel="stylesheet" />
<script>

function adminScore(rid, type) {
const star = $(`#starRating${rid}`).val();
const obj = {
rid,
type,
star,
tid: '{!! \think\View::scriptString((($Think['get']['tid'] ?? null) ?? null)) !!}'
}
$.ajax({
type: "post",
url: '/ticket/evaluate',
data: obj,
success: function (data) {
if (data.status !== 200) {
toastr.error(data.msg)
return
}
toastr.success(data.msg)
$(`#starRating${rid}`).attr("disabled", true);
}
});
}
</script>
<div class="row">
<div class="col-12">
<div class="card mb-3">


<h4 class="card-title mb-0 p-3">
<span class="mr-2 px-3 py-2 badge badge-dark"
style="background-color: {{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['status']['color'] ?? null) ?? null)) }};">{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['status']['title'] ?? null) ?? null)) }}</span>
#{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['tid'] ?? null) ?? null)) }} - {{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['title'] ?? null) ?? null)) }}
@if(($ViewTicket['ticket']['status']['id'] ?? null) != "4")
<div class="ticket-actions float-sm-right mt-3 mt-sm-0">
<a href="javascript: getModal('ticket/close', '{!! \think\View::scriptString((($Lang['close_work_order'] ?? null) ?? null)) !!}', '{!! \think\View::scriptString((($Lang['close_the_job'] ?? null) ?? null)) !!}', {tid: {{ \App\Services\Theme\BladeRenderer::text(\think\View::scriptJson((($ViewTicket['ticket']['tid'] ?? null) ?? null))) }}, token: '{!! \think\View::scriptString(($Token ?? null)) !!}'}, function(){location.href = '/supporttickets'});"
class="btn btn-danger btn-sm">
<i class="fas fa-times fa-fw"></i>
{{ \App\Services\Theme\BladeRenderer::text((($Lang['close_work_order'] ?? null) ?? null)) }}</a>
</div>
@endif
</h4>
<p class="px-3 mb-0">{{ \App\Services\Theme\BladeRenderer::text((($Lang['creation_time'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text(date("Y-m-d H:i", is_numeric((($ViewTicket['ticket']['create_time'] ?? null) ?? null)) ? (int)(($ViewTicket['ticket']['create_time'] ?? null) ?? null) : (int)strtotime((string)(($ViewTicket['ticket']['create_time'] ?? null) ?? null)))) }}</p>
<div class="d-flex p-3">
<span class="mr-3">{{ \App\Services\Theme\BladeRenderer::text((($lang['work_order_department'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['department']['name'] ?? null) ?? null)) }}</span>
<span>{{ \App\Services\Theme\BladeRenderer::text((($Lang['product'] ?? null) ?? null)) }}：{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['host'] ?? null) ?? null)) }}</span>
</div>

</div>

<div class="card-body p-0" style="background-color: #f4f5f8;">
@foreach((($ViewTicket['list'] ?? null) ?? []) as $reply)
<div class="ticket-reply card mb-3 @if(($reply['admin'] ?? null))admin<?php ?>@endif">
<div class="post-by">
<div class="post-user">
<span class="mr-2 badge badge-@if(($reply['admin'] ?? null))primary<?php ?>@else<?php ?>success<?php ?>@endif">{{ \App\Services\Theme\BladeRenderer::text((($reply['user_type'] ?? null) ?? null)) }}</span>
{{ \App\Services\Theme\BladeRenderer::text((($reply['realname'] ?? null) ?? null)) }}</div>
<div class="post-date">
{{ \App\Services\Theme\BladeRenderer::text((($reply['format_time'] ?? null) ?? null)) }}</div>
</div>
<div class="message p-3">
<div>{{ \App\Services\Theme\BladeRenderer::text((($reply['content'] ?? null) ?? null)) }}</div>
@if(($reply['attachment'] ?? null))
<div>{{ \App\Services\Theme\BladeRenderer::text((($Lang['enclosure'] ?? null) ?? null)) }}：</div>
@foreach((($reply['attachment'] ?? null) ?? []) as $attachments)
<div>
<a href="http://{{ \App\Services\Theme\BladeRenderer::text(($attachments ?? null)) }}" target="_blank">{{ \App\Services\Theme\BladeRenderer::text((substr($attachments,strpos($attachments,"^")+1) ?? null)) }}</a>
</div>
@endforeach
@endif

@if(($reply['admin'] ?? null))
<div class="justify-content-end align-items-center"
style="display:{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['feedback_request'] ?? null) == '0'?'none':'flex' ?? null)) }}">
<input type="hidden" class="rating" id="starRating{{ \App\Services\Theme\BladeRenderer::text((($reply['id'] ?? null) ?? null)) }}" data-filled="mdi mdi-star text-warning"
data-empty="mdi mdi-star-outline text-muted" onchange="adminScore('{!! \think\View::scriptString((($reply['id'] ?? null) ?? null)) !!}','{!! \think\View::scriptString((($reply['type'] ?? null) ?? null)) !!}')" @if(($reply['star'] ?? null) !='0') disabled @endif value="{{ \App\Services\Theme\BladeRenderer::text((($reply['star'] ?? null) ?? null)) }}" />
</div>
@endif
</div>
</div>
@endforeach
</div>

<div class="card" id="ticketReplyContainer">
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="tid" value="{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['tid'] ?? null) ?? null)) }}" />
<input type="hidden" name="c" value="{{ \App\Services\Theme\BladeRenderer::text((($ViewTicket['ticket']['c'] ?? null) ?? null)) }}" />
<div class="card-body">
<h4 class="card-title">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reply'] ?? null) ?? null)) }}</h4>
<div class="form-group">
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'height' => '200',
), get_defined_vars()))@php(ob_start())@include('clientarea.includes.summernote', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
<textarea class="form-control" id="content" name="content" rows="10"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_question'] ?? null) ?? null)) }}"></textarea>
</div>
<div class="form-group">
<label class="form-control-label" for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['enclosure'] ?? null) ?? null)) }}</label>
<!-- @include('clientarea.supporttickets.supporttickets-customfields', ['themeAutoInclude' => false, '__includeAttrs' => []]) -->
<div class="row" id="filelist">
 <div class="col-12 mb-2 filebox d-flex justify-content-between">
 <input type="file" class="form-control-file w-75" name="attachments[]">
 <a class="btn btn-danger deletefileBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['delete'] ?? null) ?? null)) }}</a>
 </div>
</div>
<a class="btn btn-success mt-2" id="addFileBtn" onclick="addFileBtn()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['add_more'] ?? null) ?? null)) }}</a>
</div>
<div class="form-group">
<div class="row">
<div class="col-lg-3 col-xs-6">
<button type="submit" class="btn btn-primary btn-block">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reply_work_order'] ?? null) ?? null)) }}</button>
</div>
<div class="col-lg-3 col-xs-6">
<a href="supporttickets" class="btn btn-warning btn-block">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</a>
</div>
</div>
</div>
</div>
</form>
</div>
</div>

</div>
<script src="@themeAsset('assets/libs/bootstrap-rating/bootstrap-rating.min.js')"></script>
<script src="@themeAsset('assets/js/rating-init.js')"></script>
<script>

function addFileBtn()
{
// 添加更多附件
var fileHtml = `
<div class="col-12 mb-2 filebox d-flex justify-content-between">
<input type="file" class="form-control-file w-75" name="attachments[]">
<a class="btn btn-danger deletefileBtn">{!! \think\View::scriptString(\think\View::escapeText((($Lang['delete'] ?? null) ?? null))) !!}</a>
</div>
`
$('#filelist').append(fileHtml)

};

// 删除附件
$('#filelist').on('click', '.deletefileBtn', function () {
$(this).parent('.filebox').remove()
});
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
