@php
    $hero = [
        'eyebrow' => 'CLOUD MIGRATION',
        'title' => '上云迁移解决方案',
        'subtitle' => '通过“平台 + 工具 + 服务”的方式解决云迁移的实际需求，实现本地与云上、跨云之间的平滑迁移。',
        'plain' => true,
        'actions' => [
            ['label' => '咨询迁移方案', 'href' => '/contact.html'],
            ['label' => '查看流程', 'href' => '#process', 'variant' => 'ghost'],
        ],
    ];
    $challenges = [
        'eyebrow' => 'CHALLENGES',
        'title' => '业务挑战',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => '业务复杂', 'text' => '品牌型号繁多的硬件设备，版本类型众多的操作系统、虚拟化软件与业务系统，关联复杂，难以梳理。'],
            ['title' => '业务中断时间长', 'text' => '没有周全的迁移计划与量身定制的迁移路径，迁移很可能对现有业务造成中断，影响最终用户。'],
            ['title' => '安全要求高', 'text' => '迁移过程中的数据加密、回退保障机制、迁移后的安全性与合规性，是企业难以自主评估并保障的。'],
            ['title' => '数据一致性的挑战', 'text' => '业务数据“0”丢失是迁移实施的基本前提，需有效识别并持续同步迁移过程中的增量数据。'],
        ],
    ];
    $advantages = [
        'eyebrow' => 'ADVANTAGES',
        'title' => '方案优势',
        'columns' => 4,
        'items' => [
            ['title' => '迁移场景多样化', 'text' => '支持源端主机不停止业务的前提下进行迁移，仅在最后一次同步时短暂停止业务。'],
            ['title' => '业务平滑切换', 'text' => '成熟的迁移流程与回退机制，确保业务切换平稳可控。'],
            ['title' => '方案量身定制', 'text' => '根据实际业务流程与系统架构，为客户量身打造上云迁移方案。'],
            ['title' => '场景覆盖全面', 'text' => '支持多种场景下的业务灾备体系建设，具备全流程标准化迁移方案。'],
        ],
    ];
    $scenarios = [
        'eyebrow' => 'SCENARIOS',
        'title' => '迁移场景',
        'subtitle' => '覆盖常见的数据与业务迁移需求。',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '数据库上云迁移', 'text' => '从本地自建或传统 IDC 迁移到云上，支持数据库跨机房、跨地域迁移。'],
            ['title' => '对象存储云迁移', 'text' => '将海量文件与对象数据平滑迁移至云端对象存储。'],
            ['title' => '应用和数据迁移', 'text' => '将业务应用与关联数据整体迁移，保持业务连续性。'],
        ],
    ];
    $steps = [
        ['title' => '评估', 'text' => '信息收集、需求收集、业务关系分析、上云策略与风险评估。'],
        ['title' => '设计', 'text' => '项目流程规划、解决方案设计、方案验证。'],
        ['title' => '实施', 'text' => '环境部署、迁移演练、迁移实施、业务切换。'],
        ['title' => '优化', 'text' => '业务验证、优化保障，持续提升运行质量。'],
    ];
    $industries = [
        'eyebrow' => 'INDUSTRIES',
        'title' => '应用行业',
        'columns' => 4,
        'items' => [
            ['title' => '传统行业', 'text' => '零售、制造、餐饮等传统行业，通过上云降低 IT 成本、提升扩展能力与资源利用率。'],
            ['title' => '电商', 'text' => '应对大促与流量暴增，利用云计算的弹性伸缩与按需使用能力支撑业务峰值。'],
            ['title' => '游戏', 'text' => '多区域部署与高速网络互连，保障低延迟与稳定玩家体验。'],
            ['title' => '视频', 'text' => '结合 CDN、对象存储与弹性伸缩，带来更快速、更流畅的视频观看体验。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '上云迁移解决方案',
    'keywords' => '上云迁移,数据迁移,云迁移,' . ($setting['company_name'] ?? ''),
    'description' => '通过“平台 + 工具 + 服务”的方式解决云迁移的实际需求，实现本地与云上、跨云之间的平滑迁移。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $challenges])
@include('webTheme::common.page-features', ['section' => $advantages])
@include('webTheme::common.page-features', ['section' => $scenarios])

<section class="zj-section" id="process">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">PROCESS</span>
            <h2 class="zj-section-title">服务流程</h2>
            <p class="zj-section-sub">标准化迁移流程，保障迁移过程可控、结果可验证。</p>
        </div>
        <div class="zj-flow">
@foreach($steps as $step)
            <div class="zj-flow__step">
                <small>{{ sprintf('%02d', $loop->index + 1) }}</small>
                <strong>{{ $step['title'] }}</strong>
                <span style="color:var(--zj-color-muted);font-size:14px;line-height:1.75">{{ $step['text'] }}</span>
            </div>
@endforeach
        </div>
    </div>
</section>

@include('webTheme::common.page-features', ['section' => $industries])
@include('webTheme::common.footer', [])
