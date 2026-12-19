@php
    $items = $helpDocs['items'] ?? [
        ['title' => '快速入门', 'links' => ['创建云主机', '配置升级降级', '重装操作系统']],
        ['title' => '常见问题', 'links' => ['云主机登录', '云主机安全', '云主机环境配置']],
        ['title' => '计费说明', 'links' => ['计费方式', '欠费处理', '续费方式']],
    ];
@endphp
<section class="zj-section">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">SUPPORT</span>
            <h2 class="zj-section-title">{{ $helpDocs['title'] ?? '帮助文档' }}</h2>
            <p class="zj-section-sub">{{ $helpDocs['subtitle'] ?? '遇到问题？从帮助中心快速找到答案。' }}</p>
        </div>
        <div class="zj-grid zj-grid--3">
@foreach($items as $item)
            <article class="zj-card">
                <h3>{{ $item['title'] }}</h3>
                <ul class="zj-check-list">
@foreach($item['links'] as $link)
                    <li><a href="{{ is_array($link) ? ($link['href'] ?? '/help.html') : '/helpsearch.html?search=' . rawurlencode($link) }}">{{ is_array($link) ? ($link['label'] ?? '') : $link }}</a></li>
@endforeach
                </ul>
            </article>
@endforeach
        </div>
    </div>
</section>
