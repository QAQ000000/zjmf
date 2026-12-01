@if(($Verify['is_captcha'] ?? null)==1)
@if(($positon ?? null)=='top')
<div class="form-group {{ $type ?? '[type]' }}">
<li class="code">
<input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}"@else()id="captcha_{{ $type ?? '[type]' }}"@endif() type="text" name="captcha" class="input-skin" placeholder="{{ (($Lang['name_captcha'] ?? null) ?? null) }}" />
<img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}"@else()id="{{ $type ?? '[type]' }}"@endif() class="imgCode" alt="{{ (($Lang['captcha'] ?? null) ?? null) }}" onClick="getVerify('{{ $type ?? '[type]' }}')">
</li>
</div>
@else()


<div class="form-group row">
  <div class="col-sm-8">
<div class="input-group">
  <input @if(isset($id))id="captcha_{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}"@else()id="captcha_{{ $type ?? '[type]' }}"@endif() type="text" name="captcha" class="form-control "  placeholder="{{ (($Lang['name_captcha'] ?? null) ?? null) }}" />
  <div class="input-group-append">
<img @if(isset($id))id="{{ $type ?? '[type]' }}{{ $id ?? '[id]' }}"@else() id="{{ $type ?? '[type]' }}"@endif()  width="120px" class="border pointer" alt="{{ (($Lang['captcha'] ?? null) ?? null) }}" onClick="getVerify('{{ $type ?? '[type]' }}','{{ $id ?? '[id]' }}')">
  </div>
</div>
  </div>
</div>
@endif()



<script>
  getVerify('{{ $type ?? '[type]' }}','{{ $id ?? '[id]' }}')

</script>
@endif()