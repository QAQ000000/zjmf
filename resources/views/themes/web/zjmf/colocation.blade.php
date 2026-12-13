@include('webTheme::common.header', ['title' => '独立服务器', 'keywords' => '智简魔方', 'description' => '智简魔方'])


@tagdata('productGroups[sid:1]')

<section class="page-hero colocation space2x">
			<div class="container page-hero-text">
				<div class="row">
					<div class="col-sm-6">
									<h2>{{ $Lang['navcolocation'] ?? null }}</h2>
						<div class="noti-holder animated">
		                                <a href="#" tabindex="0">
		                                    <div class="noti">
		                                        <span class="badge">{{ $Lang['applyto'] ?? null }}</span><span class="text">{{ $Lang['use'] ?? null }}</span>
		                                    </div>
		                                </a>
		                </div>
						<p class="hero-slogan">{{ $Lang['colocationtitle'] ?? null }}</p>
						<a id="contorlTai" class="free-use-btn btn-white" style="color: #4F60BF;margin-top:15px;">{{ $Lang['buynow'] ?? null }}</a>
					</div>
				</div>
			</div>
		</section>
<section class="space2x" id="plans">
	<div class="container">

				
					
<div class="head-top text-center">
	<h2 class="head-title">产品套餐</h2>
</div>

<div class="price-list">
	<div class="price-row price-head">
		<div class="price-title">CPU</div>
		<div class="price-title">内存</div>
		<div class="price-title">硬盘</div>
		<div class="price-title">带宽</div>
		<div class="price-title">流量</div>
		<div class="price-title">IPs</div>
		<div class="price-title">防御</div>
		<div class="price-title">金额</div>
		<div class="price-title"></div>
	</div>
        <div class="price-row">		
			<div class="price-title hidden-md hidden-lg text-left">
				<small class="badge badge-secondary">配置一</small>
			</div>    
        			<div class="price-title">
				<span class="hidden-md hidden-lg">CPU:</span>
										<div class="hidden-xs hidden-sm">
						<small class="badge badge-secondary">配置一</small>
					</div>
										I3-2核
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">内存:</span>
										8GB
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">硬盘:</span>
										1T HDD
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">带宽:</span>
										100M(10M CN2)
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">流量:</span>
										不限
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">IPv4:</span>
										2
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">防御:</span>
										无
			</div>
        		<div class="price-title">
			<span class="hidden-md hidden-lg">价格:</span>
			<p class="price">
				<span class="big">¥1,800 </span>
				<span class="won d-inline-block d-md-block">
									/ 每月
                                </span>
			</p>
		</div>
		<div class="price-title">
							<a href="#" class="btn btn-primary d-block d-md-inline-block w-100">
					立即訂購
				</a>
					</div>
    </div>
        <div class="price-row">		
			<div class="price-title hidden-md hidden-lg text-left">
				<small class="badge badge-secondary">配置二</small>
			</div>    
        			<div class="price-title">
				<span class="hidden-md hidden-lg">CPU:</span>
										<div class="hidden-xs hidden-sm">
						<small class="badge badge-secondary">配置二</small>
					</div>
										E3-4核
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">内存:</span>
										16GB
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">硬盘:</span>
										1T HDD
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">带宽:</span>
										100M(10M CN2)
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">流量:</span>
										不限
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">IPv4:</span>
										2
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">防御:</span>
										无
			</div>
        		<div class="price-title">
			<span class="hidden-md hidden-lg">价格:</span>
			<p class="price">
				<span class="big">¥2,100 </span>
				<span class="won d-inline-block d-md-block">
									/ 每月
                                </span>
			</p>
		</div>
		<div class="price-title">
							<a href="#" class="btn btn-primary d-block d-md-inline-block w-100">
					立即訂購
				</a>
					</div>
    </div>
        <div class="price-row">		
			<div class="price-title hidden-md hidden-lg text-left">
				<small class="badge badge-secondary">配置三</small>
			</div>    
        			<div class="price-title">
				<span class="hidden-md hidden-lg">CPU:</span>
										<div class="hidden-xs hidden-sm">
						<small class="badge badge-secondary">配置三</small>
					</div>
										E3-4核
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">内存:</span>
										16GB
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">硬盘:</span>
										1T HDD
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">带宽:</span>
										100M(20M CN2)
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">流量:</span>
										不限
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">IPv4:</span>
										2
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">防御:</span>
										无
			</div>
        		<div class="price-title">
			<span class="hidden-md hidden-lg">价格:</span>
			<p class="price">
				<span class="big">¥4,200 </span>
				<span class="won d-inline-block d-md-block">
									/ 每月
                                </span>
			</p>
		</div>
		<div class="price-title">
							<a href="#" class="btn btn-primary d-block d-md-inline-block w-100">
					立即訂購
				</a>
					</div>
    </div>
        <div class="price-row">		
			<div class="price-title hidden-md hidden-lg text-left">
				<small class="badge badge-secondary">配置四</small>
			</div>    
        			<div class="price-title">
				<span class="hidden-md hidden-lg">CPU:</span>
										<div class="hidden-xs hidden-sm">
						<small class="badge badge-secondary">配置四</small>
					</div>
										E5-16核
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">内存:</span>
										32GB
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">硬盘:</span>
										2x480G SSD
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">带宽:</span>
										100M(10M CN2)
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">流量:</span>
										不限
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">IPv4:</span>
										2
			</div>
        			<div class="price-title">
				<span class="hidden-md hidden-lg">防御:</span>
										无
			</div>
        		<div class="price-title">
			<span class="hidden-md hidden-lg">价格:</span>
			<p class="price">
				<span class="big">¥3,500 </span>
				<span class="won d-inline-block d-md-block">
									/ 每月
                                </span>
			</p>
		</div>
		<div class="price-title">
							<a href="#" class="btn btn-primary d-block d-md-inline-block w-100">
					立即訂購
				</a>
					</div>
    </div>
    </div>

				
	</div>
</section>


<section class="vps-news space2x bg-gray" id="faq">
	<div class="container">
		<div class="head-top text-center">
			<h2 class="head-title">产品优势</h2>
		</div>
		<div class="row">
			<div class="col-md-4">
				<div class="colo-adv-box">
					 <div class="img">
                    <img src="@themeAsset('assets/img/colo/gf.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/gf1.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">高防保护</p>
                    <p class="b2">具备实时分布式DDOS流量、CC攻击清洗服务</p>
                </div>
                
				</div>
			</div>
			<div class="col-md-4">
				<div class="colo-adv-box">
					<div class="img">
                    <img src="@themeAsset('assets/img/colo/js1.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/js.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">全国加速</p>
                    <p class="b2">全国多地数据中心BGP线路低延迟应用加速</p>
                </div>
				</div>
			</div>
			<div class="col-md-4">
				<div class="colo-adv-box">
					<div class="img">
                    <img src="@themeAsset('assets/img/colo/gf.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/gf1.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">高防保护</p>
                    <p class="b2">具备实时分布式DDOS流量、CC攻击清洗服务</p>
                </div>
				</div>
			</div>
			<div class="col-md-4">
				<div class="colo-adv-box">
					<div class="img">
                    <img src="@themeAsset('assets/img/colo/cl1.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/cl.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">定制策略</p>
                    <p class="b2">根据不同业务应用的具体需求定制专属防护策略</p>
                </div>
				</div>
			</div>
			<div class="col-md-4">
				<div class="colo-adv-box">
					  <div class="img">
                    <img src="@themeAsset('assets/img/colo/fw1.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/fw.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">专家服务</p>
                    <p class="b2">一对一安全专家全天24小时待命为您服务</p>
                </div>
				</div>
			</div>
			<div class="col-md-4">
				<div class="colo-adv-box">
					 <div class="img">
                    <img src="@themeAsset('assets/img/colo/sj1.png')" class="colo-img-1">
                    <img src="@themeAsset('assets/img/colo/sj.png')" class="colo-img-2">
                </div>
                <div class="text">
                    <p class="b1">自由升降</p>
                    <p class="b2">自由升降防护总量，优化节省防御成本</p>
                </div>
				</div>
			</div>
		</div>
	</div>
</section>

@include('themes.shared.zjmf-colocation.pricing-comparison')

@include('themes.shared.zjmf-product-comparison')

@include('themes.shared.zjmf-colocation.help')

@include('webTheme::common.footer', [])
