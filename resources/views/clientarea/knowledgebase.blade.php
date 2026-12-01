@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<div class="row">
<div class="col-xl-9 col-lg-8">
<div class="card p-4">
<div class="row justify-content-center">
<div class="col-xl-12">
<div class="mt-5">
@if($HelpList)
<ul class="verti-timeline list-unstyled">
@foreach(($HelpList ?? []) as $help)
<li class="event-list active" href="./knowledgebaseview?id={{ (($help['id'] ?? null) ?? null) }}">
<div class="event-timeline-dot">
<i class="bx bx-right-arrow-circle font-size-18"></i>
</div>
<div class="d-flex">
<div class="flex-shrink-0 me-3">
<h5 href="./knowledgebaseview?id={{ (($help['id'] ?? null) ?? null) }}" class="font-size-14">{{ date('Y-m-d H:i', is_numeric((($help['create_time'] ?? null) ?? null)) ? (int)(($help['create_time'] ?? null) ?? null) : (int)strtotime((string)(($help['create_time'] ?? null) ?? null))) }} <i class="bx bx-right-arrow-alt font-size-16 text-primary align-middle ms-2"></i></h5>
</div>
<div class="flex-grow-1">
<div>
<a href="./knowledgebaseview?id={{ (($help['id'] ?? null) ?? null) }}">
{{ (($help['title'] ?? null) ?? null) }}</a>
</div>
</div>
</li>
@endforeach()
@endif()
</div>
</div>
</div>

<!-- 表单底部调用开始 -->
@include('clientarea.includes.tablefooter', ['url' => 'knowledgebase'])

</div>
</div>

<div class="col-xl-3 col-lg-4">
<div class="card">
<div class="card-body p-4">
<div class="search-box">
<p class="text-muted">{{ (($Lang['search'] ?? null) ?? null) }}</p>
<div class="table-search">
{{-- @include('clientarea.includes.tablesearch', ['url' => 'knowledgebase']) --}}
<div class="row justify-content-end">
<div class="col-sm-12">
<div class="search-box">
<div class="position-relative">
<input type="text" class="form-control" id="searchInp" placeholder="{{ (($Lang['search_by_keyword'] ?? null) ?? null) }}">
<i class="bx bx-search-alt search-icon" id="searchIcon"></i>
</div>
</div>
</div>
</div>

</div>
</div>
<hr class="my-4">
<div>
<p class="text-muted">{{ (($Lang['classification'] ?? null) ?? null) }}</p>
<ul class="list-unstyled font-weight-medium">
@foreach(($HelpCate ?? []) as $classify)
<li><a href="./knowledgebase?cate={{ (($classify['id'] ?? null) ?? null) }}" class="text-muted py-2 d-block"><i
class="mdi mdi-chevron-right mr-1"></i> {{ (($classify['title'] ?? null) ?? null) }} <span
class="badge badge-soft-success badge-pill float-right ml-1 font-size-12">{{ (($classify['count'] ?? null) ?? null) }}</span></a></li>
@endforeach()
</ul>
</div>
</div>
</div>
<!-- end card -->
</div>
</div>
<script>
$('#searchInp').on('keydown', function (e) {
if (e.keyCode == 13) {
location.href = 'knowledgebase?keywords=' + $('#searchInp').val()
}
})
</script>
@endsection
