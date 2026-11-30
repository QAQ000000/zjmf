# 统一 Vue 用户中心与购物车验收记录

2026-12-01。实施基线为本地 `master` 的 `0e46ba4`，方案提交为 `cf58d69`。本轮按用户确认，仅使用当前仓库已有业务能力，不补造缺失的 V10 专用接口。源码版本由静态包 `public/client/release.json` 的 `revision` 字段精确记录。

**验收口径补充：本文记录功能、权限、构建和基本浏览器运行验证，没有证明旧版视觉/交互等价。** 后续 [五维还原审计](audit-summary.md) 已确认布局、排版、操作步骤和浮层有明显差异；原有测试计数仍有效，UI还原状态应以新审计为准。

## 交付范围

一个 Vue 3 + TypeScript + Vite 应用、一个 Router、一份 Pinia 登录与购物车状态；统一 `/client/` 入口，同源 `/v1/client/*` 使用 JWT Bearer。浅色语义 Token 保留 QRuser / qrccart 的 6px / 10px 圆角、柔和拟态阴影、5px 玻璃模糊、70px 顶栏与 250px 侧栏，未编写深色皮肤。

实现的业务包括认证与二次验证、商品目录/选配/报价/购物车/下单/支付、仪表盘、服务列表及管理、续费/升降级/取消、DCIM 控制与重装生命周期、云主机五个固定面板、SSL、账单与交易/充值/授信/发票/合同、工单、实名/账号安全/联系人、推广/消息/日志、帮助/公告/下载。细分类型、上游和插件要求以 [就绪核对](readiness.md) 与 [模块边界](module-boundaries.md) 为准。

主要修改位置：

| 位置 | 职责 |
| --- | --- |
| `resources/client/` | 统一 Vue 工程、47 个页面组件、公共控件、Token、请求与状态封装、锁定依赖、单元及浏览器测试、发布/回退工具 |
| `app/Http/Controllers/Client/`、`app/Services/Client/` | 原生 JSON 投影与成熟业务流程适配；显式字段、归属、联系人权限和资源校验 |
| `routes/client*.php`、`bootstrap/app.php` | API 同源/Bearer 边界、静态 history 入口；原 SSR/API/后台入口继续保留 |
| `app/Http/Middleware/Client*`、`SameOriginClientRequest`、`ValidatesClientContact` | 复用现有令牌与状态检查，额外拒绝已停用/失效联系人，阻止 Cookie 身份回退和跨域调用 |
| Home Contacts/Oauth、OpenApi Host/Login、Logic Dcim/DcimCloud/Download | 修正本轮实际闭环暴露的空权限撤销、回调边界、参数/空值及返回类型问题；提取云面板 JSON，保留旧渲染边界 |
| `tests/Feature/Client*`、`tests/Frontend/` | SQLite / 供应商替身集成回归、权限及越权负对照、查询预算、旧路由对照、适配已退役 default 主题的前端测试入口 |
| `public/client/` | 可直接部署的静态入口、哈希资源、构建 manifest 与文件 SHA-256 清单；不需要线上 Node 服务 |

## 最终验证

PHP 使用 www 用户，临时 PHPRC 关闭 CLI OPcache/JIT，`memory_limit=512M`。没有修改 FPM INI、`.env` 或 `.env.example`。

| 检查 | 结果 |
| --- | --- |
| 改造前全量 `php artisan test` | 2,522 passed / 24 skipped，45,758 assertions；469.97 秒 |
| 最终全量 `php artisan test` | **2,636 passed / 24 skipped**，**54,566 assertions**；**0 Errors / 0 Failures / 0 Risky**；466.25 秒 |
| Vue / API 客户端 / 控件 / 发布工具回归 | **21 个文件、130 项通过**，0 failed |
| 现有前端/后台 Node 回归 | **31 项通过**，0 failed / 0 skipped |
| TypeScript 与生产构建 | `npm run build` 通过；入口 JS 142.95 kB / **54.05 kB gzip**，业务路由按需加载 |
| Playwright | **111 项桌面/移动检查通过**；1440×1000 与 390×844；47 个模块页面状态；无 JS 异常及整页横向溢出 |
| 路由清单 | **1,916 条**：原有 1,664 + 客户端 API 251 + SPA history 入口 1 |
| 原路由逐项对照 | 原有 1,664 条的 HTTP 方法、控制器动作、中间件 **0 差异** |
| 静态发布后入口复核 | `ClientSpaRouteBoundaryTest` 再跑 **3 项通过、6,003 条断言**；history 路由返回实际入口，缺失资产仍 404 |
| 静态文件完整性 | **116 个构建文件**在 dist 与 public/client 的 SHA-256 全部一致；另附 release.json，共 **117 个文件**均对 www 可读 |
| Git 范围 | 未提交原有 chmod 差异、主题杂项、环境配置、插件 SDK、node_modules、临时日志或截图；未推送远端 |

浏览器使用真实构建及仓库图片，API 为隔离夹具；真实 Laravel 接口由 Feature 测试验证，两者证据不能混同。浏览器闭环包括游客选购→登录保留购物车→显式选中位置结算→隔离支付文档→余额完成，以及云主机快照恢复、规则读取、ISO 挂载与 NAT 表单提交。恢复与删除均要求用户确认。

新增负对照还覆盖：伪造 uid、过期/停用联系人、他人主机/账单/工单/附件、空或过期购物车选择、OAuth 一次性与浏览器绑定、供应商返回后所有权变化、固定云资源 ID、XSS 与支付文档隔离。仅有 orders 权限的联系人下单后进入订单结果；没有在线网关时仍可按系统及客户开关使用信用额。跨主机/跨身份的旧异步响应不会清除新身份或覆盖当前重装选项。

## 24 项跳过的准确原因

这些是改造前即存在、必须显式提供隔离服务才会执行的环境测试。本轮未把测试连接指向业务 MySQL 或共享 Redis。

| 测试类 | 跳过数 | 未提供的显式开关 |
| --- | ---: | --- |
| `AdminCacheIsolationTest` | 1 | `ZJMF_TEST_REDIS_SERVER`，需 disposable Redis 与 phpredis |
| `AdminManualInvoiceMysqlConcurrencyTest` | 7 | `ZJMF_BILLING_TEST_MYSQL_SOCKET` |
| `AffiliateCommissionMysqlConcurrencyTest` | 3 | `ZJMF_AFFILIATE_TEST_MYSQL_SOCKET` |
| `CheckoutOrderMysqlConcurrencyTest` | 4 | `ZJMF_CHECKOUT_TEST_MYSQL_SOCKET` |
| `DatabaseBackupMysqlRecoveryTest` | 1 | `ZJMF_INSTALL_TEST_MYSQL_SOCKET` |
| `DcimAddOnMysqlConcurrencyTest` | 7 | `ZJMF_DCIM_ADD_ON_TEST_MYSQL_SOCKET` |
| `InstallAndUpgradePolicyTest` | 1 | `ZJMF_INSTALL_TEST_MYSQL_SOCKET` |
| 合计 | **24** | 未增加跳过或删除原测试语义 |

其余缓存隔离、原生通知队列、联系人权限、库存/余额/优惠码事务及既有主题回归由全量套件实际执行。没有执行真实供应商资源变更、CA 签发、支付/实名/OAuth 外部验收，也不把替身结果表述为生产验收完成。

## 当前边界与发布

原根级 SSR/Blade/TPL 入口仍在，不自动切流或删除旧主题资产。未知 server 插件的脚本型自定义页面只提供净化后的隔离只读预览；仓库明确存在的 DcimCloud 五个面板已独立改为 JSON/Vue。旧上游未部署同一 JSON 适配时明确返回不可用。未交付的 V10 专用实现、收费 ProductDivert 插件、Developer 页面不伪造功能。

部署、静态包备份和回退方法见 [部署说明](deployment.md)。`storage/`、`bootstrap/cache/` 和 PHPUnit 缓存保持 `www:www` 可写；新源码及静态资产对 www 可读。

源码提交为 `6d16d81`（完整 revision `6d16d81c11e5823098c4330b4014aecc42ef5463`），静态包 `release.json` 绑定同一版本。静态产物与本记录的发布核对结果单独提交，未推送远端。
