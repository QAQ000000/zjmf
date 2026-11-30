<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
<style>
  .newscontent pre,
  .newscontent .newscontent {
max-width: 100%;
word-break: break-all;
white-space: pre-wrap;
  }
  .newscontent img {
width: 90%;
height: 50%;
  }

  .newscontent p {
display: block !important;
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
<span class="badge badge-light font-size-12"> <i class="bx bx-purchase-tag-alt align-middle text-muted mr-1"></i>{{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['cate_name'] ?? null) ?? null)) }} </span>
  </div>
  <h4>{{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['title'] ?? null) ?? null)) }}</h4>
  <p class="text-muted mb-4"><i class="mdi mdi-calendar mr-1"></i> {{ \App\Services\Theme\BladeRenderer::text(date('Y-m-d H:i', is_numeric((($ViewAnnouncement['push_time'] ?? null) ?? null)) ? (int)(($ViewAnnouncement['push_time'] ?? null) ?? null) : (int)strtotime((string)(($ViewAnnouncement['push_time'] ?? null) ?? null)))) }}</p>
</div>
<hr />
<div class="mt-4">
  <div class="text-muted font-size-14">
<div class="mb-4">
  <iframe id="viewcontent" scrolling="no" style="border: none; width: 100%"></iframe>
</div>
  </div>
  <hr />
</div>

@if(($ViewAnnouncement['label'] ?? null))
<div class="mt-4">
  <h5 class="mb-3">{{ \App\Services\Theme\BladeRenderer::text((($Lang['label'] ?? null) ?? null)) }}: 
@foreach((($ViewAnnouncement['label'] ?? null) ?? []) as $label)
<span class="badge bg-info" style="color:#fff;">
{{ \App\Services\Theme\BladeRenderer::text(($label ?? null)) }}</span>
@endforeach</h5>
  <div>
  </div>
</div>
@endif

<div class="mt-4 d-flex @if(!($ViewAnnouncement['prev'] ?? null) && ($ViewAnnouncement['next'] ?? null))justify-content-end<?php ?>@else<?php ?>justify-content-between<?php ?>@endif">
  @if(($ViewAnnouncement['prev'] ?? null))
  <a href="newsview?id={{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['prev']['id'] ?? null) ?? null)) }}" class="btn btn-primary"><i class="bx bx-left-arrow-alt font-size-16 align-middle mr-2"></i> {{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['prev']['title'] ?? null) ?? null)) }}</a>
  @endif @if(($ViewAnnouncement['next'] ?? null))
  <a href="newsview?id={{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['next']['id'] ?? null) ?? null)) }}" class="btn btn-primary"> {{ \App\Services\Theme\BladeRenderer::text((($ViewAnnouncement['next']['title'] ?? null) ?? null)) }}<i class="bx bx-right-arrow-alt font-size-16 align-middle mr-2"></i></a>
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
<!-- end row -->
<script>
  $(function () {
$('.newscontent').find('*').css({ margin: '0px', display: 'inline-block' })
$('.newscontent')
  .find('p')
  .each(function () {
if ($(this).html() == '&nbsp;') {
  $(this).remove()
}
  })
$('.newscontent')
  .find('span')
  .each(function () {
if ($(this).html() == '&nbsp;') {
  $(this).remove()
}
  })

// 内容显示到 ifrom 中
const viewstyle = `<style>
html, body { margin: 0; word-break: break-all; height: 100%; }
table { width: 100%; }
img { width: 100%; height: auto; }
p { display: block !important; white-space: normal; }
</style>`
let content = `{!! (($ViewAnnouncement['content'] ?? null) ?? null) !!}`
content = content.indexOf('</head>') > 0 ? content.replace('</head>', `${viewstyle}</head>`) : `${content}${viewstyle}`
const iframe = document.querySelector('#viewcontent')
const viewdoc = iframe.contentDocument
viewdoc.open()
viewdoc.write(content)
viewdoc.close()
iframe.height = viewdoc.body.scrollHeight + 20
  })
</script>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
