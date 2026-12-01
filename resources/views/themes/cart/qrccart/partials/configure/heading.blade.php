@use('App\Services\Theme\ThemeOutput', 'Theme')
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
@if(!empty($CartConfig['product']['description']))
<div>{!! Theme::html($CartConfig['product']['description']) !!}</div>
@endif
</div>
</div>
