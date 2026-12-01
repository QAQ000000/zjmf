@include('theme::includes.captcha-script')
@php
    $type = $type ?? '[type]';
    $captchaTop = ($positon ?? null) === 'top';
    $captchaLogin = ($TplName ?? null) === 'login';
    $captchaPictureClass = $captchaLogin ? 'inputField' : 'input-group';
    $captchaInputClass = $captchaLogin ? 'iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha' : 'form-control';
@endphp
<div data-captcha-purpose="{{ $type }}" data-captcha-suffix="{{ $id ?? '' }}" class="{{ $captchaTop ? $type : '' }}">
    @if($captchaTop)
        <div data-captcha-layout hidden class="form-group {{ $captchaLogin ? 'pwdInputField zdjj' : '' }}">
            @include('theme::includes.captcha-fields')
        </div>
    @else
        <div data-captcha-layout hidden class="form-group row">
            <label class="col-sm-3 col-form-label">{{ $Lang['graphic'] ?? '' }}{{ $Lang['captcha'] ?? '' }}</label>
            <div class="col-sm-8">
                @include('theme::includes.captcha-fields')
            </div>
        </div>
    @endif
</div>
