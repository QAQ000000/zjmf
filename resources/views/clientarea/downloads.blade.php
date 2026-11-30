<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if(($Downloads['location_url'] ?? null))
<script>
window.open("{!! \think\View::scriptString((($Downloads['location_url'] ?? null) ?? null)) !!}");
</script>
@endif

<div class="d-flex">
  <div class="card filemanager-sidebar mr-md-2">
<div class="card-body">

  <div class="d-flex flex-column h-100">
<div class="mb-4">
  <ul class="list-unstyled categories-list">
@foreach((($Downloads['downloads']['cate_data'] ?? null) ?? []) as $cate_data)
<li>
  <a href="./downloads?cate_id={{ \App\Services\Theme\BladeRenderer::text((($cate_data['id'] ?? null) ?? null)) }}" class="text-body d-flex align-items-center">
<i class="mdi mdi-folder font-size-16 text-warning mr-2"></i>
{{ \App\Services\Theme\BladeRenderer::text((($cate_data['name'] ?? null) ?? null)) }}<span class="badge badge-success badge-pill ml-2">{{ \App\Services\Theme\BladeRenderer::text((($cate_data['file_count'] ?? null) ?? null)) }}</span>
  </a>
</li>
@endforeach


  </ul>
</div>
  </div>

</div>
  </div>
  <!-- filemanager-leftsidebar -->

  <div class="w-100">
<div class="card">
  <div class="card-body">

@if($ErrorMsg)
<div class="alert alert-danger alert-dismissible fade show" role="alert">
  <i class="mdi mdi-block-helper mr-2"></i>
  {{ \App\Services\Theme\BladeRenderer::text(($ErrorMsg ?? null)) }}  <button type="button" class="close" data-dismiss="alert" aria-label="Close">
<span aria-hidden="true">×</span>
  </button>
</div>
@endif

<div class="mt-4">
  <div class="d-flex flex-wrap">
<h5 class="font-size-14 mr-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['downloads_directory'] ?? null) ?? null)) }}</h5>

  </div>
  <hr class="mt-2">

  <div class="table-responsive">
<table class="table table-centered table-nowrap table-hover mb-0">
  <thead>
<tr>
  <th scope="col">{{ \App\Services\Theme\BladeRenderer::text((($Lang['file_name'] ?? null) ?? null)) }}</th>
  <th scope="col">{{ \App\Services\Theme\BladeRenderer::text((($Lang['upload_time'] ?? null) ?? null)) }}</th>
  <th scope="col" colspan="2">{{ \App\Services\Theme\BladeRenderer::text((($Lang['amount_downloads'] ?? null) ?? null)) }}</th>
</tr>
  </thead>
  <tbody>

@foreach((($Downloads['downloads']['downloads'] ?? null) ?? []) as $downloads)
<tr>
  <td>
<a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($downloads['down_link'] ?? null) ?? null), false)) }}" class="text-dark font-weight-medium">
  <i
class="@if(($downloads['type'] ?? null) == '1')mdi mdi-folder-zip text-warning<?php ?>@elseif(($downloads['type'] ?? null) == '2')mdi mdi-image text-success<?php ?>@elseif(($downloads['type'] ?? null) == '3')mdi mdi-text-box text-muted<?php ?>@endif font-size-16 mr-2"></i>
  {{ \App\Services\Theme\BladeRenderer::text((($downloads['title'] ?? null) ?? null)) }}</a>
  </td>
  <td>{{ \App\Services\Theme\BladeRenderer::text(date('Y-m-d H:i', is_numeric((($downloads['update_time'] ?? null) ?? null)) ? (int)(($downloads['update_time'] ?? null) ?? null) : (int)strtotime((string)(($downloads['update_time'] ?? null) ?? null)))) }}</td>
  <td>{{ \App\Services\Theme\BladeRenderer::text((($downloads['downloads'] ?? null) ?? null)) }}</td>
  <td>
<div class="dropdown">
  <a href="{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($downloads['down_link'] ?? null) ?? null), false)) }}" class="font-size-16 text-primary">
<i class="bx bx-cloud-download"></i>
  </a>
</div>
  </td>
</tr>
@endforeach
  </tbody>
</table>
  </div>
</div>
  </div>
</div>
<!-- end card -->
  </div>

</div><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
