<div class="modal fade" id="alternativeSecondModal" tabindex="-1" role="dialog" aria-labelledby="alternativeSecondTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="alternativeSecondTitle">{{ $Lang['secondary_verification'] ?? '二次验证' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
            </div>
            <form id="alternativeSecondForm">
                <div class="modal-body">
                    <div class="form-group">
                        <select class="form-control" name="channel" aria-label="二次验证方式"></select>
                    </div>
                    <div class="input-group">
                        <input class="form-control" name="code" placeholder="{{ $Lang['please_enter_code'] ?? '请输入验证码' }}" aria-label="二次验证码" autocomplete="one-time-code" inputmode="numeric" maxlength="6" required>
                        <div class="input-group-append"><button class="btn btn-primary" type="button" data-second-send aria-label="发送二次验证码">{{ $Lang['get_code'] ?? '获取验证码' }}</button></div>
                    </div>
                    <p role="alert" class="text-danger mt-2 mb-0" data-second-error hidden></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '取消' }}</button>
                    <button type="submit" class="btn btn-primary">确认登录</button>
                </div>
            </form>
        </div>
    </div>
</div>
