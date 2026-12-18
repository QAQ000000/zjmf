# 发布前覆盖与回归审计（2026-12-18）

- 仓库：`/www/wwwroot/mf/zjmf-laravel13`，HEAD `53e4f148`；`git rev-parse HEAD origin/master` 均为该提交（`git log origin/master..HEAD` 为 0，未复现任务描述中的“领先 10 个提交”）。`git status` 仅见未跟踪路径（`.agent-teams/`、`docs/release-audit-*.md`、`downloads/`、`output/`），无已跟踪文件修改。
- 审计方式：只读；未改代码、测试、`.env`、数据库结构或数据，未提交。所有命令均在当前检出执行。
- 隔离说明：三个写探针与 `admin-write.cjs`/`client-write.cjs` 走 `tests/E2E/support/application.cjs`，自建随机库 `zjmf_test_*`，连接 `127.0.0.1:15357`（隔离 MySQL 5.7）；PHPUnit 走 `phpunit.xml` 的 SQLite 或 `scripts/test-mysql57.sh` 的隔离库，未连接业务库。

## 1. 结论（明确回答）

**不足以支撑上线。** 现有测试不是“绿”，而是三类独立问题叠在一起：

1. **统一验收入口 `scripts/test-billing-fullstack.cjs --phase 3` 当前必然失败**（至少三处阻断，见 §3.1）。
2. **全量 `tests/Feature` 结果为红**：`Tests: 6565, Assertions: 111058, Errors: 107, Failures: 930, Skipped: 912, Risky: 63`（命令见 §2）。失败大部分是测试自身跨驱动/跨文件状态问题，但其中包含 1 个相对既有查询预算门禁的真实产品侧回归（发票汇总查询数 20 > 预算 19）与 1 个全局常量泄漏。
3. **付款/回调/退款相关测试在最近提交中被删除且未等价替代**（`a186f5b3` 删除 4 个测试套件共 43 个测试、1 个 fixture；主机商品退款与插件复制目前没有正向功能测试）。

基础写接口的“缺省字段不 500”护栏是有效的（三探针 0 个 500、0 条 PHP 运行期告警），后台 13 类 CRUD 也真实通过；但这只证明**不会崩**，不等于付款、下单、退款、开通、续费、升级、工单、权限这些主链路被守住。

## 2. 实际执行的命令与真实计数

### 2.1 写接口探针（真实 PHP + 隔离 MySQL 5.7，输出目录为空）

| 工具 | 命令（前缀 `GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0=/www/wwwroot/mf/zjmf-laravel13 APP_PHP=/www/server/php/84/bin/php`） | 结果 |
| --- | --- | --- |
| 后台写探针 | `node tests/E2E/admin-write-probe.cjs --output /tmp/audit-coverage/admin-probe` | **518 routes, 0 HTTP 500, 0 PHP runtime issues**（`probe.json`: total=518） |
| 前台写探针 | `node tests/E2E/client-write-probe.cjs --output /tmp/audit-coverage/client-probe` | **161 routes, 0 HTTP 500, 0 PHP runtime issues** |
| OpenAPI 写探针 | `node tests/E2E/openapi-write-probe.cjs --output /tmp/audit-coverage/openapi-probe` | **70 routes, 0 HTTP 500, 0 PHP runtime issues** |
| 后台 13 类 CRUD | `node tests/E2E/admin-write.cjs --output /tmp/audit-coverage/admin-write` | **26/26 resources clean, 0 PHP runtime issues**（13 类 CRUD + 13 个只读校验；`result.json`: passed=26, failed=[]） |
| 前台交互写 | `node tests/E2E/client-write.cjs --output /tmp/audit-coverage/client-write` | **23/23 steps clean, 0 PHP runtime issues** |

### 2.2 指定的 7 个核心 PHPUnit 文件

SQLite 默认配置（`vendor/bin/phpunit --colors=never --do-not-cache-result` 后接 7 个文件）：

```
OK (180 tests, 3495 assertions)   Time: 00:30.171, Memory: 81.00 MB
```

隔离 MySQL 5.7（`APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh --filter 'AdminWriteMethodsTest|AdminWriteMissingFieldProbeTest|ClientWriteMissingFieldProbeTest|GatewayConfigurationValidationTest|DriverLifecycleRetirementTest|OptionalHelperDefaultsTest|LegacyHelperBootstrapCompatibilityTest'`）：

```
Tests: 180, Assertions: 3367, Errors: 8, Failures: 10.
```

归因（逐条）：
- 8 个 Error 全部是 `OptionalHelperDefaultsTest.php:27` 的 `sqliteCreateFunction()`（MySQL PDO 没有该 SQLite 方法），属测试只在 SQLite 可跑。
- 10 个 Failure 全部是 `GatewayConfigurationValidationTest.php:18` 的 `assertSame('sqlite', getDriverName())`，属测试写死 SQLite 驱动。
- 该 7 文件在 SQLite 下全绿；在 MySQL 下这 18 条不是产品缺陷，**但说明同一批核心测试无法在两种测试环境同时成立**。

### 2.3 关键业务流程 MySQL 抽样（与上线风险直接相关）

命令：`APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh --filter 'PaidInvoiceFulfillmentTest|RenewalAndCreditRepaymentAccountingTest|UpgradeOrderWriterTransactionTest|CheckoutRetryRedirectTest|HomeWriteValidationRegressionTest|OpenApiInvoiceItemTypeFallbackTest|AdminManualUpstreamCreditTest|AdminUpstreamProductBoundaryTest|RenewalUseCaseCompatibilityTest|UpgradeQuoteCompatibilityTest|ProvisionUsageCallbacksTest|TicketAttachmentWorkflowTest|TicketPageUploadCompatibilityTest|AdminRoleSaveCompatibilityTest|AdminPermissionRuleDiscoveryTest|GatewayCallbackRoutingTest|GatewayPaymentFailureResponseTest|TemplatePaymentWorkflowTest|InvoiceBalanceWorkflowTest|RefundAuditCommandTest|PaidInvoiceEffectRefundTest|InvoicePartialRefundDisplayTest|ClientInvoicePartialRefundViewTest|HostUpstreamDispatchTest|ClientHostDetailsWorkflowTest|AdminSalesObjectScopeTest|UnpaidOrderCancellationPolicyTest|ManualOrderCancellationTest|AdminWriteMissingFieldProbeTest|ClientWriteMissingFieldProbeTest|AdminWriteMethodsTest'`

```
Tests: 603, Assertions: 12977, Failures: 93.
```

93 个 Failure 全部来自 5 个在 MySQL 下断言 `'sqlite'` 的文件：`UpgradeQuoteCompatibilityTest`(28)、`GatewayCallbackRoutingTest`(27)、`TicketAttachmentWorkflowTest`(15)、`TicketPageUploadCompatibilityTest`(13)、`ProvisionUsageCallbacksTest`(10)。其余 25 个套件（含 `PaidInvoiceFulfillmentTest`、`RenewalAndCreditRepaymentAccountingTest`、`InvoiceBalanceWorkflowTest`、`TemplatePaymentWorkflowTest`、`ClientHostDetailsWorkflowTest`、`AdminRoleSaveCompatibilityTest` 等）在这轮 MySQL 运行中通过。

权限/工单补充（SQLite 默认）：`vendor/bin/phpunit tests/Feature/AdminRoleSaveCompatibilityTest.php tests/Feature/AdminRuleAssignmentBoundaryTest.php tests/Feature/AdminPermissionRuleDiscoveryTest.php tests/Feature/AdminPageRoleDeletionTest.php tests/Feature/ContactRoutePermissionsTest.php tests/Feature/AdminTicketUseCasesCompatibilityTest.php tests/Feature/TicketAdminApiAttachmentsCompatibilityTest.php tests/Feature/AdminTicketHostMissingDefaultsTest.php` → **OK (165 tests, 4221 assertions)**。

### 2.4 全量 `tests/Feature`（不通过）

命令：`/www/server/php/84/bin/php -d disable_functions= -d memory_limit=1G vendor/bin/phpunit --colors=never --do-not-cache-result`（未用 `artisan test` 子进程方式）。

```
Time: 22:33.283, Memory: 417.00 MB
ERRORS!
Tests: 6565, Assertions: 111058, Errors: 107, Failures: 930, Skipped: 912, Risky: 63.
```

- 本次**跑完未中断**（无 `Fatal error` / `Premature end of PHP process`），历史文档记录的 4000/6594 处子进程崩溃本次未复现；但 22 分钟、417MB 的代价与 930 个 Failure 使“全量绿”不可用（`memory_limit=1G` 下未出现 OOM）。
- 失败归因分类（按日志统计）：硬编码驱动期望 `-'mysql'`/`+'sqlite'` 551 处；以 `false is identical to '1'` 失败 343 处（典型为 `assertSame('1', getenv('ZJMF_TEST_MYSQL'))` 类门控在 SQLite 下运行）；`SQLSTATE[...]` 86 处；`did not remove its own error/exception handlers` 的 Risky 63 个；其余为测试数据/schema 前置条件（如 `no such table: shd_configuration`）与状态泄漏。
- **状态泄漏实证**：`ClientHostDetailsWorkflowTest` 单独在 SQLite 运行 `OK (85 tests, 3907 assertions)`、在 MySQL 运行 `OK (85 tests, 3907 assertions)`；在全量 SQLite 运行中却以 `HttpResponseException::__construct(): Argument #1 ($response) must be of type Response, array given`（`app/Http/Controllers/Home/DcimController.php:39`）失败。原因是某测试把全局常量 `VIEW_TEMPLATE_RETURN_ARRAY` 置为 `true` 后未隔离；`GatewayConfigurationValidationTest` 也出现同类 `Call to a member function getContent() on array`（`tests/Feature/GatewayConfigurationValidationTest.php:37`），而同 7 文件过滤运行中它全绿。这说明**单文件/过滤运行通过不能代表全量通过**。

## 3. 必须阻断上线的验证缺陷

### 3.1 `--phase 3` 统一入口的三处独立阻断

1. **引用了已删除的测试**：`scripts/test-billing-fullstack.cjs:16` 仍把 `GatewayReceiptAndProductRefundTest` 放入 `mysqlSuites`，而该文件在 `a186f5b3` 已删除；`--filter` 下该名返回 `No tests executed!`，第 72 行 `Required MySQL suite did not execute` 必然断言失败。
2. **发票汇总查询预算回归**：实际按 phase3 的 16 项 `mysqlSuites` 运行得到 `Tests: 216, Assertions: 12913, Failures: 3`，全部是 `AdminInvoiceSummaryQueryBudgetTest`：断言 `20 is equal to 19 or is less than 19`（`tests/Feature/AdminInvoiceSummaryQueryBudgetTest.php:85`）。查询日志多出的是一条 `select exists (... information_schema.tables ... 'driver_lifecycles')`，来源是 `App\Services\System\DriverLifecycle::isRetired()` 在网关列表路径上触发的 `Schema::hasTable`（`app/Services/System/DriverLifecycle.php:20`，调用链 `GatewayDirectory::isRetired` → `PluginModel` 列表 `PluginModel.php:51/59` → `InvoiceSummary::summary` 的 `gateway_list()`，`app/Services/Billing/Admin/InvoiceSummary.php:56`）。该查询由 `772440f3` 引入（`8f274e7e` 时点 `PluginModel` 无 `DriverLifecycle` 引用）；单独复跑该文件稳定 3 failures。**这是产品侧查询预算回归，不是测试环境差异**。
3. **openapi-sweep 路由清单断言过期**：`tests/E2E/openapi-sweep.cjs:42` 断言 `routes.length === 133`，实际 132；`9eeb7a04` 删除了 `routes/openapi.php` 的 `POST invoices/{id}/credit` 但未同步清单/契约。该脚本在契约检查之前就失败，phase3 必需阶段 `openapi-sweep` 必然失败（本审计单独执行确认：`assert.equal` 132 !== 133）。

### 3.2 基础功能验证仍缺失的部分

- 探针只验证“空载荷不 500”，不代表业务成功；`admin-write.cjs` 的 26 项全部是配置类资源（客户组、工单部门、关怀、货币、优惠码、工单状态、预回复分类、资讯分类/文章、销售分组、销售阶梯、服务器组、菜单），不覆盖支付、主机、订单事务。
- 被删的 `GatewayReceiptAndProductRefundTest`（24 个测试）覆盖的正是：网关收款幂等/超额、部分收款、外币换算、回调提交后再确认、商品按日退款、续费独立可退金额、退款失败回滚。现存替代仅覆盖其中一部分（`PaidInvoiceFulfillmentTest`、`RenewalAndCreditRepaymentAccountingTest`、`InvoiceBalanceWorkflowTest`、`TemplatePaymentWorkflowTest`、`AdminManualInvoiceWorkflowTest`、`PaidInvoiceEffectRefundTest`），**没有覆盖**商品退款（`HostBilling::refund()`，`app/Services/Admin/Hosts/HostBilling.php:199`）的正向路径：`tests/Feature` 中只有 `AdminSalesObjectScopeTest.php:77` 的越权拒绝用例与 `AdminOptionalInputRegressionTest` 的缺参用例；E2E 只在 `lifecycle-browser.cjs` 里从后台发票退款到余额，未走 `/admin/clients_services/refund`。
- 被删的 `PluginCopyCompatibilityTest`（8 个测试）覆盖 `POST /admin/pl_copy`（`routes/admin.php:151` → `PluginController::plCopy`，`app/Http/Controllers/Admin/PluginController.php:122-125`）的复制、回滚与失败路径；当前 `grep -rn 'pl_copy' tests/` 无任何测试，只有写探针的空载荷探测。
- 被删的 `EpayCallbackCompatibilityTest`（6 个）与 `WechatPayNotificationTest`（5 个）是已下线网关的测试，删除本身合理；但 `GatewayCallbackRoutingTest`（27 个测试）在任何 MySQL 运行中因 `assertSame('sqlite', getDriverName())` 失败（`tests/Feature/GatewayCallbackRoutingTest.php:24`），导致 MySQL 验收视角下**回调路由覆盖名义存在、实际不运行**。

## 4. 覆盖缺口清单（按业务重要性排序）

路由盘点（`artisan route:list --except-vendor --json`，写方法 POST/PUT/DELETE/PATCH）：总计 **808** 条 = admin 518 + 前台/客户端 204 + openapi 72 + api 14。以下缺口按重要性排序：

| 优先级 | 基础功能 | 现状与证据 | 缺口 |
| --- | --- | --- | --- |
| P0 | 网关回调/收款记账 | 探针只发空载荷；`GatewayCallbackRoutingTest` 在 MySQL 下整体失败；原 24 个收款/退款语义测试被删 | MySQL 验收下没有可运行的回调→记账→履约端到端测试 |
| P0 | 商品退款/退款金额 | 仅 `AdminSalesObjectScopeTest` 授权拒绝 + `AdminOptionalInputRegressionTest` 缺参；`HostBilling::refund()` 无正向测试 | 按日退款、部分退款、退款回滚、续费可退金额独立计算 |
| P0 | 管理员开通/暂停/升级 | `admin/provision/default`、`admin/provision/button`、`admin/provision/custom` 无 `tests/` 引用；`admin/clients_services/upgrade_product`、`upgrade_config` 无引用；仅客户端 `/provision/default` 有测试 | 后台执行模块动作与升级的正面路径 |
| P1 | 后台订单/续费批处理 | 订单创建有 `order-payment-browser` 与 `AdminAddOrderMysqlContractTest`；`clients_services/batchrenew`、`host_batch_renew`、`host_batch_renew_page` 仅 `BatchRenewMysqlCompatibilityTest`、`HomeViewOAuthDefaultsTest` 间接覆盖；`batchrenew` 无专门正向 E2E | 后台批量续费与批量开通的端到端 |
| P1 | 支付发起 | `start_pay`/`/pay` 有 `TemplatePaymentWorkflowTest`、`GatewayPaymentFailureResponseTest`、`checkout-browser`（签名模拟回调）；真实网关调用被禁止验证 | 真实第三方支付不可在本次审计验证（标为未验证） |
| P1 | 工单（后台） | `admin/add_ticket`/`save_ticket`/`reply_ticket`/`delete_ticket` 有测试；`admin/close_ticket`、`admin/merge_ticket` 无引用；`admin-write` 覆盖创建/更新/删除主路径 | 关闭、合并与附件删除的语义断言 |
| P1 | 权限（RBAC） | `AdminRoleSaveCompatibilityTest`、`AdminRuleAssignmentBoundaryTest`、`AdminPermissionRuleDiscoveryTest` 覆盖角色增改、授权边界、越权；165 项通过 | `/admin/authorize` 直接调用、页面级角色迁移的 MySQL 路径仅条件跳过 |
| P2 | 插件复制 | `/admin/pl_copy` 无功能测试，原 8 个测试被删 | 复制失败回滚、目标目录已存在、未授权 |
| P2 | 其他 admin 写接口 | 518 条 admin 写路由中大量无 E2E 正向覆盖（如 `admin/agent/refund`、`admin/agent/resourceticketopen`、`admin/advanced_options/*`、`admin/auth/*` 替代登录等） | 仅有探针“不 500”兜底 |
| P2 | 其他 E2E | `catalog-browser` 由 `scripts/test-catalog-fullstack.cjs` 覆盖；`bots-browser` 由 `scripts/test-bots-fullstack.cjs` 覆盖；`authentication-policy-browser`、`alternative-logins-browser`、`upgrade-promo-browser`、`theme-mode` 等不在 phase3 | 这些场景需单独脚本，不属于 `--phase 3` 门禁 |

补充：OpenAPI 写探针 70 条、路由 72 条（其中 2 条登录跳过）全部不 500；`openapi-sweep` 因 §3.1.3 未进入契约校验，**OpenAPI 的契约级验收本轮未验证**。

## 5. 测试资产健康度

- **被删除测试留下的空洞**：`a186f5b3`（2026-12-18 01:02）删除 4 个套件共 43 个测试：`GatewayReceiptAndProductRefundTest`(24)、`PluginCopyCompatibilityTest`(8)、`EpayCallbackCompatibilityTest`(6)、`WechatPayNotificationTest`(5)，并删除 `tests/Support/GatewayReceiptAndRefundFixture.php`；`tests/` 共减少 1,523 行、新增 124 行。下线 8 个网关使其中 11 个回调测试失去对象属合理，但 24 个收款/退款语义测试与 8 个插件复制测试的对象仍在（`HostBilling::refund`、`/admin/pl_copy`），替代不完整。
- **放宽的断言**：`a186f5b3` 中 `tests/Feature/GatewayConfigurationValidationTest.php` 从 4 个方法/6 个网关/27 处断言缩为 5 个方法/2 个网关/8 处断言，删除了针对配置校验、签名验证、回调及失败路径的多组断言（仅保留缺配置 400、配置原样、错误签名 `sign_fail`、缺字段 `data_fail`、篡改签名失败）；`tests/Feature/PluginBladeThemeTest.php:74` 把 `assertCount(12, $files)` 放宽为 `assertNotEmpty($files)`（原断言见 `a186f5b3^:tests/Feature/PluginBladeThemeTest.php:107`）；`BrowserRequestForgeryTest` 把“真实回调 POST 返回 419/非 419”的断言改为“回调路由在豁免名单/不在名单”的静态断言。
- **skip/risky**：`tests/Feature` 与 `tests/Unit` 共 87 处 `markTestSkipped`，多为 `ZJMF_TEST_MYSQL`/`ZJMF_INSTALL_TEST_MYSQL_SOCKET`/Redis 条件门控；全量 SQLite 一次运行 912 个 skipped。没有 `markTestRisky`/`markTestIncomplete`/`@doesNotPerformAssertions`/`assertTrue(true)`；但全量出现 **63 个 Risky**，原因为 `Test code or tested code did not remove its own error/exception handlers`（如 `DemoDataSeederTest`），`--fail-on-risky` 下等同于失败。
- **跨文件状态泄漏**：`VIEW_TEMPLATE_RETURN_ARRAY` 常量被过早定义为 `true` 后未隔离，导致全量运行中 `ClientHostDetailsWorkflowTest`、`GatewayConfigurationValidationTest` 等以 `getContent() on array` / `HttpResponseException(... array)` 失败，而单文件复跑通过（见 §2.4）；这是测试套件“全量不可信”的直接原因之一，必须修。

## 6. 上线前必测清单（可执行命令）

修复 §3.1 三项后，按以下顺序执行；在修复前，`--phase 3` 不应被视为通过：

```bash
cd /www/wwwroot/mf/zjmf-laravel13
# 0) 阻断项修复验证（见 §3.1：删除/替换 phase3 中的缺失套件、修查询预算或产品侧查询、更新 openapi 清单为 132 并补契约）
# 1) 基础写接口不崩护栏（必须为空输出目录，隔离 MySQL 5.7）
APP_PHP=/www/server/php/84/bin/php node tests/E2E/admin-write-probe.cjs --output output/playwright/admin-probe
APP_PHP=/www/server/php/84/bin/php node tests/E2E/client-write-probe.cjs --output output/playwright/client-probe
APP_PHP=/www/server/php/84/bin/php node tests/E2E/openapi-write-probe.cjs --output output/playwright/openapi-probe
# 2) 13 类 CRUD 与前台写行为
APP_PHP=/www/server/php/84/bin/php node tests/E2E/admin-write.cjs --output output/playwright/admin-write
APP_PHP=/www/server/php/84/bin/php node tests/E2E/client-write.cjs --output output/playwright/client-write
# 3) 核心 PHPUnit（SQLite 下 7 文件应 180 tests / 3495 assertions）
/www/server/php/84/bin/php -d disable_functions= -d memory_limit=1G vendor/bin/phpunit tests/Feature/AdminWriteMethodsTest.php tests/Feature/AdminWriteMissingFieldProbeTest.php tests/Feature/ClientWriteMissingFieldProbeTest.php tests/Feature/GatewayConfigurationValidationTest.php tests/Feature/DriverLifecycleRetirementTest.php tests/Feature/OptionalHelperDefaultsTest.php tests/Feature/LegacyHelperBootstrapCompatibilityTest.php
# 4) MySQL 关键业务回归（含付款/续费/升级/退款/工单/权限；当前需先处理 5 个 sqlite 断言文件）
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh --filter 'PaidInvoiceFulfillmentTest|RenewalAndCreditRepaymentAccountingTest|UpgradeOrderWriterTransactionTest|CheckoutRetryRedirectTest|InvoiceBalanceWorkflowTest|TemplatePaymentWorkflowTest|PaidInvoiceEffectRefundTest|AdminManualInvoiceWorkflowTest|AdminRoleSaveCompatibilityTest|AdminRuleAssignmentBoundaryTest|AdminPermissionRuleDiscoveryTest|AdminTicketUseCasesCompatibilityTest'
# 5) 全量 Feature（按 §2.4 现状仍为红，先修断言/隔离；建议用 --stop-on-error 分批，或提高 memory_limit 到 1G 以上并排除已知环境用例）
/www/server/php/84/bin/php -d disable_functions= -d memory_limit=1536M vendor/bin/phpunit tests/Feature
# 6) 修复后统一验收入口（当前预期失败，见 §3.1）
APP_PHP=/www/server/php/84/bin/php node scripts/test-billing-fullstack.cjs --phase 3 --output output/playwright/phase3-$(date +%Y%m%d)
```

### 环境类失败的正确处理（不要误判为产品缺陷）

- SQLite 下 `BINARY` / `SUBSTRING_INDEX` / `CREATE TRIGGER` / `sqliteCreateFunction` 相关失败，用 `APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh <文件>` 复跑；如 §2.2，`OptionalHelperDefaultsTest` 只在 SQLite 可跑，`GatewayConfigurationValidationTest` 只在 SQLite 可跑。
- 不要靠“单文件全绿”推断全量绿：必须做一次全量单进程运行或对 `VIEW_TEMPLATE_RETURN_ARRAY` 做进程隔离（例如相关测试加 `#[RunTestsInSeparateProcesses]`，或把常量的读取改为请求级状态），并用全量日志复核。

## 7. 未验证项

- 真实第三方支付网关（Alipay/WeChat/其他）的上游请求与回调签名：按硬约束未执行真实支付、未外呼供应商；仅以模拟回调（`checkout-browser.cjs`）与本地签名测试覆盖，标为**未验证**。
- 生产 `APP_ENV=production`、`APP_DEBUG=true` 下的真实运行时行为（本次测试全部在 `APP_ENV=testing` 或隔离 e2e 应用下执行）：**未验证**。
- `scripts/test-billing-fullstack.cjs --phase 3` 的完整执行（含 build/frontend/billing-browser/home-sweep 等阶段）：本次只执行了其中 `mysql-core` 等价过滤、三个探针、`admin-write`、`client-write` 与 `openapi-sweep`；完整入口本身**未执行**，但 §3.1 已给出必然失败的三处阻断。
- 生产定时任务（`zjmf:cron`）、真实发信/短信、真实迁移与生产库数据完整性：按硬约束未执行，**未验证**。
- 浏览器 E2E 中 `checkout-browser`、`lifecycle-browser`、`cart-loop`、`ticket-loop`、`home-sweep`、`admin-sweep`、`order-payment-browser` 等本次未逐一执行：**未验证**（仅在 `scripts/test-billing-fullstack.cjs` 阶段清单中确认其存在与依赖）。
