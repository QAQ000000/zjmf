@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::partials.security.api-styles')

<!-- 提示框 -->
<div class="modal fade" id="customModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
 aria-hidden="true">
<div class="modal-dialog modal-dialog-centered" role="document">
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="customTitle">{{ $Lang['prompt'] ?? '' }}</h5>
<button type="button" class="close" data-dismiss="modal" aria-label="Close">
<span aria-hidden="true">&times;</span>
</button>
</div>
<div class="modal-body" id="customBody">

</div>
<div class="modal-footer">
<button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
<button type="button" class="btn btn-primary" id="customSureBtn">{{ $Lang['determine'] ?? '' }}</button>
</div>
</div>
</div>
</div>


<!-- 未开启 -->
@if($api_open==0)
@include('theme::partials.security.api-activation')
@else
@include('theme::partials.security.api-dashboard-styles')
<div class="card">
    <div class="card-body">
        @include('theme::partials.security.api-dashboard')
        @include('theme::partials.security.api-product-list')
    </div>
</div>
@include('theme::partials.security.api-lock')
@endif
@endsection
