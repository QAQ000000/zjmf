@php
    $hero = [
        'eyebrow' => 'MANAGED SERVICE',
        'title' => '管家服务',
        'subtitle' => '在建立安全合规的云平台上不懈努力，提供覆盖业务全生命周期的运维与管理服务。',
        'plain' => true,
        'actions' => [
            ['label' => '咨询方案', 'href' => '/contact.html'],
            ['label' => '查看服务内容', 'href' => '#services', 'variant' => 'ghost'],
        ],
    ];
    $quick = [
        'eyebrow' => 'HIGHLIGHTS',
        'title' => '服务亮点',
        'surface' => true,
        'columns' => 4,
        'items' => [
            ['title' => '7×24 小时快速响应', 'text' => '通过 400 热线、工单系统、QQ 客服等渠道寻求帮助，我们将竭诚为您服务。'],
            ['title' => '0 元免费备案', 'text' => '购买云主机服务，提供免费备案，速度快、周期短，覆盖全国多个省份地区。'],
            ['title' => '量身定制上云迁移方案', 'text' => '专业技术服务团队为您量身定制上云迁移方案，保障业务应用和数据平滑迁移。'],
            ['title' => '业务全程护航', 'text' => '提供软件安装和基础环境配置，覆盖客户业务的整个生命周期，保障稳定运行。'],
        ],
    ];
    $tiers = [
        'eyebrow' => 'SERVICE LEVELS',
        'title' => '服务级别',
        'subtitle' => '根据业务规模选择合适的服务级别。',
        'columns' => 3,
        'items' => [
            ['title' => '基础级', 'text' => '免费', 'plain' => true],
            ['title' => '专业级', 'text' => '¥9800 / 年', 'plain' => true],
            ['title' => '企业级', 'text' => '¥19800 / 年', 'plain' => true],
        ],
    ];
    $serviceRows = [
        ['group' => '服务方式'],
        ['label' => '提供正式用户ID', 'vals' => [true, true, true]],
        ['label' => '24H有问必答系统支持', 'vals' => [true, true, true]],
        ['label' => '24H客户服务电话支持', 'vals' => [true, true, true]],
        ['label' => '售后支持QQ', 'vals' => [true, true, true]],
        ['label' => '指定工程师7*24小时服务', 'vals' => [true, true, true]],
        ['group' => '系统及基础服务'],
        ['label' => '云服务器无限次重启', 'vals' => [true, true, true]],
        ['label' => '云服务器无限次重装操作系统', 'vals' => [true, true, true]],
        ['label' => '云服务器重置密码', 'vals' => [true, true, true]],
        ['label' => '提供服务器CPU/内存/磁盘/网络等性能监控数据', 'vals' => [true, true, true]],
        ['label' => '同集群服务器组建私网环境', 'vals' => [true, true, true]],
        ['label' => 'VNC控制台登录', 'vals' => [true, true, true]],
        ['label' => 'SDN产品配置部署', 'vals' => [true, true, true]],
        ['label' => '服务器数据快照备份', 'vals' => [true, true, true]],
        ['label' => '服务器系统补丁更新', 'vals' => [true, true, true]],
        ['label' => '安装配置指定基础软件或服务器组件', 'vals' => [true, true, true]],
        ['group' => '云运维服务'],
        ['label' => '运行环境部署', 'vals' => [true, true, true]],
        ['label' => '应用软件部署', 'vals' => [true, true, true]],
        ['label' => '服务器管理与监控软件部署', 'vals' => [true, true, true]],
        ['label' => '软件部署', 'vals' => [true, true, true]],
        ['label' => '数据库部署', 'vals' => [true, true, true]],
        ['label' => '服务器运行状态监控', 'vals' => [true, true, true]],
        ['label' => '系统优化', 'vals' => [false, true, true]],
        ['label' => '故障排查检测', 'vals' => [false, true, true]],
        ['label' => '数据迁移服务', 'vals' => [false, true, true]],
        ['label' => '安全配置', 'vals' => [false, true, true]],
        ['label' => '数据安全备份解决方案', 'vals' => [false, true, true]],
        ['group' => '其他金牌服务'],
        ['label' => 'Mysql主从数据库同步部署、数据库读写分离', 'vals' => [false, true, true]],
        ['label' => '负载均衡解决方案', 'vals' => [false, false, true]],
        ['label' => '业务异地灾备方案与实施', 'vals' => [false, false, true]],
        ['label' => '提供相关教程文档', 'vals' => [false, true, true]],
        ['label' => '架构与咨询', 'vals' => [false, false, true]],
        ['label' => '企业培训', 'vals' => [false, false, true]],
        ['label' => '上门服务', 'vals' => [false, false, true]],
        ['group' => '服务数量'],
        ['label' => '服务器数量', 'vals' => ['5台', '5台', '5台']],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '管家服务',
    'keywords' => '管家服务,服务器运维,云运维,' . ($setting['company_name'] ?? ''),
    'description' => '在建立安全合规的云平台上不懈努力，提供覆盖业务全生命周期的运维与管理服务。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
@include('webTheme::common.page-features', ['section' => $quick])
@include('webTheme::common.page-features', ['section' => $tiers])

<section class="zj-section zj-section--surface" id="services">
    <div class="zj-wrap">
        <div class="zj-section-head">
            <span class="zj-eyebrow">SERVICE ITEMS</span>
            <h2 class="zj-section-title">全面的服务内容</h2>
            <p class="zj-section-sub">不同服务级别包含的服务项目。</p>
        </div>
        <div class="zj-table-wrap">
            <table class="zj-table">
                <thead>
                    <tr>
                        <th scope="col">服务内容</th>
                        <th scope="col">基础级</th>
                        <th scope="col">专业级</th>
                        <th scope="col">企业级</th>
                    </tr>
                </thead>
                <tbody>
@foreach($serviceRows as $row)
@if(isset($row['group']))
                    <tr class="zj-table__group"><th colspan="4">{{ $row['group'] }}</th></tr>
@else
                    <tr>
                        <td>{{ $row['label'] }}</td>
@foreach($row['vals'] as $value)
                        <td>@if($value === true)✓@elseif($value === false)—@else{{ $value }}@endif</td>
@endforeach
                    </tr>
@endif
@endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>

@include('webTheme::common.footer', [])
