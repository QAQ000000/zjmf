# 数据与升级路径审计（release-audit-data-20261218）

- 仓库：`/www/wwwroot/mf/zjmf-laravel13`，HEAD `53e4f148`（工作区仅 `.agent-teams/`、`downloads/`、`output/` 未跟踪），本地领先 origin/master 10 个提交。
- 审计方式：只读。未改代码、测试、`.env`、库结构或数据，未提交/推送、未执行生产 Cron、未触发支付/外呼。命令在 `/tmp` 产出日志，未写入仓库。
- 活库连接（来自 `.env`，仅只读查询）：`DB_DATABASE=idc`、`DB_PREFIX=shd_`、MySQL `5.7.43-log`。

## 结论：**需修复后上线**

迁移链可在空库一次通过、备份/恢复脚本与测试齐备；但本次“已删驱动退役”修复只存在于 Laravel 迁移 `2026_12_18_000001`，未进入文档指定的直接升级脚本路径，且升级版本号未提升，升级脚本对已修库返回 `already_current`；若发布只跑 `scripts/upgrade-database.php`，`driver_lifecycles` 仍可能保留 `active` 的已删支付通道（已用探测复现）。此外生产未启用自动/异地备份，`invoices` 双软删标志存在 1 条口径不一致数据，7 个迁移不可重放。均为可修复/可绕过的上线前事项，不构成不可上线阻塞。

## 关键发现

| ID | 级别 | 发现 | 证据 |
|---|---|---|---|
| F1 | 高 | 直接升级脚本与退役迁移脱节；`ensure()` 不纠正既有 `active` | `app/Services/Database/BusinessDatabaseUpgrade.php:23,82` 仅 `ensure()` 且 `VERSION` 未变；`--check` 返回 `completed: true`；探测输出见 §3 |
| F2 | 中 | 7 个迁移无结构守卫，重复执行报错 | 探测：`duplicate column name` / `table ... already exists`，见 §1 |
| F3 | 中 | 多个迁移改写/删除业务数据且 `down()` 为空或不可重建 | §2 清单 |
| F4 | 中 | 生产自动备份未启用；`downloads/` 未被 git 忽略；`storage/backups/*.sql` 权限 0644 | `shd_configuration` 查询、`git check-ignore`、`stat` 见 §5 |
| F5 | 低-中 | `invoices` 同时用 `delete_time` 与 `is_delete`，写入/读取口径不一致，活库有 1 条仅 `is_delete=1` | §4 SQL 与代码行号 |
| F6 | 低 | `is_delete` 未进复合索引；`orders` 无 `(uid, delete_time)` 复合索引 | §6 EXPLAIN；两张表当前仅 45/31 行，暂不影响 |

## 1. 迁移链完整性

- 迁移文件 45 个；活库 `shd_migrations` 45 行，末批 batch 15 含 `2026_12_18_000001_retire_removed_gateways`（只读查询证实已执行）。
- 空库一次通过（隔离 MySQL 5.7.44）：

```
$ bash scripts/test-mysql57.sh tests/Feature/FreshMysqlInstallationTest.php \
    tests/Feature/DatabaseRefactorMigrationTest.php tests/Feature/MigrationSmokeTest.php
OK (9 tests, 131 assertions)   # Time: 03:07.349，EXIT=0
```

  `FreshMysqlInstallationTest` 以 `shd_` 与自定义前缀各装一次，并断言 `migrations` 表与 `database/migrations/*.php` 全量一致（`tests/Feature/FreshMysqlInstallationTest.php:99-100`）；`DatabaseRefactorMigrationTest` 用 `database/legacy/mysql-schema.sql` 旧库结构执行 `migrate --force` 并通过（1 个测试）。
- 非幂等迁移（代码无 `hasTable`/`hasColumn` 守卫）：
  1. `2026_11_28_000009_create_paid_invoice_dispatches_table.php`（无守卫 `Schema::create`）
  2. `2026_11_28_000010_link_certification_attempts_to_invoices.php`（无守卫加列）
  3. `2026_11_28_000011_add_gateway_receipt_currency_to_accounts.php`（仅守表，不守列）
  4. `2026_11_28_000012_add_combined_into_to_invoices.php`（无守卫加列）
  5. `2026_12_02_000004_create_paid_invoice_effects_table.php`（无守卫建表+加列）
  6. `2026_12_02_000005_create_paid_upstream_renewals_table.php`（无守卫建表）
  7. `2026_12_02_000006_create_ticket_reply_sync_nonces_table.php`（无守卫建表）

  探测（SQLite 内存库，直接调用 `up()` 两次）：

```
2026_11_28_000010 ... REPLAY FAILED: duplicate column name: invoice_id
2026_11_28_000011 ... REPLAY FAILED: duplicate column name: gateway_currency
2026_11_28_000012 ... REPLAY FAILED: duplicate column name: combined_into
2026_12_02_000005 ... REPLAY FAILED: table shd_paid_upstream_renewals already exists
2026_12_02_000006 ... REPLAY FAILED: table shd_ticket_reply_sync_nonces already exists
```

  正常 `migrate` 路径只执行一次且有 `migrations` 记录，不受影响；但整链重放、缺失 `migrations` 记录的旧库、或 `migrate --path` 重跑会在首个失败点中断；MySQL DDL 隐式提交,不能整体回滚。`MigrationReplayCompatibilityTest` 仅覆盖 000001/000002/000007/000006 的重放（13 个同批测试中 2 个为 SQLite 专用，见下）。
- 未发现依赖既有业务数据的迁移：空库安装测试通过即证明此点；`2026_12_09_000001` 删除配置行、`2026_12_10_000003` 只改精确旧默认值、`2026_12_15_000001` 只改满足条件的未付账单，缺失数据时均安全跳过或空操作。
- 测试口径提示：用 `scripts/test-mysql57.sh --filter` 混跑 SQLite 专用测试会在 `assertSame(':memory:')`/`assertSame('sqlite')` 处失败（16 tests / 7 failures，全为环境断言，非产品失败）。

## 2. 升级路径中改写业务数据的迁移

| 迁移 | 改写内容 | 影响面 | 可回滚性 | 失败后果 |
|---|---|---|---|---|
| `2026_11_28_000005_add_upstream_binding_to_host` | 从 `products` 回填 `host.binding_*`（仅空值） | 所有已绑上游商品的 host | `down()` 删列，数据不可恢复 | 中断后部分 host 已填，重跑幂等 |
| `2026_11_28_000006_track_dcim_add_on_delivery` | `delivery_status` 由 `status` 回填（NULL 行） | `dcim_buy_record` | 保留已回填状态，重放幂等（`MigrationReplayCompatibilityTest` 覆盖） | 部分回填可重跑补齐 |
| `2026_12_02_000001_create_upstream_expiry_monitor` | 写 `auth_rule` 5 条 + `configuration` 1 键 | 后台权限/菜单 | `down()` 删权限并级联 `auth_access`，已授权丢失 | 事务内，失败无残留 |
| `2026_12_02_000003_add_admin_order_host_permissions` | 写 `auth_rule` 2 条（依赖现有父菜单） | 权限 | `down()` 删除并清 `auth_access` | 事务内 |
| `2026_12_08_000001_add_product_expiry_digest_template` | 缺模板时插 1 条邮件模板 | 通知模板 | `down()` 保留，需手工删 | 仅插入，安全 |
| `2026_12_09_000001_retire_license_configuration` | 删除 5 个配置（`system_license`、`custom_system_license`、`authsystemip`、`last_license_time`、`license_error_time`） | 授权状态；清 `system_license` 使旧会话 Cookie 盐变化，已登录访客登出一次 | `down()` 只补空值，原密钥不可重建（`database/migrations/2026_12_09_000001_retire_license_configuration.php:33,41-42`） | 非事务，删到一半中断则部分配置缺失；可从快照恢复 |
| `2026_12_10_000003_repair_missing_default_logos` | 仅当配置等于旧默认路径且文件不存在时改 `logo_url`/`logo_url_home` | 站点 Logo | `down()` 空 | 仅条件更新，低风险 |
| `2026_12_15_000001_clear_retired_credit_limit_payment_selections` | 将满足条件的未付账单 `use_credit_limit` 置 0 | 未付/Overdue/Collections 账单 | `down()` 空（旧选择不可靠恢复） | 单条 UPDATE，失败原子；但已改数据仅能靠快照回到旧值 |
| `2026_12_15_000002_retire_paypal_gateway` | 停用 PayPal 插件并清空 `clients.defaultgateway` | 客户默认支付方式 | `down()` 空；默认网关不可重建 | 事务内 |
| `2026_12_17_000001_persist_navigation_metadata` | 重写 `auth_rule` 的 `is_display`/`name`/`title`/`url`/`language_map`/`navigation`，隐藏退役与市场反馈菜单 | 后台导航/菜单可见性 | `down()` 空；手工可见性选择不可重建 | 事务内，失败整批回退 |
| `2026_12_17_000002_persist_driver_lifecycles` | 写 `driver_lifecycles`（既有 active 保留，缺失的历史退役补 retired），停用对应插件行 | 驱动可用性 | `down()` 空 | 事务内 |
| `2026_12_17_000003_apply_unpaid_order_cancellation_policy` | 仅建 `configuration_policy_history`，**不改**后台配置 | 无数据改写 | 保留历史 | 安全；`UnpaidOrderCancellationPolicyTest::test_migration_preserves_legacy_settings...` 已验证 |
| `2026_12_17_000004_reconcile_retired_feedback_links` | 再次执行导航 ensure（隐藏旧反馈链接） | 后台导航 | `down()` 空 | 事务内 |
| `2026_12_18_000001_retire_removed_gateways` | 8 个已删网关写 `retired`；`plugin` 对应行 `status=0` | 支付通道列表 | `down()` 空，回滚会重新暴露无类通道 | 事务内；重放幂等（探测两次 `up()` 结果稳定） |

回滚结论：以上迁移均不能靠 `migrate:rollback` 还原数据；生产回滚必须使用升级快照（`docs/database-upgrade-script.md:59-73`、`UpgradeSnapshot::restore`）。

## 3. 驱动退役机制（本次修复是否覆盖所有升级路径）

- 关系：`2026_12_17_000002` 调 `DriverLifecycleData::ensure()`；后者只 `insertOrIgnore`（`app/Services/System/DriverLifecycleData.php:39-50`），对已存在的 `active` 行不覆盖（设计如此，避免重置管理员选择）。`2026_12_18_000001` 在 `ensure()` 之后把 8 个已删网关 `updateOrInsert` 为 `retired` 并停用插件行（`database/migrations/2026_12_18_000001_retire_removed_gateways.php:20-41`）。
- 直接升级脚本 `BusinessDatabaseUpgrade::apply()` 的步骤只有 `ensure()`（`app/Services/Database/BusinessDatabaseUpgrade.php:82`），不含 `2026_12_18_000001` 的强制退役逻辑，也未引入其名单；`VERSION` 仍为 `navigation-migration-review-20261217`（同文件 `:23`）。
- 活库 `--check`（只读）输出：

```
runuser -u www -- /www/server/php/84/bin/php scripts/upgrade-database.php --check
{"database":"idc","prefix":"shd_","missing_legacy_tables":[],"server_version":"5.7.43-log",
 "configuration_duplicate_keys":0,"navigation_layout_review":[],"permission_rules_merged":0,
 "version":"navigation-migration-review-20261217","completed":true}
```

  即对当前库再跑 `--apply` 会直接 `already_current`，不会补做退役。
- 探测 1（模拟 12-17 版本升级后已存在的 `driver_lifecycles`，`alipay`/`usercustom` 为 `active`；SQLite 内存库直调 `ensure()`）：

```
alipay retired=false
usercustom retired=false
plugin status={"AliPay":1,"UserCustom":1}
verify passed with active removed gateway
```

  即 `ensure()` 不纠正残留 `active`，且 `verify()` 只检查列/唯一索引/`state` 取值和历史名单存在性（`DriverLifecycleData.php:82-94`），不会报错。
- 探测 2（同一状态执行 `2026_12_18_000001->up()`）：`alipay retired=true`、`plugin AliPay status=0`、`HpjAlipayPay` 保持 `active/status=1`；再跑一次结果不变（幂等）。
- 活库只读核对（修复已生效）：`shd_driver_lifecycles` 中 `gateways` 的 `alipay/wxpay/epayalipay/epaybank/epayqqpay/epaywxpay/usercustom/usercustom16/paypal` 均为 `retired`，`hpjalipaypay/hpjwechatpay` 为 `active`；`shd_plugin` 中 `AliPay/EpayAlipay/UserCustom/UserCustom16` `status=0`、`HpjAlipayPay/HpjWechatPay` `status=1`，`config` 长度保留（未清配置）。
- 结论：修复对“执行 `artisan migrate` 的 Laravel 迁移路径”生效（活库也因此已修复）；对只执行 `scripts/upgrade-database.php` 且未运行 `artisan migrate` 的升级路径**不生效**。发布流程必须显式要求 `php artisan migrate --force`，或把退役纳入 `BusinessDatabaseUpgrade` 并提升 `VERSION`、补升级测试（该测试目前无 driver/plugin 断言：`grep -i driver|gateway|plugin tests/Feature/BusinessDatabaseUpgradeTest.php` 无匹配）。

## 4. 软删除/状态字段一致性（invoices、host、clients、orders）

只读列检查（`information_schema`）：
- `shd_invoices`：有 `delete_time int(11) default 0`、`is_delete tinyint(1) default 0`、`status varchar(32)`、`payment_status varchar(50)`。
- `shd_orders`：只有 `delete_time` 与 `status`（无 `is_delete`）。
- `shd_host`：无 `delete_time`/`is_delete`，删除态用 `domainstatus enum(... 'Deleted' ...)`。
- `shd_clients`：无删除列，仅 `status tinyint(1)`。

活库实测：

```
SELECT COUNT(*) total, SUM(payment_status='Paid') paid, SUM(status='Paid') status_paid,
       SUM(payment_status='Paid' AND status<>'Paid') paid_status_mismatch FROM shd_invoices;
--> total=45, paid=16, status_paid=16, paid_status_mismatch=0
SELECT COUNT(*) FROM shd_invoices WHERE delete_time=0;            --> 45
SELECT COUNT(*) FROM shd_invoices WHERE delete_time=0 AND is_delete=0; --> 44
SELECT id,uid,type,status,payment_status,delete_time,is_delete FROM shd_invoices WHERE is_delete<>0 OR delete_time<>0;
--> 970041 | 1 | recharge | Unpaid | '' | 0 | 1
SELECT COUNT(*) host_total, SUM(domainstatus='Deleted') ... FROM shd_host; --> 11116 / 0
SELECT COUNT(*) FROM shd_orders WHERE delete_time<>0; --> 0；总数 31
SELECT COUNT(*) clients_total, SUM(status<>1) ... FROM shd_clients; --> 7 / 0
```

- 不一致点：`invoices` 存在双口径。写入端只写单一列：`is_delete=1` 见 `app/Services/Billing/Home/Recharge.php:195`、`app/Http/Controllers/OpenApi/InvoicesController.php:271`；`delete_time=now` 见 `app/Services/Billing/Core/InvoiceRecords.php:60`、`app/Services/Orders/AdminOrderClosure.php:81`、`app/Services/Cron/OrderCleanup.php:111`。读取端部分只过滤 `delete_time`（如 `app/Services/Billing/Admin/InvoiceDirectory.php:406`、`app/Services/Billing/Admin/InvoiceSummary.php:51`），部分同时过滤两列（如 `InvoiceCombination.php:161,225`、`InvoiceLists.php:89,97`）。
- 影响面：仅 `delete_time=0` 的查询会把“被新充值单替换的旧充值账单”算作有效（活库即 1 条）；按双条件过滤的核心列表不受影响。`app/Services/Cron/OrderCleanup.php:15,21` 已有清理 `is_delete=1 AND delete_time=0` 未付充值账单的逻辑（该行属此形态），属于既有遗留口径，非本次迁移引入。
- 已有测试：22 个测试文件出现 `is_delete`，其中 `tests/Feature/InvoiceCombinationTest.php:274`、`tests/Feature/ClientInvoiceDetailsQueryBudgetTest.php:222,323`、`tests/Feature/AttachmentAndCreditDefaultsTest.php:93` 等同时断言/过滤两列；未发现“同一条账单双标志一致性”专测，也未发现对活库这类 `is_delete=1 && delete_time=0` 行在只按 `delete_time` 查询路径上的断言。
- `host`/`clients`/`orders` 未见同一删除态双字段并存；`host` 用 `domainstatus` 表达删除（写入口如 `app/Services/Logic/HostLifecycle.php:216`），查询普遍带 `domainstatus` 条件（如 `AdminOrderClosure.php:61`、`AdminClientService.php:173`），未发现霸字段冲突。

## 5. 备份与恢复

- 直接升级快照（推荐回滚点）：`storage/app/private/database-upgrades/` 有 12 个 `database-refactor-*` 目录；最新 `database-refactor-20261217031645-9546da765f7d/` 含 61,478,752 字节 `database.sql`（0600）与 `manifest.json`（0600），目录 0700，manifest 记录 `target{database:idc,prefix:shd_}`、sha256 与表清单。
- git 忽略：`.gitignore:18` 忽略 `/storage/backups/`；`storage/app/private/.gitignore:1` 忽略 `*`（涵盖 `database-upgrades/`）；`git check-ignore` 均命中。
- 另一处历史备份：`storage/backups/idc_before_restore_20261126_220559.sql`（14,898,461 字节，完整 mysqldump，**0644 全员可读**），仅本机、未加密、无异地副本；`storage/backups/unpaid-a1b39e0f78.json` 为 0600。
- 定时备份能力（代码存在且有测试）：`app/Compat/Legacy/admin/lib/Backup.php:19-68` 生成 `backup_*.zip` 到 `downloads/database/`（`app/Support/legacy_common.php:9`），Cron 步骤见 `app/Compat/Legacy/admin/command/Cron.php:45`，目的地在 `app/Services/Logic/ScheduledDatabaseBackup.php:29-37`。活库现有 `downloads/database/backup_20261205174147_187948bf9f34.zip`（0600，含 77MB SQL）。
- 生产配置：`daily_email_backup_status=0`、`daily_ftp_backup_status=0`、`daily_email_backup=1`、`ftp_backup_hostname=1` → 自动备份两个目的地均未启用，当前只能依赖手工/升级快照。
- `downloads/` 不在 `.gitignore`：`git check-ignore downloads/database/backup_20261205174147_187948bf9f34.zip` 返回 1，`git status` 显示 `?? downloads/`。存在误把含全库数据的 zip 提交进仓库的风险。
- 恢复能力：`UpgradeSnapshot::restore()` 校验 manifest 版本/目标主机端口库名/前缀/SQL sha256，恢复同一库并删除备份后新增表（`app/Services/Database/UpgradeSnapshot.php:91-180`）；`BusinessDatabaseUpgrade::restore()` 恢复后保持维护模式（`BusinessDatabaseUpgrade.php:130-139`）。测试：`UpgradeSnapshotTest` 10 个测试在 MySQL 5.7 通过（含恢复与损坏校验），见 §7。
- 回滚方案结论：具备且文档化（`docs/database-upgrade-script.md:51-73`）；备份恢复为整库覆盖，属于“回到备份时点”，备份当时点之后的业务写入会丢失，恢复前必须停写者。

## 6. 索引与性能基线（抽查）

活库 `SHOW INDEX`：
- `shd_invoices`：`PRIMARY(id)`、`userid(uid)`、`status(status)`、`invoice_client_status_lookup(uid, delete_time, status, id)`。复合索引**不包含 `is_delete`**。
- `shd_host`：`userid(uid)`、`productid`、`serverid`、`domainstatus`、`orderid`、`domain`、`idx_host_nextduedate_id(nextduedate,id)`。
- `shd_clients`：`PRIMARY(id)`、`currency`、`idx_clients_email(email)`、`phonenumber`、`sale_id`、`wechat_id`。
- `shd_orders`：`PRIMARY(id)`、`uid(uid)`；无 `delete_time` 相关复合索引。
- `shd_sale_products`：`gpid(gid,pid)`、`idx_sale_products_pid_gid(pid,gid)`；`shd_product_config_links`：`gpid(gid,pid)`、`idx_product_config_links_pid_gid(pid,gid)`（`2026_12_02_000002` 已落地）。

EXPLAIN（活库，当前小表）：

```
EXPLAIN SELECT id FROM shd_invoices WHERE uid=1 AND delete_time=0 AND is_delete=0 AND status IN ('Unpaid','Paid') ORDER BY id DESC LIMIT 10;
--> type: range, key: userid, rows: 43, Extra: Using index condition; Using where
EXPLAIN SELECT id FROM shd_invoices WHERE is_delete=0 AND uid=1 ORDER BY create_time DESC LIMIT 10;
--> type: ALL, key: NULL, rows: 44, Extra: Using where; Using filesort
EXPLAIN SELECT id FROM shd_orders WHERE uid=1 AND delete_time=0 ORDER BY id DESC LIMIT 10;
--> type: index, possible_keys: uid, key: PRIMARY, rows: 10, Extra: Using where
```

- 结论：标准客户/后台账单列表依赖 `uid`/`status`/复合索引可走索引；仅用 `is_delete` 且无 `uid` 的查询会全表扫描（当前 44 行无影响，大表会退化）；`orders` 按 `uid + delete_time` 查时实际走主键全索引扫描（当前 31 行无影响，大表上 `delete_time<>0` 过滤依赖 `Using where`）。这两项为性能观察项，不属于本次上线阻塞。
- 既有测试资产：`AdminListLookupIndexesTest` 2 个测试（本次通过）验证索引迁移幂等且保留等价既有索引；`*QueryBudgetTest` 系列（如 `AdminListQueryBudgetTest`、`AdminInvoiceSummaryQueryBudgetTest`、`ClientInvoiceDetailsQueryBudgetTest`）存在于仓库，本次未重跑 → 未验证。

## 7. 本次实际执行与验证

| 命令 | 结果 |
|---|---|
| `bash scripts/test-mysql57.sh tests/Feature/FreshMysqlInstallationTest.php tests/Feature/DatabaseRefactorMigrationTest.php tests/Feature/MigrationSmokeTest.php` | `OK (9 tests, 131 assertions)`，MySQL 5.7.44 隔离库 |
| `bash scripts/test-mysql57.sh tests/Feature/BusinessDatabaseUpgradeTest.php tests/Feature/UpgradeSnapshotTest.php` | `OK (33 tests, 1241 assertions)`，覆盖只读预览、暂停写者、备份、DDL 中断、损坏拒绝、同库恢复 |
| `/www/server/php/84/bin/php vendor/bin/phpunit tests/Feature/MigrationReplayCompatibilityTest.php tests/Feature/AdminListLookupIndexesTest.php tests/Feature/DriverLifecycleRetirementTest.php tests/Feature/UnpaidOrderCancellationPolicyTest.php tests/Feature/LegacySchemaMigrationSafetyTest.php tests/Feature/MissingBusinessSchemaMigrationTest.php` | `OK`，26 tests / 295 assertions，2 skipped（SQLite 专用测试） |
| `scripts/upgrade-database.php --check`（只读，见 §3） | `completed: true`，server 5.7.43-log |
| 只读 SQL（§3–§6） | 见各节输出 |
| 临时 PHP 探测（SQLite 内存库直调 `ensure()`/迁移 `up()`，脚本已清理） | 见 §1、§3 输出 |

已由测试/命令验证：空库全量迁移、旧库基线 `migrate --force`、升级脚本备份+恢复+同库校验、未付款策略不覆盖旧设置、`2026_12_18` 迁移对残留 `active` 的纠正与幂等、`ensure()` 对残留 `active` 不纠正且 `verify()` 不报错、活库驱动退役状态、活库软删/状态计数、关键索引存在性、备份目录权限与 git 忽略。

## 8. 未验证项（不要当作通过）

- 既有业务库在**没有 `migrations` 表**情况下直接执行 `php artisan migrate --force` 的完整结果（`DatabaseRefactorMigrationTest` 是先导入 3.5.8 基线再 migrate，非“已由直接升级脚本升级过的库”；本审计未在副本上演练）。
- `2026_12_02_000004_create_paid_invoice_effects_table` 的重放行为（按代码无守卫归入 F2，未单独探测）。
- `DatabaseBackupMysqlRecoveryTest`（ZIP 备份导回独立库）被跳过，因未设置 `ZJMF_INSTALL_TEST_MYSQL_SOCKET`；`AdminDatabaseBackupCompatibilityTest` 的 SQLite 断言无法在强制 MySQL 环境运行（混跑 4 tests/3 failures/1 skipped，均为环境断言）。
- 全部 `*QueryBudgetTest` 的当前通过状态、大数据量下 EXPLAIN/执行计划（活库数据量极小：invoices 45、orders 31、clients 7）。
- MariaDB / MySQL 8 上迁移链与索引行为（本次只验证 MySQL 5.7.43/5.7.44）。
- 生产库在本次发布后实际是否执行 `artisan migrate --force`（活库当前可见 45 条迁移记录且含 `2026_12_18_000001`，但发布动作需人工确认）。

## 9. 上线前必须执行或确认（按顺序）

1. **确认代码与基线**：部署前记录 `git rev-parse HEAD` 与本地领先提交（当前 `53e4f148`，领先 origin/master 10 个），确认要发布的提交已评审。
2. **停写者**：暂停队列 worker、调度/Cron、外部写入者；确认无进行中的支付回调写入。
3. **只读预检**：以 Web 用户执行 `scripts/upgrade-database.php --check`，确认 `database`/`prefix`/`missing_legacy_tables`/`completed`，并记录 `storage/app/private/database-upgrades/` 下最新快照 manifest。
4. **必做迁移**：执行 `php artisan migrate --force`（以 `www` 用户）。这是唯一会执行 `2026_12_18_000001_retire_removed_gateways` 的路径；执行后核对 `shd_migrations` 新增该行。只跑 `scripts/upgrade-database.php` 不会补做退役（F1）。若需要直接升级脚本，也仅在 `--check` 显示未完成时按 `docs/database-upgrade-script.md` 执行 `--apply --writers-paused`，并先确认其快照已生成。
5. **迁移后核对（只读）**：`driver_lifecycles` 中 8 个已删网关为 `retired`、`hpjalipaypay/hpjwechatpay` 为 `active`；`plugin` 对应 `status=0`；`HpjAlipayPay/HpjWechatPay` `status=1`；`cron_order_unpaid_*` 三个配置保持原值（活库现为 `1/1/Cancelled`）；`invoices` 双标志计数与 `orders.delete_time` 计数与升级前一致。
6. **备份加固**：启用至少一处自动/异地备份（当前 `daily_email_backup_status=0`、`daily_ftp_backup_status=0`），或明确接受仅靠手工快照；将 `storage/backups/idc_before_restore_20261126_220559.sql` 权限收紧到 0600 或移出站点目录；不要提交 `downloads/`。
7. **回滚准备**：保留本次升级快照的 `manifest.json` 路径与代码回退点。需要回滚时先停写者，`scripts/upgrade-database.php --restore=<manifest> --writers-paused`，恢复后保持维护模式核对数据再开站；不要依赖 `migrate:rollback`（多个 `down()` 为空或仅删列）。
8. **修复建议（上线前或紧接上线后）**：把已删网关退役纳入 `BusinessDatabaseUpgrade` 并提升 `VERSION`、补升级测试（F1）；给 7 个迁移补 `hasTable`/`hasColumn` 守卫（F2）；为 `invoices` 增加 `is_delete` 到复合索引或统一双标志读写口径，并补一致性测试（F5/F6）。
