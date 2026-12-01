<div data-captcha-content hidden>
    <div data-captcha-picture class="{{ $captchaPictureClass ?? 'input-group' }}" hidden>
        <input id="captcha_{{ $type }}{{ $id ?? '' }}" type="text" name="captcha" class="{{ $captchaInputClass ?? 'form-control' }}" placeholder="{{ $Lang['name_captcha'] ?? $Lang['graphic_verification_code'] ?? '' }}" autocomplete="off" disabled>
        <div class="input-group-append">
            <button type="button" class="btn p-0" aria-label="{{ $Lang['captcha'] ?? __('Refresh captcha') }}" data-captcha-refresh>
                <img id="{{ $type }}{{ $id ?? '' }}" data-captcha-image class="{{ $captchaImageClass ?? 'border pointer' }}" alt="{{ $Lang['captcha'] ?? '' }}" width="120">
            </button>
        </div>
    </div>
    <div data-captcha-widget></div>
    <button type="button" class="btn btn-outline-primary btn-sm" data-captcha-show hidden>{{ $Lang['captcha'] ?? __('Verify') }}</button>
    <button type="button" class="btn btn-outline-primary btn-sm" data-captcha-retry hidden>{{ $Lang['captcha'] ?? __('Retry captcha') }}</button>
</div>
<input type="hidden" name="captcha_payload" disabled>
<input type="hidden" name="captcha_instance" disabled>
