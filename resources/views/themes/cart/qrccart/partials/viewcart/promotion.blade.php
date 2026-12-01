<p class="mt-5">{{ $Lang['discount_code'] ?? '' }}</p>

@if(($ShopData['promo'] ?? null))
<div class="input-group">
{{ $ShopData['promo']['promo_desc_str'] ?? '' }}<a href="javascript:;" style="margin-left:20px;" id="removepromo">{{ $Lang['remove'] ?? '' }}</a>
</div>
@else
<div class="input-group" id="promo">
<div class="custom-file">
<input style="border-radius:0px;" type="text" class="form-control" name="promo" value="{{ $promocode ?? '' }}" placeholder="{{ $Lang['discount_code'] ?? '' }}">
</div>
<div class="input-group-append">
<button class="btn btn-primary" type="button">{{ $Lang['application'] ?? '' }}</button>
</div>
</div>
@endif
