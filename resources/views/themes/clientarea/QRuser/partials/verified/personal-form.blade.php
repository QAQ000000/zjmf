@use('App\Services\Theme\ThemeOutput', 'Theme')

@if($ErrorMsg)@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif
@if($SuccessMsg)
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-personal-start', 'qrScriptConfig' => [
    'pollUrl' => Theme::url($Url ?? null, false),
    'provider' => (is_scalar($CertifiPlugin ?? null) ? (string) ($CertifiPlugin) : ''),
    'personal_certification' => (is_scalar($Lang['personal_certification'] ?? null) ? (string) ($Lang['personal_certification']) : ''),
]])
@endif
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-personal-form', 'qrScriptConfig' => [
    'canUpload' => $Verified['certifi_message']['certifi_is_upload'] ?? null,
    'card_allowed_front' => $Lang['card_allowed_front'] ?? null,
    'card_allowed_back' => $Lang['card_allowed_back'] ?? null,
    'action' => (is_scalar($themeQuery['action'] ?? null) ? (string) ($themeQuery['action']) : ''),
]])
<div class="card">
<div class="card-body p-5">
<h4 class="card-title mt-0">{{ $Lang['personal_certification'] ?? '' }}</h4>
<div class="container-fluid">
<div class="row">
<form class="needs-validation w-100" novalidate method="post" enctype="multipart/form-data">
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
<select class="form-control select2 selectpicker" data-style="btn-default" name="{{ $custom_fields['field'] ?? '' }}" data-select2-id="1" tabindex="-1"
aria-hidden="true" required>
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
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['real_name'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="real_name" value="{{ $Post['real_name'] ?? '' }}" required>
</div>
</div>
<div class="form-group row mb-4 w-100 cert_type">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['document_type'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="" value="{{ $Lang['resident_identity_card'] ?? '' }}" disabled>
</div>
</div>
<div class="form-group row mb-4 w-100 cert_type">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['type_idcard'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="custom-control custom-radio">
<span class="mr-5">
<input type="radio" id="mainland" name="card_type" value="1" class="custom-control-input" {{ (($themeQuery['type'] ?? null)=='other') ? (' ') : (' checked ') }}> <label class="custom-control-label"
for="mainland">{{ $Lang['mainland'] ?? '' }}</label>
</span>
<span>
<input type="radio" id="otherarea" name="card_type" value="0" class="custom-control-input" {{ (($themeQuery['type'] ?? null)=='other') ? ('checked ') : (' ') }}> <label class="custom-control-label"
   for="otherarea">{{ $Lang['other_regions'] ?? '' }}</label>
</span>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['identification_number'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<input type="text" class="form-control" name="idcard" value="{{ $Post['idcard'] ?? '' }}" required>
</div>
</div>
@if(($Verified['certifi_message']['certifi_is_upload'] ?? null) == '1'||($themeQuery['type'] ?? null) == 'other')
<div class="form-group row mb-4 w-100 idcardImg" id="idcardImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['front_idcard'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="personIdFrontCardInp" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="personIdFrontCardInp">
</div>
</div>
<div id="personFrontImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>
<div class="form-group row mb-4 w-100 idcardImg" id="idcardImg">
<label class="col-md-6 offset-md-3 col-form-label">{{ $Lang['reverse_side_idcard'] ?? '' }}</label>
<div class="col-md-6 offset-md-3">
<div class="input-group mb-1 attachment-group">
<div class="custom-file">
<label class="custom-file-label text-truncate" for="personIdBackCardInp" data-default="Choose file">
{{ $Lang['select_file'] ?? '' }}</label>
<input type="file" class="custom-file-input" name="attachments[]" id="personIdBackCardInp" multiple>
</div>
</div>
<div id="personBackImg"></div>
<div class="text-muted">
<small>{{ $Lang['allowed_suffixes'] ?? '' }}: .jpg、.gif、.jpeg、.png</small>
</div>
</div>
</div>

<div class="form-group row mb-4 idcardImg">
<div class="col-md-6 offset-md-3">
<div class="explanation">
<div class="explanation_msg">{{ $Lang['requirement'] ?? '' }}</div>
<img src="@themeAsset('assets_custom/img/upload-id-card-fron.png')" alt="">
<img src="@themeAsset('assets_custom/img/upload-id-card-back.png')" alt="">
</div>
</div>
</div>
@endif
<div class="row">
<div class="col-md-6 offset-md-3">
<button type="submit" class="btn btn-primary w-md submitBtn">{{ $Lang['submit'] ?? '' }}</button>
</div>
</div>
</form>
</div>
</div>
</div>
</div>
@include('theme::partials.page-script', ['qrScript' => 'qruser-verified-personal-redirect'])
<!-- 弹窗 -->
<div class="verified" style="display: none;">
<a href="" id="qrcodeUrl"><div id="qrcode" class="d-flex justify-content-center"></div></a>
</div>

<!-- 3、企业认证 -->
