<div class="modal fade renew" id="modalRenew" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title mt-0" id="myLargeModalLabel">立即续费</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body">
<form data-renew-form data-host="{{ $Renew['hostid'] ?? $themeQuery['id'] ?? '' }}" method="post" action="/servicedetail?id={{ $themeQuery['id'] ?? '' }}&action=renew">
<input type="hidden" value="{{ $Token ?? '' }}" />
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">付款周期</label>
<div class="col-sm-9">
<div class="btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach(($Renew['cycle'] ?? []) as $key=>$item)
<label class="btn btn-primary {{ ($key==0) ? ('active') : '' }} btn-radio-bill gr" data-billingcycle="{{ $item['billingcycle_zh'] ?? '' }}"
   data-renew-end="{{ $item['renew_end'] ?? '' }}" data-amount="{{ $item['amount'] ?? '' }}" data-billingcycleId="{{ $item['billingcycle'] ?? '' }}">
<input type="radio" name="billingcycles" value="{{ $item['billingcycle'] ?? '' }}" @checked($key==0)>{{ $item['billingcycle_zh'] ?? '' }}</label>
@endforeach
</div>
</div>
</div>
<div class="form-group row">
<label class="col-sm-2 col-form-label">续费后到期</label>
<div class="col-sm-9 col-form-label" data-renew-end-display>{{ $Renew['cycle'][0]['renew_end'] ?? '' }}</div>
</div>
<div class="form-group row">
<div class="col-sm-9 offset-sm-2">
@include('theme::partials.renew-promo', ['renewCurrency' => $Renew['currency'] ?? []])
</div>
</div>
<div class="form-group row">
<label class="col-sm-2 col-form-label">应付金额</label>
<div class="col-sm-9 d-flex align-items-baseline">
<span class="text-primary font-size-24 mr-2">
  {{ $Renew['currency']['prefix'] ?? '' }}  <span id="cycle-amount">{{ $Renew['cycle'][0]['amount'] ?? '' }}</span>
</span>
{{ $Renew['currency']['suffix'] ?? '' }}/
<span id="billingcycle" data-billingcycleId="{{ $Renew['cycle'][0]['billingcycle'] ?? '' }}">{{ $Renew['cycle'][0]['billingcycle_zh'] ?? '' }}</span>
</div>
</div>
<div class="form-group  row">
<div class="offset-sm-2 col-sm-12">
<button class="btn btn-primary rightBill" type="submit" @disabled(empty($Renew['cycle']))>立即续费</button>
</div>
</div>
</form>

</div>
</div>
</div>
</div>


<script>window.qrRenewForm(document.querySelector('#modalRenew form'));</script>
