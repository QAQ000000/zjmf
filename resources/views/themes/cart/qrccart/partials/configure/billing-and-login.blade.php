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
<input class="form-control" type="text" disabled="disabled" @if(($CartConfig['host'] ?? null))value="{{ $CartConfig['host'] ?? '' }}" @else value="{{ $CartConfig['product']['host']['host'] ?? '' }}" style="border-radius: 0px;"
@endif />
<input class="form-control" name="host" type="hidden" @if(($CartConfig['host'] ?? null))value="{{ $CartConfig['host'] ?? '' }}" @else value="{{ $CartConfig['product']['host']['host'] ?? '' }}" style="border-radius: 0px;"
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
