@php
    $companyName = trim((string) ($setting['company_name'] ?? ''));
    $companyPhone = trim((string) ($setting['company_phone'] ?? ''));
    $companyPhoneDigits = preg_replace('/\D+/', '', $companyPhone);
    $companyEmail = trim((string) ($setting['company_email'] ?? ''));
    $companyRecord = trim((string) ($setting['company_record'] ?? ''));
    $bottomGroups = (array) ($www_bottom ?? []);
    $footerGroups = !empty($bottomGroups) ? $bottomGroups : [
        ['name' => '热门产品', 'son' => [
            ['name' => '云服务器', 'url' => '/cloud.html'],
            ['name' => '独立服务器', 'url' => '/server.html'],
            ['name' => '高防服务器', 'url' => '/antiddos.html'],
            ['name' => 'CDN 加速', 'url' => '/cdn.html'],
            ['name' => 'SSL 证书', 'url' => '/ssl.html'],
        ]],
        ['name' => '支持与服务', 'son' => [
            ['name' => '帮助中心', 'url' => '/help.html'],
            ['name' => '服务保障', 'url' => '/safeguard.html'],
            ['name' => '管家服务', 'url' => '/management.html'],
            ['name' => '新闻资讯', 'url' => '/news.html'],
            ['name' => '联系我们', 'url' => '/contact.html'],
        ]],
        ['name' => '实用工具', 'son' => [
            ['name' => '域名注册', 'url' => '/domain.html'],
            ['name' => '服务器托管', 'url' => '/colocation.html'],
            ['name' => 'NAT 云服务器', 'url' => '/nat.html'],
            ['name' => '网站目录', 'url' => '/catalog'],
            ['name' => '服务网络', 'url' => '/map.html'],
        ]],
        ['name' => '关于我们', 'son' => [
            ['name' => '关于我们', 'url' => '/about.html'],
            ['name' => '服务条款', 'url' => '/tos.html'],
            ['name' => '隐私政策', 'url' => '/privacy.html'],
            ['name' => '生态合作', 'url' => '/relation.html'],
            ['name' => '可接受使用政策', 'url' => '/aup.html'],
        ]],
        ['name' => '快速链接', 'son' => [
            ['name' => '官网', 'url' => '/'],
            ['name' => '客户中心', 'url' => '/clientarea'],
            ['name' => '购物车', 'url' => '/cart'],
            ['name' => '登录', 'url' => '/login'],
            ['name' => '注册', 'url' => '/register'],
            ['name' => '服务条款', 'url' => '/tos.html'],
        ]],
    ];
    $services = [
        ['title' => '7*24', 'text' => '多渠道服务支持', 'href' => '/help.html', 'icon' => 'support'],
        ['title' => 'ICP备案', 'text' => '提供免费备案服务', 'href' => '/help.html', 'icon' => 'record'],
        ['title' => '专业服务', 'text' => '云业务全流程支持', 'href' => '/management.html', 'icon' => 'vip'],
        ['title' => '退订', 'text' => '享无忧退订服务', 'href' => '/safeguard.html', 'icon' => 'unsub'],
        ['title' => '建议反馈', 'text' => '优化改进建议', 'href' => '/contact.html', 'icon' => 'feedback'],
    ];
@endphp
<footer class="zj-footer qr-footer">
  <section class="qr-service" aria-label="服务保障">
    <div class="qr-container">
      <ul class="qr-service__list">
@foreach($services as $service)
        <li>
          <a href="{{ $service['href'] }}">
            <i class="qr-service__icon qr-service__icon--{{ $service['icon'] }}" aria-hidden="true"></i>
            <h2>{{ $service['title'] }}</h2>
            <p>{{ $service['text'] }}</p>
          </a>
        </li>
@endforeach
      </ul>
    </div>
  </section>

  <div class="qr-footer__hots">
    <h2>热门产品</h2>
    <ul>
      <li><a href="/cart" target="_blank" rel="noopener">云服务器</a></li>
      <li><a href="/">云速邮箱</a></li>
      <li><a href="/domain.html">域名注册</a></li>
      <li><a href="/hosting.html">云速建站</a></li>
    </ul>
  </div>

  <div class="qr-footer__nav">
    <div class="qr-container qr-footer__nav-inner">
      <div class="qr-footer__contact">
        <h2>售前咨询热线</h2>
@if($companyPhone !== '')
        <a class="qr-footer__phone" href="tel:{{ $companyPhoneDigits }}">{{ $companyPhone }}</a>
@endif
        <ul class="qr-footer__services">
          <li><a href="/contact.html">技术服务咨询</a></li>
@if($companyEmail !== '')
          <li><a href="mailto:{{ $companyEmail }}">售前咨询</a></li>
          <li><a href="mailto:{{ $companyEmail }}">备案服务</a></li>
          <li><a href="mailto:{{ $companyEmail }}">商务合作</a></li>
@endif
        </ul>
        <a class="qr-footer__official" href="/">官网</a>
@if($companyPhone !== '')
        <a class="qr-footer__phone-mb" href="tel:{{ $companyPhoneDigits }}">
          <i class="qr-service__icon qr-service__icon--contact" aria-hidden="true"></i>
          <span>售前咨询：</span><em>{{ $companyPhone }}</em>
        </a>
@endif
        <ul class="qr-footer__law-mobile">
          <li><a href="/tos.html">法律声明</a></li>
          <li><a href="/privacy.html">隐私政策</a></li>
        </ul>
      </div>
      <div class="qr-footer__menus">
@foreach($footerGroups as $footerGroup)
        <dl>
          <dt>{{ $footerGroup['name'] ?? '' }}</dt>
@foreach(($footerGroup['son'] ?? []) as $footerLink)
          <dd><a class="qr-footer__link" href="{{ \App\Services\Theme\ThemeOutput::url($footerLink['url'] ?? null, false) }}"@if(!empty($footerLink['tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($footerLink['tag']) !!}@endif>{{ $footerLink['name'] ?? '' }}</a></dd>
@endforeach
        </dl>
@endforeach
      </div>
    </div>
  </div>

  <div class="qr-copyright">
    <div class="qr-container qr-copyright__inner">
      <div class="qr-copyright__copy">
        <span>©{{ date('Y') }} {{ $companyName }} 版权所有</span>
@if($companyRecord !== '')
        <a href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener">{{ $companyRecord }}</a>
@endif
      </div>
      <ul class="qr-copyright__links">
        <li><a href="/tos.html">法律声明</a></li>
        <li><a href="/privacy.html">隐私政策</a></li>
      </ul>
    </div>
  </div>
@if(!empty($f_links))
  <div class="qr-friends">
    <div class="qr-container">
@foreach($f_links as $friendLink)
      <a href="{{ \App\Services\Theme\ThemeOutput::url($friendLink['domain'] ?? null, false) }}"@if(!empty($friendLink['link_tag'])) {!! \App\Services\Theme\ThemeOutput::linkAttributes($friendLink['link_tag']) !!}@endif>{{ $friendLink['name'] ?? '' }}</a>
@endforeach
    </div>
  </div>
@endif
</footer>

<aside class="qr-float" aria-label="快捷服务">
  <a class="qr-float__ad" href="/antiddos.html" aria-label="高防云服务器"></a>
  <a class="qr-float__service" href="/contact.html">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5c1.3-1.3 2.6-1.5 3.4-.7l1.4 1.4c.8.8.7 1.9-.2 2.8l-.6.6a13 13 0 0 0 5.4 5.4l.6-.6c.9-.9 2-1 2.8-.2l1.4 1.4c.8.8.6 2.1-.7 3.4-1.4 1.4-3 1.5-4.7.8-4.3-1.7-7.7-5.1-9.4-9.4-.7-1.7-.6-3.3.8-4.7Z"/></svg>
    <span>在线客服</span>
  </a>
  <button class="qr-float__top" type="button" aria-label="回到顶部" data-qr-top>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
  </button>
</aside>
</body>
</html>
