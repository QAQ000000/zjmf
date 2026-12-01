<!--登录二次验证 模态框-->
<div class="modal fade" id="secondVerifyModal" tabindex="-1" role="dialog" aria-labelledby="secondVerifyModal"
 aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title">{{ $Lang['secondary_verification'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<form>
<input type="hidden" value="{{ $Token ?? '' }}" />
<input type="hidden" value="closed" name="action" />
<div class="form-group row mb-4">
<label class="col-sm-3 col-form-label text-right">{{ $Lang['verification_method'] ?? '' }}</label>
<div class="col-sm-8">
<select class="form-control" class="second_type" name="type" id="secondVerifyType">

</select>
</div>
</div>
<!--忘记密码-->

<div class="form-group row mb-0">
<label class="col-sm-3 col-form-label text-right">{{ $Lang['verification_code'] ?? '' }}</label>
<div class="col-sm-8">
<div class="input-group">
<input type="text" name="code" id="secondVerifyCode" class="form-control" placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
<div class="input-group-append" style="height:46px;" id="getCodeBox">
<button class="btn btn-secondary"  type="button"  onclick="getCode(this,'login/second_verify_send')"  style="line-height:33px;" type="button">{{ $Lang['get_code'] ?? '' }}</button>
</div>
</div>
</div>
</div>
</form>
</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
<button type="button" class="btn btn-primary mr-2" id="secondVerifySubmit">{{ $Lang['determine'] ?? '' }}</button>
</div>
</div>
</div>
</div>
