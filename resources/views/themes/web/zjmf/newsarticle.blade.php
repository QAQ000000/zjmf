<body id="help-page" class="bg-2">
    @if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'newsContent.title', ''), 'keywords' => data_get(get_defined_vars(), 'newsContent.keywords', ''), 'description' => data_get(get_defined_vars(), 'newsContent.description', '')])
@tagdata('newsContent,newsCate,newsList')
<style>
    pre {
white-space: normal;
word-wrap: break-word;
}
</style>


<section class="page-hero article space2x">
				<div class="container page-hero-text">
					<div class="row">
						<div class="col-sm-6">
							<h2>新闻中心</h2>
							<p class="hero-slogan">点燃计算与数据的价值</p>
						</div>
					</div>
				</div>
			</section>
			<!-- <section class="pages-tabs">
				<div class="pages-tabsFix">
						<div class="container">
							<div class="tabs-item">
							<a href="about.html">公司简介</a>
							</div>
							<div class="tabs-item active">
							<a href="news.html">新闻中心</a>
							</div>
							<div class="tabs-item">
							<a href="contact.html">联系我们</a>
							</div>


						</div>
				</div>
			</section> -->

  <div class="contact">

    <div class="container">

      <div class="content text-center">

        <h4 class="mb-1">{{ $newsContent['title'] ?? null }}</h4>

        <p class="mb-4">发布时间:{{ date('Y-m-d H:i', is_numeric($newsContent['push_time'] ?? null) ? (int) $newsContent['push_time'] : (int) strtotime((string) ($newsContent['push_time'] ?? ''))) }}</p>

        <pre class="com mb-0">{!! \App\Services\Theme\ThemeOutput::html($newsContent['content'] ?? null) !!}</pre>

      </div>

    </div>

  </div>
<div class="contact">
    <div class="container">
      <div class="content text-center">
        <h4 class="mb-1">寻求帮助?</h4>
        <p class="mb-4">我们很高兴能为您服务</p>
        <p class="com mb-0">您可以通过工单等方式联系我们~</p>
      </div>
    </div>
  </div>
  @else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
  @include('webTheme::common.footer', [])

  </body>