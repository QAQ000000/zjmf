<body id="help-page" class="bg-2">
    @if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'helpContent.title', ''), 'keywords' => data_get(get_defined_vars(), 'helpContent.keywords', ''), 'description' => data_get(get_defined_vars(), 'helpContent.description', '')])
@tagdata('helpCate,helpContent,newsCate,newsList')

<style>
    pre {
white-space: normal;
word-wrap: break-word;
}
</style>

  <link rel="stylesheet" href="@themeAsset('assets/css/custom/pages/help.css')" />
  <link rel="stylesheet" href="@themeAsset('assets/css/article.css')" />
  <section class="page-hero tos space2x">
			    	<div class="container page-hero-text">
			    		<div class="row">
			    			<div class="col-sm-6">
			    				<h2>{{ $helpContent['title'] ?? null }}</h2>
                            <p class="hero-slogan">发布时间:{{ date('Y-m-d H:i', is_numeric($helpContent['push_time'] ?? null) ? (int) $helpContent['push_time'] : (int) strtotime((string) ($helpContent['push_time'] ?? ''))) }}</p>
			    			</div>
			    		</div>
			    	</div>
  </section>
  <section class="article-section space2x">
    <div class="container">
		<div class="row" style="margin-top: 30px;">
			<div class="col-md-9">
			    
			    <div class="article-content bg-white">
		            <ol class="breadcrumb entry-breadcrumb">
			            			            <li><i class="fas fa-map-marker-alt mr-1"></i> <a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}">首页</a></li>
			            			            <li><a href="#">{{ $helpContent['cate_name'] ?? null }}</a></li>
			            			        </ol>
		            <div class="article-body">
			            <article class="entry py-3">
				        	<div class="entry-head">
		                        <h1 class="entry-title">{{ $helpContent['title'] ?? null }}</h1>
		                        <div class="entry-info">
		                            <span>{{ date('Y-m-d H:i', is_numeric($helpContent['push_time'] ?? null) ? (int) $helpContent['push_time'] : (int) strtotime((string) ($helpContent['push_time'] ?? ''))) }}</span>
		                           
		                        </div>
		                    </div>
		                    <div class="entry-content">
			                {!! \App\Services\Theme\ThemeOutput::html($helpContent['content'] ?? null) !!}		                    </div>

			            </article>
		            </div>
				</div>
		
			</div>
			<div class="col-md-3">
				<div class="article-sidebar">

					<div class="widget widget_recent_entries">
						<h3 class="widget-title"><span>分类目录</span></h3>
						<ul>

				            @foreach(($helpCate ?? []) as $key=>$vo)
				            <li>
								<a href="/helpcategory/{{ $vo['id'] ?? null }}.html">{{ $vo['title'] ?? null }}</a>
							</li>
                            @endforeach()
            
				        							</ul>
					</div>


				</div>
			</div>
		</div>
    </div>
</section>
  
 

@else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
  


  @include('webTheme::common.footer', [])

  </body>
 