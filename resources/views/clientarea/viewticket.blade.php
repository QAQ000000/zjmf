@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')

@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif()

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => ''])
@endif()

@include('clientarea.includes.modal')
<link href="@themeAsset('assets/libs/bootstrap-rating/bootstrap-rating.css')"
rel="stylesheet" />
<script>

function adminScore(rid, type) {
const star = $(`#starRating${rid}`).val();
const obj = {
rid,
type,
star,
tid: '{!! \App\Services\Theme\ThemeOutput::jsFragment((($themeQuery['tid'] ?? null) ?? null)) !!}'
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
style="background-color: {{ (($ViewTicket['ticket']['status']['color'] ?? null) ?? null) }};">{{ (($ViewTicket['ticket']['status']['title'] ?? null) ?? null) }}</span>
#{{ (($ViewTicket['ticket']['tid'] ?? null) ?? null) }} - {{ (($ViewTicket['ticket']['title'] ?? null) ?? null) }}
@if(($ViewTicket['ticket']['status']['id'] ?? null) != "4")
<div class="ticket-actions float-sm-right mt-3 mt-sm-0">
<a href="javascript: getModal('ticket/close', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['close_work_order'] ?? null) ?? null)) !!}', '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['close_the_job'] ?? null) ?? null)) !!}', {tid: {{ \App\Services\Theme\ThemeOutput::json((($ViewTicket['ticket']['tid'] ?? null) ?? null)) }}, token: '{!! \App\Services\Theme\ThemeOutput::jsFragment(($Token ?? null)) !!}'}, function(){location.href = '/supporttickets'});"
class="btn btn-danger btn-sm">
<i class="fas fa-times fa-fw"></i>
{{ (($Lang['close_work_order'] ?? null) ?? null) }}</a>
</div>
@endif()
</h4>
<p class="px-3 mb-0">{{ (($Lang['creation_time'] ?? null) ?? null) }}：{{ date("Y-m-d H:i", is_numeric((($ViewTicket['ticket']['create_time'] ?? null) ?? null)) ? (int)(($ViewTicket['ticket']['create_time'] ?? null) ?? null) : (int)strtotime((string)(($ViewTicket['ticket']['create_time'] ?? null) ?? null))) }}</p>
<div class="d-flex p-3">
<span class="mr-3">{{ (($lang['work_order_department'] ?? null) ?? null) }}：{{ (($ViewTicket['ticket']['department']['name'] ?? null) ?? null) }}</span>
<span>{{ (($Lang['product'] ?? null) ?? null) }}：{{ (($ViewTicket['ticket']['host'] ?? null) ?? null) }}</span>
</div>

</div>

<div class="card-body p-0" style="background-color: #f4f5f8;">
@foreach((($ViewTicket['list'] ?? null) ?? []) as $reply)
<div class="ticket-reply card mb-3 @if(($reply['admin'] ?? null))admin{{ '' }}@endif()">
<div class="post-by">
<div class="post-user">
<span class="mr-2 badge badge-@if(($reply['admin'] ?? null))primary{{ '' }}@else()success{{ '' }}@endif()">{{ (($reply['user_type'] ?? null) ?? null) }}</span>
{{ (($reply['realname'] ?? null) ?? null) }}</div>
<div class="post-date">
{{ (($reply['format_time'] ?? null) ?? null) }}</div>
</div>
<div class="message p-3">
<div>{{ (($reply['content'] ?? null) ?? null) }}</div>
@if(($reply['attachment'] ?? null))
<div>{{ (($Lang['enclosure'] ?? null) ?? null) }}：</div>
@foreach((($reply['attachment'] ?? null) ?? []) as $attachments)
<div>
<a href="http://{{ ($attachments ?? null) }}" target="_blank">{{ (substr($attachments,strpos($attachments,"^")+1) ?? null) }}</a>
</div>
@endforeach()
@endif()

@if(($reply['admin'] ?? null))
<div class="justify-content-end align-items-center"
style="display:{{ (($ViewTicket['feedback_request'] ?? null) == '0'?'none':'flex' ?? null) }}">
<input type="hidden" class="rating" id="starRating{{ (($reply['id'] ?? null) ?? null) }}" data-filled="mdi mdi-star text-warning"
data-empty="mdi mdi-star-outline text-muted" onchange="adminScore('{!! \App\Services\Theme\ThemeOutput::jsFragment((($reply['id'] ?? null) ?? null)) !!}','{!! \App\Services\Theme\ThemeOutput::jsFragment((($reply['type'] ?? null) ?? null)) !!}')" @if(($reply['star'] ?? null) !='0') disabled @endif() value="{{ (($reply['star'] ?? null) ?? null) }}" />
</div>
@endif()
</div>
</div>
@endforeach()
</div>

<div class="card" id="ticketReplyContainer">
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="tid" value="{{ (($ViewTicket['ticket']['tid'] ?? null) ?? null) }}" />
<input type="hidden" name="c" value="{{ (($ViewTicket['ticket']['c'] ?? null) ?? null) }}" />
<div class="card-body">
<h4 class="card-title">{{ (($Lang['reply'] ?? null) ?? null) }}</h4>
<div class="form-group">
@include('clientarea.includes.summernote', ['height' => '200'])
<textarea class="form-control" id="content" name="content" rows="10"
placeholder="{{ (($Lang['please_enter_question'] ?? null) ?? null) }}"></textarea>
</div>
<div class="form-group">
<label class="form-control-label" for="formrow-firstname-input">{{ (($Lang['enclosure'] ?? null) ?? null) }}</label>
<!-- @include('clientarea.supporttickets.supporttickets-customfields') -->
<div class="row" id="filelist">
 <div class="col-12 mb-2 filebox d-flex justify-content-between">
 <input type="file" class="form-control-file w-75" name="attachments[]">
 <a class="btn btn-danger deletefileBtn">{{ (($Lang['delete'] ?? null) ?? null) }}</a>
 </div>
</div>
<a class="btn btn-success mt-2" id="addFileBtn" onclick="addFileBtn()">{{ (($Lang['add_more'] ?? null) ?? null) }}</a>
</div>
<div class="form-group">
<div class="row">
<div class="col-lg-3 col-xs-6">
<button type="submit" class="btn btn-primary btn-block">{{ (($Lang['reply_work_order'] ?? null) ?? null) }}</button>
</div>
<div class="col-lg-3 col-xs-6">
<a href="supporttickets" class="btn btn-warning btn-block">{{ (($Lang['cancel'] ?? null) ?? null) }}</a>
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
<a class="btn btn-danger deletefileBtn">{!! \App\Services\Theme\ThemeOutput::jsFragment(e((($Lang['delete'] ?? null) ?? null))) !!}</a>
</div>
`
$('#filelist').append(fileHtml)

};

// 删除附件
$('#filelist').on('click', '.deletefileBtn', function () {
$(this).parent('.filebox').remove()
});
</script>
@endsection
