{if $Verify.is_captcha==1}
{if [positon]=='top'}
<div class="form-group {if $TplName != 'login' }{else/}pwdInputField zdjj{/if} [type]">
  <div class="{if $TplName != 'login' }input-group{else/}inputField{/if}">
    <input {if [id]=='[id]' }id="captcha_[type][id]" {else}id="captcha_[type]" {/if} type="text" name="captcha" class="{if $TplName != 'login' }form-control{else/}iam-input-text ng-pristine ng-untouched ng-valid ng-valid-maxlength captcha{/if}" placeholder="{$Lang.name_captcha}" />
    <div class="input-group-append">
      <img {if [id]=='[id]' }id="[type][id]" {else}id="[type]" {/if} width="120px!important;" class="border pointer" alt="{$Lang.captcha}" onClick="getVerify('[type]')">
    </div>
  </div>
</div>
{else}

<div class="form-group row">
  <label class="col-sm-3 col-form-label">{$Lang.graphic}{$Lang.captcha}</label>
  <div class="col-sm-8">
    <div class="input-group">
      <input {if [id]=='[id]' }id="captcha_[type][id]" {else}id="captcha_[type]" {/if} type="text" name="captcha" class="form-control " placeholder="{$Lang.name_captcha}" />
      <div class="input-group-append">
        <img {if [id]=='[id]' }id="[type][id]" {else} id="[type]" {/if} width="120px" class="border pointer" alt="{$Lang.captcha}" onClick="getVerify('[type]','[id]')">
      </div>
    </div>
  </div>
</div>
{/if}



<script>
  getVerify('[type]','[id]')
</script>
{/if}