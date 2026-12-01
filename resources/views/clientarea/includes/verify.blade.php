@if(($Verify['is_captcha'] ?? null)==1)
@if(($positon ?? null)=='top')
<div class="form-group {{ ($TplName != 'login') ? '' : ('pwdInputField zdjj') }} {{ $type ?? '[type]' }}">
  <div class="{{ ($TplName != 'login') ? ('input-group') : ('inputField') }}">
    <input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="captcha_{{ $type ?? '[type]' }}" @endif type="text" name="captcha" class="{{ ($TplName != 'login') ? ('form-control') : ('iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha') }}" placeholder="{{ $Lang['name_captcha'] ?? '' }}" />
    <div class="input-group-append">
      <img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="{{ $type ?? '[type]' }}" @endif width="120px!important;" class="border pointer" alt="{{ $Lang['captcha'] ?? '' }}" onClick="getVerify('{!! isset($type) ? \App\Services\Theme\ThemeOutput::jsFragment($type) : '[type]' !!}')">
    </div>
  </div>
</div>
@else

<div class="form-group row">
  <label class="col-sm-3 col-form-label">{{ $Lang['graphic'] ?? '' }}{{ $Lang['captcha'] ?? '' }}</label>
  <div class="col-sm-8">
    <div class="input-group">
      <input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="captcha_{{ $type ?? '[type]' }}" @endif type="text" name="captcha" class="form-control " placeholder="{{ $Lang['name_captcha'] ?? '' }}" />
      <div class="input-group-append">
        <img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else id="{{ $type ?? '[type]' }}" @endif width="120px" class="border pointer" alt="{{ $Lang['captcha'] ?? '' }}" onClick="getVerify('{!! isset($type) ? \App\Services\Theme\ThemeOutput::jsFragment($type) : '[type]' !!}','{!! isset($id) ? \App\Services\Theme\ThemeOutput::jsFragment($id) : '[id]' !!}')">
      </div>
    </div>
  </div>
</div>
@endif



<script>
  getVerify('{!! isset($type) ? \App\Services\Theme\ThemeOutput::jsFragment($type) : '[type]' !!}','{!! isset($id) ? \App\Services\Theme\ThemeOutput::jsFragment($id) : '[id]' !!}')
</script>
@endif