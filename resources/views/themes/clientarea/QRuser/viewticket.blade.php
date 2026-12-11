@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::partials.ticket-styles')

@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => ''])
@endif

@include('theme::includes.modal')
<link href="@themeAsset('assets/libs/bootstrap-rating/bootstrap-rating.css')"
rel="stylesheet" />
<script>

function adminScore(rid, type) {
const star = $(`#starRating${rid}`).val();
const obj = {
rid,
type,
star,
tid: '{!! Theme::jsFragment(($themeQuery['tid'] ?? null)) !!}'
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
<x-qruser.card class="mb-3">


<h4 class="card-title mb-0 p-3">
<x-qruser.ticket-status :status="$ViewTicket['ticket']['status'] ?? []" class="mr-2 px-3 py-2" />
#{{ $ViewTicket['ticket']['tid'] ?? '' }} - {{ $ViewTicket['ticket']['title'] ?? '' }}
@if(($ViewTicket['ticket']['status']['id'] ?? null) != "4")
<div class="ticket-actions float-sm-right mt-3 mt-sm-0">
<a href="javascript: getModal('ticket/close', '{!! Theme::jsFragment(($Lang['close_work_order'] ?? null)) !!}', '{!! Theme::jsFragment(($Lang['close_the_job'] ?? null)) !!}', {tid: {{ Js::encode(($ViewTicket['ticket']['tid'] ?? null)) }}, token: '{!! Theme::jsFragment(($Token ?? null)) !!}'}, function(){location.href = '/supporttickets'});"
class="btn btn-danger btn-sm qr-button">
<i class="fas fa-times fa-fw"></i>
{{ $Lang['close_work_order'] ?? '' }}</a>
</div>
@endif
</h4>
<p class="px-3 mb-0">{{ $Lang['creation_time'] ?? '' }}：{{ date("Y-m-d H:i", is_numeric(($ViewTicket['ticket']['create_time'] ?? null)) ? (int)($ViewTicket['ticket']['create_time'] ?? null) : (int)strtotime((string)($ViewTicket['ticket']['create_time'] ?? null))) }}</p>
<div class="d-flex p-3">
<span class="mr-3">{{ $Lang['work_order_department'] ?? '' }}：{{ $ViewTicket['ticket']['department']['name'] ?? '' }}</span>
<span>{{ $Lang['product'] ?? '' }}：{{ $ViewTicket['ticket']['host'] ?? '' }}</span>
</div>

</x-qruser.card>

<div class="card-body p-0 qr-ticket-thread">
@foreach(($ViewTicket['list'] ?? []) as $reply)
<x-qruser.card :class="'ticket-reply mb-3'.(!empty($reply['admin']) ? ' admin' : '')">
<div class="post-by">
<div class="post-user">
<x-qruser.status class="mr-2" :variant="!empty($reply['admin']) ? 'primary' : 'success'">{{ $reply['user_type'] ?? '' }}</x-qruser.status>
{{ $reply['realname'] ?? '' }}</div>
<div class="post-date">
{{ $reply['format_time'] ?? '' }}</div>
</div>
<div class="message p-3">
<div style="white-space: pre-wrap">{!! Theme::html($reply['content'] ?? '') !!}</div>
@if(($reply['attachment'] ?? null))
<div>{{ $Lang['enclosure'] ?? '' }}：</div>
@foreach(($reply['attachment'] ?? []) as $attachments)
<div>
<a href="http://{{ $attachments ?? '' }}" target="_blank">{{ (substr($attachments,strpos($attachments,"^")+1) ?? null) }}</a>
</div>
@endforeach
@endif

@if(($reply['admin'] ?? null))
<div class="justify-content-end align-items-center"
style="display:{{ (($ViewTicket['feedback_request'] ?? null) == '0'?'none':'flex' ?? null) }}">
<input type="hidden" class="rating" id="starRating{{ $reply['id'] ?? '' }}" data-filled="mdi mdi-star text-warning"
data-empty="mdi mdi-star-outline text-muted" onchange="adminScore('{!! Theme::jsFragment(($reply['id'] ?? null)) !!}','{!! Theme::jsFragment(($reply['type'] ?? null)) !!}')" {{ (($reply['star'] ?? null) !='0') ? (' disabled ') : '' }} value="{{ $reply['star'] ?? '' }}" />
</div>
@endif
</div>
</x-qruser.card>
@endforeach
</div>

<x-qruser.card id="ticketReplyContainer">
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="tid" value="{{ $ViewTicket['ticket']['tid'] ?? '' }}" />
<input type="hidden" name="c" value="{{ $ViewTicket['ticket']['c'] ?? '' }}" />
<div class="card-body">
<h4 class="card-title">{{ $Lang['reply'] ?? '' }}</h4>
<div class="form-group">
@include('theme::includes.summernote', ['height' => '200'])
<x-qruser.field type="textarea" id="content" name="content" rows="10" :placeholder="$Lang['please_enter_question'] ?? ''" />
</div>
<div class="form-group">
<label class="form-control-label" for="formrow-firstname-input">{{ $Lang['enclosure'] ?? '' }}</label>
<!-- @include('theme::supporttickets.supporttickets-customfields') -->
<div class="row" id="filelist">
 <div class="col-12 mb-2 filebox d-flex justify-content-between">
 <input type="file" class="form-control-file w-75 qr-ticket-attachment" name="attachments[]">
 <a class="btn btn-danger qr-button deletefileBtn">{{ $Lang['delete'] ?? '' }}</a>
 </div>
</div>
<a class="btn btn-success qr-button mt-2" id="addFileBtn" onclick="addFileBtn()">{{ $Lang['add_more'] ?? '' }}</a>
</div>
<div class="form-group">
<div class="row">
<div class="col-lg-3 col-xs-6">
<x-qruser.button type="submit" class="btn-block">{{ $Lang['reply_work_order'] ?? '' }}</x-qruser.button>
</div>
<div class="col-lg-3 col-xs-6">
<x-qruser.button href="supporttickets" variant="outline-secondary" class="btn-block qr-ticket-cancel">{{ $Lang['cancel'] ?? '' }}</x-qruser.button>
</div>
</div>
</div>
</div>
</form>
</x-qruser.card>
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
<input type="file" class="form-control-file w-75 qr-ticket-attachment" name="attachments[]">
<a class="btn btn-danger qr-button deletefileBtn">{!! Theme::jsFragment(e(($Lang['delete'] ?? null))) !!}</a>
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
