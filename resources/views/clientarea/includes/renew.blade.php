<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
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
<form method="post" action="/servicedetail?id={{ \App\Services\Theme\BladeRenderer::text((($Think['get']['id'] ?? null) ?? null)) }}&action=renew">
<input type="hidden" value="{{ \App\Services\Theme\BladeRenderer::text(($Token ?? null)) }}" />
<div class="form-group row mb-4">
<label class="col-sm-2 col-form-label">付款周期</label>
<div class="col-sm-9">
<div class="btn-group-toggle mt-2 mt-xl-0" data-toggle="buttons">
@foreach((($Renew['cycle'] ?? null) ?? []) as $key=>$item)
<label class="btn btn-primary @if($key==0)active<?php ?>@endif btn-radio-bill gr" data-billingcycle="{{ \App\Services\Theme\BladeRenderer::text((($item['billingcycle_zh'] ?? null) ?? null)) }}"
   data-amount="{{ \App\Services\Theme\BladeRenderer::text((($item['amount'] ?? null) ?? null)) }}" data-billingcycleId="{{ \App\Services\Theme\BladeRenderer::text((($item['billingcycle'] ?? null) ?? null)) }}">
<input type="radio" name="billingcycles" value="{{ \App\Services\Theme\BladeRenderer::text((($item['billingcycle'] ?? null) ?? null)) }}" @if($key==0)checked<?php ?>@endif>{{ \App\Services\Theme\BladeRenderer::text((($item['billingcycle_zh'] ?? null) ?? null)) }}</label>
@endforeach
</div>
</div>
</div>
<div class="form-group row">
<label class="col-sm-2 col-form-label">金额</label>
<div class="col-sm-9 d-flex align-items-baseline">
<span class="text-primary font-size-24 mr-2">
  {{ \App\Services\Theme\BladeRenderer::text((($Renew['currency']['prefix'] ?? null) ?? null)) }}  <span id="cycle-amount">{{ \App\Services\Theme\BladeRenderer::text((($Renew['cycle'][0]['amount'] ?? null) ?? null)) }}</span>
</span>
{{ \App\Services\Theme\BladeRenderer::text((($Renew['currency']['suffix'] ?? null) ?? null)) }}/
<span id="billingcycle" data-billingcycleId="{{ \App\Services\Theme\BladeRenderer::text((($Renew['cycle'][0]['billingcycle'] ?? null) ?? null)) }}">{{ \App\Services\Theme\BladeRenderer::text((($Renew['cycle'][0]['billingcycle_zh'] ?? null) ?? null)) }}</span>
</div>
</div>
<div class="form-group  row">
<div class="offset-sm-2 col-sm-12">
<button class="btn btn-primary rightBill" >立即续费</button>
</div>
</div>
</form>

</div>
</div>
</div>
</div>


<script>
$(function(){
$('.btn-radio-bill').click(function(){
var cycleAmount = $(this).data('amount')
var billingcycle = $(this).data('billingcycle')
var billingcycleId = $(this).data('billingcycleId')
$('#cycle-amount').text(cycleAmount)
$('#billingcycle').text(billingcycle)
$('#billingcycle').data('billingcycleId',billingcycleId)
})
})
</script>


<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
