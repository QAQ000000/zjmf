@php
    $hero = [
        'eyebrow' => 'ECOSYSTEM',
        'title' => '生态合作',
        'subtitle' => '重新定义云计算与软件生态，共享云计算价值，携手合作伙伴共建共享云端生态。',
        'plain' => true,
        'actions' => [
            ['label' => '咨询合作', 'href' => '/contact.html'],
        ],
    ];
    $supports = [
        'eyebrow' => 'COOPERATION PLAN',
        'title' => '合作计划',
        'subtitle' => '通过基础资源、宣传推广、项目共享、技术培训和资金支持等方式，与合作伙伴共同发展。',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '低价资源运维支持', 'text' => 'ISV 厂商日常软件开发中，低价获取计算资源，随时可得，扩容便捷，无需担忧扩容与运维。'],
            ['title' => '项目合作支持', 'text' => '大型项目合作，利用丰富的架构部署经验，为软件厂商提供项目架构搭建的方案与支持。'],
            ['title' => '快速便捷交付', 'text' => '可将软件封装为镜像，将原有冗长的硬件采购、软件安装周期缩短为 1 分钟，客户即开即用。'],
        ],
    ];
    $partners = [
        'eyebrow' => 'PARTNERS',
        'title' => '合作对象',
        'columns' => 5,
        'items' => [
            ['title' => '开发工具厂商', 'text' => '开发环境模板、测试工具、环境配置、建站系统等工具类。', 'image' => 'assets/img/partner/ecology_img01.png', 'imageAlt' => '开发工具厂商'],
            ['title' => '运维工具厂商', 'text' => '数据迁移、环境配置、故障排查、性能监控、日志分析等工具类。', 'image' => 'assets/img/partner/ecology_img02.png', 'imageAlt' => '运维工具厂商'],
            ['title' => '安全管理厂商', 'text' => '堡垒机、防火墙、认证证书、漏洞扫描等工具类。', 'image' => 'assets/img/partner/ecology_img03.png', 'imageAlt' => '安全管理厂商'],
            ['title' => '商业办公软件厂商', 'text' => 'CRM、ERP、OA、工作流程等企业办公类软件厂商。', 'image' => 'assets/img/partner/ecology_img04.png', 'imageAlt' => '商业办公软件厂商'],
            ['title' => '消息服务厂商', 'text' => '短信、邮件、广告推送类软件厂商。', 'image' => 'assets/img/partner/ecology_img05.png', 'imageAlt' => '消息服务厂商'],
        ],
    ];
    $advantages = [
        'eyebrow' => 'ADVANTAGES',
        'title' => '合作优势',
        'surface' => true,
        'columns' => 3,
        'items' => [
            ['title' => '全球 20+ 数据中心', 'text' => '国内节点覆盖广，为合作伙伴提供稳定的基础设施。'],
            ['title' => '丰富的项目资源支持', 'text' => '共建解决方案一体化服务，共享项目机会。'],
            ['title' => '品牌优势', 'text' => '行业领先经验，助力合作伙伴快速打开市场。'],
            ['title' => '海量合作伙伴', 'text' => '全国 500+ 云生态合作伙伴，覆盖全国各地市区。'],
            ['title' => '全方位支持', 'text' => '商务合作、技术培训、营销方案一站式支持。'],
            ['title' => '品牌宣传扶持', 'text' => '合作伙伴市场品牌宣传计划，共同提升影响力。'],
        ],
    ];
    $modes = [
        'eyebrow' => 'MODELS',
        'title' => '合作模式',
        'subtitle' => '加入云生态合作计划，选择适合的合作方式。',
        'columns' => 3,
        'items' => [
            ['title' => '共享合作', 'text' => '海量项目资源共享，互利共赢。'],
            ['title' => '方案合作', 'text' => '合作提供各类行业解决方案。'],
            ['title' => '代理合作', 'text' => '提供营销、运维技术支持，共建代理模式。'],
        ],
    ];
@endphp
@include('webTheme::common.header', [
    'title' => '生态合作',
    'keywords' => '生态合作,渠道合作,合作伙伴,' . ($setting['company_name'] ?? ''),
    'description' => '重新定义云计算与软件生态，共享云计算价值，携手合作伙伴共建共享云端生态。',
    'modern' => true,
    'styles' => ['assets/css/pages.css'],
])
@include('webTheme::common.page-hero', ['hero' => $hero])
<section class="zj-section zj-section--surface">
    <div class="zj-wrap">
        <div class="zj-panel">
            <div class="zj-prose">
                <p>生态合作系统是基于基础计算资源服务，共建服务环境、服务应用的合作计划。</p>
                <p>通过提供基础资源、宣传推广、项目共享、技术培训和资金支持等方式，共邀开发工具厂商、软件应用厂商等同享云计算红利，实现共同快速发展。</p>
                <p>与多家 ISV 厂商达成战略合作协议，双方密切合作，互利共赢。</p>
            </div>
        </div>
    </div>
</section>
@include('webTheme::common.page-features', ['section' => $supports])
@include('webTheme::common.page-features', ['section' => $partners])
@include('webTheme::common.page-features', ['section' => $advantages])
@include('webTheme::common.page-features', ['section' => $modes])
@include('webTheme::common.footer', [])
