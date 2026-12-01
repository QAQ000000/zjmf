@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<link href="@themeAsset('assets/css/configureproduct.css', '../')" rel="stylesheet">
@if(isset($Get['i']))
<form id="addCartForm" method="post" class="needs-validation configoption_form" novalidate
action="?action=configureproduct&pid={{ $CartConfig['product']['id'] ?? '' }}&pos[]={{ $themeQuery['i'] ?? '' }}">
<input type="hidden" name="i" value="{{ $themeQuery['i'] ?? '' }}" />
@else
<form id="addCartForm" method="post" class="needs-validation configoption_form" novalidate
action="?action=configureproduct&pid={{ $CartConfig['product']['id'] ?? '' }}@if(($Get['site'] ?? null))&site={{ $Get['site'] ?? '' }}@endif">
@endif
<div class="row">
<div class="col-xl-8">
<div class="card border-bottom mb-0" style="border-bottom-left-radius: 0px!important;border-bottom-right-radius: 0px!important;">
<div class="card-body">
@if($ErrorMsg)
<div class="alert alert-danger">
<a href="#" class="close" data-dismiss="alert">
&times;
</a>
<strong>{{ $ErrorMsg ?? '' }}</strong>
</div>
@endif
<div class="d-flex justify-content-between align-items-center">
<h4 class="card-title">{{ $CartConfig['product']['name'] ?? '' }}</h4>
</div>
</div>
</div>
<div class="card" style="border-top-right-radius :0px!important;border-top-left-radius :0px!important;">
<div class="card-body">
<input type="hidden" name="pid" value="{{ $CartConfig['product']['id'] ?? '' }}" />
<input type="hidden" name="currencyid" value="{{ $CartConfig['dafault_currencyid'] ?? '' }}" />
<input name="qty" type="hidden" value="1" />
@if((isset($addParam['promocode'])))
<input type="hidden" name="promocode" value="{{ $addParam['promocode'] ?? '' }}" />
@endif
@if((isset($addParam['aff'])))
<input type="hidden" name="aff" value="{{ $addParam['aff'] ?? '' }}" />
@endif
@if((isset($addParam['sale'])))
<input type="hidden" name="sale" value="{{ $addParam['sale'] ?? '' }}" />
@endif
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
value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else()value="{{ $option['qty_minimum'] ?? '' }}" @endif
data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}' class="form-control-range configoption_range float-left mr-2"
style="width: 100%;" onclick="rangeChange(this)" style="border-radius: 0px;">
{{--<input type="text" min="{{ $option['qty_minimum'] ?? '' }}" max="{{ $option['qty_maximum'] ?? '' }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null)) value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else()value="{{ $option['qty_minimum'] ?? '' }}"@endif data-sub='{{ (Js::encode(($option['sub'] ?? null)) ?? null) }}'class="configoption_range float-left"> --}}
<input id="config{{ $option['id'] ?? '' }}" data-type="number" id="example-number-input"
class="e-input__inner mr-2 col-md-1 form-control form-control-sm configoption_range_val float-left"
name="configoption[{{ $option['id'] ?? '' }}]" onblur="numberKeyup(this)" type="text" min="{{ $option['qty_minimum'] ?? '' }}"
max="{{ $option['qty_maximum'] ?? '' }}" qty_stage="{{ (($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ (($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
value="{{ (($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null) }}" @else()value="{{ $option['qty_minimum'] ?? '' }}" @endif>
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
<!--自定义字段-->
@foreach(($CartConfig['custom_fields'] ?? []) as $custom_fields)
@if(($custom_fields['fieldtype'] ?? null)=="dropdown")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<select id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]"
class="form-control selectpicker" data-style="btn-default" style="border-radius: 0px;" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }}>
@foreach(($custom_fields['dropdown_option'] ?? []) as $dropdown_option) <option value="{{ $dropdown_option ?? '' }}" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==$dropdown_option)selected="" @endif>
{{ $dropdown_option ?? '' }}</option> @endforeach </select> </div> </div> @elseif(($custom_fields['fieldtype'] ?? null)=="tickbox") <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-10">
<div class="custom-control custom-checkbox mb-3">
<input name="customfield[{{ $custom_fields['id'] ?? '' }}]" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==1)checked="" @endif type="checkbox"
class="custom-control-input" id="customfields{{ $custom_fields['id'] ?? '' }}">
<label class="custom-control-label"
for="customfields{{ $custom_fields['id'] ?? '' }}">{{ $custom_fields['description'] ?? '' }}</label>
</div>
</div>
</div>
@elseif(($custom_fields['fieldtype'] ?? null)=="textarea")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<textarea id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]"
class="form-control getTextareaVal" style="border-radius: 0px;"
data-object="{{ $custom_fields['required'] ?? '' }}||{{ $custom_fields['regexpr'] ?? '' }}" rows="2"
placeholder="{{ $custom_fields['description'] ?? '' }}" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }}>{{ (($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null) }}</textarea> </div> </div> @else <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $custom_fields['fieldname'] ?? '' }}</label>
<div class="col-md-3">
<input class="form-control getVal" data-object="{{ $custom_fields['required'] ?? '' }}||{{ $custom_fields['regexpr'] ?? '' }}" id="customfield[{{ $custom_fields['id'] ?? '' }}]" name="customfield[{{ $custom_fields['id'] ?? '' }}]" style="border-radius: 0px;"
value="{{ (($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null) }}" type="{{ $custom_fields['fieldtype'] ?? '' }}"
placeholder="{{ $custom_fields['description'] ?? '' }}" {{ (($custom_fields['required'] ?? null)) ? ('required') : '' }} />
</div>
</div>
@endif
@endforeach
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ $Lang['cycles'] ?? '' }}</label>
<div class="col-md-10">
<div class="btn-group-toggle btn-custom-group mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($CartConfig['product']['cycle'] ?? []) as $cycle_key=>$cycle)
<label class="btn btn-primary btn-custom" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input type="radio" name="billingcycle" value="{{ $cycle['billingcycle'] ?? '' }}" @if(($CartConfig['billingcyle'] ?? null)==($cycle['billingcycle'] ?? null))checked="" @elseif(($cycle['is_checked'] ?? null)==1 &&
!($CartConfig['billingcyle'] ?? null) && !($addParam['billingcycle'] ?? null)) checked="" @elseif(($addParam['billingcycle'] ?? null)==($cycle['billingcycle'] ?? null) &&
!($CartConfig['billingcyle'] ?? null)) checked="" @endif>{{ $cycle['billingcycle_zh'] ?? '' }}@if(($cycle['cycle_discount'] ?? null))
<span class="cycle-select-discount">{{ $cycle['cycle_discount'] ?? '' }}{{ $Lang['fracture'] ?? '' }}</span>
@endif
</label>
@endforeach
</div>
</div>
</div>

<div class="form-group row" @if(($CartConfig['product']['host']['show'] ?? null)==0) style="display:none" @endif>
<label for="example-search-input" class="col-md-2 col-form-label">{{ $Lang['host_name'] ?? '' }}</label>
<div class="col-md-3">
<input class="form-control" type="text" disabled="disabled" @if(($CartConfig['host'] ?? null))value="{{ $CartConfig['host'] ?? '' }}" @else()value="{{ $CartConfig['product']['host']['host'] ?? '' }}" style="border-radius: 0px;"
@endif />
<input class="form-control" name="host" type="hidden" @if(($CartConfig['host'] ?? null))value="{{ $CartConfig['host'] ?? '' }}" @else()value="{{ $CartConfig['product']['host']['host'] ?? '' }}" style="border-radius: 0px;"
@endif />
</div>
</div>
<div class="form-group row" @if(($CartConfig['product']['password']['show'] ?? null)==0) style="display:none" @endif>
<label for="example-search-input" class="col-md-2 col-form-label">{{ $Lang['host_password'] ?? '' }}</label>
<div class="col-8 col-md-3">
<input 
class="form-control getPassword"
id="password" 
name="password" style="border-radius: 0px;"
@if(($CartConfig['password'] ?? null))
value="{{ $CartConfig['password'] ?? '' }}"
@else
 value="{{ $CartConfig['product']['password']['password'] ?? '' }}" 
@endif 
/>
</div>
<div class="d-inline-flex align-items-center">
<span class="bx bx-show-alt pointer fs-20 text-primary" onclick="showPwd()"></span>
</div>
<div class="col-1 col-md-1 fs-18 d-flex align-items-center">

<i class="fas fa-dice create_random_pass pointer" onclick="randomPwd()"></i>
</div>
<label id="password-error-tip" class="control-label error-tip" for="password"></label>
</div>



</div>
</div>
</div>
<div class="col-xl-4">

<section class="subtop phonehide" style="background-image: url(@themeAsset('assets/img/home_banner_bg3.png', '../'))">
<div class="container">
<div class="row">
<div class="col-sm-12">
<div class="subtop-info">
<h2 class="subtop-title text-center">
配置您的产品
</h2>
<p class="text-center">请选择您需要的配置信息</p>
</div>
</div>
</div>
</div>
</section>
<br>

<div class="card">
<div class="card-body">
<h4 class="card-title fs-16">{{ $Lang['order_summary'] ?? '' }}：</h4>

<div class="table-responsive configoption_total fs-14">

</div>
</div>
</div>
<!-- end card -->
</div>
</div>
</form>
<!-- select -->
<link rel="stylesheet"
href="@themeAsset('assets/js/bootstrap-select/css/bootstrap-select.min.css')">
<script src="@themeAsset('assets/js/bootstrap-select/js/bootstrap-select.min.js')"></script>
<!-- slider -->
<link rel="stylesheet"
href="@themeAsset('assets/js/ion-rangeslider/css/ion.rangeSlider.min.css')">
<script src="@themeAsset('assets/js/ion-rangeslider/js/ion.rangeSlider.min.js')"></script>
<script>
// 密码重置
var pwdRule = {
len_num: '{!! Theme::jsFragment(($CartConfig['product']['password']['rule']['len_num'] ?? null)) !!}',
num: '{!! Theme::jsFragment(($CartConfig['product']['password']['rule']['num'] ?? null)) !!}',
upper: '{!! Theme::jsFragment(($CartConfig['product']['password']['rule']['upper'] ?? null)) !!}',
lower: '{!! Theme::jsFragment(($CartConfig['product']['password']['rule']['lower'] ?? null)) !!}',
special: '{!! Theme::jsFragment(($CartConfig['product']['password']['rule']['special'] ?? null)) !!}'
}
var links = {!! (Js::encode(($CartConfig['links'] ?? null)) ?? null) !!};
var order_frm_tpl = '{!! Theme::jsFragment(($order_frm_tpl ?? null)) !!}';
var tpl_type = '{!! Theme::jsFragment(($tpl_type ?? null)) !!}';

$(document).ready(function(){ 
let dom=$('.dropdown-menu .inner .show')
for(let item of dom){
item.style.maxHeight="300px"
}
}); 

$(function(){
$("#addCartForm").on('blur',".getVal",function(e){
let arr=e.target.dataset.object.split('||')
let reg=''
if(arr[1]!='') reg=new RegExp(arr[1])
if(arr[0]==1){
if(e.target.value==''){
e.target.classList.add("is-invalid");
}else if(reg!='' && reg.test(e.target.value)==false){
e.target.classList.add("is-invalid");
}else{
e.target.classList.remove("is-invalid");
}
}
})
})

$(function(){
$("#addCartForm").on('blur',".getTextareaVal",function(e){

let arr=e.target.dataset.object.split('||')
let reg=''
if(arr[1]!='') reg=new RegExp(arr[1])
if(arr[0]==1){
if(e.target.value==''){
e.target.classList.add("is-invalid");
}else if(reg!='' && reg.test(e.target.value)==false){
e.target.classList.add("is-invalid");
}else{
e.target.classList.remove("is-invalid");
}
}
})
})

function randomPwd () {
verConfigGPsd()
}

// 获取主机密码校验规则
var passwordRules ={!! (Js::encode(($CartConfig['product']['password']['rule'] ?? null)) ?? null) !!};
var showPassword = {!! (Js::encode(($CartConfig['product']['password']['show'] ?? null)) ?? null) !!};

$(document).on('blur', '.getPassword', function(){
verConfigGPsd()
})

function verConfigGPsd() {
setTimeout(function(){
let result = checkingPwd1($(".getPassword").val(), passwordRules.num, passwordRules.upper, passwordRules.lower, passwordRules.special)
if(result.flag) {
$('#password-error-tip').css('display','none');
$('.getPassword').removeClass("is-invalid");
}else{
$("#password-error-tip").html(result.msg);
$(".getPassword").addClass("is-invalid");
$('#password-error-tip').css('display','block');
}
},10)
}
</script>
<script src="@themeAsset('assets/legacy-default/js/configureproduct.js')"></script>
<!-- 滑块禁用区域 -->
<script>
$('.configoption_range').each(function(){
let sub = $(this).data('sub');
let max = parseFloat($(this).attr('max'));
let min = parseFloat($(this).attr('min'));
let inputWidth = parseFloat($(this).width());
let oneWidth = inputWidth / (max - min)
let keyArr = [];
sub.map(item => {
let itemMin = parseFloat(item.qty_minimum)
let itemMax = parseFloat(item.qty_maximum)
keyArr.push(itemMin)
for(var i = itemMin; i<itemMax; i++) {
keyArr.push(i)
}
keyArr.push(itemMax)
})
keyArr = Array.from(new Set(keyArr));
for(var t = min; t<max; t++) {
if(keyArr.indexOf(t) == -1) {
$(this).after('<span class="range_none" title="'+t+'" style="width: '+oneWidth+'px; left: '+oneWidth*(t-min)+'px "></span>')
}
}
})
</script>

@endsection
