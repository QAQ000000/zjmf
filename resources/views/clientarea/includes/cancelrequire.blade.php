<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<style>
  .w-100{
width: 100%;
  }
</style>
<div class="modal fade cancelrequire" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
<div class="modal-content">
  <div class="modal-header">
<h5 class="modal-title mt-0" id="myLargeModalLabel">{{ \App\Services\Theme\BladeRenderer::text((($Lang['out_service'] ?? null) ?? null)) }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
  <span aria-hidden="true">&times;</span>
</button>
  </div>
  <div class="modal-body">
<form>
  <input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
  <input type="hidden" name="id" value="{{ \App\Services\Theme\BladeRenderer::text((($Detail['host_data']['id'] ?? null) ?? null)) }}" />

  <div class="form-group row mb-4">
<label class="col-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancellation_time'] ?? null) ?? null)) }}</label>
<div class="col-8">
  <select class="form-control selectpicker second_type w-100" data-style="btn-default" name="type">
<option value="Immediate">{{ \App\Services\Theme\BladeRenderer::text((($Lang['immediately'] ?? null) ?? null)) }}</option>
<option value="Endofbilling">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cycle_end'] ?? null) ?? null)) }}</option>
  </select>
</div>
  </div>

  <div class="form-group row mb-4">
<label class="col-3 col-form-label text-right">{{ \App\Services\Theme\BladeRenderer::text((($Lang['reason_cancellation'] ?? null) ?? null)) }}</label>
<div class="col-8">
  <select class="form-control selectpicker second_type w-100" data-style="btn-default" name="temp_reason">
@foreach((($Cancel['cancelist'] ?? null) ?? []) as $item)
<option value="{{ \App\Services\Theme\BladeRenderer::text((($item['reason'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($item['reason'] ?? null) ?? null)) }}</option>
@endforeach
<option value="other">{{ \App\Services\Theme\BladeRenderer::text((($Lang['other'] ?? null) ?? null)) }}</option>
  </select>
</div>
  </div>

  <div class="form-group row mb-4" style="display:none;">
<label class="col-3 col-form-label text-right"></label>
<div class="col-8">
  <textarea class="form-control" maxlength="225" rows="3" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_reason'] ?? null) ?? null)) }}" name="reason"
value="{{ \App\Services\Theme\BladeRenderer::text((($Cancel['cancelist'][0]['reason'] ?? null) ?? null)) }}"></textarea>
</div>
  </div>

</form>

<div class="modal-footer">
  <button type="button" class="btn btn-primary waves-effect waves-light" onClick="cancelrequest()">{{ \App\Services\Theme\BladeRenderer::text((($Lang['submit'] ?? null) ?? null)) }}</button>
  <button type="button" class="btn btn-secondary waves-effect" data-dismiss="modal">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cancel'] ?? null) ?? null)) }}</button>

</div>

  </div>
</div>
  </div>
</div>



<script>

  var WebUrl = '/';
  $('.cancelrequire textarea[name="reason"]').val($('.cancelrequire select[name="temp_reason"]').val())
  $('.cancelrequire select[name="temp_reason"]').change(function () {
if ($(this).val() == "other") {
  $('.cancelrequire textarea[name="reason"]').val('');
  $('.cancelrequire textarea[name="reason"]').parents('.form-group').show();
} else {
  $('.cancelrequire textarea[name="reason"]').val($(this).val())
  $('.cancelrequire textarea[name="reason"]').parents('.form-group').hide();
}
  })

  function cancelrequest() {
$('.cancelrequire').modal('hide');
var content = '';
var type = $('.cancelrequire select[name="type"]').val();
if (type == 'Immediate') {
  content = '这将会立刻删除您的产品，操作不可逆，所有数据丢失';
} else {
  content = '产品将会在到期当天被立刻删除，操作不可逆，所有数据丢失';
}
getModalConfirm(content, function () {
  $.ajax({
url: WebUrl + 'host/cancel',
type: 'POST',
data: $('.cancelrequire form').serialize(),
success: function (data) {
  if (data.status == '200') {
toastr.success(data.msg);
setTimeout(function () {
  window.location.reload();
}, 1000)
  } else {
toastr.error(data.msg);
  }
}
  });
})
  }
</script><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
