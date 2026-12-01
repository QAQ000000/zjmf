@use('App\Services\Theme\ThemeOutput', 'Theme')
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')

<script src="@themeAsset('assets/libs/echarts/echarts.min.js')"></script>
@include('theme::partials.clientarea.styles')

@include('theme::partials.clientarea.overview-scripts')
<div class="row">
    @include('theme::partials.clientarea.account-overview')
    <div class="col-md-8 col-xl-8">
        <div class="row">
            @include('theme::partials.clientarea.balance')

            @include('theme::partials.clientarea.announcements')

            @include('theme::partials.clientarea.announcement-slot')

            @include('theme::partials.clientarea.service-summary')

            @include('theme::partials.clientarea.notices')

        </div>
    </div>
    <div class="col-md-4 col-xl-4 b-2">
        <div class="row">
            @include('theme::partials.clientarea.support')

            @include('theme::partials.clientarea.account')

            @include('theme::partials.clientarea.quick-actions')

        </div>
    </div>
</div>
</div>
@endsection
