@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
@if($ErrorMsg)
@include('clientarea.error.alert', ['value' => ($ErrorMsg ?? '')])
@endif

@if($SuccessMsg)
@include('clientarea.error.notifications', ['value' => ($SuccessMsg ?? ''), 'url' => 'supporttickets'])
@endif

@if(($SubmitTicket['department'] ?? null))
@if(($themeQuery['step'] ?? null) != '2')
@include('clientarea.supporttickets.supporttickets-one')
@else
@include('clientarea.supporttickets.supporttickets-two')
@endif
@else
@include('clientarea.supporttickets.supporttickets-two')
@endif
@endsection
