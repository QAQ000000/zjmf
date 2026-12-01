
<div class="container-fluid">
<!-- start page title -->
<div class="row">
<div class="col-12">

<div class="page-title-box d-flex align-items-center justify-content-between">
@if($TplName == 'viewbilling')
<h4 class="mb-0 font-size-18">{{ ($Title ?? null) }} - {{ (($Get['id'] ?? null) ?? null) }}</h4>
@else()
<div style="display:flex;">

<a href="javascript:history.go(-1)" class="backBtn" style="display: none;"><i class="bx bx-chevron-left" style="font-size: 32px;margin-top: 1px;color: #555b6d;"></i></a>
<h4 class="mb-0 font-size-18">{{ ($Title ?? null) }}</h4>
</div>
@endif()
<div class="page-title-right">
@if(!$ShowBreadcrumb)
@include('clientarea.includes.breadcrumb')
@endif()
</div>

</div>
</div>
</div>
<!-- end page title -->
</div>
<script>
$(function(){
$('.backBtn').hide()
})
</script>