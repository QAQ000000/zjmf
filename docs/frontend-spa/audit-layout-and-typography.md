# QRuser 与统一 Vue SPA：公共布局、排版和主要页面还原审计

审计日期：2026-12-01。范围为 QRuser 的公共 head/header/menu/footer、登录/注册/找回密码、仪表盘、服务列表、普通与 dcimcloud 服务详情；对照仓库当前 Vue 源码。本轮仅新增本文档，没有修改应用、主题或测试，没有运行全量测试，也没有连接业务数据库或读取生产主题配置。

**结论：当前 SPA 复用了部分 QRuser 色板、拟态和玻璃参数，但公共布局、认证页结构及仪表盘信息架构已被重新设计，不能称为高保真还原。** 主要差异来自 DOM 分区、内容取舍、默认样式与断点，不能只通过微调品牌色解决。下文将“合理 SPA 适配”“尚未还原”和“原主题可选配置”分开，不把轻模式要求以外的夜间皮肤列为本轮缺陷。

## 1. 已实际读取的渲染链与覆盖顺序

原 TPL 入口的公共结构是：`header.tpl` → `includes/head.tpl` → 顶栏 → `includes/menu.tpl` → `.main-content > .page-content` → 按页面条件插入 `includes/pageheader.tpl` → `.container-fluid` → 页面正文 → `footer.tpl`。具体见 [header.tpl:38](../../public/themes/clientarea/QRuser/header.tpl#L38)、[header.tpl:237](../../public/themes/clientarea/QRuser/header.tpl#L237)、[footer.tpl:1](../../public/themes/clientarea/QRuser/footer.tpl#L1)。没有名为 `left_nav.tpl` 的在用公共入口；本主题左侧导航实际由 `includes/menu.tpl` 输出，不能把体积较大的 `includes/side.tpl` 当成默认加载入口。

`includes/head.tpl:1–30` 的实际 CSS 顺序如下，后面的声明及 `!important` 必须参与判断：

1. `assets/css/bootstrap.min.css` → `icons.min.css` → `app.min.css` → bootstrap-select。
2. 配有 `ClientareaGG` 时加载 jquery-confirm CSS。
3. `load_css('custom.css')` 命中时加载主题根目录 `custom.css`；当前工作树没有该文件。此函数检查的不是 `assets/css/custom.css`，见 [legacy_common.php:376](../../app/Support/legacy_common.php#L376)。
4. `assets_custom/css/global.css` → `responsive.css` → `change.qr.css` → `element.qr.css` → `assets_custom/fonts/iconfont.css` → toastr。
5. 浅色且 `round == '1'` 时追加 `round.qr.css`；浅色且 `Nitai == '1'` 时再追加 `Nitai.qr.css`；夜间则追加 `Dark-Theme.css`。
6. `includes/head.tpl:33` 开始的内联样式；随后 `header.tpl:49` 的可选 `web_css`；再到具体页面自身的 CSS。

JS 在 head 内依次为 jQuery、可选 jquery-confirm、Bootstrap bundle、MetisMenu、Simplebar、Waves、solve-error、throttle、toastr、bootstrap-select，见 [includes/head.tpl:163](../../public/themes/clientarea/QRuser/includes/head.tpl#L163)。正文另外加载登录 `public.js/publictfs.js` 与可选 CryptoJS、仪表盘 ECharts、详情的 moment/clipboard/选择器及 ECharts。最后 [footer.tpl:22](../../public/themes/clientarea/QRuser/footer.tpl#L22) 执行 `app.js`，初始化菜单、导航高亮、tooltip/popover 等，再执行 footer hook、回顶和可选 `web_js`。

Blade 不是另一套视觉基线：实际读取的 [header.blade.php:39](../../resources/views/clientarea/header.blade.php#L39)、[includes/head.blade.php:3](../../resources/views/clientarea/includes/head.blade.php#L3)、[login.blade.php:102](../../resources/views/clientarea/login.blade.php#L102)、[clientarea.blade.php:306](../../resources/views/clientarea/clientarea.blade.php#L306) 保留同样 DOM 和 CSS 顺序，主要替换标签/转义/资产输出。个别 TPL 详情仍写旧 default 资源地址，但 QRuser Blade 的最终 HTML 经 [BladeRenderer.php:101](../../app/Services/Theme/BladeRenderer.php#L101) 重定位到 QRuser 资产；不能只凭 TPL 字面 URL 判断浏览器一定加载 default。

Vue 的链是 [index.html:1](../../resources/client/index.html#L1) → [main.ts:1](../../resources/client/src/main.ts#L1) → `tokens.css`、`base.css` → 路由异步组件及其样式。它没有加载上述原主题 CSS/JS，除认证页两张图片外也没有通过原主题布局组件组合正文。此取舍符合独立 SPA，但当前像素结果来自重新实现的 CSS，不是“只换模板语法”。

## 2. 配置分支：源码默认和需要另拍的可选效果

`CustomDepot` 来自 `customfields.type=depot` 与对应值；[ViewModel.php:618](../../app/Compat/Legacy/home/model/ViewModel.php#L618) 没有内建一套启用值，无字段时返回 `[]`。本审计不将未读取的生产配置假设为开启；下表“未设置”指源码条件未满足，不代表生产站点的实际值。

| 配置/状态 | 未设置或关闭的源码行为 | 开启分支及证据 | Vue 当前行为 |
| --- | --- | --- | --- |
| `round` / `Nitai` | 不加载这两份可选 CSS；`change.qr.css` 的 `.card` 为直角，见 172、1188 行 | `round` 将 card/control 改 6px；`Nitai` 后加载，将 card/login 改 10px、白色 2px 边、浅渐变；各文件均第 1 行 | 所有 `.ui-card` 固定 10px、渐变、白边、双向阴影，无分支 |
| `Xuhua` | 普通实色顶栏，不加这段玻璃规则 | `includes/head.tpl:40`：blur 5px、`rgba(248,248,251,.5)`；hover/active 变实色白底并加阴影；`LazCh` 可选 0.5s/自定义过渡 | 固定玻璃，无原 hover 实色状态 |
| `LoginCardXuhua` / `OnPhone` | 不启用该透明覆盖 | `head.tpl:65`：`.loginDiv` 无背景、无边、无阴影、blur 5px；hover 实色；`OnPhone == 1` 限定 max-width 768px | 三种认证页面统一 68% 白底、84% 白色 2px 边、外阴影与 blur，不是同一公式 |
| `OpenNight` / `Night` / `QJNight` | 不进入定时 Night 计算 | `header.tpl:1–27`：开启后起止默认 20/8 点；`QJNight` 嵌套在 `OpenNight` 内强制 dark；Night 时不加载 round/Nitai | 本阶段明确仅浅色；保留 token 扩展是合理适配，不要求复制定时夜间 |
| `LoginNo` | 认证页仍加载公共顶栏；未登录时左菜单由 `Userinfo` 条件省略 | `header.tpl:71`、`head.tpl:133`：开启时认证页隐藏公共顶栏，并改正文绝对居中 | 无论原开关均显示专属 logo + 返回商城顶栏 |
| `imenu` / `Outmenu` / `MenuOpen` | 非 imenu 默认展开；MenuOpen 关闭时使用正常嵌套菜单 | `header.tpl:70` 的 body `vertical-collpsed`；`menu.tpl:6/50` 控制分组模式；`footer.tpl:43–59` hover 展开；JS 点击折叠 | 只有移动抽屉，桌面没有窄栏/hover 展开 |
| `Topbarbackground` / `Topbarbackcolor` | 不进入自定义彩色顶栏分支 | `head.tpl:116`：可选背景色，无值时 #0064ff，顶栏文字变白 | 固定浅玻璃；未映射该主题开关 |
| `Background` / `LoginBackground` / `PhoneBackground` | 正文没有相应自定义背景声明 | `header.tpl:70`、`login.tpl:75/83`：普通页/登录/移动登录可用不同背景，Night 下分支另算 | 普通页固定 token 底色；认证一个背景，无独立手机背景 |

全文扫描 QRuser TPL 的 `CustomDepot.*` 引用，没有 `Order` 或 `Collapse` 这两个配置键。列表的 `nav_info.orderFuc` 是可选“订购商品”入口（`service.tpl:88`），不是布局模式；实际折叠是 `imenu`、`MenuOpen` 与拼写为 `vertical-collpsed` 的 body class。不能将其他主题/后台配置名称移植成 QRuser 已有默认值。

## 3. 公共骨架与基础排版：11 项实际差异

| 编号 | 原 QRuser / Blade 证据 | 当前 Vue 证据 | 对还原的影响与判定 |
| --- | --- | --- | --- |
| L01 侧栏宽度 | 基础 `app.min.css:1` 是 250px，但后加载 [change.qr.css:697](../../public/themes/clientarea/QRuser/assets_custom/css/change.qr.css#L697) 将 `.vertical-menu,.navbar-brand-box` 改为 **230px**。普通 `.main-content` 基础仍为 250px；这处旧稿自身的 20px 空隙也应截图确认 | [tokens.css:92](../../resources/client/src/styles/tokens.css#L92) 固定 **250px**；[AppLayout.vue:510](../../resources/client/src/layouts/AppLayout.vue#L510)、568 行共用 | 不是原 QRuser 最后声明的侧栏宽；有效内容起点和导航面积不同。尚未还原，不应把基础 Skote 数值直接当 QRuser 终值 |
| L02 桌面折叠 | [app.js:8](../../public/themes/clientarea/QRuser/assets/js/app.js#L8) 在 >=992 点击切换 `vertical-collpsed`；`app.min.css:1` 窄栏 **70px**；可选 hover 展开见 footer | [AppLayout.vue:588](../../resources/client/src/layouts/AppLayout.vue#L588) 默认隐藏菜单按钮，仅 <=900 显示 | 原桌面“展开/70px 窄栏”交互消失；这是信息空间和操作差异，不是 Vue Router 的必要代价 |
| L03 平板断点 | `app.min.css:1` 的 `@media(max-width:992px)` 隐藏侧栏并令主内容 margin-left 0；`responsive.css:1` <=995 还隐藏 logo box | [AppLayout.vue:601](../../resources/client/src/layouts/AppLayout.vue#L601) <=900 才切抽屉；<=1050 只减快捷入口 | **901–992px** 范围旧版已宽正文，新版仍占250px侧栏；会改变表格/详情列密度。尚未还原 |
| L04 菜单图标、标签和当前分组 | [menu.tpl:9](../../public/themes/clientarea/QRuser/includes/menu.tpl#L9) 输出 `fa_icon`、`tag` 和最多三级结构；[app.js:47](../../public/themes/clientarea/QRuser/assets/js/app.js#L47) 自动给当前项祖先 `mm-show` | [NavigationTree.vue:6](../../resources/client/src/components/NavigationTree.vue#L6) 初始 `opened=[]`；23–42 行只输出标题/展开箭头；mapNavigation 不保留 icon/tag | 定制导航丢图标/业务标签，进入子页也不自动展开所在组。安全上不应原样信任 HTML tag，但可结构化保留视觉语义；当前属欠缺 |
| L05 顶栏信息密度 | [header.tpl:97](../../public/themes/clientarea/QRuser/header.tpl#L97) 左侧折叠+总览，右侧首页/帮助/工单/消息/交易/购物车、可选语言及用户下拉；profile 图取 QQ/自定义/avatar.svg，198 行 | [AppLayout.vue:260](../../resources/client/src/layouts/AppLayout.vue#L260) 只留购买/帮助快捷、购物车/消息图标、首字头像与独立退出；未呈现语言或用户下拉 | 统一购物入口可保留，但当前不是原导航信息层级；首字头像替代图片和下拉是明确视觉/交互变更 |
| L06 顶栏玻璃状态 | [head.tpl:42](../../public/themes/clientarea/QRuser/includes/head.tpl#L42) 5px、50% 与 Vue基础值相同，但 **仅可选**；hover/active 为白底+`8px 8px 20px` 阴影 | [AppLayout.vue:415](../../resources/client/src/layouts/AppLayout.vue#L415) 固定玻璃，未定义上述 hover/active | blur 数值属于复用原特征；状态机和配置未还原。不能宣称“完全严格一致” |
| L07 字号与中文表单字体 | `bootstrap.min.css:1` body **.8125rem**（默认16px根下13px）；`app.min.css:1` body Arial；[change.qr.css:220](../../public/themes/clientarea/QRuser/assets_custom/css/change.qr.css#L220) 控件 `PingFangSC-Light` 优先；818 行表格 **12px** | [tokens.css:73](../../resources/client/src/styles/tokens.css#L73) 页面 **14px**、表格13px；base:18 控件继承 Arial优先 | 全局基础及表格均增1px，表单中文字面与字重不同。密集表格换行、表单高度感受会变；不是仅换图标 |
| L08 卡片轮廓与阴影普及 | `change.qr.css:172/1188` card 默认 **0px**；`round` 开才6px，`Nitai`开才10px。`Nitai.qr.css:1` card 阴影只有正向 `8px 8px 20px rgba(...,.1)` | [base.css:83](../../resources/client/src/styles/base.css#L83) 所有card10px+2px白边；[tokens.css:58](../../resources/client/src/styles/tokens.css#L58) 额外负向白色高光 `-8px -8px 20px` | 新版将可选皮肤提升为普遍默认，并加强卡片高光。浅色拟态方向符合任务，但不是原CSS精确复刻；需选定“功能开关基线”后再比较 |
| L09 页标题和面包屑位置 | [header.tpl:241](../../public/themes/clientarea/QRuser/header.tpl#L241) 仪表盘不加公共标题；其他页 [pageheader.tpl:7](../../public/themes/clientarea/QRuser/includes/pageheader.tpl#L7) 标题左/面包屑右一行；app标题16px !important，change1182字重700 | [AppLayout.vue:381](../../resources/client/src/layouts/AppLayout.vue#L381) 所有页顶端先显示12px左面包屑，下面页面再显示20px/500标题与说明；[base.css:55](../../resources/client/src/styles/base.css#L55) | 页头增加一层、垂直占位和字体层级变化，仪表盘尤其多出原来没有的一行。尚未还原 |
| L10 卡片间距与表格密度 | [clientarea.tpl:4](../../public/themes/clientarea/QRuser/clientarea.tpl#L4) 仪表盘card22px下距覆盖全局15px；Bootstrap `.card-body`20px、row24px gutter；change818表格12px；原表格已有内凹阴影见 `global.css:1` | base83 card24px内距、`.ui-page`24px gap；[base.css:351](../../resources/client/src/styles/base.css#L351) 表格13px、12px×16px单元格padding、圆角6px | 内凹阴影确实复用原主题；边距和字号却不是原密度。不要将“同样有阴影”当成表格还原 |
| L11 页脚和回顶 | [footer.tpl:5](../../public/themes/clientarea/QRuser/footer.tpl#L5) 有回顶浮动入口；页脚按 imenu/MenuOpen/页面条件显示，年份+公司名，`app.min.css:1` 绝对定位高60px、20px×12px内距、#f2f2f5 | [AppLayout.vue:392](../../resources/client/src/layouts/AppLayout.vue#L392) 页流末尾始终显示居中宣传语，padding32/20，无回顶入口 | 文案、位置、底色和长页操作改变。回顶可用原生scroll实现；去jQuery不要求删除它 |

## 4. 登录、注册和找回密码：7 项实际差异

| 编号 | 原 QRuser / Blade 证据 | 当前 Vue 证据 | 判定 |
| --- | --- | --- | --- |
| A01 登录图文比例 | [login.tpl:96](../../public/themes/clientarea/QRuser/login.tpl#L96) `#content > .widthLimit.zdlogin` 并排 `#loginAdv` 与 `.loginDiv`；[user.css:66](../../public/themes/clientarea/QRuser/assets_custom/login/css/user.css#L66) 插画 **800×438px**；369 行 `#hwLoginDivId` **376px宽、44px内距**；444 行整组 left50%/top45%/translate居中 | [AuthLayout.vue:97](../../resources/client/src/layouts/AuthLayout.vue#L97) 最大1200px、1.4:1两列、40px gap、正常flex页流；form32px内距，外加24px标题和说明 | 同一张 loginleft.png 是复用；宽度、位置和卡片结构不是同一构图。属于主要还原差异 |
| A02 注册/找回被误套登录插画布局 | [register.tpl:68](../../public/themes/clientarea/QRuser/register.tpl#L68)、[pwreset.tpl:53](../../public/themes/clientarea/QRuser/pwreset.tpl#L53) 实际是居中 **`.login_right`单栏**，没有 `#loginAdv`；change605最终50%宽、上下68px，<=768为93%/上下15%；独立白色标题条与白底正文 | 两页均调用 AuthLayout compact，见 [RegisterPage.vue:129](../../resources/client/src/pages/auth/RegisterPage.vue#L129)、[ResetPasswordPage.vue:92](../../resources/client/src/pages/auth/ResetPasswordPage.vue#L92)；AuthLayout compact只是改1:1.15比例，仍有同一插画 | 这是整块布局替换，不是小间距问题。原三个页面本来就不是同一桌面版式 |
| A03 登录卡玻璃公式 | `head.tpl:65–99` 可选透明登录：无背景/边框/阴影，blur5，hover白底；它定位 `.loginDiv`，并不自动改变注册 `.qrebg` / 找回 `.qregb` | [AuthLayout.vue:129](../../resources/client/src/layouts/AuthLayout.vue#L129) 三页统一68%白底、2px 84%白边、10px圆角、双向拟态阴影 | blur5相同，但透明度、描边、高光与适用页面完全不同；“毛玻璃”大类接近不等于复刻 |
| A04 控件高度、标题和标签 | 登录 [user.css:28](../../public/themes/clientarea/QRuser/assets_custom/login/css/user.css#L28) 输入48px、按钮44px（145行）；注册46px，`register.tpl:44`；找回桌面 **53px**/移动46px，`pwreset.tpl:36`。原多数表单靠placeholder，无每项上方label；注册/找回标题是18px、68px行高白条 | AuthLayout160统一输入/按钮最小46px；标题24px+说明；[LoginPage.vue:246](../../resources/client/src/pages/auth/LoginPage.vue#L246) 等每字段均加label | 桌面找回变矮、登录输入变矮，而新增label/20px格间距又使整卡变长；需要整体核对，不能只量button高度 |
| A05 登录方式的层级 | 原 [login.tpl:112](../../public/themes/clientarea/QRuser/login.tpl#L112) 头部两大tab（手机、邮箱/ID）；短信/密码通过底部“验证码登录/密码登录》”切换，211–227行；[user.css:455](../../public/themes/clientarea/QRuser/assets_custom/login/css/user.css#L455) tab高65px/18px字、选中黑色3px底线 | [LoginPage.vue:233](../../resources/client/src/pages/auth/LoginPage.vue#L233) 三种方式同层tab；base296为2px蓝底线，AuthLayout170改变间距 | Vue仍能完成登录，但操作顺序、tab数量、字号与强调色改变，属交互和视觉重排 |
| A06 认证响应式断点 | 原登录插画在 [user.css:1037](../../public/themes/clientarea/QRuser/assets_custom/login/css/user.css#L1037) **<=500px**才隐藏；<=768将登录组改常规流、限宽500px；注册/找回另有自己的93%宽规则 | AuthLayout226起 **<=900px**全部转单栏并隐藏插画，宽min(520px,100%-32px)；<=500仍保留圆角玻璃卡和左右16px内距 | **501–900px** 的原/新信息布局不同；手机原登录还有底边线输入与直角/无阴影覆盖，新版保持完整圆框。尚未还原 |
| A07 顶部/底部和背景扩展 | `LoginNo`决定是否用公共header；原手机可用PhoneBackground，login75/83；原注册/找回没有左侧“便捷、安全云端服务”文案 | AuthLayout29专属logo+返回商城，48新增承诺文案，63新增统一用户中心页脚；17只一个背景地址 | 新增商城返回入口是合理SPA导航选择；文案、手机背景缺失和原配置分支消失必须标为设计变化，不能写“原样式完全保留” |

## 5. 仪表盘、服务列表与详情：9 项结构/交互差异

| 编号 | 原 QRuser / Blade 证据 | 当前 Vue 证据 | 判定 |
| --- | --- | --- | --- |
| B01 仪表盘账户主卡 | [clientarea.tpl:254](../../public/themes/clientarea/QRuser/clientarea.tpl#L254) 一张横向主卡，左30%头像/欢迎/账户组彩标/脱敏登录账号/ID，右70%四项资金工单订单产品数 | [DashboardPage.vue:29](../../resources/client/src/pages/DashboardPage.vue#L29) 与145行将其替换为四张等宽独立统计卡，账户资料不在此展示 | 原首屏最醒目的账户身份区消失，四卡信息顺序也变了。主要还原缺口 |
| B02 安全中心与待办 | 原 clientarea306–358有四格实名/改密/手机/邮箱状态，464–482有7天/30天数量和金额入口；后续核查发现数量源为近期新增，旧 accounts30 实际复用7天金额窗口，不能按文案称为到期/30天统计，移动还显示开户/安全提醒220–253 | 当前Dashboard72–142只有四摘要、资源状态、账务文字与公告；没有这些模块 | 信息展示完整性缺口，不是改用Lucide造成的“风格差异” |
| B03 资源列表被降为状态计数 | 原 clientarea375加载 `#sourceListBox`；[includes/clientarea-list.tpl:10](../../public/themes/clientarea/QRuser/includes/clientarea-list.tpl#L10) 是状态/主机名/到期/费用/IP的真实表格，有到期排序JS。change753**隐藏此表footer**，所以不能把页脚分页声明当成旧首页可见控件 | Dashboard101只按状态输出数字卡，195行三列布局；没有逐主机行和到期排序 | 资源状态数字不是资源表对等替换；原首页直接查看到期主机的路径被删减 |
| B04 首页账务与公告布局 | 原大区分 **8/12 + 4/12**（clientarea306/464）；右列余额ECharts gauge（132–198，半径80%、线宽9px）+本月消费/未付金额，公告为竖向timeline（511行）；左列另有推广和快捷入口 | Dashboard189虽也2:1但填充“我的资源/账务文字”，公告改整行普通链接；未使用余额仪表、消费数或竖时间线 | 比例偶合不代表内容还原；多个视觉锚点、信息密度和纵向高度均不同 |
| B05 服务列表过滤与默认范围 | [service.tpl:14](../../public/themes/clientarea/QRuser/service.tpl#L14) 无查询时前端选中 Pending/Active/Suspended；83行多选下拉遍历全部状态；同时按nav_info可有订购入口 | [ServiceListPage.vue:93](../../resources/client/src/pages/services/ServiceListPage.vue#L93) 固定“全部/使用中/待开通/已暂停”单选tab；不再提供其他状态多选；无状态默认向API省略状态条件 | 多选→单选及默认范围改动是实际交互差异，即使API本身支持更多状态也未在页面还原 |
| B06 服务表列次序、系统和备注 | 原service135–168：选择/状态/产品/IP/到期/费用/系统/备注/操作；产品下是domain，IP可悬浮附加IP，自动续费提示在费用下，取消可看原因（203、223、239） | 当前ServiceList125–177：选择/产品/IP或domain/状态/价格周期/到期/操作；备注并入产品次行，系统列与附加IP浮层无对应；仅“已申请取消” | 列的删并与重排明显改变扫描习惯；移除旧不安全HTML popover合理，但其信息可用安全文本组件保留，当前未等价 |
| B07 列表批量和分页 | 原service282–315：续费按钮+批量开机/关机/重启菜单；10/15/20/50/100页长与数字分页。change814页长控件26px | Vue ServiceList184只剩批量续费；limit固定20；[Pagination.vue:10](../../resources/client/src/components/Pagination.vue#L10) 是上一页/当前页数/下一页大按钮 | 这是控件及能力减少，不是纯样式迁移；需单列已保留/待恢复，而不是写“列表交互完整还原” |
| B08 详情版型被归一 | 原 [servicedetail.tpl:106](../../public/themes/clientarea/QRuser/servicedetail.tpl#L106) 按hosting/server/cloud/dcimcloud/dcim/software/cdn/other/ssl切专用正文；[general.tpl:10](../../public/themes/clientarea/QRuser/servicedetail/general.tpl#L10) 是3/12产品摘要+9/12订购表；dcimcloud模板239行为横向电源/产品/OS/资源/IP摘要 | [ServiceDetailPage.vue:329](../../resources/client/src/pages/services/ServiceDetailPage.vue#L329) 所有类型先用两列均宽“连接/订购/配置/分类”卡；599行800px下单列；专用SSL/cloud以链接另开 | 可以统一应用和路由，但不必统一全部服务详情DOM。当前丢失各产品类型首屏的识别度和一屏摘要密度 |
| B09 详情样式/操作位置 | dcimcloud模版5行虽写蓝渐变/15px，**实际后加载** [change.qr.css:759](../../public/themes/clientarea/QRuser/assets_custom/css/change.qr.css#L759) 用important覆为白色、0圆角、20×25px；原general80起登录信息/续费/控制/console就近按钮和下拉，zjmfcloud768起能力tab按有无图表决定默认 | 新详情最上方始终展示orders对应续费/升降级/取消路由，随后基本/控制/日志/下载等横向tab；连接信息、控制项拆卡/分路由 | 不能拿模板内蓝条当最终参考截图；真实参考是CSS覆盖后的白色摘要布局。将复杂操作独立路由可提高安全和可维护性，但需要保留明显的原首屏摘要与操作层级 |

以上 **27项** 为有对应源码的具体差异；其中 L06/L08/A03 是“部分原主题特征复用，但参数/适用分支不一致”，A07/B09 含合理的 SPA 导航或安全边界调整。B01–B08 尤其不应被“色板、圆角相近”掩盖。

## 6. 已复用的特征与应保留的原生化改进

可确认的复用包括 #0064ff 品牌色、#f8f8fb背景、#495057正文、#74788d次级文字、70px顶栏、5px玻璃虚化、可选Nitai的白→#f3f5f8渐变、原表格内凹阴影、登录插画 `loginleft.png` 和背景资产；对应 `tokens.css` 与上述原CSS。**这些是局部视觉特征，不足以证明布局还原。**

RouterLink、单工程共享购物入口、Pinia身份、Bearer下载、表单语义label、显式权限裁剪、富文本净化及安全模块隔离是合理工程适配。它们本身不要求改掉账户主卡、删资源表/安全中心、抹去产品类型摘要或扩大文字/间距。后续应优先恢复信息和布局契约，再讨论哪些原操作转到独立路由，不需要重新引入jQuery或执行供应商脚本。

## 7. 建议补拍的旧浏览器基线

请根任务在隔离、固定数据环境补齐以下截图/计算样式；本源码审计没有把“浏览器可点击93项通过”当成截图对等结果。

| 页面与状态 | 建议视口/配置 | 需要记录的可复现证据 |
| --- | --- | --- |
| 未登录的login/register/pwreset | 1440×1000；先所有可选皮肤关闭，再round=1/Nitai=1；LoginNo分别0/1 | 两种原版认证布局、标题条、插画宽、卡片宽/内距、输入高度；不要把三页都当登录图文卡 |
| 登录玻璃和顶栏玻璃 | Xuhua/LoginCardXuhua各自开启，OnPhone分别0/1；hover前后截图 | 正常/悬浮底色、边、阴影，blur5；记录原模式是否在桌面激活 |
| 登录平板与手机 | 500、501、768、769、900、901px；375×812手机 | 插画究竟在哪个断点消失、移动底线输入、无边卡和背景裁切；固定窗口高度避免绝对定位差异被误判 |
| 已登录公共框架 | 1440、995、992、991、901、900px；展开/点击窄栏/hover | 230px实际侧栏、70px窄栏、main起点、当前分组自动展开、logo大小；需有二/三级自定义菜单和tag |
| clientarea有资源、有未付与安全未完成 | 1440×1200和375×812；固定账户组、7/30天新增及入账窗口、至少5台主机、公告 | 首屏账户主卡/资源行/安全格/待办/gauge/timeline，不只截四个统计数字 |
| service有Active/Pending/Suspended/Deleted及多IP | 1440×1000、768、375px；状态多选、取消原因、页长10/50 | 列宽/顺序/系统/备注/批量菜单、12px文本、popover文本内容；同时记录滚动宽度 |
| general与dcimcloud详情 | 1440/976/800/375px；有/无图表和模块功能 | 专属摘要结构、实际白色server_header_box、控制/console/renew布局及原默认tab；另拍Pending和Suspended状态 |

每张截图应同时保存最终HTML、CSS加载URL顺序、主题开关输入、`getComputedStyle` 的 font-size/line-height/padding/border-radius/box-shadow/backdrop-filter 和主要容器bounding rect。页面数据固定、等待字体/图片稳定后，再做原版与SPA逐区对照；是否启用Nitai/round/Xuhua必须写进结果名称，避免把不同皮肤模式混成一个“原版”。
