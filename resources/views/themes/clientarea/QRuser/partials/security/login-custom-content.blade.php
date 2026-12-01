@use('App\Services\Theme\ThemeOutput', 'Theme')
@if($content !== '')
<div class="text-center">{!! Theme::html($content) !!}</div>
@endif
