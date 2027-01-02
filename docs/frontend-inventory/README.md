# QRuser、qrccart 接口与依赖盘点

前台依赖盘点基线为本地 master 的 48c62c2，盘点日期为 2026-11-30。路由清单于 2026-12-05 按 v1、addons 与插件钩子退役后的实际注册结果更新；2026-12-18 再按已移除支付网关与新增 OAuth 路由后的实际注册结果同步（1,595 条，前台 546 条）；2026-12-27 新增客户只读上游主机信息入口、受管理员保护的一次性更新页，以及受客户和授权签名保护的人脸实名临时视频路由后，更新为 1,601 条、前台 550 条。目的是判断两套前台能否使用 Vue 或 React 构建为静态资源并还原现有功能。结论来自实际路由注册、控制器与 Service、已跟踪的主题资源及文件内版本证据。

本轮导出路由时使用 www、PHP 8.4.21、testing、SQLite 内存连接、array 缓存与会话，临时 PHP 配置关闭 CLI OPcache/JIT 并设置 memory_limit=512M。没有向业务接口提交请求，没有连接业务数据库，也没有验证真实支付、短信、实名或供应商服务。版本核对包含本地文件头、常量、字体名表和隔离 Node VM；少量无版本头制品与公开 CDN/npm 发布字节比对，具体方法和上游哈希在依赖报告中记录。本轮不改造应用与模板。发布前的端到端验收仍需逐项执行。

## 判断

现有后端足以支撑 Vue 3 或 React 静态前台的商品目录、产品配置、主机、账单、工单和账户等主要模块。要覆盖整个 QRuser 与 qrccart，还需要整理会话引导、SSR 聚合数据、支付交接、模块 HTML 和前端路由回跳。当前 550 条前台相关注册项含 Home/OpenAPI 接口、SSR 页面及三个退役前缀的 404 路由。现存 /apps、/appincome、/apptransaction、/applog 页面还依赖本仓库缺失的 Developer 控制器及视图，无法按当前交付声称完整还原。

Vue 3 和 React 面对相同的服务端缺口。选择 Vue 3 更贴近现有 HTML 和局部 Vue 写法；选择 React 则需要把同样的布局、状态和交互重新表达为组件。现有 V10 携带的 Vue 2 与 Element UI 2 仅能作为行为和界面参考，无法作为 Vue 3 或 React 的现成组件直接使用。新前台采用哪种框架，不决定支付、订单和权限的业务规则。V10 的调用封装还引用未注册的 /v10/host/*、/cart/v10/* 和 /login/v10/auth 等路径，不能将附带 Vue 库等同于已经具备可运行的 V10 前台。

静态资源可以由同源 Nginx 提供，Laravel 继续提供动态接口、会话、验证码和回调。Node 只参与构建即可。现有后台的哈希资源、入口切换和回滚流程可作为发布流程参考，后台 Vue 2 恢复工程中的私有模块装配不适合直接复制为新前台的基础工程。

## 交付清单

| 文件 | 覆盖范围 |
| --- | --- |
| [V10 请求兼容性](v10-api-compatibility.csv) | 41 个请求包装，逐条对照实际注册的方法与响应契约 |
| [135 个模板的页面归属](page-coverage.csv) | QRuser 126 个、qrccart 9 个视图逐一对应页面组、入口与缺口 |
| [API 页面矩阵](api-page-map.md) | 页面组、可用 Home/OpenAPI 接口、权限、响应类型、SSR 与插件缺口 |
| [统一依赖索引](dependency-index.csv) | 145 条依赖、版本变体、内嵌组件和站内资源记录，可按证据与加载状态筛选 |
| [完整路由表](routes.csv) | 实际注册的全部 1,601 条非 vendor 路由，含方法、URI、控制器方法、路由中间件、源码位置 |
| [前台路由表](frontend-routes.csv) | Home、OpenAPI 及退役前缀共 550 条注册项 |
| [QRuser 核心依赖](qruser-dependencies.md) | assets/libs、assets/js、assets/legacy-default 中的依赖及版本证据 |
| [购物车及样式依赖](cart-custom-dependencies.md) | qrccart、QRuser assets_custom/static/css/fonts 中的依赖与样式来源 |
| [独立控制台依赖](integration-dependencies.md) | noVNC、其配套 JQuery/Bootstrap 和会话脚本，另有 45 个文件指纹 |
| [全部主题文件指纹](theme-files.csv) | 已跟踪的 1,461 个主题文件，逐文件大小与 SHA256 |
| [资源引用表](theme-resource-references.csv) | TPL 资源标签、include、CSS url/import 的 701 处可提取引用 |
| [外部资源引用](external-resource-references.csv) | 29 处 CSS 外部 URL 引用，注明条件与注释限制 |

运行入口和交付文件以 Git 已跟踪内容为准。QRuser 的 50 个未跟踪备份、日志、演示页、NuGet 与重复压缩包，以及 qrccart 中未跟踪的 Toastr 演示/分发文件，不属于本轮发布依赖。包中语言文件和源码映射按随包子资源记录，不把每个语言变体算作独立第三方产品。

## 接口数量与解读

| 注册区域 | 数量 | 适用场景 |
| --- | ---: | --- |
| Admin | 1,018 | 管理员后台，不作为普通客户端接口复用 |
| Home | 414 | 浏览器页面、JSON、下载、回调及混合响应 |
| OpenAPI | 132 | 131 个业务接口及 1 个文档入口（`/openapi/document`） |
| Retired | 3 | v1、addons、plugin 根及子路径统一返回 404 |
| Api | 33 | 供应商或平台集成，按自身协议鉴权 |
| 独立文档入口 | 1 | /document，位于 OpenAPI 前缀之外 |
| 合计 | 1,601 | 以 method+URI 注册项计数，GET 与 HEAD 合并 |

前台 550 项中，75 项由 Home 的 View 系列控制器分派。其余项仍可能返回 HTML、文件或 URL，entry_hint 不代表响应格式已经逐项实测。存在 336 项 strict client JWT、179 项 optional client JWT、26 项 controller/public，以及 5 项已退役页面 404 路由（`/apps`、`/appincome`、`/apptransaction`、`/applog`、`/cart/market_app`）。optional 仅表示路由鉴权中间件允许游客继续，控制器可进一步要求登录。contact_permission 为空仅表示该路由没有显式附加对应权限中间件，不能据此认定业务不校验权限。

CSV 中 middleware 是实际注册的路由组/别名，未展开 Laravel 的每个全局或组内组件。web_session=1 表示路由含 web 中间件组，其写请求应遵循当前会话和 CSRF 契约。源码行号对应本轮基线。路由声明中的重复覆盖或注释项不会额外进入清单。

## 主要版本与证据边界

| 依赖 | 当前文件确认的版本或标记 | 使用边界 |
| --- | --- | --- |
| jQuery | 壳实际 3.6.0，另存多个旧构建 | jQuery 负责现有页面 DOM 与 AJAX；noVNC 独立页另用 3.3.1 |
| Bootstrap | 壳 JS 4.5.3，含本地补丁；内嵌 Popper.js 1.16.1 | 当前 QRuser 壳 CSS 属定制版本，不能仅凭 JS 推定精确 CSS 发行号 |
| bootstrap-select / Toastr | 1.14.0-beta / 2.1.4 | 壳和商品配置使用，存在相同字节的重复副本 |
| ECharts | 主目录实际全量 4.0.4；服务详情 4.8.0 | 两种入口并存，图表 option 与生命周期都需回归 |
| Moment.js / clipboard.js | 2.24.0 / 2.0.6 | 在相应业务页加载 |
| Summernote / TinyMCE | 0.8.18 / 5.6.2 | Summernote 有工单入口；TinyMCE 是主题随包资源 |
| Ion.RangeSlider / jquery-confirm | 2.3.1 / 3.3.4 | 前者被普通配置页请求，后者按公告配置加载 |
| Vue / Element UI / Axios | 2.6.10 / 2.15.12 / 0.27.2 | V10 模板使用，当前无正常控制器模板入口，且多数包装请求缺对应业务路由 |
| html2canvas | 独立 1.0.0-rc.7，PDF 包内另有 0.5.0-beta3 | 当前 PDF 导出加载链存在两代实现 |
| jsPDF | 头部 1.3.3，运行导出为 1.x-master | 定制/开发构建特征明确，不能据头部视为原版 1.3.3 |
| CryptoJS | 发布标签无法唯一确认，代码匹配 3.1.9 与 3.1.9-1 | 两个上游制品相同，本地另有换行及 SourceMap 尾部差异；以 SHA256 固定当前文件 |
| 图标与字体 | QRuser Font Awesome Pro 5.10.1，qrccart Free 5.14.0，MDI URL 标记 5.0.45 | 其他字体多只有内部字体版本或项目标记，见单独证据，不能直接视为 npm 版本 |

统一依赖索引按两个主题的实际副本与内嵌模块记录，继承依赖会重复出现，因此 145 条不等于 145 个独立 npm 包。version 为空表示精确发行号无法确认或站内代码没有第三方版本。major-only、字体内部编号、CDN 制品标签和公开发行语义在原始 JSON/报告中分别说明。版本不明的文件仍保留路径与完整 SHA256，后续可以精确复现。

## 静态前台需要明确的契约

| 能力 | 当前代码状态 | Vue/React 接入所需工作 |
| --- | --- | --- |
| 初始化、导航、语言、主题开关 | SSR 在 ViewBaseController 合并公开配置、用户、菜单、语言、CustomDepot、购物车和二次验证 | 明确公共配置与登录态引导的字段，避免每页重复请求或共享私有数据 |
| 浏览器登录 | 页面 POST 会设置登录 Cookie 并跳转，JSON 登录返回令牌；验证码和二次验证另依赖 session | 选定同源会话或令牌接入，逐项验证联系人、验证码、退出、停用与改密后的状态 |
| 页面数据和分页 | 一部分 JSON 可复用，控制台、详情、支付等还有 SSR HTML 片段 | 新组件读取结构化数据，保持排序、状态、空值与业务码；对缺失聚合字段补专用读取接口 |
| 购物车和订单 | 现有商品/配置/报价/加购/结算能力；整页流程还串联注册、登录、抵扣与跳转 | 显式保存选择位置、处理失效选择和登录后合并；由后端重算价格、库存、优惠与可支付金额 |
| 支付和第三方跳转 | Home 与 OpenAPI 的 JSON 都可能包含网关 pay_html，现有页面还做轮询和重定向 | 明确 redirect、form、二维码与状态查询的交接格式；回调仍由 Laravel 验签入账 |
| 模块、VNC、文件 | Host/Provision 返回结构化数据、HTML、外部 URL、文件等不同结果 | 区分渲染与导航能力，保持独立控制台、下载与已安装模块行为 |
| 主题与模块展示 | 支付、认证及 servers 模块仍可输出业务 HTML；addons 与插件钩子已退役 | 保留驱动与模块的展示交接，按实际主题布局核对 |
| 发布与路由 | Home 页面、API、回调和 catch-all 当前共用域名 | 配置精确的 SPA 静态回退范围，保留 API/回调/下载；资源哈希、旧标签页资源和前后端版本需一起验收 |

依据分别位于 ViewBaseController::view、Home LoginController 与 ViewClientsController::login、ViewCartController::viewCartFun、Home/OpenAPI PayController、ClientHostDetails、Provision，以及 resources/admin/README.md 的发布与回滚部分。具体页面字段与端点见 API 页面矩阵。

默认建议同源发布。当前 CrossDomain 对 api 组仍反射 Origin 并附带 Allow-Credentials，因此跨域部署的 CORS 策略还需单独收口。浏览器 Web 写路由已有 CSRF/来源校验，静态 HTML 无法自行生成当前 session 的 token，需提供动态引导或选定完整的令牌模式。不要通过关闭这些校验适配新前台。

## 资源数据的解读

已跟踪文件共 54,306,655 字节，约 51.79 MiB，其中 QRuser 1,230 个、qrccart 231 个，包含 135 个 TPL。所有文件的 SHA256 与依赖版本证据相互补充。相同文件名不代表相同版本，不同路径也可能逐字节相同。

资源引用来自静态提取，包含注释、条件分支、隐藏控件和 CSS 中的未使用选择器。external 表示源码包含外部 URL，不表示本轮请求过该地址。dynamic 表示 Vue/TPL/JS 动态值，不能静态确定目标。literal:unresolved 表示该字面值在本地文件树无法解析，未自动视为当前页面已发生 404。四个验证码 src 单列为 application-endpoint。

QruserAssets 会将九种旧 default 资源路径改写到 QRuser 的 assets/legacy-default，引用表已对这些路径记为 relocated。模板里的其他动态资源、服务端插件返回的脚本和用户配置的自定义 JS/CSS 不可能由文件扫描穷举，需要在试点浏览器流程中记录网络加载。

本轮额外定位到 QRuser service_server.tpl:746 的 Clipboard URL 尾部多出右花括号，以及 qrccart 配置 CSS 中的 ../img/3bate.png、topbar CSS 的 img/lease_hot_icon.png 等本地缺失字面值。它们保留在引用清单，迁移时应核对实际显示区域。旧图标 CSS 中还包含已缺失的字体格式，不能把所有旧主题样式目录整体视为完整依赖。

## 试点与验收范围

第一步可用主机列表验证登录态、联系人 products 门槛、分页/排序、空状态、错误码与动态初始化。第二步用商品配置页验证周期、OS/地域、数量、联动选项和后端报价。登录、结算、抵扣、真实支付、OAuth 与模块控制单独完成端到端对照后，才能称为完整还原。

Vue 3 和 React 都能沿用现有图片、字体和部分 CSS。旧 jQuery 插件会直接改 DOM，应在组件边界显式初始化与销毁，或按实际交互换成对应组件。CSS 的全局选择器、Bootstrap 多版本、图标字体与外部字体需要限定使用范围。组件化不要求同时更换整套视觉样式，先保持类名、布局和移动端断点可以减少还原偏差。

最终验收至少包含深浅色/移动端、验证码与二次验证、联系人分权、空/过期购物车选择、后端报价与实际账单一致、重复提交、支付回跳、VNC/下载、插件异常、静态资源 404、控制台异常以及旧浏览器标签页遇到新发布的恢复。性能应比较整体请求数、首屏与交互延迟、单页总 SQL；静态 HTML 本身不能保证业务查询变少。
