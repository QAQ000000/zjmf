# 统一 Vue 3 前台：视觉基线与完整页面映射

盘点基线：本地 `0e46ba4`（2026-11-30），只读核对 135 个 Blade 模板：QRuser 126 个、qrccart 9 个。以下为实施设计，不能视为各页面已经完成。`public/themes/clientarea/default/` 已按产品决策删除，本轮不恢复；图片与字体继续从已跟踪的 QRuser / qrccart 资产读取。

## 视觉取值与语义 Token

| 语义 | 现有证据与取值 | Vue 3 统一表达 |
| --- | --- | --- |
| 页面背景 / 面板 | QRuser 背景 `#f8f8fb`；卡片 `#fff`；拟态面板 `linear-gradient(0deg,#fff,#f3f5f8)` | `--color-background`、`--color-surface`、`--surface-gradient` |
| 品牌 / 主次文字 | 主导航与按钮 `#0064ff`；购物车也有 `#0060ff`、`#0e52ff`；主文字 `#495057` / `#374567`，次文字 `#74788d` / `#999` | 统一品牌 `--color-brand`；`--color-text`、`--color-text-secondary`、`--color-text-muted` |
| 圆角层级 | QRuser round 普通控件 6px；Nitai 卡片/下拉/模态 10px；qrccart product 10px；按钮有 4px；状态与头像胶囊/圆形 | `--radius-sm:4px`、`--radius-control:6px`、`--radius-panel:10px`、`--radius-pill:999px` |
| 拟态外阴影 | `8px 8px 20px 0 rgba(55,99,170,.1)`；部分双向 `-8px -8px 20px 0 #fff`，边缘 `2px solid #fff` | `--shadow-raised`、`--shadow-raised-hover`、`--color-edge-highlight` |
| 拟态内阴影 | QRuser 表格 `inset 2px 2px 4px #d1d9e6,inset -2px -2px 4px #f9f9f9` | `--shadow-inset`，用于凹陷搜索/输入和压按态 |
| 顶栏玻璃 | `includes/head` 中 `Xuhua=1`：`backdrop-filter:blur(5px)`、`rgba(248,248,251,.5)`；hover 会退到白色 | `--glass-blur:5px`、`--color-glass-topbar`，固定吸顶且保留底层透过 |
| 认证卡片玻璃 | `LoginCardXuhua=1`：透明 loginDiv/输入 + `blur(5px)`，hover 回白；并非所有安装配置都默认开启 | 按本次需求默认开启轻透明卡片，`--color-glass-auth`、高光边框；不恢复旧暗色皮肤 |
| 导航骨架 | QRuser `navbar-header height:70px`，侧栏宽 250px、top 70px；内容间距 24px 基线、卡片内 24px | `--topbar-height:70px`、`--sidebar-width:250px`、间距 4/8/12/16/20/24/32px |
| 字号 / 字重 | 侧栏 13px；表单/正文 14px；卡片 16px；页头 20px；金额 28px；400/500/600 | `--font-size-xs/sm/base/title/amount` 与权重 Token |
| 状态颜色 | Active/Paid `#3fbf70`；Pending/Unpaid `#fca426`；Suspended `#e31519`；Cancelled `#959799` | success/warning/danger/neutral 语义变量；状态不以颜色作为唯一提示 |
| 动效 | 常见 hover 0.3–0.4s；输入边框/按钮反馈 | 统一 `--duration-fast`、`--duration-normal`；尊重 reduced-motion |

证据：[QRuser 拟态](../../public/themes/clientarea/QRuser/assets_custom/css/Nitai.qr.css)、[圆角](../../public/themes/clientarea/QRuser/assets_custom/css/round.qr.css)、[通用样式与状态](../../public/themes/clientarea/QRuser/assets_custom/css/global.css)、[玻璃配置](../../resources/views/clientarea/includes/head.blade.php)、[购物车拟态](../../public/themes/cart/qrccart/assets/css/custom.css)、[购物车圆角](../../public/themes/cart/qrccart/assets/css/round.qr.css)、[购物车导航](../../public/themes/cart/qrccart/assets/css/topbar.css)、[普通选配](../../public/themes/cart/qrccart/assets/css/configureproduct.css)。颜色集中在 `:root,[data-theme="light"]`，组件中使用变量；只预留 `data-theme` 属性，不添加深色样式。

## 交互与视觉还原原则

- 登录保留左右布局：左侧主题宣传图、右侧手机号/邮箱-ID切换与登录表单。注册与找回密码保留独立表单、邮箱/手机号入口和验证码发送反馈；所有认证页使用相同玻璃卡片基础组件。现有图片 `assets/images/loginleft.png`、`assets_custom/img/new-background.jpg` 可直接复用，不引入来源不明的新图。
- 单一顶栏、单一侧栏、单一购物车状态、单一认证状态，购物与服务页面同级路由。移动端侧栏变抽屉，背景遮罩与 Escape 可关闭；窄屏表格容器横向滚动，配置面板与价格摘要上下排列，不能沿用购物车 `min-width:1240px` 造成整页溢出。
- 商品目录保留一级/二级分组、商品卡片、原价/优惠价/试用与售罄；配置保留左侧选项、右侧摘要与数量/周期/联动字段。普通、cloud、DCIM、通用 V10 选配属于同一个配置路由的不同字段组件，不运行旧 Vue 2 页面。
- 服务列表共享筛选/状态/分页/排序组件，按服务类型投影列；服务详情模块根据后端能力显示按钮，不凭前端产品类型开放权限。续费、升级、取消、改密、重装与资源转移保留后端确认和二次验证。
- 账单、充值、授信共用 PaymentPanel；前端只提交意图，后端重新计价和入账。支付提供 redirect/form/QR/status 类型，不在主 SPA 直接执行任意 `pay_html`。
- 工单与帮助富文本只在明确白名单净化后输出；客户可控文本默认 Vue 插值。附件、下载、PDF、OAuth、noVNC 与外部供应商控制台是受控导航边界，不能把旧 TPL/任意 PHP Hook HTML 当作完整组件。

## 发布和路由约定

前端工程为 `resources/client/`，构建到 `public/client/`，初期路径 `/client/`。它是一个 Vue 应用，首页/商城/购物车共用 Router 与 Pinia。现有根级 SSR 路由、`/openapi`、支付回调、文件接口与后台保持原注册；完成闭环验收后再按显式路由表切换旧入口，不能用全站 catch-all 抢走回调/下载。浏览器刷新由 Laravel 或 Nginx 针对 `/client/*` 返回同一个静态入口；资源路径使用 `/client/assets/`，不会回落到旧 default 主题。

下表逐条覆盖现有 135 个模板。一个模板可落到组件或状态，不强行对应一个页面。表中路由为目标设计，开发与验收状态由阶段记录另行标注。

## 135 个模板逐项映射

| 当前模板（省略 resources/views 与 .blade.php） | 统一 SPA 路由/归属 | Vue 页面/组件 |
| --- | --- | --- |
| `clientarea/404` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/addfunds` | `/client/balance/add` | AddFundsPage / PaymentPanel |
| `clientarea/affiliates` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/affiliates/affbuyrecord` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/affiliates/affiliates` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/affiliates/unaffiliates` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/affiliates/useraffilist` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/affiliates/withdrawrecord` | `/client/affiliates?tab=:tab` | AffiliatePage / Activation / Records / Withdrawal |
| `clientarea/apilog` | `/client/logs?type=apilog` | MessagePage / ActivityLogPage |
| `clientarea/apimanage` | `/client/api` | ApiManagementPage（主账号密钥独立动作） |
| `clientarea/billing` | `/client/billing` | InvoiceDetailPage / InvoiceListPage / CombineInvoice |
| `clientarea/bind` | `/client/auth/bind` | OauthBindPage（服务端回调保留） |
| `clientarea/clientarea` | `/client/dashboard` | DashboardPage / ResourceTable |
| `clientarea/combinebilling` | `/client/billing` | InvoiceDetailPage / InvoiceListPage / CombineInvoice |
| `clientarea/contract` | `/client/contracts?tab=:tab` | ContractPage / HostSelection（PDF/签署端点保留） |
| `clientarea/contracthost` | `/client/contracts?tab=:tab` | ContractPage / HostSelection（PDF/签署端点保留） |
| `clientarea/credit` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/creditdetail` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/details` | `/client/profile /client/contacts` | ProfilePage / ContactsPage |
| `clientarea/downloads` | `/client/downloads?category=:id` | DownloadPage |
| `clientarea/downloadscate` | `/client/downloads?category=:id` | DownloadPage |
| `clientarea/error/alert` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/error/notifications` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/error/page-not-found` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/error/unknown-routepath` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/footer` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/header` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/breadcrumb` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/cancelrequire` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/includes/chart` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/includes/clientarea-list` | `/client/dashboard` | DashboardPage / ResourceTable |
| `clientarea/includes/clientarea` | `/client/dashboard` | DashboardPage / ResourceTable |
| `clientarea/includes/deleteConfirm` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/head` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/markdown` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/menu` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/modal` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/orderflow` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/includes/pageheader` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/pay` | `/client/payment/:invoiceId` | AddFundsPage / PaymentPanel |
| `clientarea/includes/paymodal` | `/client/payment/:invoiceId` | AddFundsPage / PaymentPanel |
| `clientarea/includes/pop` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/renew` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/includes/secondVerify` | `认证及敏感操作页面` | VerificationDialog / CaptchaField |
| `clientarea/includes/side` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/subtop` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/summernote` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/tablefooter` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/tablesearch` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/tablesort` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/tablestyle` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/includes/upgrade` | `/client/services/:id/upgrade` | UpgradePage / UpgradeOptions |
| `clientarea/includes/upgradeoption` | `/client/services/:id/upgrade` | UpgradePage / UpgradeOptions |
| `clientarea/includes/verify-login` | `认证及敏感操作页面` | VerificationDialog / CaptchaField |
| `clientarea/includes/verify` | `认证及敏感操作页面` | VerificationDialog / CaptchaField |
| `clientarea/invoiceaddress` | `/client/invoices?tab=:tab` | TaxInvoicePage / Company / Address / Apply |
| `clientarea/invoiceapply` | `/client/invoices?tab=:tab` | TaxInvoicePage / Company / Address / Apply |
| `clientarea/invoicecompany` | `/client/invoices?tab=:tab` | TaxInvoicePage / Company / Address / Apply |
| `clientarea/invoicelist` | `/client/invoices?tab=:tab` | TaxInvoicePage / Company / Address / Apply |
| `clientarea/knowledgebase` | `/client/help` | KnowledgeListPage / KnowledgeArticlePage |
| `clientarea/knowledgebaselist` | `/client/help` | KnowledgeListPage / KnowledgeArticlePage |
| `clientarea/knowledgebaseview` | `/client/help/:id` | KnowledgeListPage / KnowledgeArticlePage |
| `clientarea/login` | `/client/login` | LoginPage |
| `clientarea/loginaccesstoken` | `/client/auth/access-token` | AccessTokenPage（受控交换/跳转） |
| `clientarea/loginlog` | `/client/logs?type=loginlog` | MessagePage / ActivityLogPage |
| `clientarea/logout` | `POST /v1/session/logout（动作）` | auth store logout |
| `clientarea/maintenance` | `全部页面（布局/组件）` | AppLayout / Feedback / DataTable / NotFoundPage |
| `clientarea/message` | `/client/messages` | MessagePage / ActivityLogPage |
| `clientarea/message/messagetabledata` | `/client/messages` | MessagePage / ActivityLogPage |
| `clientarea/mulitrenew` | `/client/services/renew` | BatchRenewPage |
| `clientarea/news` | `/client/news` | NewsListPage / NewsArticlePage |
| `clientarea/newsview` | `/client/news/:id` | NewsListPage / NewsArticlePage |
| `clientarea/product_divert/pullserver` | `/client/services/transfers?tab=:tab` | ServiceTransferPage / PushForm / AcceptForm |
| `clientarea/product_divert/pushpulllist` | `/client/services/transfers?tab=:tab` | ServiceTransferPage / PushForm / AcceptForm |
| `clientarea/product_divert/pushserver` | `/client/services/transfers?tab=:tab` | ServiceTransferPage / PushForm / AcceptForm |
| `clientarea/pwreset` | `/client/password/reset` | ResetPasswordPage |
| `clientarea/register` | `/client/register` | RegisterPage |
| `clientarea/security` | `/client/security` | SecurityPage |
| `clientarea/service` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_cdn` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_cloud` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_cloud_server` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_domain` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_hosting` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_product` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_server` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_sms` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_soft` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/service_ssl` | `/client/services?type=:type` | ServiceListPage / 类型列投影 |
| `clientarea/servicedetail` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/cdn` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/cloud` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/dedicated` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/general-table-billing` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/general-table-log` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/general` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/hosting` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/nat` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/servicedetail-billing` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/servicedetail-download` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/servicedetail-log` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/software` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/ssl` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/upgrade-configoptions` | `/client/services/:id/upgrade` | UpgradePage / UpgradeOptions |
| `clientarea/servicedetail/upgrade` | `/client/services/:id/upgrade` | UpgradePage / UpgradeOptions |
| `clientarea/servicedetail/zjmfcloud` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/servicedetail/zjmfdcim` | `/client/services/:id?tab=:tab` | ServiceDetailPage / ModulePanel / Billing / Logs / Download / Renew |
| `clientarea/submitticket` | `/client/tickets/new` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/supporttickets` | `/client/tickets` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/supporttickets/supporttickets-confirm` | `/client/tickets/new` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/supporttickets/supporttickets-customfields` | `/client/tickets/new` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/supporttickets/supporttickets-one` | `/client/tickets/new` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/supporttickets/supporttickets-two` | `/client/tickets/new` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `clientarea/systemlog` | `/client/logs?type=systemlog` | MessagePage / ActivityLogPage |
| `clientarea/transaction` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/accounts_record` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/credit_limit` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/credit_record` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/recharge_record` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/refund_record` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/transaction/withdraw_record` | `/client/transactions?type=:type /client/credit` | TransactionPage / CreditPage |
| `clientarea/verified` | `/client/verification?type=:type` | VerificationPage / PersonForm / CompanyForm |
| `clientarea/verifiedenterprises` | `/client/verification?type=:type` | VerificationPage / PersonForm / CompanyForm |
| `clientarea/verifiedpersonal` | `/client/verification?type=:type` | VerificationPage / PersonForm / CompanyForm |
| `clientarea/viewbilling` | `/client/billing/:id` | InvoiceDetailPage / InvoiceListPage / CombineInvoice |
| `clientarea/viewticket` | `/client/tickets/:id` | TicketListPage / TicketCompose / TicketDetailPage / CustomFields |
| `cart/qrccart/complete` | `/client/checkout/complete` | CheckoutCompletePage |
| `cart/qrccart/configureproduct-v10-cloud` | `/client/catalog/:id/configure` | ConfigureProductPage / 配置类型组件 |
| `cart/qrccart/configureproduct-v10-common` | `/client/catalog/:id/configure` | ConfigureProductPage / 配置类型组件 |
| `cart/qrccart/configureproduct-v10-dcim` | `/client/catalog/:id/configure` | ConfigureProductPage / 配置类型组件 |
| `cart/qrccart/configureproduct` | `/client/catalog/:id/configure` | ConfigureProductPage / 配置类型组件 |
| `cart/qrccart/ordersummary` | `/client/cart` | CartPage / OrderSummary |
| `cart/qrccart/product` | `/client/catalog` | CatalogPage / CatalogCategories |
| `cart/qrccart/topbar-categories` | `/client/catalog` | CatalogPage / CatalogCategories |
| `cart/qrccart/viewcart` | `/client/cart` | CartPage / OrderSummary |

## V10 与扩展能力边界

附带 V10 cloud/DCIM/common 模板只是交互参考。现有 41 个 V10 包装调用中 37 个没有专门注册的后端路由，不能通过复制其旧 Axios 调用声称可用。目标方案从成熟 `Cart/ConfigOptions/Dcim/DcimCloud` 能力输出统一配置 schema、linked choices 与服务端报价；不适用的字段不伪造，供应商不可用时显示真实业务错误。[V10 对照](../frontend-inventory/v10-api-compatibility.csv)。

当前 `/apps`、`/appincome`、`/apptransaction`、`/applog` 缺少 Developer 控制器与视图，不属于这 135 个可交付模板。新前台不设置能点击但只展示占位页的此类入口。PHP 插件 Hook 不能在静态前端执行；需逐插件转成结构化 slot 或保留单独受控集成页。

## 验收检查点

桌面 1440px 与移动 390px：认证玻璃卡片、固定玻璃顶栏滚动透视、6/10px圆角层级、卡片拟态高光/阴影、菜单抽屉、键盘焦点、商品配置联动/数量/报价失效、过期购物车选中位置、后端权限403与业务400/406、富文本XSS、支付回跳/轮询、noVNC和文件下载。每个业务闭环应有前端测试、对应 Laravel Feature 测试与真实浏览器验收；没有联调供应商的路径明确标为未验证，不以静态截图代替真实下单/支付证据。
