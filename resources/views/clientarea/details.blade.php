@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif()

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => ''])
@endif()
<form method="post" class="needs-validation" novalidate>
  <div class="card">
<div class="card-body px-5 mx-auto w-100"> 
  <h4 class="card-title mb-3">{{ (($Lang['contact_information'] ?? null) ?? null) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['email_address'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" value="{{ (($Userinfo['user']['email'] ?? null) ?? null) }}" placeholder="" readonly>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['phone_number'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" value="{{ (($Userinfo['user']['phonenumber'] ?? null) ?? null) }}" placeholder="" readonly>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['qq_number'] ?? null) ?? null) }}</label>
<input type="text" data-parsley-type="number" class="form-control" name="qq" value="{{ (($Userinfo['user']['qq'] ?? null) ?? null) }}"
  placeholder="{{ (($Lang['please_enter_qq_number'] ?? null) ?? null) }}" oninput="value=value.replace(/[^\d]/g,'')">
  </div>
</div>
  </div>
</div>

<div class="card-body px-5 mx-auto w-100">
  <h4 class="card-title mb-3">{{ (($Lang['details'] ?? null) ?? null) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['real_name'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="username" value="{{ (($Userinfo['user']['username'] ?? null) ?? null) }}" required />
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['corporate_name'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="companyname" value="{{ (($Userinfo['user']['companyname'] ?? null) ?? null) }}"
  placeholder="{{ (($Lang['please_enter_company_name'] ?? null) ?? null) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['country'] ?? null) ?? null) }}</label>
<select class="form-control selectpicker" data-style="btn-default" name="country">
  @foreach((($Details['areas']['country'] ?? null) ?? []) as $country)
  <option @if(($country['name'] ?? null)==($Userinfo['user']['country'] ?? null))selected{{ '' }}@endif() value="{{ (($country['name'] ?? null) ?? null) }}">{{ (($country['name'] ?? null) ?? null) }}</option>
  @endforeach()
</select>
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['province'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="province" value="{{ (($Userinfo['user']['province'] ?? null) ?? null) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['city'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="city" value="{{ (($Userinfo['user']['city'] ?? null) ?? null) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['region'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="region" value="{{ (($Userinfo['user']['region'] ?? null) ?? null) }}">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['address'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" name="address1" value="{{ (($Userinfo['user']['address1'] ?? null) ?? null) }}">
  </div>
</div>
  </div>
</div>

<div class="card-body px-5 mx-auto w-100">
  <h4 class="card-title mb-3">{{ (($Lang['other_information'] ?? null) ?? null) }}</h4>
  <div class="row">
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['default_payment'] ?? null) ?? null) }}</label>
@if(($Userinfo['gateways'] ?? null))
<select class="form-control selectpicker" data-style="btn-default" name="defaultgateway">
  @foreach((($Userinfo['gateways'] ?? null) ?? []) as $gateway)
  <option value="{{ (($gateway['name'] ?? null) ?? null) }}" @if(($Userinfo['user']['defaultgateway'] ?? null)==($gateway['name'] ?? null))selected{{ '' }}@endif()>
{{ (($gateway['title'] ?? null) ?? null) }}</option>
  @endforeach()
</select>
@endif()
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['user_group'] ?? null) ?? null) }}</label>
<input type="text" class="form-control" value="{{ ((($Userinfo['client_group']['group_name'] ?? null) ?? null) !== null && (($Userinfo['client_group']['group_name'] ?? null) ?? null) !== '' ? (($Userinfo['client_group']['group_name'] ?? null) ?? null) : " 默认分组") }}"
  readonly="">
  </div>
</div>
<div class="col-sm-4 col-12">
  <div class="form-group">
<label for="formrow-firstname-input">{{ (($Lang['marketing_information'] ?? null) ?? null) }}</label>
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" id="marketing_emails_opt_in"
name="marketing_emails_opt_in" value="1" @if(($Userinfo['user']['marketing_emails_opt_in'] ?? null)==1)
checked="checked" @endif()>
  <label class="custom-control-label" for="marketing_emails_opt_in">{{ (($Lang['accept_marketing_information'] ?? null) ?? null) }}</label>
</div>
  </div>
</div>
@foreach((($Userinfo['customs'] ?? null) ?? []) as $custom)
<div class="col-sm-4 col-12">
  <div class="form-group" data-order="{{ (($custom['sortorder'] ?? null) ?? null) }}">
<label for="formrow-firstname-input">{{ (($custom['fieldname'] ?? null) ?? null) }}</label>
@if(($custom['fieldtype'] ?? null) == 'dropdown')
<select class="form-control selectpicker" data-style="btn-default" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]">
  @foreach((explode(",",($custom['fieldoptions'] ?? null)) ?? []) as $field)
  <option @if($field==($custom['value'] ?? null))selected{{ '' }}@endif()>{{ ($field ?? null) }}</option>
  @endforeach()
</select>
@elseif(($custom['fieldtype'] ?? null) == 'text')
<input type="text" class="form-control" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]" value="{{ (($custom['value'] ?? null) ?? null) }}"
  placeholder="{{ (($custom['description'] ?? null) ?? null) }}" @if(($custom['required'] ?? null))required{{ '' }}@endif() />
@elseif(($custom['fieldtype'] ?? null) == 'password')
<input type="password" class="form-control" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]" value="{{ (($custom['value'] ?? null) ?? null) }}"
  placeholder="{{ (($custom['description'] ?? null) ?? null) }}" @if(($custom['required'] ?? null))required{{ '' }}@endif() />
@elseif(($custom['fieldtype'] ?? null) == 'link')
<input type="text" class="form-control" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]" value="{{ (($custom['value'] ?? null) ?? null) }}"
  placeholder="{{ (($custom['description'] ?? null) ?? null) }}" @if(($custom['required'] ?? null))required{{ '' }}@endif() />
@elseif(($custom['fieldtype'] ?? null) == 'tickbox')
<div class="custom-control custom-checkbox">
  <input type="checkbox" class="custom-control-input" id="custom[{{ (($custom['id'] ?? null) ?? null) }}]" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]">
  <label class="custom-control-label" for="custom[{{ (($custom['id'] ?? null) ?? null) }}]">{{ (($custom['description'] ?? null) ?? null) }}</label>
</div>
@elseif(($custom['fieldtype'] ?? null) == 'textarea')
<textarea class="form-control" name="custom[{{ (($custom['id'] ?? null) ?? null) }}]" rows="5"
  placeholder="{{ (($custom['description'] ?? null) ?? null) }}">{{ (($custom['value'] ?? null) ?? null) }}</textarea>
@endif()
  </div>
</div>
@endforeach()
<div class="col-sm-12">
  <div class="form-group mb-0">
<button type="submit" class="btn btn-primary w-xl submitBtn">{{ (($Lang['submit'] ?? null) ?? null) }}</button>
  </div>
</div>
  </div>
</div>
  </div>
</form>



@endsection
