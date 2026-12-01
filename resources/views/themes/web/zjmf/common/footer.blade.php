<section class="foot">
	<div class="container">
		<div class="foot-item">
			<div class="foot-info">
				<div class="foot-text">即刻加入我们</div>
        <div class="foot-text-two">一起进入智能化世界，开启云服务之旅，让您的业务飞速拓展</div>
				<a href="/register" class="btn btn-default">立即注册</a>
			</div>
		</div>
	</div>
</section>
<div class="footer">
  <div class="container">
    <div class="row">
      <div class="col-md-3">
        <div class="address-holder">
          <a href="/index.html">
            <div class="phone" id="company-logo-wrapper">
              <img id="company-logo" src="{{ \App\Services\Theme\ThemeOutput::url($setting['web_logo'] ?? null, true) }}" />
            </div>
          </a>
          <p class="mt-4 text-foot">{{ $setting['company_profile'] ?? null }}</p>       
         
        </div>
      </div>
      @foreach(($www_bottom ?? []) as $key => $val)
        <div class="col-md-2">
          <div class="footer-menu-holder">
            <h4>{{ $val['name'] ?? null }}</h4>
            @if((isset($val['son'])))
              <ul class="footer-menu">
                @foreach((($val['son'] ?? null) ?? []) as $k => $v)
                  <li><a href="{{ \App\Services\Theme\ThemeOutput::url($v['url'] ?? null, false) }}" @if((isset($v['tag']))) {!! \App\Services\Theme\ThemeOutput::linkAttributes($v['tag'] ?? '') !!} @endif()>{{ $v['name'] ?? null }}</a></li>
                @endforeach()
              </ul>
            @endif()

          </div>
        </div>
      @endforeach()
      
            <div class="col-md-3">
        <div class="footer-menu-holder">
          <h4>联系我们</h4>
       <div class="phone footer-contact-list"><i class="fas fa-phone"></i><span>{{ $setting['company_phone'] ?? null }}</span></div>
          <div class="email footer-contact-list"><i class="fas fa-envelope"></i><span>{{ $setting['company_email'] ?? null }}</span></div>
          <div class="address footer-contact-list">
            <i class="fas fa-map-marker"></i>
            <span>{{ $setting['company_address'] ?? null }}</span>
          </div>
          <!-- <div class="icp footer-contact-list">
            <i class="fas fa-map-marker"></i>
            <span>{{ $setting['company_record'] ?? null }}</span>
          </div> -->
          </div>
    </div>
    
    </div>
    <div class="friendlyLink row">
      <div class="friendlyLink-title col-md-2 col-sm-12">友情链接</div>
      <div class="friendlyLinkDiv col-md-10 col-sm-12">
        @foreach(($f_links ?? []) as $k => $v)
          <span><a href="{{ \App\Services\Theme\ThemeOutput::url($v['domain'] ?? null, false) }}" {!! \App\Services\Theme\ThemeOutput::linkAttributes($v['link_tag'] ?? '') !!}>{{ $v['name'] ?? null }}</a></span>
        @endforeach()
      </div>
    </div>
    
    
  </div>
  <div class="beianNumber">
    <div class="beianNumber-des">
      Copyright 2002-2021 {{ $setting['company_name'] ?? null }} All Rights Reserved.
    </div>
  </div>
</div>

</body>

</html>