{if $Verify.is_captcha==1}
{if [positon]=='top'}
<div class="form-group [type]">
<li class="code">
<input {if [id]=='[id]'}id="captcha_[type][id]"{else}id="captcha_[type]"{/if} type="text" name="captcha" class="input-skin" placeholder="{$Lang.name_captcha}" />
<img {if [id]=='[id]'}id="[type][id]"{else}id="[type]"{/if} class="imgCode" alt="{$Lang.captcha}" onClick="getVerify('[type]')">
</li>
</div>
{else}


<div class="form-group row">
  <div class="col-sm-8">
<div class="input-group">
  <input {if [id]=='[id]'}id="captcha_[type][id]"{else}id="captcha_[type]"{/if} type="text" name="captcha" class="form-control "  placeholder="{$Lang.name_captcha}" />
  <div class="input-group-append">
<img {if [id]=='[id]'}id="[type][id]"{else} id="[type]"{/if}  width="120px" class="border pointer" alt="{$Lang.captcha}" onClick="getVerify('[type]','[id]')">
  </div>
</div>
  </div>
</div>
{/if}



<script>
  getVerify('[type]','[id]')

</script>
{/if}