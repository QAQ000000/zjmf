<div class="p-3 text-dark sub2api-delivery">
    @if($delivered ?? false)
    <h5>兑换码已开通</h5>
    <p>兑换码面额：<strong>{{ $redeem_amount ?? '' }} 元</strong></p>
    <div class="form-group">
        <label for="sub2api-redeem-code">兑换码</label>
        <div class="input-group">
            <input id="sub2api-redeem-code" type="text" class="form-control" readonly value="{{ $redeem_code ?? '' }}" aria-label="兑换码">
            <div class="input-group-append">
                <button type="button" class="btn btn-primary" id="sub2api-copy-code">复制兑换码</button>
            </div>
        </div>
        <small id="sub2api-copy-message" role="status" aria-live="polite"></small>
    </div>
    @if($expires_at ?? false)
    <p>兑换截止时间：{{ $expires_at ?? '' }}</p>
    @endif
    <a class="btn btn-outline-primary" href="{{ $redeem_url ?? '' }}" target="_blank" rel="noopener noreferrer">前往兑换</a>
    <p class="text-muted mt-3">登录后输入兑换码即可充值。每张兑换码只能使用一次，请妥善保管。</p>
    <script>
    (function () {
        var button = document.getElementById('sub2api-copy-code');
        var input = document.getElementById('sub2api-redeem-code');
        var message = document.getElementById('sub2api-copy-message');
        function fallback() {
            input.focus();
            input.select();
            input.setSelectionRange(0, input.value.length);
            try {
                message.textContent = document.execCommand('copy') ? '已复制' : '请选中兑换码后手动复制';
            } catch (error) {
                message.textContent = '请选中兑换码后手动复制';
            }
        }
        button.addEventListener('click', function () {
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(input.value).then(function () {
                    message.textContent = '已复制';
                }, fallback);
            } else {
                fallback();
            }
        });
    }());
    </script>
    @else
    <h5>兑换码尚未交付</h5>
    <p>请完成付款并等待开通。如果已经付款且长时间没有兑换码，请联系管理员核对。</p>
    @endif
</div>
