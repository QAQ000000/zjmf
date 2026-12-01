@if(($Verify['is_captcha'] ?? null)==1)
@if(($positon ?? null)=='top')
<div class="form-group @if($TplName != 'login')@else()pwdInputField zdjj{{ '' }}@endif() {{ $type ?? '[type]' }}">
  <div class="@if($TplName != 'login')input-group{{ '' }}@else()inputField{{ '' }}@endif()">
    <input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="captcha_{{ $type ?? '[type]' }}" @endif() type="text" name="captcha" class="@if($TplName != 'login')form-control{{ '' }}@else()iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha{{ '' }}@endif()" placeholder="{{ (($Lang['name_captcha'] ?? null) ?? null) }}" />
    <div class="input-group-append">
      <img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="{{ $type ?? '[type]' }}" @endif() width="120px!important;" class="border pointer" alt="{{ (($Lang['captcha'] ?? null) ?? null) }}" onClick="getVerify('{{ $type ?? '[type]' }}')">
    </div>
  </div>
</div>
@else()

<div class="form-group row">
  <label class="col-sm-3 col-form-label">{{ (($Lang['graphic'] ?? null) ?? null) }}{{ (($Lang['captcha'] ?? null) ?? null) }}</label>
  <div class="col-sm-8">
    <div class="input-group">
      <input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else()id="captcha_{{ $type ?? '[type]' }}" @endif() type="text" name="captcha" class="form-control " placeholder="{{ (($Lang['name_captcha'] ?? null) ?? null) }}" />
      <div class="input-group-append">
        <img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}" @else() id="{{ $type ?? '[type]' }}" @endif() width="120px" class="border pointer" alt="{{ (($Lang['captcha'] ?? null) ?? null) }}" onClick="getVerify('{{ $type ?? '[type]' }}','{{ $id ?? '[id]' }}')">
      </div>
    </div>
  </div>
</div>
@endif()



<script>
  getVerify('{{ $type ?? '[type]' }}','{{ $id ?? '[id]' }}')
</script>
@endif()