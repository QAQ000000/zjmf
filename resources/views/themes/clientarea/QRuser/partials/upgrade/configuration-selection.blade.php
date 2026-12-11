@use('Illuminate\Support\Js', 'Js')

@foreach(($UpgradeConfig['host_config_options'] ?? []) as $host_config)
<div class="form-group row configureproduct" style="display:none;">
<label class="btn btn-primary btn-sm active">
<input id="config{{ $host_config['configid'] ?? '' }}_{{ $host_config['optionid'] ?? '' }}" type="radio" checked="" name="configoption[{{ $host_config['configid'] ?? '' }}]"  value="{{ (($host_config['qty'] ?? null)>0) ? (($host_config['qty'] ?? null)) : (($host_config['optionid'] ?? null)) }}" >
</label>
</div>
@endforeach
<form data-class="configoption_form" class="configoption_form">

@foreach(($UpgradeConfig['host'] ?? []) as $option)
@if(($option['option_type'] ?? null)==1)
  <div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}</label>
<div class="col-md-3">
  <select id="config{{ $option['oid'] ?? '' }}" name="configoption[{{ $option['oid'] ?? '' }}]" class="form-control selectpicker" data-style="btn-default">
@foreach(($option['sub'] ?? []) as $sub)
<option id="sub{{ $sub['id'] ?? '' }}" @if(($option['subid'] ?? null)==($sub['id'] ?? null)) selected="" @endif value="{{ $sub['id'] ?? '' }}">{{ $sub['option_name'] ?? '' }}</option>
@endforeach
  </select>
</div>
  </div>
  @elseif(($option['option_type'] ?? null)==2)
  <div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}</label>
<div class="col-md-10">
  @foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
  <div class="form-check mb-3">
<input id="config{{ $option['oid'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" name="configoption[{{ $option['oid'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}" class="form-check-input" @if(($option['subid'] ?? null)==($sub_val['id'] ?? null))checked=""@endif>
<label class="form-check-label" for="config{{ $option['oid'] ?? '' }}_{{ $sub_val['id'] ?? '' }}">{{ $sub_val['option_name'] ?? '' }}</label>
</div>
  @endforeach
</div>
  </div>
  @elseif(($option['option_type'] ?? null)==3)
  <div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}</label>
<div class="col-md-10">
  @foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
  <div class="custom-control custom-checkbox mb-3">
<input id="config{{ $option['oid'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="checkbox" name="configoption[{{ $option['oid'] ?? '' }}]" class="custom-control-input" @if(($option['subid'] ?? null)==($sub_val['id'] ?? null)) checked="" @endif  value="{{ $sub_val['id'] ?? '' }}">
<label class="custom-control-label" for="config{{ $option['oid'] ?? '' }}_{{ $sub_val['id'] ?? '' }}">{{ $sub_val['option_name'] ?? '' }}</label>
  </div>
  @endforeach
</div>
  </div>
  @elseif(($option['option_type'] ?? null)==4 || ($option['option_type'] ?? null)==7 || ($option['option_type'] ?? null)==9 || ($option['option_type'] ?? null)==11 || ($option['option_type'] ?? null)==14 || ($option['option_type'] ?? null)==15 || ($option['option_type'] ?? null)==16 || ($option['option_type'] ?? null)==17 || ($option['option_type'] ?? null)==18 || ($option['option_type'] ?? null)==19)
  <div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}</label>
<div class="col-md-10 d-flex align-items-center" style="padding:0px">
  <!-- <input type="range" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}" value="{{ $option['qty'] ?? '' }}" data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}'  class="form-control-range configoption_range"> -->
  <input type="range" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}" qty_stage="{{ (($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null) }}" value="{{ $option['qty'] ?? '' }}" data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}'  class="form-control-range configoption_range float-left mr-2"  style="width: 80%;">
  <input id="config{{ $option['oid'] ?? '' }}" data-type="number" class="col-md-1 form-control form-control-sm configoption_range_val" name="configoption[{{ $option['oid'] ?? '' }}]"  onblur="numberKeyup(this)" type="text" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}" qty_stage="{{ (($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null) }}"  value="{{ $option['qty'] ?? '' }}" >
  <span>{{ $option['unit'] ?? '' }}</span>
<!--@if(($option['option_type'] ?? null) == '4' || ($option['option_type'] ?? null) == '15')
<span>个</span>
  @elseif(($option['option_type'] ?? null) == '7' || ($option['option_type'] ?? null) == '16')
<span>核</span>
  @elseif(($option['option_type'] ?? null) == '9' || ($option['option_type'] ?? null) == '17')
<span>GB</span>
  @elseif(($option['option_type'] ?? null) == '11' || ($option['option_type'] ?? null) == '18')
<span>Mbps</span>
  @elseif(($option['option_type'] ?? null) == '14' || ($option['option_type'] ?? null) == '19')
<span>GB</span>
  @endif-->
</div>
  </div>
  @elseif(($option['option_type'] ?? null)==6 || ($option['option_type'] ?? null)==8 || ($option['option_type'] ?? null)==10 || ($option['option_type'] ?? null)==13)
  <div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}</label>
<div class="col-md-10">
  <div class="btn-group btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-sm {{ (($option['subid'] ?? null)==($sub_val['id'] ?? null)) ? ('active') : '' }}">
  <input id="config{{ $option['oid'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" @if(($option['subid'] ?? null)==($sub_val['id'] ?? null))checked="" @endif name="configoption[{{ $option['oid'] ?? '' }}]"  value="{{ $sub_val['id'] ?? '' }}" > {{ $sub_val['option_name'] ?? '' }}</label>
@endforeach
  </div>
</div>
  </div>

@elseif(($option['option_type'] ?? null)==20)

<div class="form-group row configureproduct lingAge-{{ $option['id'] ?? '' }}">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-sm {{ (($option['subid'] ?? null)==($sub_val['id'] ?? null)) ? ('active') : '' }}">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" data-optionid="{{ $option['id'] ?? '' }}"
   data-subid="{{ $sub_val['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}"
   class="form-check-input" @checked(($option['subid'] ?? null)==($sub_val['id'] ?? null))> {{ $sub_val['option_name'] ?? '' }}</label>
@endforeach
</div>
</div>
</div>
<div class="lingAge-{{ $option['id'] ?? '' }}-son">
@if((isset($option['son']) && ($option['son'] ?? null)))
@foreach(($option['son'] ?? []) as $son_k1 => $son_v1)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $son_v1['option_name'] ?? '' }}@if(($son_v1['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $son_v1['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($son_v1['sub'] ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-sm {{ (($son_v1['subid'] ?? null)==($sub_val['id'] ?? null)) ? ('active') : '' }}">
<input id="config{{ $son_v1['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" data-optionid="{{ $option['id'] ?? '' }}"
   data-subid="{{ $sub_val['id'] ?? '' }}" name="configoption[{{ $son_v1['id'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}"
   class="form-check-input" {{ (($son_v1['subid'] ?? null)==($sub_val['id'] ?? null)) ? (' checked ') : '' }}> {{ $sub_val['option_name'] ?? '' }}</label>
@endforeach
</div>
</div>
</div>
@endforeach
@endif
</div>
  @endif
@endforeach


<input type="hidden" name="pid" value="{{ $UpgradeConfig['pid'] ?? '' }}">
</form>
   <div class="modal-footer">
  <button type="button" class="btn btn-primary waves-effect waves-light submit">{{ $Lang['upgrade_next_step'] ?? '' }}</button>
  <button type="button" class="btn btn-secondary waves-effect" data-dismiss="modal">{{ $Lang['return'] ?? '' }}</button>
  </div>




@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-config-submit', 'qrScriptConfig' => [
    'id' => (is_scalar($themeQuery['id'] ?? null) ? (string) ($themeQuery['id']) : ''),
    'upgrade_next_step' => (is_scalar($Lang['upgrade_next_step'] ?? null) ? (string) ($Lang['upgrade_next_step']) : ''),
]])


<link rel="stylesheet" href="@themeAsset('assets/libs/bootstrap-select/css/bootstrap-select.min.css')">
@unless($usesQruserShell ?? false)
<script src="@themeAsset('assets/libs/bootstrap-select/js/bootstrap-select.min.js')"></script>
@endunless
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-config-options', 'qrScriptConfig' => [
    'links' => $UpgradeConfig['links'] ?? [],
]])
