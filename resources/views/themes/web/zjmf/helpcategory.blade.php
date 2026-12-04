<body id="help-page" class="bg-2">
    @if(empty($setting['web_close_mode_message']))
@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'helpListCate.catename', ''), 'keywords' => data_get(get_defined_vars(), 'helpListCate.catename', ''), 'description' => data_get(get_defined_vars(), 'helpListCate.catename', '')])
@tagdata('newsCate,newsList,helpCate,helpListCate')

  <link rel="stylesheet" href="@themeAsset('assets/css/custom/pages/help.css')" />
  <link rel="stylesheet" href="@themeAsset('assets/css/article.css')" />
  <section class="page-hero tos space2x">
			    	<div class="container page-hero-text">
			    		<div class="row">
			    			<div class="col-sm-6">
			    				<h2>{{ $helpListCate['catename'] ?? null }}</h2>
			    				<p class="hero-slogan">专业服务，快人一步</p>
			    			</div>
			    		</div>
			    	</div>
			</section>
			
			
	<section class="article-section space2x">
	<div class="container">
		<div class="row">


			
			<div class="col-xs-12 main-content">

				<div class="row" style="margin-top: 30px;">
					<div class="col-md-9">
						<div class="article-content bg-white">
							<div class="article-header">
								<h1 class="">{{ $helpListCate['catename'] ?? null }}</h1>
							</div>
							<div class="article-body">
								<ul class="article-list">
																		
									
@if(empty($helpListCate['list'])) 
<li class="item">
										<div class="item-content" style="margin-left: 0;">
											<h2 class="item-title">
												<a href="#" title="{{ $vo['title'] ?? null }}">暂无文章</a>
											</h2>
											<div class="item-excerpt">
												<p>此分类下暂无文章</p>
											</div>
										</div>
									</li>
    
     
         @else()  
            @foreach((($helpListCate['list'] ?? null) ?? []) as $key=>$vo) 
            <li class="item">
										<div class="item-content" style="margin-left: 0;">
											<h2 class="item-title">
												<a href="/helparticle/{{ $vo['id'] ?? null }}.html" title="{{ $vo['title'] ?? null }}">{{ $vo['title'] ?? null }}</a>
											</h2>
											<div class="item-excerpt">
												<p>{{ $vo['description'] ?? null }}</p>
											</div>
											<div class="item-meta">
												<a class="item-meta-li" href="javascript:;" target="_blank">{{ $helpListCate['catename'] ?? null }}</a>
												<span class="item-meta-li date">{{ $vo['create_time'] ?? null }}</span>
												<span class="item-meta-li views" title="阅读数"><i class="fa fa-eye"></i>{{ $vo['read'] ?? null }}</span>
											</div>
										</div>
									</li>
            
            @endforeach()
        @endif()									
																		
									
									
																	</ul>
							</div>
							<div class="article-foot">
								<div class="pagination">
										
								</div>
							</div>
						</div>
					</div>
					<div class="col-md-3">
						<div class="article-sidebar">
						   
						    <div class="widget sections">
						         <h3 class="widget-title"><span>搜索文章</span></h3>
							 <form action="/helpsearch.html" id="search_form">
          <div class="d-flex align-items-center justify-content-start">
            <input type="search" name="search" class="th-input w-100" placeholder="输入关键词搜索帮助文档">
            <button type="submit"><i class="fa fa-search"></i></button>
          </div>
        </form>
							</div>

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


			</div><!-- /.main-content -->
		</div>
	</div>
	<script type="text/javascript">$('#newsul li:gt(10)').remove();</script>
</section>

  @else()
@include('themes.shared.zjmf-web-maintenance')
@endif()
  @include('webTheme::common.footer', [])
  </body>