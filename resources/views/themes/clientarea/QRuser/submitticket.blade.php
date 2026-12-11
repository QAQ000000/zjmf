@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
@include('theme::partials.ticket-styles')
@if($ErrorMsg)
@include('theme::error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('theme::error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'supporttickets'])
@endif

@if(($SubmitTicket['department'] ?? null))
@if(($themeQuery['step'] ?? null) != '2')
@include('theme::supporttickets.supporttickets-one')
@else
@include('theme::supporttickets.supporttickets-two')
@endif
@else
@include('theme::supporttickets.supporttickets-two')
@endif
@endsection
