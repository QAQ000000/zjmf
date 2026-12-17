# 后台写接口探针 / admin-write / PHPUnit 回归验证（2026-12-17）

任务：t4 [verify]。仓库 `/www/wwwroot/mf/zjmf-laravel13`，基线 HEAD `04eddf9e`（本轮改动均未提交）。
依赖：t1 分类（44 条 500）、t2 缺键守卫修复、t3 admin-write CRUD 扩展。

## 1. 全量探针

命令：

```bash
export PATH=/www/server/nodejs/v24.16.0/bin:$PATH
export PLAYWRIGHT_CHROMIUM_EXECUTABLE=/opt/google/chrome/chrome
export APP_PHP=/www/server/php/84/bin/php
export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0=/www/wwwroot/mf/zjmf-laravel13
rm -rf /tmp/zjmf-probe-verify && mkdir -p /tmp/zjmf-probe-verify
node tests/E2E/admin-write-probe.cjs --output /tmp/zjmf-probe-verify
```

结果（`/tmp/zjmf-probe-verify/probe.json`）：

- `admin write probe: 518 routes, 0 HTTP 500, 0 PHP runtime issues`，退出码 0。
- HTTP 状态分布：`200 → 511`、`201 → 1`、`400 → 1`、`422 → 2`、`404 → 3`，无 5xx。
- `runtime_issues: []`（`storage/logs/laravel.log`、`server.log`、`worker.log` 均无 ERROR/WARNING/PHP Warning）。
- 独立复核：`grep -c 'Undefined array key' /tmp/zjmf-probe-verify/server.log` = 0，`grep -c ' 500 '` = 0。

44 条旧 500 的逐条比对（旧基线 `/tmp/zjmf-probe-full2/probe.json` 对照 `/tmp/admin-write-triage/classification.json`）：

- 44/44 路由全部由 `500 → 200`，无遗漏、无新增 500。
- A 类 36 条、B 类 2 条、C 类 6 条全部落到 200（C 类为 `exit("fail")` 的机器回调契约，正常）。

非 2xx 的 6 条与基线完全一致，不是本轮引入：

| 路由 | 本次 | 基线 |
| --- | --- | --- |
| PUT /admin/accounts/1 | 400（更新失败） | 400 |
| PUT /admin/bots/templates/1 | 422 | 422 |
| POST /admin/bots/templates/1/preview | 422 | 422 |
| POST /admin/dcim/download | 404 | 404 |
| POST /admin/me/oauth/1 | 404 | 404 |
| DELETE /admin/me/oauth/1 | 404 | 404 |

结论：探针剩余 500 为 0，低于验收线（只允许 D 类已知项），且无 PHP 运行期 warning/error。

## 2. admin-write E2E

命令：

```bash
rm -rf /tmp/zjmf-admin-write-verify && mkdir -p /tmp/zjmf-admin-write-verify
node tests/E2E/admin-write.cjs --output /tmp/zjmf-admin-write-verify
```

结果：`admin write crud: 26/26 resources clean, 0 PHP runtime issues`，退出码 0。

`/tmp/zjmf-admin-write-verify/result.json`：`status: Pass`、`resources: 26`、`passed: 26`、`failed: []`、`runtime_issue_count: 0`、`real_login/real_backend/real_mysql: true`（MySQL 5.7.44 隔离库 + 真实后台登录会话）。

组成核对：

- 13 条完整 CRUD（每条约 9 步：beforeList → create → createdList → read → update → afterUpdate → updatedList → remove → removedList）：client_group、ticket_department、client_care、currency、promo_code、**ticket_status、ticket_prereply_category、news_category、news_article、sale_ladder、sale_group、server_group**、menu。
- 13 条只读检查：cancel_request/cancellist、cancel_request/list、community/configLang、community/clientConfigLang、certifi_alipay_detail、certifi_alipay_biz_code、certifi_three_type、ticket_prereply_list、add_ticket_prereply_category/page、add_ticket_prereply/page、get_ticket_deliver、provision/list、provision/metadata。
- 新增 7 个资源由 `tests/E2E/support/admin-write-contract.cjs` 的 `roundTrip` 断言真实写入：create 后列表用 marker 命中唯一行、`assertFields` 比对 created 字段、read 回读、update 后 `assertFields` 比对 updated 字段、updatedList 行身份不变、delete 后行消失；sale_group 额外断言 `pids` 由 `[9001] → [9002]`，news_article 断言 content 变更，server_group 断言 mode 由 1 → 2。抽查 `crud.json` 中 sale_ladder：`turnover 5000 → 6000`、`bates 12.00 → 15.50`、`is_flag 1 → 0` 均在同一 id 行上回读确认。

## 3. PHPUnit 相关套件

### 3.1 指定 6 个文件（SQLite）

```bash
/www/server/php/84/bin/php -d memory_limit=1G vendor/bin/phpunit --colors=never --do-not-cache-result \
  tests/Feature/AdminWriteMissingFieldProbeTest.php tests/Feature/AdminWriteMethodsTest.php \
  tests/Feature/AdminWriteConsistencyTest.php tests/Feature/AdminSaveMissingFieldCompatibilityTest.php \
  tests/Feature/AdminTicketUseCasesCompatibilityTest.php tests/Feature/CustomfieldsOptionalInputCompatibilityTest.php
```

结果：`OK (158 tests, 3127 assertions)`，退出码 0。
`AdminWriteMissingFieldProbeTest` 单独计数为 `63 tests, 2341 assertions`（A 类 36 + B 类 2 + 10 例设置保存 + 6 例 async 子进程 + 既有用例）。

### 3.2 必须保持绿的既有套件

```bash
/www/server/php/84/bin/php -d memory_limit=1G vendor/bin/phpunit --colors=never --do-not-cache-result \
  tests/Feature/ContractSettingsCompatibilityTest.php tests/Feature/LegacyOptionalFileCleanupCompatibilityTest.php \
  tests/Feature/AdminConfigurationMissingDefaultsTest.php tests/Feature/DcimCreationBindingTest.php \
  tests/Feature/ActiveHostConfigurationSaveTest.php tests/Feature/AdminPromotionSettingsContractTest.php \
  tests/Feature/AdminRouteCompatibilityTest.php
```

结果：`OK (236 tests, 2725 assertions)`，退出码 0。t1 列出的 8 个必绿套件（含 AdminOptionalInputRegressionTest 之外的 7 个）全部通过。

### 3.3 AdminOptionalInputRegressionTest（MySQL 5.7 与 SQLite）

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh tests/Feature/AdminOptionalInputRegressionTest.php
```

本次改动后的结果：`Tests: 37, Assertions: 806, Errors: 1, Failures: 1`。

- Error：`test_saving_a_template_rolls_back_when_a_language_insert_fails` —— 用例用 SQLite 的 `CREATE TRIGGER ... WHEN ... BEGIN SELECT RAISE(ABORT, ...)` 语法，MySQL 直接报 1064。测试自身不可移植，非产品代码问题。
- Failure：`test_balance_page_preserves_amounts_and_rejects_a_different_invoice_owner` —— MySQL 下 `subtotal` 返回字符串 `'42.34'`，`assertJsonPath` 是严格比较 `42.34`。同为驱动差异。

基线归因（在 HEAD `04eddf9e` 的独立 worktree 中复跑同一命令，未带任何本轮改动）：

| 环境 | HEAD 基线 | 本次改动 |
| --- | --- | --- |
| MySQL 5.7（scripts/test-mysql57.sh） | `37 tests, 806 assertions, Errors: 1, Failures: 1`，同样这 2 例 | 同上，完全一致 |
| SQLite（phpunit 默认） | `37 tests, 806 assertions, Errors: 2`（credit_limit 的 2 例 BINARY 语法） | 同上，完全一致 |

结论：该文件的失败集合与数量在基线与改动后逐例相同，均为既有环境/测试可移植性问题，与本轮改动无关；任务描述中提到的 credit_limit 两例在 SQLite 下确实失败，在 MySQL 5.7 下通过。

### 3.4 全量 Feature 套件（参考，非门禁）

`vendor/bin/phpunit tests/Feature` 全量运行在 `Tests\Feature\GatewayConfigurationValidationTest::test_callbacks_reject_a_signature_created_without_a_merchant_secret@Xunhupay Alipay` 处 `Fatal error: Premature end of PHP process`（PHP 子进程崩溃，套件中断于 ~4000/6594）。该崩溃在 HEAD `04eddf9e` 的独立 worktree 中复跑同一文件同样复现（`EEEE...Fatal error: Premature end of PHP process`），属既有问题，与本轮改动无关，建议单独立项处理，不影响本任务的验收项。

## 4. 改动审查

### 4.1 范围

本轮相关改动（`git status --porcelain`，均未提交）：

- 后端 27 个文件：`app/Http/Controllers/Admin/*Controller.php`（ClientGroup、ClientsServices、ConfigCertifi、ConfigServers、Contract、DcimCloud、EmailTemplate、KnowledgeBase、Public）、`app/Services/**`（AdminMessageDelivery、AffiliateSettings×2、HostUpdate、SalesProductGroups、InvoiceStatusTransitions、ClientCancellation、BandwidthPackages、ClientFiles、FileUploads、ProductFiles、ProductLifecycle、ServerGroups、AffiliateLadderSettings、ClientSettings、LocalSupportSettings、MailSettings、NavigationSettings）。
- 测试 3 项：`tests/E2E/admin-write.cjs`、`tests/Feature/AdminWriteMissingFieldProbeTest.php`、新增 `tests/Fixtures/admin_write_missing_async.php`。
- 文档：`docs/admin-write-probe-triage-20261217.md`（t1 产出）、本文件。

逐文件 `php -l`：36 个仍存在的改动 PHP 文件全部 `No syntax errors`。

### 4.2 未误改 / 未放宽断言

- `git diff tests/` 中**唯一被删除的行**是 `admin-write.cjs` 顶部注释（`Six backend CRUD contracts` → `Thirteen`）；没有任何被删除的断言、没有 `skip`/`@group` 新增、没有把 `assert` 换成非断言。
- 新增断言均为强化：设置保存的 10 例额外断言 `configuration` 表在缺必填键时**逐字节不变**（`assertSame($before, ...)`）；async 6 例用子进程断言真实输出严格等于 `fail` 且 stderr 为空；A/B 类 38 例断言业务码且不得为 500。
- `tests/E2E/admin-write.cjs` 只新增 7 个资源定义与 `verifyRead` 钩子，`roundTrip` 契约（must-fail 用例 `tests/E2E/admin-write-contract.test.cjs` 10/10 通过，含 `createNoop`/`wrongId`/`update406`/`deleteNoop` 不可变绿）未被削弱。

### 4.3 未触碰的保护文件

- `app/Services/System/ClientNavigationData.php`：仍在 `git status` 的未提交改动里，但 mtime 为 `2026-12-17 02:54:04`，早于本轮全部改动（本轮最早 18:45），本轮未编辑该文件；其 diff 内容是 `pendingCreditEntries()` 重构，与本轮写接口守卫无关。
- `public/plugins/gateways/**`：目录 mtime `2026-12-17 14:33`，删除/修改来自更早的网关精简工作；`hpj_*` 目录内文件 mtime 仍是 `2026-07-28 14:35`，本轮未触碰。

### 4.4 修复质量抽查

- A 类：`??`/`isset` 守卫 + 显式 400/406，语义与 triage 建议一致（如 `ConfigCertifiController` 对数组型 `certifi_select` 用 `is_array` 判定而非 `array_key_exists`，避免 `implode` 崩在标量上；`ClientGroupController::save` 用 `\think\Validate` 校验 `group_name/discount_percent/susptermexempt` 后返回 406）。
- B 类：`ClientGroupController::delete` 与 `ClientCancellation` 在 `find()` 后先判空再读列/删除，缺行返回 406/400，不会出现「已删除再写日志」的错序。
- C 类：`PublicController::asyncPayload()` 统一 6 个回调，`json_decode` 非数组或缺 `sign`/空 `token` 时 `exit("fail")`，行为与旧缓存校验失败路径一致；不改变合法回调的 `ksort` 签名计算。
- 别名路由（`buy_product`/`buyproduct`、`affiliate`/`postaffiliate`）确认由同一方法一处修复覆盖。

## 5. 未解决项

1. `AdminOptionalInputRegressionTest` 的 2 例在 MySQL 5.7 下失败、另 2 例在 SQLite 下失败，均可在 HEAD 基线复现，属既有测试可移植性缺陷（SQLite 专用 trigger 语法、跨驱动数值类型严格比较、`BINARY` 语法）。建议后续单独用 `#[RequiresDatabase]` 或统一为可移植断言修复，不在本轮范围。
2. 全量 `tests/Feature` 在 `GatewayConfigurationValidationTest` 处 PHP 子进程崩溃中断，HEAD 基线同样复现，属既有问题；建议单独立项。
3. `docs/admin-write-probe-triage-20261217.md` 的「D 类已知项」章节实际不存在（文中只定义了 A/B/C 三类），因此「剩余 500 只能是 D 类」的判据按「剩余 500 为 0」执行并通过。

## 6. 结论

通过。三项门禁全部达标：

- 探针 518 条路由 **0 × HTTP 500、0 × PHP 运行期问题**，44 条旧 500 全部转为 200；
- admin-write E2E **26/26**（13 CRUD + 13 只读）干净，覆盖新增 7 个资源；
- 指定 6 个 PHPUnit 文件 `158 tests / 3127 assertions` 全绿，7 个必绿既有套件 `236 tests / 2725 assertions` 全绿；
- `AdminOptionalInputRegressionTest` 的失败与 HEAD 基线逐例一致，确认与本轮改动无关；
- 改动范围受控，无断言放宽、无守卫退化，`ClientNavigationData.php` 与 `public/plugins/gateways/**` 未被本轮触碰。

本轮**未提交**（按要求不 commit）。
