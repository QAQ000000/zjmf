@use('App\Services\Theme\ThemeOutput', 'Theme')
<!-- getModal 自定义body弹窗 -->
<div class="modal fade" id="customModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="customTitle">{{ $Lang['prompt'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body" id="customBody">

</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
<button type="button" class="btn btn-primary" id="customSureBtn">{{ $Lang['determine'] ?? '' }}</button>
</div>
</div>
</div>
</div>
<script type="text/javascript">
  $(function () {

  });
  function deleteConfirm(action, title, text, data) {
if (!title) {
  title = '{!! Theme::jsFragment(($Lang['prompt'] ?? null)) !!}';
}
if (text) {
  content = '<div class="d-flex align-items-center"><i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i> ' + text + '</div>';
  area = ['420px'];
} else {
  content = $('.' + action).html();
  area = ['500px'];
}
$('#customModal').modal('show')
$('#customBody').html(content)
$(document).off('click.zjmfDeleteConfirm', '#customSureBtn').on('click.zjmfDeleteConfirm', '#customSureBtn', function () {
var button = $(this);
if (button.data('zjmfDeleteSubmitting')) return;
var WebUrl = '/';
var payload;
if (data && !$('#customBody').find('form').eq(0).serialize()) {
payload = data;
} else {
payload = $('#customBody').find('form').eq(0).serialize();
}
button.data('zjmfDeleteSubmitting', true).prop('disabled', true);
var succeeded = false;
$.ajax({
url: WebUrl + action + '/' + payload.id,
type: 'DELETE',
data: payload,
dataType: 'json',
beforeSend: function () {
},
success: function (data) {
if (data && data.status == '200') {
succeeded = true;
toastr.success(data.msg);

location.reload()
} else {
toastr.error(data && data.msg || '请求失败，请稍后重试');
}
},
error: function (xhr) {
toastr.error(xhr && xhr.responseJSON && xhr.responseJSON.msg || '请求失败，请稍后重试');
},
complete: function () {
if (!succeeded) button.prop('disabled', false).removeData('zjmfDeleteSubmitting');
}
});
});

  }
</script>
