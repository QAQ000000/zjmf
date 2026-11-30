<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<style>
.newscontent img {
width: 90%;
height: 50%;
}

.newscontent p {
display: block!important;
white-space: normal;
}
</style>
<div class="row">
<div class="col-lg-12">
<div class="card">
<div class="card-body">
<div class="pt-3">
<div class="row justify-content-center">
<div class="col-xl-8">
<div>
<div class="text-center">
<div class="mb-4">
<span class="badge badge-light font-size-12">
<i
class="bx bx-purchase-tag-alt align-middle text-muted mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['cate_name'] ?? null) ?? null)) }}</span>
</div>
<h4>{{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['title'] ?? null) ?? null)) }}</h4>
<p class="text-muted mb-4"><i class="mdi mdi-calendar mr-1"></i>
{{ \App\Services\Theme\BladeRenderer::text(date('Y-m-d H:i', is_numeric((($KnowledgeBaseArticle['create_time'] ?? null) ?? null)) ? (int)(($KnowledgeBaseArticle['create_time'] ?? null) ?? null) : (int)strtotime((string)(($KnowledgeBaseArticle['create_time'] ?? null) ?? null)))) }}</p>
</div>
<hr>
<div class="mt-4">
<div class="text-muted font-size-14">
<p>{{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['description'] ?? null) ?? null)) }}</p>

<div class="mb-4">
<pre class="newscontent">
{!! (($KnowledgeBaseArticle['content'] ?? null) ?? null) !!}</pre>
</div>
</div>
<hr>
</div>

@if(($KnowledgeBaseArticle['label'] ?? null))
<div class="mt-4">
  <h5 class="mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['label'] ?? null) ?? null)) }}: 
@foreach((($KnowledgeBaseArticle['label'] ?? null) ?? []) as $label)
<span class="badge bg-info" style="color:#fff;">
{{ \App\Services\Theme\BladeRenderer::text(($label ?? null)) }}</span>
@endforeach</h5>
  <div>
  </div>
</div>
@endif

<div class="mt-4 d-flex justify-content-between">
@if(($KnowledgeBaseArticle['prev'] ?? null))
<a href="knowledgebaseview?id={{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['prev']['id'] ?? null) ?? null)) }}"
class="btn btn-primary"><i
class="bx bx-left-arrow-alt font-size-16 align-middle mr-2"></i> {{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['prev']['title'] ?? null) ?? null)) }}</a>
@endif

@if(($KnowledgeBaseArticle['next'] ?? null))
<a href="knowledgebaseview?id={{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['next']['id'] ?? null) ?? null)) }}"
class="btn btn-primary"> {{ \App\Services\Theme\BladeRenderer::text((($KnowledgeBaseArticle['next']['title'] ?? null) ?? null)) }}<i
class="bx bx-right-arrow-alt font-size-16 align-middle mr-2"></i></a>
@endif
</div>
</div>
</div>
</div>
</div>
</div>
<!-- end card body -->
</div>
<!-- end card -->
</div>
<!-- end col -->
</div>
<!-- end row --><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
