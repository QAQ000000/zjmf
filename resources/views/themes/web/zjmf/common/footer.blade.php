@php
    $bottomGroups = (array) ($www_bottom ?? []);
    $brandLogo = $setting['web_logo_home'] ?? null;
    if (empty($brandLogo)) {
        $brandLogo = $setting['web_logo'] ?? null;
    }
@endphp
<section class="zj-cta">
  <div class="zj-wrap zj-cta__inner">
    <div>
      <h2 class="zj-cta__title">{{ $Lang['joinus'] ?? '即刻加入我们' }}</h2>
      <p class="zj-cta__text">{{ $Lang['joinussub'] ?? '一起进入智能化世界，开启云服务之旅，让您的业务飞速拓展' }}</p>
    </div>
    <a class="zj-btn zj-btn--primary zj-btn--lg" href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/register">{{ $Lang['registernow'] ?? '立即注册' }}</a>
  </div>
</section>
<footer class="zj-footer">
  <div class="zj-wrap">
    <div class="zj-footer__rule" aria-hidden="true"></div>
    <div class="zj-footer__cols">
      <div class="zj-footer__brand">
        <a class="zj-footer__logo" href="/">
@if(!empty($brandLogo))
          <img src="{{ \App\Services\Theme\ThemeOutput::url($brandLogo, true) }}" alt="{{ $setting['company_name'] ?? '' }}">
@else
          <span>{{ $setting['company_name'] ?? '' }}</span>
@endif
        </a>
        <p class="zj-footer__tagline">{{ $setting['company_profile'] ?? '' }}</p>
      </div>
@if(!empty($bottomGroups))
@foreach($bottomGroups as $bottomGroup)
      <div class="zj-footer__col">
        <h4>{{ $bottomGroup['name'] ?? '' }}</h4>
@foreach(($bottomGroup['son'] ?? []) as $bottomLink)
        <a href="{{ \App\Services\Theme\ThemeOutput::url($bottomLink['url'] ?? null, false) }}"@if(!empty($bottomLink['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($bottomLink['tag']) !!}@endif>{{ $bottomLink['name'] ?? '' }}</a>
@endforeach
      </div>
@endforeach
@else
      <div class="zj-footer__col">
        <h4>{{ $Lang['navproduct'] ?? '产品与服务' }}</h4>
        <a href="/cloud.html">{{ $Lang['navcloud'] ?? '云服务器' }}</a>
        <a href="/server.html">{{ $Lang['navdedicated'] ?? '独立服务器' }}</a>
        <a href="/antiddos.html">{{ $Lang['navantiddos'] ?? '高防服务器' }}</a>
        <a href="/cdn.html">{{ $Lang['navcdn'] ?? 'CDN' }}</a>
        <a href="/ssl.html">{{ $Lang['ssl'] ?? 'SSL证书' }}</a>
      </div>
      <div class="zj-footer__col">
        <h4>{{ $Lang['navabout'] ?? '关于我们' }}</h4>
        <a href="/about.html">{{ $Lang['navabout'] ?? '关于我们' }}</a>
        <a href="/news.html">{{ $Lang['navnews'] ?? '新闻资讯' }}</a>
        <a href="/relation.html">{{ $Lang['navrelation'] ?? '生态合作' }}</a>
        <a href="/contact.html">{{ $Lang['navcontact'] ?? '联系我们' }}</a>
      </div>
      <div class="zj-footer__col">
        <h4>{{ $Lang['navlegal'] ?? '条款与政策' }}</h4>
        <a href="/help.html">{{ $Lang['navhelp'] ?? '帮助中心' }}</a>
        <a href="/tos.html">{{ $Lang['tos'] ?? '服务条款' }}</a>
        <a href="/privacy.html">{{ $Lang['privacy'] ?? '隐私政策' }}</a>
        <a href="/aup.html">{{ $Lang['aup'] ?? '可接受使用政策' }}</a>
      </div>
@endif
      <div class="zj-footer__col zj-footer__contact">
        <h4>{{ $Lang['navcontact'] ?? '联系我们' }}</h4>
@if(!empty($setting['company_phone']))
        <p>{{ $setting['company_phone'] }}</p>
@endif
@if(!empty($setting['company_email']))
        <p>{{ $setting['company_email'] }}</p>
@endif
@if(!empty($setting['company_address']))
        <p>{{ $setting['company_address'] }}</p>
@endif
      </div>
    </div>
@if(!empty($f_links))
    <div class="zj-friends">
@foreach($f_links as $friendLink)
      <a href="{{ \App\Services\Theme\ThemeOutput::url($friendLink['domain'] ?? null, false) }}"@if(!empty($friendLink['link_tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($friendLink['link_tag']) !!}@endif>{{ $friendLink['name'] ?? '' }}</a>
@endforeach
    </div>
@endif
    <div class="zj-footer__bottom">
      <span>Copyright {{ date('Y') }} {{ $setting['company_name'] ?? '' }} 版权所有</span>
@if(!empty($setting['company_record']))
      <span>{{ $setting['company_record'] }}</span>
@endif
    </div>
  </div>
</footer>
</body>
</html>
