<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if(($Verify['is_captcha'] ?? null)==1)
@if((($__includeAttrs['positon'] ?? null) ?? null)=='top')
<div class="form-group [type]">
<li class="code">
<input @if((($__includeAttrs['id'] ?? null) ?? null)==(($__includeAttrs['id'] ?? null) ?? '[id]'))id="captcha_[type][id]"@else<?php ?>id="captcha_[type]"@endif type="text" name="captcha" class="input-skin" placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_captcha'] ?? null) ?? null)) }}" />
<img @if((($__includeAttrs['id'] ?? null) ?? null)==(($__includeAttrs['id'] ?? null) ?? '[id]'))id="[type][id]"@else<?php ?>id="[type]"@endif class="imgCode" alt="{{ \App\Services\Theme\BladeRenderer::text((($Lang['captcha'] ?? null) ?? null)) }}" onClick="getVerify('[type]')">
</li>
</div>
@else


<div class="form-group row">
  <div class="col-sm-8">
<div class="input-group">
  <input @if((($__includeAttrs['id'] ?? null) ?? null)==(($__includeAttrs['id'] ?? null) ?? '[id]'))id="captcha_[type][id]"@else<?php ?>id="captcha_[type]"@endif type="text" name="captcha" class="form-control "  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['name_captcha'] ?? null) ?? null)) }}" />
  <div class="input-group-append">
<img @if((($__includeAttrs['id'] ?? null) ?? null)==(($__includeAttrs['id'] ?? null) ?? '[id]'))id="[type][id]"@else id="[type]"@endif  width="120px" class="border pointer" alt="{{ \App\Services\Theme\BladeRenderer::text((($Lang['captcha'] ?? null) ?? null)) }}" onClick="getVerify('[type]','[id]')">
  </div>
</div>
  </div>
</div>
@endif



<script>
  getVerify('[type]','[id]')

</script>
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
