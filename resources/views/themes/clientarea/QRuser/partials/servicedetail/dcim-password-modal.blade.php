@use('App\Services\Theme\ThemeOutput', 'Theme')

<!-- 破解密码弹窗 -->
<div class="modal fade" id="dcimModuleResetPass" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ $Lang['crack_password'] ?? '' }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form id="crackPsdForm">
        <div class="modal-body">
          <div class="form-group row mb-0">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ $Lang['password'] ?? '' }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control getCrackPsd" name="password">
            </div>
            <div class="col-md-1 fs-18 d-flex align-items-center">
              <i class="fas fa-dice create_random_pass{{ ($zjmfDcim ?? false) ? ' pointer' : '' }}" onclick="create_random_pass()"></i>
            </div>
          </div>
          <label id="dcim-password-error-tip" class="control-label error-tip" for="password"></label>
          <div class="form-group row mb-4">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ $Lang['crack_other'] ?? '' }}</label>
            <div class="col-md-6">
              <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="dcimModuleResetPassOther" value="1"
                  onchange="dcimModuleResetPassOther($(this))">
                <label class="custom-control-label" for="dcimModuleResetPassOther">{{ $Lang['password_will_cracked'] ?? '' }}</label>
              </div>
            </div>
          </div>
          <div class="form-group row mb-4" style="display:none;" id="dcimModuleResetPassOtherUser">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ $Lang['custom_user'] ?? '' }}</label>
            <div class="col-md-6">
              <input type="text" class="form-control" name="user">
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
        <button type="button" class="btn btn-primary submit"
          onclick="dcimModuleResetPass($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['determine'] ?? '' }}</button>
      </div>
    </div>
  </div>
</div>
