@include('webTheme::common.header', ['title' => '虚拟主机', 'keywords' => '智简魔方', 'description' => '智简魔方'])


@tagdata('productGroups[sid:1]')

<section class="page-hero hosting space2x">
			<div class="container page-hero-text">
				<div class="row">
					<div class="col-sm-6">
									<h2>虚拟主机</h2>
						<div class="noti-holder animated">
		                                <a href="#" tabindex="0">
		                                    <div class="noti">
		                                        <span class="badge">适用于</span><span class="text">核心数据库、高性能计算业务</span>
		                                    </div>
		                                </a>
		                </div>
						<p class="hero-slogan">为核心数据库、高性能计算业务提供云端专用的高性能、安全隔离的物理集群。实现配置随意扩展，灵活开展业务。</p>
						<a id="contorlTai" class="free-use-btn btn-white" style="color: #4F60BF;margin-top:15px;">{{ $Lang['buynow'] ?? null }}</a>
					</div>
				</div>
			</div>
		</section><div id="pricing" class="container-fluid">
			<div class="container">
				<div class="row">
					<div class="col-sm-10 col-sm-offset-1 text-center">
					<h2 class="section-title">热销推荐</h2>
					<div class="section-subtitle">云服务器套餐推荐</div>
				</div>
				</div>
				<div class="row">


					<div class="col-sm-3">
						<div class="boxe">

							<div class="boxe-title">
								<em class="name">基础型</em>
								<p class="cost">
									<span class="big">自定义</span>
									<span class="won">/月付</span>
								</p>
							</div>
							<a href="#" class="btn btn-primary">
													立即订购
							</a>
							<dl>
											CPU ：自定义
								<br>
					内存 ：自定义
								<br>
					硬盘 ：自定义
								<br>
					地址 ：自定义
								<br>
					流量 ：自定义
								<br>
					带宽 ：自定义
								<br>
							</dl>
						</div>
					</div>


					<div class="col-sm-3">
						<div class="boxe">

							<div class="boxe-title">
								<em class="name">普惠型</em>
								<p class="cost">
									<span class="big">自定义</span>
									<span class="won">/月付</span>
								</p>
							</div>
							<a href="#" class="btn btn-primary">
													立即订购
							</a>
							<dl>
											CPU ：自定义
								<br>
					内存 ：自定义
								<br>
					硬盘 ：自定义
								<br>
					地址 ：自定义
								<br>
					流量 ：自定义
								<br>
					带宽 ：自定义
								<br>
							</dl>
						</div>
					</div>



					<div class="col-sm-3">
						<div class="boxe">

							<div class="boxe-title">
								<em class="name">入门型</em>
								<p class="cost">
									<span class="big">自定义</span>
									<span class="won">/月付</span>
								</p>
							</div>
							<a href="#" class="btn btn-primary">
													立即订购
							</a>
							<dl>
											CPU ：自定义
								<br>
					内存 ：自定义
								<br>
					硬盘 ：自定义
								<br>
					地址 ：自定义
								<br>
					流量 ：自定义
								<br>
					带宽 ：自定义
								<br>
							</dl>
						</div>
					</div>


					<div class="col-sm-3">
						<div class="boxe">

							<div class="boxe-title">
								<em class="name">旗舰型</em>
								<p class="cost">
									<span class="big">自定义</span>
									<span class="won">/月付</span>
								</p>
							</div>
							<a href="#" class="btn btn-primary">
													立即订购
							</a>
							<dl>
											CPU ：自定义
								<br>
					内存 ：自定义
								<br>
					硬盘 ：自定义
								<br>
					地址 ：自定义
								<br>
					流量 ：自定义
								<br>
					带宽 ：自定义
								<br>
							</dl>
						</div>
					</div>




				</div>
			</div>
		</div>
		
		
	
@include('themes.shared.zjmf-product-comparison')

<section class="vps-news space2x bg-white" id="faq">
	<div class="container">
		<div class="head-top text-center">
			<h2 class="head-title">帮助文档</h2>
		</div>
		<div class="row">
			<div class="col-md-4">
				<div class="news-box">
					<h3 class="news-title">快速入门</h3>
					<ul class="news-list">
						<li class="news-item">
							<a href="#" class="link">创建云主机</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">配置升级降级</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">重装操作系统</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">添加修改安全组</a>
						</li>
					</ul>
				</div>
			</div>
			<div class="col-md-4">
				<div class="news-box">
					<h3 class="news-title">常见问题</h3>
					<ul class="news-list">
						<li class="news-item">
							<a href="#" class="link">云主机登录</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">云主机安全</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">云主机环境配置</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">云硬盘挂载与卸载</a>
						</li>
					</ul>
				</div>
			</div>
			<div class="col-md-4">
				<div class="news-box">
					<h3 class="news-title">计费说明</h3>
					<ul class="news-list">
						<li class="news-item">
							<a href="#" class="link">计费方式</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">欠费处理</a>
						</li>
						<li class="news-item">
							<a href="#" class="link">续费方式</a>
						</li>
					</ul>
				</div>
			</div>
		</div>
	</div>
</section>

@include('webTheme::common.footer', [])
