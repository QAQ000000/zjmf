@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@unless($usesQruserShell ?? false)
<link type="text/css" href="@themeAsset('assets/js/toastr/build/toastr.min.css')"
rel="stylesheet" />
@endunless
@include('themes.clientarea.QRuser.includes.captcha-script')
@unless($usesQruserShell ?? false)
<script src="@themeAsset('assets/js/toastr/build/toastr.min.js')"></script>
@endunless
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/viewcart.js') }}"></script>
@include('cartTheme::partials.viewcart.styles')
@include('cartTheme::partials.colors')
<form id="submit-form" class="qr-cart-checkout" method="post" action="cart?action=viewcart&statuscart=checkout">
<input type="hidden" name="register_or_login" value="register">
@if(!empty($ShopData['checkout_version']))
<input type="hidden" name="checkout_version" value="{{ $ShopData['checkout_version'] }}">
@foreach($ShopData['checkout_positions'] ?? [] as $position)
<input type="hidden" name="pos[]" value="{{ $position }}">
@endforeach
@endif
<div class="row">
<div class="col-md-8">
@if($ErrorMsg)
<x-qruser.alert variant="danger">
<a href="#" class="close" data-dismiss="alert">
&times;
</a>
<strong>{{ $ErrorMsg ?? '' }}</strong>
</x-qruser.alert>
@endif
<x-qruser.card>
<div class="card-body">
<h5 class="mb-0">{{ $Lang['payment_order'] ?? '' }}</h5>
</div>
<hr class="mb-0 mt-0" />
<div class="card-body">
@if($Userinfo)
@include('cartTheme::partials.viewcart.account')
@else
<div class="d-flex justify-content-between align-items-center">
<p class="mb-0">{{ $Lang['registration_login'] ?? '' }}</p>
<span class="btn btn-sm btn-primary old-user" onClick="changeType('old')">{{ $Lang['please_click_here'] ?? '' }}</span>
<span class="btn btn-sm btn-warning new-user" onClick="changeType('new')">{{ $Lang['new_account'] ?? '' }}</span>
</div>
@include('cartTheme::partials.viewcart.guest-register')
@include('cartTheme::partials.viewcart.guest-login')
@endif
@include('cartTheme::partials.viewcart.payment')
@include('cartTheme::partials.viewcart.promotion')
</div>
</x-qruser.card>
</div>


<div class="col-md-4">
<x-qruser.card>
<div class="card-body">
<h5 class="mb-0">{{ $Lang['products_purchased'] ?? '' }}</h5>
</div>
<hr class="mb-0 mt-0">
<div class="card-body">
@include('cartTheme::partials.viewcart.items')
@include('cartTheme::partials.viewcart.desktop-total')
</div>
</x-qruser.card>

</div>
</div>
@include('cartTheme::partials.viewcart.mobile-total')
</form>
@include('cartTheme::partials.viewcart.delete-modal')
@include('cartTheme::partials.viewcart.payment-styles')
@include('cartTheme::partials.page-script', [
    'cartScript' => 'checkout',
    'cartConfig' => [
        'deleteTitle' => $Lang['delete_item'] ?? '',
        'deleteText' => $Lang['sure_delete'] ?? '',
        'guestAction' => ($Post['register_or_login'] ?? '') === 'login' ? 'login' : 'register',
        'guestMethod' => !empty($Post['email']) ? 'email' : (!empty($Post['phone']) ? 'phone' : ''),
        'smsChallenge' => empty($Userinfo) ? ($Setting['msfntk'] ?? '') : '',
    ],
])
@endsection
