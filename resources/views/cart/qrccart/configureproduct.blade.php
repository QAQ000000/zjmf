<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<link href="@themeAsset('assets/css/configureproduct.css', '../')" rel="stylesheet">
@if(isset($Get['i']))
<form id="addCartForm" method="post" class="needs-validation configoption_form" novalidate
action="?action=configureproduct&pid={{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['id'] ?? null) ?? null)) }}&pos[]={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['i'] ?? null) ?? null)) }}">
<input type="hidden" name="i" value="{{ \App\Services\Theme\BladeRenderer::text((($Think['get']['i'] ?? null) ?? null)) }}" />
@else
<form id="addCartForm" method="post" class="needs-validation configoption_form" novalidate
action="?action=configureproduct&pid={{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['id'] ?? null) ?? null)) }}@if(($Get['site'] ?? null))&site={{ \App\Services\Theme\BladeRenderer::text((($Get['site'] ?? null) ?? null)) }}@endif">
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
<strong>{{ \App\Services\Theme\BladeRenderer::text(($ErrorMsg ?? null)) }}</strong>
</div>
@endif
<div class="d-flex justify-content-between align-items-center">
<h4 class="card-title">{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['name'] ?? null) ?? null)) }}</h4>
</div>
</div>
</div>
<div class="card" style="border-top-right-radius :0px!important;border-top-left-radius :0px!important;">
<div class="card-body">
<input type="hidden" name="pid" value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['id'] ?? null) ?? null)) }}" />
<input type="hidden" name="currencyid" value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['dafault_currencyid'] ?? null) ?? null)) }}" />
<input name="qty" type="hidden" value="1" />
@if((isset($addParam['promocode'])))
<input type="hidden" name="promocode" value="{{ \App\Services\Theme\BladeRenderer::text((($addParam['promocode'] ?? null) ?? null)) }}" />
@endif
@if((isset($addParam['aff'])))
<input type="hidden" name="aff" value="{{ \App\Services\Theme\BladeRenderer::text((($addParam['aff'] ?? null) ?? null)) }}" />
@endif
@if((isset($addParam['sale'])))
<input type="hidden" name="sale" value="{{ \App\Services\Theme\BladeRenderer::text((($addParam['sale'] ?? null) ?? null)) }}" />
@endif
<!--产品配置项-->
@foreach((($CartConfig['option'] ?? null) ?? []) as $option)
@if(($option['option_type'] ?? null)==1)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-3">
<select id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]" class="form-control selectpicker"
data-style="btn-default" style="border-radius: 0px;">
@foreach((($option['sub'] ?? null) ?? []) as $sub)
<option id="sub{{ \App\Services\Theme\BladeRenderer::text((($sub['id'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null)) selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected="" @endif
value="{{ \App\Services\Theme\BladeRenderer::text((($sub['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($sub['option_name'] ?? null) ?? null)) }}</option>
@endforeach
</select>
</div>
</div>

@elseif(($option['option_type'] ?? null)==20)

<div class="form-group row configureproduct lingAge-{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-sm @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))active @elseif(((($option['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) active @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) active
@endif" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" type="radio" data-optionid="{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}"
data-subid="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}"
class="form-check-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif(((($option['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> {{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}</label>
@endforeach
</div>
</div>
</div>
<div class="lingAge-{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}-son">
@if((isset($option['son']) && ($option['son'] ?? null)))
@foreach((($option['son'] ?? null) ?? []) as $son_k1 => $son_v1)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($son_v1['option_name'] ?? null) ?? null)) }}@if(($son_v1['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($son_v1['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach((($son_v1['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-sm @if(($CartConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))active
@elseif(((($son_v1['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) active @elseif(($getUrlConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) active
@endif" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($son_v1['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" type="radio" data-optionid="{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}"
data-subid="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($son_v1['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}"
class="form-check-input" @if(($CartConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked=""
@elseif(((($son_v1['checkSubId'] ?? null)==($sub_val['id'] ?? null)) && !($CartConfig['config_options'] ?? null))) checked="" @elseif(($getUrlConfig['config_options'][($son_v1['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> {{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}</label>
@endforeach
</div>
</div>
</div>
@endforeach
@endif
</div>

@elseif(($option['option_type'] ?? null)==2)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10 d-flex justify-content-start" style="padding-top: calc(0.47rem + 1px);">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<div class="form-check mr-4">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" type="radio" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]"
value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" class="form-check-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif> <label class="form-check-label"
for="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}</label>
</div>
@endforeach
</div>
</div>
@elseif(($option['option_type'] ?? null)==3)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<div class="custom-control custom-checkbox mb-3">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" type="checkbox" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]"
class="custom-control-input" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null)) checked=""
@elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null))
checked="" @endif value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}">
<label class="custom-control-label"
for="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}</label>
</div>
@endforeach
</div>
</div>
@elseif(($option['option_type'] ?? null)==4 || ($option['option_type'] ?? null)==7 || ($option['option_type'] ?? null)==9 ||
($option['option_type'] ?? null)==11 || ($option['option_type'] ?? null)==14 || ($option['option_type'] ?? null)==15 || ($option['option_type'] ?? null)==16 ||
($option['option_type'] ?? null)==17 || ($option['option_type'] ?? null)==18 || ($option['option_type'] ?? null)==19)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10 d-flex align-items-center" style="padding:0px;display: flex;position: relative;">
<input type="range" min="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}" max="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_maximum'] ?? null) ?? null)) }}"
qty_stage="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
value="{{ \App\Services\Theme\BladeRenderer::text((($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @else<?php ?>value="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}" @endif
data-sub='{{ \App\Services\Theme\BladeRenderer::text((\think\View::scriptJson(($option['sub'] ?? null)) ?? null)) }}' class="form-control-range configoption_range float-left mr-2"
style="width: 100%;" onclick="rangeChange(this)" style="border-radius: 0px;">
<!--<input type="text" min="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}" max="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_maximum'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null)) value="{{ \App\Services\Theme\BladeRenderer::text((($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @else<?php ?>value="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}"@endif data-sub='{{ \App\Services\Theme\BladeRenderer::text((\think\View::scriptJson(($option['sub'] ?? null)) ?? null)) }}'class="configoption_range float-left"> -->
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}" data-type="number" id="example-number-input"
class="e-input__inner mr-2 col-md-1 form-control form-control-sm configoption_range_val float-left"
name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]" onblur="numberKeyup(this)" type="text" min="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}"
max="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_maximum'] ?? null) ?? null)) }}" qty_stage="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_stage'] ?? null) == 0 ? 1 : ($option['qty_stage'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
value="{{ \App\Services\Theme\BladeRenderer::text((($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @else<?php ?>value="{{ \App\Services\Theme\BladeRenderer::text((($option['qty_minimum'] ?? null) ?? null)) }}" @endif>
<span>{{ \App\Services\Theme\BladeRenderer::text((($option['unit'] ?? null) ?? null)) }}</span>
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
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
<div class="col-md-10">
<div class="btn-group-toggle btn-custom-group mt-2 mt-xl-0" data-toggle="buttons">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary btn-custom hoverer" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}" type="radio" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['id'] ?? null) && !($CartConfig['config_options'] ?? null)) checked=""
@endif name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['id'] ?? null) ?? null)) }}"> {{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}</label>
@endforeach
</div>
</div>
</div>
<!--操作系统-->
@elseif(($option['option_type'] ?? null)==5)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif
</label>
@if(($option['sub']['os'] ?? null))
<div class="col-md-3">
<select id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]"
class="form-control selectpicker configoption_os selectpicker_refresh" data-style="btn-default" style="border-radius: 0px;">
@foreach((($option['sub']['os']['child'] ?? null) ?? []) as $sub)
<option id="sub{{ \App\Services\Theme\BladeRenderer::text((($sub['id'] ?? null) ?? null)) }}" value="{{ \App\Services\Theme\BladeRenderer::text((($sub['id'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null))selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected=""
@endif>{{ \App\Services\Theme\BladeRenderer::text((($sub['version'] ?? null) ?? null)) }} </option> @endforeach </select> </div> @else <div class="col-md-2">
<select class="form-control configoption_os_group selectpicker" data-style="btn-default"
onchange="osGroupChange(this)">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<?php $os_selected = ''; ?>
@foreach((($sub_val['child'] ?? null) ?? []) as $child_key=>$child_val)
@if(($child_val['id'] ?? null)==($CartConfig['config_options'][($option['id'] ?? null)] ?? null))
<?php $os_selected = $sub_key; ?>
@endif
@endforeach
@if(strtolower($sub_key)=="windows")
<?php $os_svg = '1'; ?>
@elseif(strtolower($sub_key)=="centos")
<?php $os_svg = '2'; ?>
@elseif(strtolower($sub_key)=="ubuntu")
<?php $os_svg = '3'; ?>
@elseif(strtolower($sub_key)=="debian")
<?php $os_svg = '4'; ?>
@elseif(strtolower($sub_key)=="esxi")
<?php $os_svg = '5'; ?>
@elseif(strtolower($sub_key)=="xenserver")
<?php $os_svg = '6'; ?>
@elseif(strtolower($sub_key)=="freebsd")
<?php $os_svg = '7'; ?>
@elseif(strtolower($sub_key)=="fedora")
<?php $os_svg = '8'; ?>
@else
<?php $os_svg = '9'; ?>
@endif
<option
data-content="<img class='mr-1' src='/upload/common/system/{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText(($os_svg ?? null))) }}.svg' height='20'/>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText(($sub_key ?? null))) }}"
@if($os_selected)selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($child_val['id'] ?? null)
&& !($CartConfig['config_options'] ?? null)) selected="" @endif data-os='{{ \App\Services\Theme\BladeRenderer::text((\think\View::scriptJson(($sub_val['child'] ?? null)) ?? null)) }}'
value="{{ \App\Services\Theme\BladeRenderer::text(($sub_key ?? null)) }}">
{{ \App\Services\Theme\BladeRenderer::text(($sub_key ?? null)) }}</option>
@endforeach
</select>
</div>
<div class="col-md-3">
<select id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]"
class="form-control configoption_os selectpicker" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)) data-os-selected="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}"
@elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) && !($CartConfig['config_options'] ?? null))
data-os-selected="{{ \App\Services\Theme\BladeRenderer::text((($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null) ?? null)) }}" @endif data-style="btn-default" style="border-radius: 0px;">

</select>
</div>
@endif

</div>

<!--数据中心-->
@elseif(($option['option_type'] ?? null)==12)
<div class="form-group row configureproduct">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($option['option_name'] ?? null) ?? null)) }}@if(($option['notes'] ?? null))
<span data-toggle="tooltip" data-placement="right" title="{{ \App\Services\Theme\BladeRenderer::text((($option['notes'] ?? null) ?? null)) }}">
<i class="bx bxs-help-circle pointer text-primary"></i>
</span>
@endif

</label>
<div class="col-md-10">

@if(($option['sub']['0']['area']['0']['area_zh'] ?? null))

<select id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}" name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]"
class="form-control col-md-3 selectpicker" data-style="btn-default" style="border-radius: 0px;">
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
@foreach((($sub_val['area'] ?? null) ?? []) as $area)
<option id="sub{{ \App\Services\Theme\BladeRenderer::text((($area['id'] ?? null) ?? null)) }}"
data-content="<img class='mr-1' src='/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($sub_val['country_code'] ?? null) ?? null))) }}.png' height='20'/>{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($sub_val['option_name'] ?? null) ?? null))) }}{{ \App\Services\Theme\BladeRenderer::text(\think\View::escapeText((($area['area_zh'] ?? null) ?? null))) }}"
value="{{ \App\Services\Theme\BladeRenderer::text((($area['id'] ?? null) ?? null)) }}" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($area['id'] ?? null))selected="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($area['id'] ?? null) && !($CartConfig['config_options'] ?? null)) selected=""
@endif> {{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($area['area_zh'] ?? null) ?? null)) }}</option> @endforeach @endforeach </select> @else <div
class="btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons" style="display: flex; flex-direction: row; align-items: flex-start; flex-wrap: wrap;">
<style>
@media (max-width: 768px) and (orientation: portrait) {
  .btn-group-toggle {
    flex-direction: column !important;
  }
}
</style>
@foreach((($option['sub'] ?? null) ?? []) as $sub_key=>$sub_val)
<label class="btn btn-primary mb-2" style="background-color: #fff;color: #0064ff;border-radius: 0px;height: 40px; width: auto; min-width: 200px;">
<input id="config{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}_{{ \App\Services\Theme\BladeRenderer::text((($sub_val['area']['0']['id'] ?? null) ?? null)) }}" type="radio" @if(($CartConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['area']['0']['id'] ?? null))checked="" @elseif($sub_key==0 &&
!($CartConfig['config_options'] ?? null)) checked="" @elseif(($getUrlConfig['config_options'][($option['id'] ?? null)] ?? null)==($sub_val['area']['0']['id'] ?? null) && !($CartConfig['config_options'] ?? null))
checked="" @endif name="configoption[{{ \App\Services\Theme\BladeRenderer::text((($option['id'] ?? null) ?? null)) }}]" value="{{ \App\Services\Theme\BladeRenderer::text((($sub_val['area']['0']['id'] ?? null) ?? null)) }}">
@if(($sub_val['country_code'] ?? null))
<img class='mr-1' src='/upload/common/country/{{ \App\Services\Theme\BladeRenderer::text((($sub_val['country_code'] ?? null) ?? null)) }}.png' height='20' />
@endif
{{ \App\Services\Theme\BladeRenderer::text((($sub_val['option_name'] ?? null)?:($Lang['defaults'] ?? null) ?? null)) }}</label>
@endforeach
</div>
@endif
</div>
</div>
@endif
@endforeach
<!--自定义字段-->
@foreach((($CartConfig['custom_fields'] ?? null) ?? []) as $custom_fields)
@if(($custom_fields['fieldtype'] ?? null)=="dropdown")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['fieldname'] ?? null) ?? null)) }}</label>
<div class="col-md-3">
<select id="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]" name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]"
class="form-control selectpicker" data-style="btn-default" style="border-radius: 0px;" @if(($custom_fields['required'] ?? null))required<?php ?>@endif>
@foreach((($custom_fields['dropdown_option'] ?? null) ?? []) as $dropdown_option) <option value="{{ \App\Services\Theme\BladeRenderer::text(($dropdown_option ?? null)) }}" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==$dropdown_option)selected="" @endif>
{{ \App\Services\Theme\BladeRenderer::text(($dropdown_option ?? null)) }}</option> @endforeach </select> </div> </div> @elseif(($custom_fields['fieldtype'] ?? null)=="tickbox") <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['fieldname'] ?? null) ?? null)) }}</label>
<div class="col-md-10">
<div class="custom-control custom-checkbox mb-3">
<input name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]" @if(($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null)==1)checked="" @endif type="checkbox"
class="custom-control-input" id="customfields{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}">
<label class="custom-control-label"
for="customfields{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['description'] ?? null) ?? null)) }}</label>
</div>
</div>
</div>
@elseif(($custom_fields['fieldtype'] ?? null)=="textarea")
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['fieldname'] ?? null) ?? null)) }}</label>
<div class="col-md-3">
<textarea id="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]" name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]"
class="form-control getTextareaVal" style="border-radius: 0px;"
data-object="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['required'] ?? null) ?? null)) }}||{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['regexpr'] ?? null) ?? null)) }}" rows="2"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['description'] ?? null) ?? null)) }}" @if(($custom_fields['required'] ?? null))required<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null)) }}</textarea> </div> </div> @else <div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['fieldname'] ?? null) ?? null)) }}</label>
<div class="col-md-3">
<input class="form-control getVal" data-object="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['required'] ?? null) ?? null)) }}||{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['regexpr'] ?? null) ?? null)) }}" id="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]" name="customfield[{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['id'] ?? null) ?? null)) }}]" style="border-radius: 0px;"
value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['custom_fields_value'][($custom_fields['id'] ?? null)] ?? null) ?? null)) }}" type="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['fieldtype'] ?? null) ?? null)) }}"
placeholder="{{ \App\Services\Theme\BladeRenderer::text((($custom_fields['description'] ?? null) ?? null)) }}" @if(($custom_fields['required'] ?? null))required<?php ?>@endif />
</div>
</div>
@endif
@endforeach
<div class="form-group row">
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['cycles'] ?? null) ?? null)) }}</label>
<div class="col-md-10">
<div class="btn-group-toggle btn-custom-group mt-2 mt-xl-0" data-toggle="buttons">
@foreach((($CartConfig['product']['cycle'] ?? null) ?? []) as $cycle_key=>$cycle)
<label class="btn btn-primary btn-custom" style="background-color: #fff;color: #0064ff;border-radius: 0px;">
<input type="radio" name="billingcycle" value="{{ \App\Services\Theme\BladeRenderer::text((($cycle['billingcycle'] ?? null) ?? null)) }}" @if(($CartConfig['billingcyle'] ?? null)==($cycle['billingcycle'] ?? null))checked="" @elseif(($cycle['is_checked'] ?? null)==1 &&
!($CartConfig['billingcyle'] ?? null) && !($addParam['billingcycle'] ?? null)) checked="" @elseif(($addParam['billingcycle'] ?? null)==($cycle['billingcycle'] ?? null) &&
!($CartConfig['billingcyle'] ?? null)) checked="" @endif>{{ \App\Services\Theme\BladeRenderer::text((($cycle['billingcycle_zh'] ?? null) ?? null)) }}@if(($cycle['cycle_discount'] ?? null))
<span class="cycle-select-discount">{{ \App\Services\Theme\BladeRenderer::text((($cycle['cycle_discount'] ?? null) ?? null)) }}{{ \App\Services\Theme\BladeRenderer::text((($Lang['fracture'] ?? null) ?? null)) }}</span>
@endif
</label>
@endforeach
</div>
</div>
</div>

<div class="form-group row" @if(($CartConfig['product']['host']['show'] ?? null)==0) style="display:none" @endif>
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['host_name'] ?? null) ?? null)) }}</label>
<div class="col-md-3">
<input class="form-control" type="text" disabled="disabled" @if(($CartConfig['host'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['host'] ?? null) ?? null)) }}" @else<?php ?>value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['host']['host'] ?? null) ?? null)) }}" style="border-radius: 0px;"
@endif />
<input class="form-control" name="host" type="hidden" @if(($CartConfig['host'] ?? null))value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['host'] ?? null) ?? null)) }}" @else<?php ?>value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['host']['host'] ?? null) ?? null)) }}" style="border-radius: 0px;"
@endif />
</div>
</div>
<div class="form-group row" @if(($CartConfig['product']['password']['show'] ?? null)==0) style="display:none" @endif>
<label for="example-search-input" class="col-md-2 col-form-label">{{ \App\Services\Theme\BladeRenderer::text((($Lang['host_password'] ?? null) ?? null)) }}</label>
<div class="col-8 col-md-3">
<input 
class="form-control getPassword"
id="password" 
name="password" style="border-radius: 0px;"
@if(($CartConfig['password'] ?? null))
value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['password'] ?? null) ?? null)) }}"
@else
 value="{{ \App\Services\Theme\BladeRenderer::text((($CartConfig['product']['password']['password'] ?? null) ?? null)) }}" 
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
<h4 class="card-title fs-16">{{ \App\Services\Theme\BladeRenderer::text((($Lang['order_summary'] ?? null) ?? null)) }}：</h4>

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
href="@themeAsset('assets/js/bootstrap-select/css/bootstrap-select.min.css', '/', 'default', 'cart')">
<script src="@themeAsset('assets/js/bootstrap-select/js/bootstrap-select.min.js', '/', 'default', 'cart')"></script>
<!-- slider -->
<link rel="stylesheet"
href="@themeAsset('assets/js/ion-rangeslider/css/ion.rangeSlider.min.css', '/', 'default', 'cart')">
<script src="@themeAsset('assets/js/ion-rangeslider/js/ion.rangeSlider.min.js', '/', 'default', 'cart')"></script>
<script>
// 密码重置
var pwdRule = {
len_num: '{!! \think\View::scriptString((($CartConfig['product']['password']['rule']['len_num'] ?? null) ?? null)) !!}',
num: '{!! \think\View::scriptString((($CartConfig['product']['password']['rule']['num'] ?? null) ?? null)) !!}',
upper: '{!! \think\View::scriptString((($CartConfig['product']['password']['rule']['upper'] ?? null) ?? null)) !!}',
lower: '{!! \think\View::scriptString((($CartConfig['product']['password']['rule']['lower'] ?? null) ?? null)) !!}',
special: '{!! \think\View::scriptString((($CartConfig['product']['password']['rule']['special'] ?? null) ?? null)) !!}'
}
var links = {!! (\think\View::scriptJson(($CartConfig['links'] ?? null)) ?? null) !!};
var order_frm_tpl = '{!! \think\View::scriptString(($order_frm_tpl ?? null)) !!}';
var tpl_type = '{!! \think\View::scriptString(($tpl_type ?? null)) !!}';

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
var passwordRules ={!! (\think\View::scriptJson(($CartConfig['product']['password']['rule'] ?? null)) ?? null) !!};
var showPassword = {!! (\think\View::scriptJson(($CartConfig['product']['password']['show'] ?? null)) ?? null) !!};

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
<script src="@themeAsset('assets/js/configureproduct.js', '/', 'default', 'cart')"></script>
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
