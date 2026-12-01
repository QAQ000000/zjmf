@extends($themeLayout ?? 'theme::layouts.fragment')

@section('content')
    @include('theme::partials.service-list', ['classifiedList' => true])
@endsection
