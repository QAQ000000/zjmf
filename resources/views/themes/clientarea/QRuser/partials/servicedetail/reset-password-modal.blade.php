<!-- 重置密码弹窗 -->
<div class="modal fade" id="moduleResetPass" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title mt-0">{{ $Lang['reset_password'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <form id="resetPassword">
                <div class="modal-body">
                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end">{{ $Lang['password'] ?? '' }}</label>
                        <div class="col-md-6">
                            <input type="text" class="form-control getPassword" name="password">
                        </div>
                        <div class="col-md-1 fs-18 d-flex align-items-center">
                            <i class="fas fa-dice create_random_pass pointer" onclick="create_random_pass()"></i>
                        </div>
                        <label id="module-reset-password-error-tip" class="control-label error-tip" for="password"></label>
                    </div>
                    <x-qruser.alert variant="danger">
                        {{ $Lang['reset_pwd_tip_one'] ?? '' }}<br>
                        {{ $Lang['reset_pwd_tip_two'] ?? '' }}<br>
                        {{ $Lang['reset_pwd_tip_three'] ?? '' }}
                    </x-qruser.alert>
                    <div class="form-group row mb-4">
                        <label for="horizontal-firstname-input" class="col-md-3 col-form-label d-flex justify-content-end">强制关机</label>
                        <div class="col-md-6 pt-9">
                            <label>
                                <input type="checkbox" class="mr-1 getForce" id="force" name="force">同意强制关机
                            </label>
                        </div>
                        <label id="force-error-tip" class="control-label error-tip" for="force">请同意强制关机</label>
                    </div>
                </div>
                <input type="hidden" name="func" value="crack_pass">
                <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
                <button type="button" class="btn btn-primary submit" onclick="moduleResetPass($(this))">{{ $Lang['determine'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
