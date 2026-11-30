<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if(($Detail['dcimcloud'] ?? null) && (($Detail['dcimcloud']['nat_acl'] ?? null) || ($Detail['dcimcloud']['nat_web'] ?? null)))
<div class="bg-gray rounded-sm d-flex flex-column justify-content-center text-white py-2 px-1 mb-2">
  @if(($Detail['dcimcloud']['nat_acl'] ?? null))
  <div class="d-flex justify-content-between align-items-center" style="margin-top:20px;padding-bottom:5px;">
<span style="margin-left:20px;">
  <label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['remote_address'] ?? null) ?? null)) }}：</label>
  <span id="nat_aclBox">{{ \App\Services\Theme\BladeRenderer::text((($Detail['dcimcloud']['nat_acl'] ?? null) ?? null)) }}</span>
</span>
<span>
  <i class="bx bx-copy pointer text-white btn-copy" id="btnCopyaclBox" data-clipboard-action="copy"
data-clipboard-target="#nat_aclBox"></i>
</span>
  </div>
  @endif
  @if(($Detail['dcimcloud']['nat_web'] ?? null))
  <div class="d-flex justify-content-between align-items-center">
<span>
  <label>{{ \App\Services\Theme\BladeRenderer::text((($Lang['ip_address'] ?? null) ?? null)) }}建站解析：</label>
  <span id="nat_webBox">{{ \App\Services\Theme\BladeRenderer::text((($Detail['dcimcloud']['nat_web'] ?? null) ?? null)) }}</span>
</span>
<span>
  <i class="bx bx-copy pointer text-white btn-copy" id="btnCopywebBox" data-clipboard-action="copy"
data-clipboard-target="#nat_webBox"></i>
</span>
  </div>
  @endif
</div>
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
