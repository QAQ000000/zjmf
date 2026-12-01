@use('Illuminate\Support\Js', 'Js')
<!--产品配置项-->
@foreach(($CartConfig['option'] ?? []) as $option)
@if(($option['option_type'] ?? null)==1)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-3">
<select id="config{{ $option['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]" class="form-control selectpicker"
data-style="btn-default" style="border-radius: 0px;">
@foreach(($option['sub'] ?? []) as $sub)
<option id="sub{{ $sub['id'] ?? '' }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null)) selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected="" @endif
value="{{ $sub['id'] ?? '' }}">{{ $sub['option_name'] ?? '' }}</option>
@endforeach
</select>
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
<label class="btn btn-primary btn-sm @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))active @elseif(((($option['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) active @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) active
@endif" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" data-optionid="{{ $option['id'] ?? '' }}"
data-subid="{{ $sub_val['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}"
class="form-check-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif(((($option['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> {{ $sub_val['option_name'] ?? '' }}</label>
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
<label class="btn btn-primary btn-sm @if(($CartConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))active
@elseif(((($son_v1['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) active @elseif(($getUrlConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) active
@endif" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ $son_v1['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" data-optionid="{{ $option['id'] ?? '' }}"
data-subid="{{ $sub_val['id'] ?? '' }}" name="configoption[{{ $son_v1['id'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}"
class="form-check-input" @if(($CartConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked=""
@elseif(((($son_v1['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) checked="" @elseif(($getUrlConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> {{ $sub_val['option_name'] ?? '' }}</label>
@endforeach
</div>
</div>
</div>
@endforeach
@endif
</div>

@elseif(($option['option_type'] ?? null)==2)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10 d-flex justify-content-start" style="padding-top: calc(0.47rem + 1px);">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<div class="form-check mr-4">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" name="configoption[{{ $option['id'] ?? '' }}]"
value="{{ $sub_val['id'] ?? '' }}" class="form-check-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> <label class="form-check-label"
for="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}">{{ $sub_val['option_name'] ?? '' }}</label>
</div>
@endforeach
</div>
</div>
@elseif(($option['option_type'] ?? null)==3)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<div class="custom-control custom-checkbox mb-3">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="checkbox" name="configoption[{{ $option['id'] ?? '' }}]"
class="custom-control-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null)) checked=""
@elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null))
checked="" @endif value="{{ $sub_val['id'] ?? '' }}">
<label class="custom-control-label"
for="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}">{{ $sub_val['option_name'] ?? '' }}</label>
</div>
@endforeach
</div>
</div>
@elseif(($option['option_type'] ?? null)==4 || ($option['option_type'] ?? null)==7 || ($option['option_type'] ?? null)==9 ||
($option['option_type'] ?? null)==11 || ($option['option_type'] ?? null)==14 || ($option['option_type'] ?? null)==15 || ($option['option_type'] ?? null)==16 ||
($option['option_type'] ?? null)==17 || ($option['option_type'] ?? null)==18 || ($option['option_type'] ?? null)==19)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10 d-flex align-items-center" style="padding:0px;display: flex;position: relative;">
<input type="range" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}"
qty_stage="{{ (($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else value="{{ $option['qty_minimum'] ?? '' }}" @endif
data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}' class="form-control-range configoption_range float-left mr-2"
style="width: 100%;" onclick="rangeChange(this)" style="border-radius: 0px;">
{{--<input type="text" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null)) value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else value="{{ $option['qty_minimum'] ?? '' }}"@endif data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}'class="configoption_range float-left"> --}}
<input id="config{{ $option['id'] ?? '' }}" data-type="number" id="example-number-input"
class="e-input__inner mr-2 col-md-1 form-control form-control-sm configoption_range_val float-left"
name="configoption[{{ $option['id'] ?? '' }}]" onblur="numberKeyup(this)" type="text" min="{{ $option['qty_minimum'] ?? '' }}"
max="{{ $option['qty_maximum'] ?? '' }}" qty_stage="{{ (($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else value="{{ $option['qty_minimum'] ?? '' }}" @endif>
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
@elseif(($option['option_type'] ?? null)==6 || ($option['option_type'] ?? null)==8 || ($option['option_type'] ?? null)==10 ||
($option['option_type'] ?? null)==13)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group-toggle btn-custom-group mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-custom hoverer" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['id'] ?? '' }}" type="radio" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif name="configoption[{{ $option['id'] ?? '' }}]" value="{{ $sub_val['id'] ?? '' }}"> {{ $sub_val['option_name'] ?? '' }}</label>
@endforeach
</div>
</div>
</div>
<!--操作系统-->
@elseif(($option['option_type'] ?? null)==5)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
@if(($option['sub']['os'] ?? null))
<div class="col-md-3">
<select id="config{{ $option['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]"
class="form-control selectpicker configoption_os selectpicker_refresh" data-style="btn-default" style="border-radius: 0px;">
@foreach(($option['sub']['os']['child'] ?? []) as $sub)
<option id="sub{{ $sub['id'] ?? '' }}" value="{{ $sub['id'] ?? '' }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null))selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected=""
@endif>{{ $sub['version'] ?? '' }} </option> @endforeach </select> </div> @else <div class="col-md-2">
<select class="form-control configoption_os_group selectpicker" data-style="btn-default"
onchange="osGroupChange(this)">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<option
data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\ThemePresentation::osIcon($sub_key) }}.svg' height='20'/>{{ e(($sub_key ?? null)) }}"
@if($selectedOsGroups[$option['id']][$sub_key] ?? false)selected="" @endif data-os='{{ (Js::encode(($sub_val['child'] ?? null)) ?? null) }}'
value="{{ $sub_key ?? '' }}">
{{ $sub_key ?? '' }}</option>
@endforeach
</select>
</div>
<div class="col-md-3">
<select id="config{{ $option['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]"
class="form-control configoption_os selectpicker" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)) data-os-selected="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}"
@elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
data-os-selected="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @endif data-style="btn-default" style="border-radius: 0px;">

</select>
</div>
@endif

</div>

<!--数据中心-->
@elseif(($option['option_type'] ?? null)==12)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $option['option_name'] ?? '' }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ $option['notes'] ?? '' }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif

</label>
<div class="col-md-10">

@if(($option['sub']['0']['area']['0']['area_zh'] ?? null))

<select id="config{{ $option['id'] ?? '' }}" name="configoption[{{ $option['id'] ?? '' }}]"
class="form-control col-md-3 selectpicker" data-style="btn-default" style="border-radius: 0px;">
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
@foreach(($sub_val['area'] ?? []) as $area)
<option id="sub{{ $area['id'] ?? '' }}"
data-content="<img class='mr-1' src='/upload/common/country/{{ e(($sub_val['country_code'] ?? null)) }}.png' height='20'/>{{ e(($sub_val['option_name'] ?? null)) }}{{ e(($area['area_zh'] ?? null)) }}"
value="{{ $area['id'] ?? '' }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($area['id'] ?? null))selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($area['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected=""
@endif> {{ $sub_val['option_name'] ?? '' }}{{ $area['area_zh'] ?? '' }}</option> @endforeach @endforeach </select> @else <div
class="btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons" style="display: flex; flex-direction: row; align-items: flex-start; flex-wrap: wrap;">
<style>
@media (max-width: 768px) and (orientation: portrait) {
  .btn-group-toggle {
    flex-direction: column !important;
  }
}
</style>
@foreach(($option['sub'] ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary mb-2" style="background-color: #fff;color: #0064ff;border-radius: 0px;height: 40px; width: auto; min-width: 200px;">
<input id="config{{ $option['id'] ?? '' }}_{{ $sub_val['area']['0']['id'] ?? '' }}" type="radio" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['area']['0']['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['area']['0']['id'] ?? null) && !($CartConfig['config_options'] ?? null))
checked="" @endif name="configoption[{{ $option['id'] ?? '' }}]" value="{{ $sub_val['area']['0']['id'] ?? '' }}">
@if(($sub_val['country_code'] ?? null))
<img class='mr-1' src='/upload/common/country/{{ $sub_val['country_code'] ?? '' }}.png' height='20' />
@endif
{{ (($sub_val['option_name'] ?? null)?:($Lang['defaults'] ?? null) ?? null) }}</label>
@endforeach
</div>
@endif
</div>
</div>
@endif
@endforeach
