# QRccart 与 QRuser 定制资源依赖清单

> 依赖快照。仅在旧版本存在的文件标为仓库相对路径，可用 `git show 48c62c2:路径` 核查。当前开发入口见 [Blade 前台](../blade-frontend.md)。

快照 `48c62c2`。范围包含 Git 跟踪的 QRccart 主题全部 231 个文件，以及 QRuser 的 `assets_custom/`、`assets/static/`、`assets/css/` 和 `assets/fonts/` 共 174 个文件。购物车从 QRuser 外壳继承的主要依赖在本文交叉引用。版本以本地资源头、运行时导出、字体名表与子模块标记为依据。机器可读清单列出路径、代表文件 SHA-256 和入口。本文的“无入口”指在仓库的路由、模板、PHP 选模板分支和静态引用中未定位入口。站点运行配置和外部插件渲染本轮未实测。[完整依赖数据](cart-custom-dependencies.json)

## QRccart 加载路径

| 页面 | SSR 与实际加载 |
| --- | --- |
| 商品目录 `GET /cart` | `product` 包含 `topbar-categories`。直接载入分类和主题 CSS、Toastr CSS，以及 `CustomDepot.GG` 配置下的 jquery-confirm JS/CSS。滚动和侧栏来自 QRuser 头尾。弹窗由 `ConfirmGG` 条件控制。目录（`resources/views/cart/qrccart/product.blade.php`） · 分类栏（`resources/views/cart/qrccart/topbar-categories.blade.php`） |
| 商品配置 `GET /cart?action=configureproduct` | `configureproduct` 加载 Bootstrap-select、Ion.RangeSlider 与实际业务脚本 `assets/legacy-default/js/configureproduct.js`。属性联动依赖 jQuery 事件委托、`selectpicker('refresh')`、原生 range 和价格刷新。未定位 `ionRangeSlider()` 初始化。配置页（`resources/views/cart/qrccart/configureproduct.blade.php` L447） · [配置脚本](../../public/themes/cart/qrccart/assets/legacy-default/js/configureproduct.js) |
| 查看购物车与结算 `action=viewcart` | `viewcart` 载入本地 Toastr 和 `assets/js/viewcart.js`。数量、删除、优惠码、配置编辑和结算使用已有 jQuery、表单、模态框与 AJAX。结算摘要 `ordersummary` 可作为片段单独渲染，依赖宿主提供 jQuery/Toastr。完成页不引入独立框架。购物车（`resources/views/cart/qrccart/viewcart.blade.php` L121） · 结算摘要（`resources/views/cart/qrccart/ordersummary.blade.php`） |
| V10 通用、云、DCIM 三个配置模板 | 三套模板均显式引用 `v10/resource/vue.js`、`element.js`、`element.css`、`v10/utils/axios.min.js`、本地 Axios 封装、组件和对应 API/页面 JS。跟踪到模板引用，当前 `ViewCartController` 的分支只选择常规配置模板，未定位三套 V10 模板的生产入口或父模板 include。通用模板（`resources/views/cart/qrccart/configureproduct-v10-common.blade.php` L247） · 云模板（`resources/views/cart/qrccart/configureproduct-v10-cloud.blade.php` L992） · DCIM 模板（`resources/views/cart/qrccart/configureproduct-v10-dcim.blade.php` L464） · [路由动作](../../app/Http/Controllers/Home/ViewCartController.php#L20-L102) |

Blade 购物车整页用 QRuser 传统壳包裹编译后的 Blade 正文，布局解析回到已启用的用户中心主题。QRuser 壳引入 jQuery **3.6.0**、Bootstrap JS **4.5.3**（内置 Popper **1.16.1**）、Bootstrap-select、MetisMenu、SimpleBar、Waves 和 Toastr。登录、支付、配置脚本的现有 XHR 与表单注入依赖 `/browser-csrf.js` 和 CSRF meta。片段渲染由调用页提供同一运行环境。[BladeRenderer](../../app/Services/Theme/BladeRenderer.php) · 布局解析（`app/Compat/Think/View.php`） · QRuser 页头（`resources/views/clientarea/includes/head.blade.php` L166） · [CSRF 支持](../../public/browser-csrf.js)

V10 请求封装需要按当前后端重新接入。运行路由中缺少 `/v10/host/...`、`/cart/v10/...`、`/login/v10/auth` 等调用，旧拦截器还会按响应跳转 `/install` 或 `/login.htm`，与现行会话入口不一致。路由适配见页面/API 对照。[请求拦截器](../../public/themes/cart/qrccart/v10/utils/request.js#L23) · [页面/API 对照](api-page-map.md)

## 购物车第三方版本

| 组件 | 版本与证据 | 路径和使用 |
| --- | --- | --- |
| Bootstrap CSS | **4.5.3**，CSS banner | `qrccart/assets/css/bootstrap.min.css` 随包，无模板调用。当前实际 CSS 由 QRuser 页头加载且字节不同。 |
| Bootstrap-select | **1.14.0-beta**，JS/CSS banner，包内 URL sanitizer 正则注明取自 Angular **7.2.4** | `assets/js/bootstrap-select/` 压缩 JS/CSS 在常规配置页加载。非压缩 JS/CSS、source map、79 个 i18n JS 和 39 个 i18n map 随包。在 i18n 中未定位运行时入口。Angular 代码片段随插件执行。 |
| Ion.RangeSlider | **2.3.1**，CSS/JS banner | `assets/js/ion-rangeslider/` 在配置页引入，当前范围值计算由站内原生 range 逻辑实现。 |
| jquery-confirm | **3.3.4**，CSS/JS banner | `assets/jconfirm/` 仅配置公告时加载。依赖 `$.confirm` 与 jQuery DOM。 |
| Toastr | **2.1.4**，压缩与非压缩运行时 `version` | `assets/js/toastr/build/` 与 `assets/css/toastr.min.css`。`toastr.js`、Karma 配置、图标随包。购物车和外壳可能重复加载同版。 |
| Masonry PACKAGED | **4.2.2**，bundle banner | `assets/js/masonry/masonry.pkgd.min.js` 无应用入口，内置 `EvEmitter`、`get-size`、`desandro-matches-selector`、`fizzy-ui-utils`、`Outlayer` 与 `jquery-bridget`，子模块精确版本未标明。 |
| Vue | **2.6.10**，banner 与 VM `Vue.version`。具备 `Vue.compile` | `v10/resource/vue.js` 为含模板编译器的 UMD，用于 V10 页的 `new Vue` 和 `Vue.prototype.lang`。 |
| Element UI | **2.15.12**，UMD 导出与 VM `version` | `v10/resource/element.js` 绑定 `window.Vue` 并导出 `window.ELEMENT`。同页面引入 `element.css` 与字体，CSS 无独立发行标记。 |
| Element UI 内置模块 | Lodash **4.17.14** 与 core-js **2.6.2** 有内置版本 | 同一 `element.js` 内可辨认 fecha、async-validator、ResizeObserver polyfill、deepmerge、normalize-wheel、定位和节流模块，未证明各发布版本。 |
| Axios | **0.27.2**，banner 与 VM `axios.VERSION` | `v10/utils/axios.min.js` 暴露 `window.axios`，`request.js` 创建站内 `Axios` 实例。 |
| 购物车站内组件 | 无第三方发行号 | `assets/legacy-default/js/configureproduct.js`、`assets/js/viewcart.js` 在使用。另存的 `assets/js/configureproduct.js`、`RangeSlider.js` 无入口。V10 的页面、API、报价格式化、自定义商品组件及语言包由自家模板组合。备用 `v10/cloud_order.js` 与动态写 script 的 `v10/utils/lang.js` 无入口。 |

版本验证对 Vue、Element UI、Axios、Toastr 使用隔离 Node VM 加载本地 UMD，Element UI 提供最小 DOM 对象。购物车所有发布文件仍可按同一 SHA 核对。四份 Bootstrap-select min JS 在 QRccart 与 QRuser 的 `assets/js`、`assets/libs`、`assets/legacy-default/libs` 下字节相同。QRccart 两个 Toastr CSS 和 QRuser libs CSS 字节相同，两处 min JS 也相同。jquery-confirm 的两处 CSS 和两处 JS 分别字节相同。Bootstrap-select（`public/themes/cart/qrccart/assets/js/bootstrap-select/js/bootstrap-select.js`） · [Element UI](../../public/themes/cart/qrccart/v10/resource/element.js) · [Axios 封装](../../public/themes/cart/qrccart/v10/utils/request.js) · [SHA-256 数据](cart-custom-dependencies.json)

## QRuser 定制与静态资源

| 路径 | 版本证据与实际使用 |
| --- | --- |
| `assets/css/bootstrap.min.css` | QRuser 定制 Bootstrap 4 栅格、表单、颜色变量。该 CSS 无精确上游版本证据，壳 JS 才有 4.5.3 banner。 |
| `assets/css/app.min.css` | 已加载的主题样式，含 Select2、SimpleBar、Bootstrap Datepicker/Timepicker、SweetAlert2、Ion.RangeSlider、Summernote、TinyMCE 与 Waves 的选择器覆盖。单靠 CSS 只能证明覆盖关系，发布版本在各对应脚本中核验。 |
| `assets_custom/css/element.qr.css` | 已加载的主题大样式，CSS 中可识别部分腾讯云 Tea 控制台样式和 `react-grid-layout` 选择器，无精确上游发布版本。文件名与 CSS 选择器不代表 Element UI 或 React 独立运行时。 |
| `assets_custom/css/{global,responsive,change.qr,Dark-Theme,round.qr,Nitai.qr}.css` | 站内主题 CSS。普通样式由 QRuser 头部引入，深色、圆角、拟态取决于模板配置。对应选择器依赖现有 SSR DOM。 |
| `assets_custom/login/css/user.css`、`assets_custom/login/js/{common,key}.js` | 登录页样式和 jQuery 交互。CSS 有 `ng-*` 样式类。页面实际操作以 jQuery 为主，没有 AngularJS 独立引用。 |
| `assets_custom/login/css/app.css` | 无入口的拼接文件。明确带 Bootstrap **3.4.1**、normalize.css **3.0.3** 和 TinyUI **1.56.0** banner，另有 glyphicons、zTree、jSlider 和 UI 选择器。 |
| `assets/static/css/bs.css` | 无入口的 Bootstrap **5.0.2**，版本见 CSS banner。 |
| `assets/static/css/menu.css` | 无入口。混合 Element 图标形态及 Cropper.js **1.5.12** 的 CSS 片段，后者有 banner。 |
| `assets/static/css/supporttickets.css` | 工单第一步模板直接引入。其他静态业务 CSS（Personal、dashboard、login、news、pay、service、zjmfcloud）和 `assets/css/error-page.css` 未在当前应用模板找到引入。 |
| `assets/static/js/{naranja,whmcs,jquery.min}.js` | 都无入口。Naranja 暴露 `window.naranja`，另有 `css/naranja.min.css`，无版本标记。WHMCS Six Theme JS 文件头注明 © 2015 WHMCS Limited，无版本标记。旧 jQuery banner 为 **1.11.2**。 |
| `assets/static/js/{app,owl.carousel,divhover}.js` | 无入口的业务脚本，分别使用 `$.AMUI.fullscreen`、自写 jQuery 轮播、`$.fn.num` hover。文件名 `owl.carousel.js` 不具备 Owl Carousel 分发特征。 |
| `assets_custom/js/throttle.js`、`assets_custom/js/animations.js` | 前者随页头加载，给 `data-throttle` 元素绑定事件。后者及配套 CSS 只见演示资产引用，应用模板无入口。`assets_custom/scss/` 是备用样式源文件，无活动编译入口。 |

QRuser 页头（`resources/views/clientarea/includes/head.blade.php`） · 登录模板（`resources/views/clientarea/login.blade.php`） · 第一步工单（`resources/views/clientarea/supporttickets/supporttickets-one.blade.php`） · [QRuser CSS 目录](../../public/themes/clientarea/QRuser/assets/css) · [静态资产目录](../../public/themes/clientarea/QRuser/assets/static)

## 字体、图标与外部资源

- QRuser 壳实际加载 `assets/css/icons.min.css`。字体名表确认 **Font Awesome 5 Pro 5.10.1**，含 Brands、Duotone、Light、Regular、Solid。QRccart 自带的 Regular/Solid 属于 **Font Awesome 5 Free 5.14.0**，同路径名称的 CSS 和字体与 QRuser 不同，未定位购物车采用自带 CSS 的模板。
- Material Design Icons 的两套 CSS 对应 **5.0.45** URL 标记。TTF 字节相同，WOFF/WOFF2 字节不同。字体内部只标 Version 1.0。Boxicons 在 QRuser 与 QRccart 分别标内部字体版本 **1.0** 和 **2.0**，上游发行版本未确认。QRuser 壳另有 `dripicons-v2.*`。字体进入请求取决于页面是否使用字体对应的图标类。
- 本地 Iconfont CSS 三份字节相同，QRuser 实际加载 `assets_custom/fonts/iconfont.css`。EOT、TTF、WOFF、WOFF2 的两主题对应副本相同，版本（上游发行）未知。另有不用的远端 Iconfont 样式指向 `bj.bcebos.com`，与本地图标项目的缓存标记不同。
- V10 的 `element-icons` WOFF、QRuser 用户中心静态 WOFF 与后台发布 WOFF 字节相同，TTF 与后台 TTF 相同。无入口的 QRuser `dashboard.css` 引用不同字节的 IcoMoon `element-icons` TTF/WOFF/SVG。备用 `larcms.otf` 字体名表为 FontFont DIN Regular、FontFont release 15、内部版本 001.000。备用 `assets/fonts/summernote.*` 只有字体元信息，Summernote 发行脚本另有自带字体。
- 购物车使用本地 SVG/PNG 的卡片和操作系统图标。V10 语言声明按 `LanguageCheck.display_flag` 动态选择 CN/HK/US，图标 URL 由操作系统名称或图标字段组装。未定位直接加载第三方 JS/CSS CDN 的购物车模板标签。配置页 CSS 有一条注释中的 `cdn.sul99.cn` 图片 URL。
- QRuser 已加载的 `element.qr.css` 声明 17 条外部图像 URL（`cloudcache.tencentcs.com`、`imgcache.qq.com`、`cdn.panshi.qq.com`）。无应用入口的 `dashboard.css` 另声明 `cloudcache.tencent-cloud.com` 与阿里云 OSS 地址共 5 条，`assets/static/css/iconfont.css` 声明 BCE 的 4 种字体格式。CSS 规则匹配时浏览器才拉对应资源，未测外端可用性。账单码图、商品后台上传的图片、主题配置公告和插件模板仍可由业务数据带入链接，属于运行配置范围。

[版本和字体哈希](cart-custom-dependencies.json) · [QRuser 外链样式](../../public/themes/clientarea/QRuser/assets_custom/css/element.qr.css) · BCE 字体样式（`public/themes/clientarea/QRuser/assets/static/css/iconfont.css`）

## Vue 3 与 React 的迁移条件

| 可复用单元 | Vue 3 | React |
| --- | --- | --- |
| 现有图片、静态图标、设计 token、文案、纯函数 | 可按资产模块移植，独立确认字体和第三方 CSS 的授权。保留 `@font-face` 的相对 URL 与字重。全局 CSS 先最小导入并隔离作用域。 | 同样可复用。用 CSS Modules 或有作用域的样式约束避免全量引入旧 Bootstrap 与新组件包的碰撞。 |
| 现有 QRuser/qrccart SSR/jQuery | 保持外壳与局部 Vue 组件分开接管 DOM。临时桥接 plugin 挂载、数据更新与销毁，并回归 Bootstrap modal、Selectpicker 以及进度范围控件。采用原生组件替换时迁移表单、change 事件、焦点、搜索和联动。 | 可先在独立容器挂载，旧 jQuery 插件需要 refs 与 effect 的双向同步和销毁，长效方案由 React 管理 modal、select、toast 和 range 等状态。 |
| V10 Vue 组件和 Element UI | 业务逻辑可拆出继续使用。模板和实例机制需迁移 `new Vue`、`Vue.prototype`、`destroyed`、插槽与 `v-model`，使用 Vue 3 对应的 UI 组件和事件约定。保留在隔离 Vue 2 页面时需要维持独立入口。 | Vue 2 模板和 Element UI 控件需重写为 React 组件。商品配置、报价 API 调用、请求参数、轮询和支付状态机可抽为框架无关模块，并先验证每个端点的实际路由。 |
| 会话/请求 | 用相同后端 CSRF 和同源策略接管请求。原壳的 XHR 辅助脚本覆盖现有 jQuery 请求，SPA 采用 Fetch 时要显式发送合适的 Token。V10 的本地 Bearer 取法需独立核对。 | 同一约束。单独验证登录、退出、Cookie、联系人权限、结算和支付回显，表单提交与请求库的拦截器都需匹配服务器契约。 |
| 配置与结算 | 继续使用 SKU 限制、数量分段、周期和货币语义。当前 QRccart 提交整车。API 的所选项目按位置传 `pos[]`，存在该参数但无匹配项目时返回 406，刷新后要按当前购物车重新校对选择。 | 同一业务契约。保留请求前状态校验、失败反馈和原有业务码。 |

[配置业务脚本](../../public/themes/cart/qrccart/assets/legacy-default/js/configureproduct.js) · 购物车提交模板（`resources/views/cart/qrccart/viewcart.blade.php`） · [结算选项读取](../../app/Services/Cart/CheckoutCartInput.php#L23) · [V10 组件](../../public/themes/cart/qrccart/v10/components/customGoods/customGoods.js) · [V10 Axios 封装](../../public/themes/cart/qrccart/v10/utils/request.js)
