<div data-renew-promo data-currency="{{ $renewCurrency['prefix'] ?? '' }}">
    @if(!empty($RenewInvoice))
        <input type="hidden" name="renew_invoice" value="{{ $RenewInvoice }}">
        <p class="text-muted mb-2">确认续费后将替换未付账单 #{{ $RenewInvoice }}。</p>
    @endif
    <button type="button" class="btn btn-link p-0" data-open-promo @if(!empty($RenewInvoice) || !empty($RenewPromoInput)) hidden @endif>使用优惠码</button>
    <div data-promo-panel @if(empty($RenewInvoice) && empty($RenewPromoInput)) hidden @endif>
        <div class="input-group" style="max-width: 360px">
            <input type="text" class="form-control" data-promo-input value="{{ $RenewPromoInput ?? '' }}" aria-label="续费优惠码" maxlength="50" autocomplete="off" placeholder="输入续费优惠码">
            <div class="input-group-append">
                <button type="button" class="btn btn-outline-primary" data-apply-promo>使用</button>
                <button type="button" class="btn btn-outline-secondary" data-remove-promo hidden>移除</button>
            </div>
        </div>
        <input type="hidden" name="renew_promo" value="">
        <input type="hidden" name="renew_quote" value="">
    </div>
    <div class="text-danger mt-1" role="alert" data-promo-error hidden></div>
    <div class="text-muted mt-2" aria-live="polite" data-promo-summary hidden></div>
</div>
