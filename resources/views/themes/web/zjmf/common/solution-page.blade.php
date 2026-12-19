@php
    $solution = \App\Services\Theme\WebSolutions::for((string) ($solutionKey ?? ''));
    if ($solution === null) {
        abort(404);
    }
    $title = $solution['title'];
    $subtitle = $solution['subtitle'] ?? '';
    $company = $setting['company_name'] ?? '我们';
    $hero = [
        'eyebrow' => 'SOLUTION',
        'title' => $title,
        'subtitle' => $subtitle,
        'plain' => true,
        'actions' => [
            ['label' => '咨询方案', 'href' => '/contact.html'],
            ['label' => '查看架构', 'href' => '#architecture', 'variant' => 'ghost'],
        ],
    ];
    $mapItems = static fn (array $items) => array_map(static fn ($item) => ['title' => $item[0] ?? '', 'text' => $item[1] ?? ''], $items);
    $challenges = [
        'eyebrow' => 'CHALLENGES',
        'title' => '业务挑战',
        'surface' => true,
        'columns' => 4,
        'items' => $mapItems($solution['challenges'] ?? []),
    ];
    $advantages = [
        'eyebrow' => 'ADVANTAGES',
        'title' => '方案优势',
        'columns' => 4,
        'items' => $mapItems($solution['advantages'] ?? []),
    ];
    $related = $solution['related'] ?? [];
@endphp
@include('webTheme::common.header', [
    'title' => $title,
    'keywords' => $title . ',解决方案,' . $company,
    'description' => mb_substr(strip_tags($subtitle), 0, 120),
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $challenges])
@include('webTheme::common.page-features', ['section' => $advantages])

<section class="zj-section zj-section--tint" id="architecture">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">ARCHITECTURE</span>
            <h2 class="zj-section-title">方案架构</h2>
            <p class="zj-section-sub">分层部署、弹性扩展，保障业务稳定运行。</p>
        </div>
        <div class="zj-flow">
@foreach(($solution['architecture'] ?? []) as $step)
            <div class="zj-flow__step">
                <small>{{ sprintf('%02d', $loop->index + 1) }}</small>
                <strong>{{ $step[0] ?? '' }}</strong>
                <span style="color:var(--zj-color-muted);font-size:14px;line-height:1.75">{{ $step[1] ?? '' }}</span>
            </div>
@endforeach
        </div>
    </div>
</section>

@if(!empty($related))
<section class="zj-section zj-section--surface">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">PRODUCTS</span>
            <h2 class="zj-section-title">推荐产品</h2>
            <p class="zj-section-sub">选择适合的基础产品，快速落地解决方案。</p>
        </div>
        <div class="zj-grid zj-grid--3">
@foreach($related as $product)
            <dl class="zj-card" style="margin:0">
                <dt class="zj-card__title">{{ $product[1] ?? '' }}</dt>
                <dd style="margin:0;color:var(--zj-color-muted);font-size:14px;line-height:1.75">{{ $product[2] ?? '' }}</dd>
                <dd class="t2" style="margin:0"><a class="zj-card__link" href="{{ $product[0] ?? '/' }}">了解详情 →</a></dd>
            </dl>
@endforeach
        </div>
    </div>
</section>
@endif

@include('webTheme::common.footer', [])
