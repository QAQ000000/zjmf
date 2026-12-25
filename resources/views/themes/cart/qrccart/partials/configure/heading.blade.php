@use('App\Services\Products\ProductDescription', 'ProductDescription')
<x-qruser.card class="qr-cart-heading border-bottom mb-0">
<div class="card-body">
@if($ErrorMsg)
<x-qruser.alert variant="danger">
<a href="#" class="close" data-dismiss="alert">
&times;
</a>
<strong>{{ $ErrorMsg ?? '' }}</strong>
</x-qruser.alert>
@endif
<div class="d-flex justify-content-between align-items-center">
<h4 class="card-title">{{ $CartConfig['product']['name'] ?? '' }}</h4>
</div>
@if(!empty($CartConfig['product']['description']))
<div class="qr-product-description">{!! ProductDescription::html($CartConfig['product']['description']) !!}</div>
@endif
</div>
</x-qruser.card>
