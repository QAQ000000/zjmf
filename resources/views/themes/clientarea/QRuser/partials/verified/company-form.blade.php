@use('App\Services\Theme\ThemeOutput', 'Theme')

@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif
@if($SuccessMsg)
<script type="text/javascript" src="@themeAsset('assets/libs/qrcode/jquery.qrcode.min.js')"></script>
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-company-start', 'qrScriptConfig' => [
    'pollUrl' => Theme::url($Url ?? null, false),
    'provider' => (is_scalar($CertifiPlugin ?? null) ? (string) ($CertifiPlugin) : ''),
    'enterprise_certification' => (is_scalar($Lang['enterprise_certification'] ?? null) ? (string) ($Lang['enterprise_certification']) : ''),
]])
@endif

@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-company-form'])
<!-- 企业认证表单 -->
<div class="card">
<div class="card-body p-5">
<h4 class="card-title mt-0">{{ $Lang['enterprise_certification'] ?? '' }}</h4>
<div class="container-fluid">
<div class="row">
<form method="post" enctype="multipart/form-data" class="needs-validation w-100" novalidate>
{{--@if(count(($Verified['certifi_select'] ?? null)) > 1)
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['authentication_method'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<select id="verifiType" class="form-control select2 selectpicker" data-style="btn-default" name="certifi_type" data-select2-id="1" tabindex="-1" aria-hidden="true">
@foreach(($Verified['certifi_select'] ?? []) as $list)
<option {{ (($list['value'] ?? null)==($Post['certifi_type'] ?? null)) ? (' selected') : '' }} value="{{ $list['value'] ?? '' }}" data-key="{{ $key ?? '' }}">{{ $list['name'] ?? '' }}</option>
@endforeach
</select>
</div>
</div>
@endif
@if(count(($Verified['certifi_select'] ?? null)) == 1)
<input type="hidden" id="verifiType" name="certifi_type" value="{{ $Verified['certifi_select']['0']['value'] ?? '' }}" />
@endif--}}

<!-- 实名认证改变 wyh -->
@if(count(($Verified['certifi_select'] ?? null)) >= 1)
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ $Lang['authentication_method'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<select id="verifiType" class="form-control select2 rzfsSelect selectpicker" data-style="btn-default" name="certifi_type" data-select2-id="1" tabindex="-1" aria-hidden="true" required>
@foreach(($Verified['certifi_select'] ?? []) as $key=>$list)
<option {{ (($list['value'] ?? null)==($Post['certifi_type'] ?? null)) ? (' selected') : '' }} value="{{ $list['value'] ?? '' }}" data-key="{{ $key ?? '' }}">{{ $list['name'] ?? '' }}</option>
@endforeach
</select>
</div>
</div>
@endif
@foreach(($Verified['certifi_select'] ?? []) as $certifi_select_key=>$certifi_select_val)
<div class="certifi_select" id="certifi_select{{ $certifi_select_key ?? '' }}" style="display:none;">
@foreach(($certifi_select_val['custom_fields'] ?? []) as $k1=>$custom_fields)
@if(($custom_fields['type'] ?? null) == 'text')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $custom_fields['title'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="{{ $custom_fields['field'] ?? '' }}" value="{{ (($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)) ? (($Verified['phonenumber'] ?? null)) : '' }}" placeholder="{{ $custom_fields['title'] ?? '' }}" required {{ (($custom_fields['field'] ?? null) == 'phone' && ($Verified['phonenumber'] ?? null)) ? (($Verified['disabled'] ?? null)) : '' }}>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'file')
<div class="form-group row mb-4 w-100" id="customfieldsImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ $custom_fields['title'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="customfieldsImg{{ $certifi_select_key ?? '' }}{{ $k1 ?? '' }}" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="{{ $custom_fields['field'] ?? '' }}" id="customfieldsImg{{ $certifi_select_key ?? '' }}{{ $k1 ?? '' }}">
</div>
</div>
<div id="customfieldsImgArea{{ $certifi_select_key ?? '' }}{{ $k1 ?? '' }}"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
@elseif(($custom_fields['type'] ?? null) == 'select')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $custom_fields['title'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<select class="form-control select2 selectpicker" data-style="btn-default" name="{{ $custom_fields['field'] ?? '' }}" data-select2-id="1" tabindex="-1" aria-hidden="true" required>
@foreach(($custom_fields['options'] ?? []) as $key=>$item)
<option {{ ($key==($Post[($custom_fields['field'] ?? null)] ?? null)) ? (' selected') : '' }} value="{{ $key ?? '' }}" >{{ $item ?? '' }}</option>
@endforeach
</select>
</div>
</div>
@endif
@endforeach
</div>
@endforeach

<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['enterprise_name'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="company_name" value="{{ $Post['company_name'] ?? '' }}"  required>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['business_license_corporation'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="company_organ_code" value="{{ $Post['company_organ_code'] ?? '' }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['name_author'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="real_name" value="{{ $Post['real_name'] ?? '' }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100 idcardLocation">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['id_number'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="idcard" value="{{ $Post['idcard'] ?? '' }}" required>
</div>
</div>
<!--<div class="form-group row mb-4 w-100" id="bankForm" style="display:none;">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['bank_card_number'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="bank" value="{{ $Post['bank'] ?? '' }}" oninput="value=value.replace(/[^\d]/g,'')">
</div>
</div>
<div class="form-group row mb-4 w-100" id="phoneForm" style="display:none;">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['phone_number'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="phone"  value="{{ $Post['phone'] ?? '' }}"
oninput="value=value.replace(/[^\d]/g,'');if(value.length>11)value=value.slice(0,11)">
</div>
</div>-->
@if(($Verified['certifi_message']['certifi_is_upload'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['front_idcard'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="corporateIdImg" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="corporateIdImg">
</div>
</div>
<div id="enterprisesFrontImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['reverse_side_idcard'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="corporateBackIdImg" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="corporateBackIdImg">
</div>
</div>
<div id="enterprisesBackImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>

@endif
<!-- 营业执照上传 -->
@if(($Setting['certifi_business_is_upload'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ $Lang['business_license'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="businessLicenseInput" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="business_license[]" id="businessLicenseInput">
</div>
</div>
<div id="businessLicenseImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
@endif

<!-- 授权书上传 -->
@if(($Setting['certifi_business_is_author'] ?? null) == '1')
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">
{{ $Lang['certificate_of_authorization'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="certifiAuthorInput" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="certifi_author[]" id="certifiAuthorInput">
</div>
</div>
<div id="certifiAuthorImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
<a href="/authorDown" target="_blank"><p class="downloadTemplate">{{ $Lang['downloadTemplate'] ?? '' }}</p></a>
</div>
</div>
</div>
@endif



<div>
<div class="row">
<div class="col-md-6 offset-md-3">
<button type="submit" class="btn btn-primary w-md submitBtn">{{ $Lang['submit'] ?? '' }}</button>
</div>
</div>
</div>
</form>
</div>
</div>
</div>
</div>
<!-- 弹窗 -->
<div class="verified" style="display: none;">
<div id="qrcodeEnterprises" class="d-flex justify-content-center"></div>
</div>

<!-- 4、其他状态 -->
