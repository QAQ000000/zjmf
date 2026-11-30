<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if($ErrorMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$ErrorMsg',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.alert', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif

@if($SuccessMsg)
@php($themeIncludeAttrs = \App\Services\Theme\BladeRenderer::includeAttributes(array (
  'value' => '$SuccessMsg',
  'url' => '',
), get_defined_vars()))@php(ob_start())@include('clientarea.error.notifications', ['themeAutoInclude' => false, '__includeAttrs' => $themeIncludeAttrs] + $themeIncludeAttrs)<?= \App\Services\Theme\BladeRenderer::replaceIncludeAttributes(ob_get_clean(), $themeIncludeAttrs) ?>
@endif
<form method="post" class="needs-validation" novalidate>
  <div class="card">
<div class="card-body px-5 mx-auto w-100"> 
  <h4 class="card-title mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['contact_information'] ?? null) ?? null)) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['email_address'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['email'] ?? null) ?? null)) }}" placeholder="" readonly>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['phone_number'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['phonenumber'] ?? null) ?? null)) }}" placeholder="" readonly>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['qq_number'] ?? null) ?? null)) }}</label>
<input type="text" data-parsley-type="number" class="form-control" name="qq" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['qq'] ?? null) ?? null)) }}"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_qq_number'] ?? null) ?? null)) }}" oninput="value=value.replace(/[^\d]/g,'')">
  </div>
</div>
  </div>
</div>

<div class="card-body px-5 mx-auto w-100">
  <h4 class="card-title mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['details'] ?? null) ?? null)) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['real_name'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="username" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['username'] ?? null) ?? null)) }}" required />
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['corporate_name'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="companyname" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['companyname'] ?? null) ?? null)) }}"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($Lang['please_enter_company_name'] ?? null) ?? null)) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['country'] ?? null) ?? null)) }}</label>
<select class="form-control selectpicker" data-style="btn-default" name="country">
  @foreach((($Details['areas']['country'] ?? null) ?? []) as $country)
  <option @if(($country['name'] ?? null)==($Userinfo['user']['country'] ?? null))selected<?php ?>@endif value="{{ \App\Services\Theme\BladeRenderer::text((($country['name'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($country['name'] ?? null) ?? null)) }}</option>
  @endforeach
</select>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['province'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="province" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['province'] ?? null) ?? null)) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['city'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="city" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['city'] ?? null) ?? null)) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['region'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="region" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['region'] ?? null) ?? null)) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['address'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" name="address1" value="{{ \App\Services\Theme\BladeRenderer::text((($Userinfo['user']['address1'] ?? null) ?? null)) }}">
  </div>
</div>
  </div>
</div>

<div class="card-body px-5 mx-auto w-100">
  <h4 class="card-title mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['other_information'] ?? null) ?? null)) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['default_payment'] ?? null) ?? null)) }}</label>
@if(($Userinfo['gateways'] ?? null))
<select class="form-control selectpicker" data-style="btn-default" name="defaultgateway">
  @foreach((($Userinfo['gateways'] ?? null) ?? []) as $gateway)
  <option value="{{ \App\Services\Theme\BladeRenderer::text((($gateway['name'] ?? null) ?? null)) }}" @if(($Userinfo['user']['defaultgateway'] ?? null)==($gateway['name'] ?? null))selected<?php ?>@endif>
{{ \App\Services\Theme\BladeRenderer::text((($gateway['title'] ?? null) ?? null)) }}</option>
  @endforeach
</select>
@endif
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['user_group'] ?? null) ?? null)) }}</label>
<input type="text" class="form-control" value="{{ \App\Services\Theme\BladeRenderer::text(((($Userinfo['client_group']['group_name'] ?? null) ?? null) !== null && (($Userinfo['client_group']['group_name'] ?? null) ?? null) !== '' ? (($Userinfo['client_group']['group_name'] ?? null) ?? null) : " 默认分组")) }}"
  readonly="">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($Lang['marketing_information'] ?? null) ?? null)) }}</label>
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" id="marketing_emails_opt_in"
name="marketing_emails_opt_in" value="1" @if(($Userinfo['user']['marketing_emails_opt_in'] ?? null)==1)
checked="checked" @endif>
  <label class="custom-control-label" for="marketing_emails_opt_in">{{ \App\Services\Theme\BladeRenderer::text((($Lang['accept_marketing_information'] ?? null) ?? null)) }}</label>
</div>
  </div>
</div>
@foreach((($Userinfo['customs'] ?? null) ?? []) as $custom)
<div class="col-sm-4 col-12">
  <div class="form-group" data-order="{{ \App\Services\Theme\BladeRenderer::text((($custom['sortorder'] ?? null) ?? null)) }}">
<label for="formrow-firstname-input">{{ \App\Services\Theme\BladeRenderer::text((($custom['fieldname'] ?? null) ?? null)) }}</label>
@if(($custom['fieldtype'] ?? null) == 'dropdown')
<select class="form-control selectpicker" data-style="btn-default" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]">
  @foreach((explode(",",($custom['fieldoptions'] ?? null)) ?? []) as $field)
  <option @if($field==($custom['value'] ?? null))selected<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text(($field ?? null)) }}</option>
  @endforeach
</select>
@elseif(($custom['fieldtype'] ?? null) == 'text')
<input type="text" class="form-control" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($custom['value'] ?? null) ?? null)) }}"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom['description'] ?? null) ?? null)) }}" @if(($custom['required'] ?? null))required<?php ?>@endif />
@elseif(($custom['fieldtype'] ?? null) == 'password')
<input type="password" class="form-control" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($custom['value'] ?? null) ?? null)) }}"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom['description'] ?? null) ?? null)) }}" @if(($custom['required'] ?? null))required<?php ?>@endif />
@elseif(($custom['fieldtype'] ?? null) == 'link')
<input type="text" class="form-control" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($custom['value'] ?? null) ?? null)) }}"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom['description'] ?? null) ?? null)) }}" @if(($custom['required'] ?? null))required<?php ?>@endif />
@elseif(($custom['fieldtype'] ?? null) == 'tickbox')
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" id="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]">
  <label class="custom-control-label" for="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]">{{ \App\Services\Theme\BladeRenderer::text((($custom['description'] ?? null) ?? null)) }}</label>
</div>
@elseif(($custom['fieldtype'] ?? null) == 'textarea')
<textarea class="form-control" name="custom[{{ \App\Services\Theme\BladeRenderer::text((($custom['id'] ?? null) ?? null)) }}]" rows="5"
  placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom['description'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($custom['value'] ?? null) ?? null)) }}</textarea>
@endif
  </div>
</div>
@endforeach
<div class="col-sm-12">
  <div class="form-group mb-0">
<button type="submit" class="btn btn-primary w-xl submitBtn">{{ \App\Services\Theme\BladeRenderer::text((($Lang['submit'] ?? null) ?? null)) }}</button>
  </div>
</div>
  </div>
</div>
  </div>
</form>


<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
