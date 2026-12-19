@php
    $hero = [
        'eyebrow' => 'CLOUD SERVER',
        'title' => '云服务器',
        'subtitle' => '稳定、安全、弹性、高性能的云端计算服务，快速部署，按需付费，帮助您更高效稳定地开展业务。',
        'image' => 'assets/img/home/cloud-server.svg',
        'imageAlt' => '云服务器示意图',
        'points' => ['按需付费', '弹性伸缩', '快速部署'],
        'actions' => [
            ['label' => '立即选购', 'href' => '/cart'],
            ['label' => '查看特性', 'href' => '#features', 'variant' => 'ghost'],
        ],
    ];
    $features = [
        'eyebrow' => 'WHY CLOUD',
        'title' => '稳定、安全、弹性的云端计算',
        'subtitle' => '从开发测试到生产业务，按需获取计算资源。',
        'id' => 'features',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '灵活和弹性', 'text' => '根据业务发展趋势随时对云资源进行横向和纵向伸缩，避免资源浪费。'],
            ['title' => '稳定和可靠', 'text' => '采用 RAID 进行数据保护，承诺 99.95% 服务可用性，数据可靠性不低于 99.9999%。'],
            ['title' => '高性能', 'text' => '优异的网络处理能力满足各类业务要求，SSD 云盘提供超高 IOPS 性能。'],
            ['title' => '安全保障', 'text' => '用户之间 100% 网络隔离，确保数据安全，并提供丰富的监控和安全工具。'],
            ['title' => '简单易用', 'text' => '拥有 CVM 管理员帐号与完全控制权，像管理自己的计算机一样简单方便。'],
            ['title' => '节省成本', 'text' => '部署在云端，极大节省前期基础网络设施投入与后期维护成本。'],
        ],
    ];
    $scenarios = [
        'eyebrow' => 'SCENARIOS',
        'title' => '应用场景',
        'subtitle' => '不同业务规模，都能找到合适的配置组合。',
        'columns' => 4,
        'items' => [
            ['title' => '开发测试环境', 'text' => '所有实例规格由 Xeon E5 CPU 及企业级 SSD 提供高性能，无需备案，适合快速搭建开发测试环境。'],
            ['title' => '跨境外贸电商网站', 'text' => '面向各级负载提供计算能力和跨境高速网络，适合部署高、中型外贸电商网站系统与软件。'],
            ['title' => '分布式数据存储', 'text' => '以高性价比满足非关键业务的缓存队列、数据存储和处理服务等使用场景。'],
            ['title' => '全品类 Web 应用托管', 'text' => '支持自由搭配计算、存储和网络资源，适合企业官网、微服务、轻量级游戏娱乐等应用。'],
        ],
    ];
    $helpDocs = [
        'title' => '帮助文档',
        'items' => [
            ['title' => '快速入门', 'links' => ['创建云主机', '配置升级降级', '重装操作系统']],
            ['title' => '常见问题', 'links' => ['云主机登录', '云主机安全', '云主机环境配置']],
            ['title' => '计费说明', 'links' => ['计费方式', '欠费处理', '续费方式']],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '云服务器',
    'keywords' => '云服务器,弹性计算,' . data_get(get_defined_vars(), 'setting.company_name', ''),
    'description' => '稳定、安全、弹性、高性能的云端计算服务，按需付费，快速部署。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])

<section class="zj-section zj-section--surface">
    <div class="zj-wrap">
        <div class="zj-split">
            <div class="zj-split__copy">
                <span class="zj-eyebrow">OVERVIEW</span>
                <h2>云服务器介绍</h2>
                <p>云服务器（Cloud Virtual Machine，CVM）为您提供安全可靠的弹性计算服务。只需几分钟，您就可以在云端获取和启用 CVM；随着业务需求的变化，实时扩展或缩减计算资源。</p>
                <p>CVM 支持按实际使用的资源计费，可以节约计算成本，极大降低软硬件采购成本，简化 IT 运维工作。</p>
                <ul class="zj-points">
                    <li>按实际使用计费</li>
                    <li>分钟级交付</li>
                    <li>控制台自助管理</li>
                </ul>
                <a class="zj-link" href="/cart">立即选购 →</a>
            </div>
            <div class="zj-split__visual">
                <img src="@themeAsset('assets/img/home/server-stack.svg')" alt="云服务器集群" loading="lazy">
            </div>
        </div>
    </div>
</section>

@include('webTheme::common.page-features', ['section' => $features])
@include('webTheme::common.page-features', ['section' => $scenarios])
@include('webTheme::common.page-help', ['helpDocs' => $helpDocs])

@include('webTheme::common.footer', [])
