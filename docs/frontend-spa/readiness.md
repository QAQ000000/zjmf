# 统一前台业务还原就绪核对

2026-11-30，基于当前工作树与原 `QRuser` / `qrccart` 的源码对照。此文是功能覆盖核对，不是生产供应商和支付验收；全文“已有”指仓库有真实调用路径，不代表当前站点已安装或配置相应供应商。V10 只以本仓库真实可调用能力为范围，不要求实现旧包装器所引用的未交付供应商 API。

2026-12-01补充：本文的能力覆盖不等于旧主题外观和操作组织已还原。页面布局、排版、弹窗及层级的当前差异见 [五维审计](audit-summary.md)，后续需要另做同数据的视觉与交互对照验收。

## 已实现的统一能力

单工程 `resources/client` 使用 Vue 3、TypeScript、Vue Router、Pinia 与 Vite；同源 `/client/` 入口及 `/v1/client` API。现有 Blade/TPL 与 `/v1`、`/openapi` 保留作兼容和对照，不宣称已可以删除。主要模块已有实际页面、请求与错误/权限状态：

| 模块 | 当前交付路径 | 核对边界 |
| --- | --- | --- |
| 登录/注册/找回/验证码/联系人登录/OAuth | `pages/auth/*`、`Client/AuthController`、`OAuthFlow` | JWT Bearer、同源、停用联系人拒绝、一次性验证；OAuth provider 用旧 SDK 隔离边界，未安装的 provider 显示不可用，外部回调用替身验证 |
| 商品/配置/报价/购物车/结算/付款 | `pages/commerce/*`、`CommerceController` | 已有配置项与实时后端报价、显式选择与购物车快照检查；支付文档隔离 iframe，入账仍由后端验证 |
| 仪表盘、服务列表与普通详情 | `DashboardPage`、`ServiceListPage`、`ServiceDetailPage` | 摘要按联系人权限裁剪；数组字段、连接信息、配置选项、自定义字段、备注、自动续费和用户分类 |
| 续费/批量续费/升降级/取消 | `pages/services/{Renew,BatchRenew,Upgrade,Cancel}Page` | 现有后端订单规则保留；写入要求 orders，不以 manageproducts 替代 |
| 模块控制、VNC、图表、重装/改密 | `ServiceDetailPage`、`ServiceOperationPage`、`ServiceChartsPage` | 按模块能力显示；管理操作 manageproducts；控制台使用服务器返回的实际地址；图表遵循现有模块类型及专用 DCIM 端口数据 |
| 账单/交易/充值/授信/合同/税务发票 | `pages/finance/*` | 独立 invoice / voucher ID；原计价、抵扣、签字和 PDF 流程；真实网关/签章仍需配置验收 |
| 工单、资料、联系人、安全、推广、消息/日志、公开内容/下载 | `pages/support/*`、`pages/account/*`、`pages/content/*` | 服务端所有权与联系人门禁；工单内部 ID/附件收据；敏感 API 密钥独立显式获取；富文本净化与 Bearer 文件流 |

## 本轮源码核对暴露的服务类型差异

下表记录本轮逐项对照与实现结果；供应商和未知插件的边界另列于后文。

| 能力 | QRuser / 成熟后端证据 | 统一 SPA 状态与处理 |
| --- | --- | --- |
| NAT 远程地址与建站解析 | [nat 模板](../../resources/views/clientarea/servicedetail/nat.blade.php)、`ClientHostModuleDetails::activeLocal`、`OpenApi/HostController::module?nat=1` 返回 `dcimcloud.nat_acl/nat_web` | 已补齐原生 `/hosts/{id}/nat` 结构化只读投影及详情按需加载、复制；供应商文本按文本转义，不插入 HTML |
| DCIM 流量包购买/使用记录 | QRuser `servicedetail.js::orderFlow`；`Home/HostController::getFlowpacket`、`getHeader`、`DcimAddOnOrders::buyFlowPacket`；`hosts/{id}/module/flow_packet_buy` | 已补齐 `/hosts/{id}/addons` 与流量包、重装次数下单；展示后端套餐/价格/剩余额度并按 invoices 权限进入支付或订单结果 |
| 重装次数、付费购买及状态 | QRuser `servicedetail.js::buyReinstallTimes`；`Home/DcimController::checkReinstall/getReinstallStatus`、`HostReinstallState`、`DcimAddOnOrders::buyReinstallTimes` | 已在增值页展示已用/上限与付费购买，新增实际模块重装进度、取消/继续；订单创建与账单支付状态分别处理 |
| SSL 详情、CSR、DCV、签发和下载 | [SSL 模板](../../resources/views/clientarea/servicedetail/ssl.blade.php)；`Home/ProvisionController::sslCertCustomButton/sslCertDown`；`certssl_orderinfo/certssl_download` | 已补齐 `/hosts/{id}/ssl`、CSR、DCV、签发及 Bearer 文件下载；仅允许原模板真实方法，订单 ID 与归属由服务端确认；实际交付依赖已安装证书模块 |
| 厂商自定义字段与面板地址 | [zjmfcloud 模板](../../resources/views/clientarea/servicedetail/zjmfcloud.blade.php)、`ClientHostDetails::customFields` | 通用字段已作为文本展示。原模板额外的面板 URL、密码显隐与复制可在已交付字段上补交互；不得把字段 HTML 原样插入主 DOM |
| 专用 DCIM 流量图 | `Dcim::detail/traffic`、`DedicatedChartsController` | 已使用交换机端口+实际时间范围；不同于 `ClientHostCharts`，不能捏造 `flow` 类型接入普通图表 |
| 服务独立账务记录 | `OpenApi/HostController::getBillLog`、旧 `servicedetail/*billing*` | 已补齐 `/hosts/{id}/billing` 与服务账务页面；原生 SQL 批量合并账户流水与余额记录，同时约束 host、invoice、invoice_items、account/credit 的 uid，products + invoices 双门禁 |
| DCIM 高级重装分区参数/进度/中止 | `zjmfdcim.blade.php` 的 disk、part_type、action、mcon 控件；`Home/DcimController::{getReinstallStatus,cancelReinstall,unsuspendReload}` | 已补齐专用 DCIM 的 part_type/disk/action/mcon/check_disk_size、真实状态及有界轮询（3 秒 × 100 次）、确认后取消/继续；管理写操作保留 manageproducts、配置的重装二次验证与实名限制，锁定主机绑定。供应商 disk_part 没有仓库内固定字段定义，继续操作保留其原始 JSON/标量形状并显式确认，不捏造分区 schema |

## 必须保留的模块边界

`DcimCloud::moduleClientArea()` 当前可公开 `snapshot`、`security_groups`、`setting`、`nat_acl`、`nat_web`。对应读取与写入逻辑确实存在于 `app/Services/Logic/DcimCloud.php`，但旧展示还依赖 `moduleClientAreaDetail()` 指向的 `public/vendor/dcimcloud/` 模板；BMS 的对应目录是 `public/vendor/dcim/`。**当前仓库和工作树均没有这两个目录**，相关分支在找不到模板时返回空 HTML。因此这组属于“已有业务 Service、缺少本地旧 UI 分发资源”的能力，不能说旧展示已完整运行，也不能按不存在的 V10 包装路由直接接入。`public/plugins/servers/nokvm/templates/` 中虽然有 snapshot/NAT 模板，它们属于另一个 server 插件，不能混同为 DcimCloud 分发资源。普通 provision 模块可返回自己随包交付的 `ClientAreaOutput` 模板，应按真实已安装模块判断。

旧模板会执行脚本、调用 `MODULE_CUSTOM_API`，供应商链还带 `now_jwt` 和上游快照语义。将其直接 `v-html` 或 iframe 加 `allow-scripts allow-same-origin` 都不能作为安全迁移方案。新的 `ModulePanelController` 只接受当前主机明确发布的 `type=custom` capability key，校验前后所有权，返回经服务端白名单清理的只读文档。`ModulePanel` 去除脚本、表单、嵌套框架、外部资源、事件属性及 Bearer/JWT 字面值，并设置 `default-src 'none'`。前端用无额外权限的 sandbox 文档展示。

该只读边界继续适用于未适配的任意 server 插件 HTML。仓库内置 **DcimCloud 的五个固定面板已单独接入原生 JSON 与 Vue**：`/hosts/{id}/cloud/{section}`（snapshot/security_groups/setting/nat_acl/nat_web）、安全组规则读取和固定动作白名单，覆盖快照/备份创建恢复删除、安全组及规则、ISO 挂载与启动项、NAT/共享建站。新服务复用 `DcimCloud::moduleClientAreaData()`（从旧渲染提取结构化变量）及成熟写方法；旧 `moduleClientAreaDetail()` HTML 与 snapshot v10 的输出字段/100条页长保留。读取只公开固定业务字段，私有 user_id/node_id/密码/JWT 不进入 JSON；写入前验证本机磁盘/快照/安全组/规则/ISO/NAT 资源 ID，保留主机 Active/所有权/绑定快照检查和 manageproducts 门槛。

上游通过既有 `HostDriverDispatcher`/供应商 Bearer 请求同一原生 `/v1/client/hosts/{remote_id}/cloud/*` 契约，每一跳重新验证归属；旧上游若未部署该 JSON 接口会明确返回不可用，原有旧 HTML/`provision/custom` 入口继续保留。不会把旧供应商 HTML 解析成可写接口，也不会新增任意方法代理。BMS 专属外部分发模板与其他插件未知交互仍是剩余兼容边界，不能在验收中写成所有第三方模板均已迁移。

## 当前不可直接当作可用业务的部分

- 老 V10 请求包装器中的 `/v10/host/*`、`/cart/v10/*`、`/login/v10/auth` 等大量路径仍没有本仓库专用处理器；不为凑页面调用不存在的 API，详细见 [原盘点](../frontend-inventory/v10-api-compatibility.csv)。
- ProductDivert 收费转移属于独立扩展。本轮核心转移使用已存在的 `transfer` 数据和原业务约束；未安装收费插件不伪造收费流程。
- `/apps`、`/appincome`、`/apptransaction`、`/applog` 所需 Developer 控制器及视图缺失，与本轮模板框架选择无关。
- 真实站点是否安装/启用了 cloud/DCIM、SSL、OAuth、网关和实名供应商，本轮不查询业务密钥或向外部服务写入。源码可调用、替身回归通过与生产供应商验收是三个不同结论。

## 验收口径

核心页面闭环、API 负对照、构建与浏览器检查按本轮记录交付。旧主题不得仅因新增 SPA 就删除：至少要完成本文的服务类型差异、已安装模块动作、真实支付/OAuth/实名供应商及旧链接回跳验收，才可把相应页面从兼容边界移除。每项未验收能力在最终交付中明确列出，避免把“统一 SPA 可运行”写成“所有模板与第三方模块均已等价替换”。
