@include('webTheme::common.header', ['title' => data_get(get_defined_vars(), 'newsListCate.catename', ''), 'keywords' => data_get(get_defined_vars(), 'newsListCate.catename', ''), 'description' => data_get(get_defined_vars(), 'newsListCate.catename', '')])
@tagdata('newsCate,newsListCate')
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
    <div class="position-relative">
        <div class="shape overflow-hidden text-white">
            <svg viewBox="0 0 1000 100" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M 0 0 c 0 0 200 50 500 50 s 500 -50 500 -50 v 101 h -1000 v -100 z" fill="currentColor"></path>
            </svg>
        </div>
    </div>
    <!-- Home End -->

    <!-- Blog Start -->
    <section class="section">
        <div class="container">
            <div class="row">
                <div class="col-lg-8 col-md-7 col-12">
                    <div class="row newsList">
                        <!-- <li class="list-inline-item"><a href="javascript:void(0)"
                            class="like text-dark"><i data-feather="heart"
                                class="fea icon-sm"></i> </a></li> -->
                        @foreach((($newsListCate['list'] ?? null) ?? []) as $key=>$vo) 
						<div class="col-lg-6 col-12 mb-4 pb-2">                  
                          <div class="card blog-post border-0 shadow rounded overflow-hidden">                      
                                               
                            <div class="card-body p-4 content">                          
                              <h5><a href="/newscontent/{{ $vo['id'] ?? null }}.html" class="title text-dark">{{ $vo['title'] ?? null }}</a></h5>                          
                              <p class="text-muted mb-3 description">{{ $vo['description'] ?? null }}</p>                          
                              <ul  class="list-unstyled post-meta d-flex justify-content-between mb-0 pt-3 border-top">                              
                                <li>                                  
                                  <ul class="list-unstyled mb-0">                                                                            
                                    <li class="list-inline-item ml-2"><a href="/newscontent/{{ $vo['id'] ?? null }}.html"   class="comment text-dark"><i data-feather="message-circle"  class="fea icon-sm"></i>{{ $vo['read'] ?? null }}</a></li>                                  
                                  </ul>                              
                                </li>                              
                                <li><a href="/newscontent/{{ $vo['id'] ?? null }}.html" class="read-more text-dark">阅读更多 <i   class="mdi mdi-arrow-right"></i></a></li>                          
                              </ul>                      
                            </div>
							
                          </div>     
						  
                        </div> 
						@endforeach()
                        <div class="col-12">
                            <ul class="pagination justify-content-center mb-0">
							  @if(($newsListCate['previous'] ?? null))
                              <li class="page-item"><a class="page-link" href="/newscate/{{ $newsListCate['cateid'] ?? null }}/{{ $newsListCate['previous'] ?? null }}.html"  aria-label="Previous">上一页</a></li>
							  @endif()
							  @for($i = ($newsListCate['start'] ?? 0); $i < ($newsListCate['num'] ?? 0); $i++)
                              <li class="page-item {{ $i == ($newsListCate['page'] ?? null) ? 'active' : '' }}"><a class="page-link" href="/newscate/{{ $newsListCate['cateid'] ?? null }}/{{ ($i ?? null) }}.html">{{ ($i ?? null) }}</a></li>
							  @endfor
							  @if(($newsListCate['next'] ?? null))
                              <li class="page-item"><a class="page-link" href="/newscate/{{ $newsListCate['cateid'] ?? null }}/{{ $newsListCate['next'] ?? null }}.html"        aria-label="Next">下一页</a></li>
							  @endif()
                            </ul>
                        </div>
                        <!--end col-->
                    </div>
                    <!--end row-->
                </div>
                <!--end col-->

                <div class="col-lg-4 col-md-5 col-12 mt-4 mt-sm-0 pt-2 pt-sm-0">
                    <div class="sidebar component-wrapper mt-4 mt-sm-0 pt-2 pt-sm-0">
                        <!-- SEARCH -->
                        <div class="widget mb-4 pb-2">
                            <div id="search2" class="widget-search mb-0">
                                <div id="searchform" class="searchform">
                                    <div>
                                        <input type="text" class="border rounded" name="s" id="search"
                                            placeholder="请搜索关键字">
                                        <input type="submit" id="searchsubmit" data-url="/newssearch.html" value="Search">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- SEARCH -->

                        <!-- CATAGORIES -->
                        <div class="widget mb-4 pb-2">
                            <h4 class="widget-title">分类</h4>
                            <div class="p-4 mt-4 rounded shadow">
                                <ul class="list-unstyled mb-0 catagory">
									@foreach(($newsCate ?? []) as $key=>$vo) 
									<li><a href="/newscate/{{ $vo['id'] ?? null }}.html">{{ $vo['title'] ?? null }}</a> <span  class="float-right">{{ $vo['count'] ?? null }}</span></li>
                                
									@endforeach()
								</ul>
                            </div>
                        </div>
                        <!-- CATAGORIES -->
                    </div>
                </div>
                <!--end col-->
            </div>
            <!--end row-->
        </div>
        <!--end container-->
    </section>
    <!--end section-->
    <!-- Blog End -->

    <!-- Footer Start -->
    <div id="footer"></div>
    <!--end footer-->




@include('webTheme::common.footer', [])