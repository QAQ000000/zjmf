# 当前业务库直接升级

入口是 `scripts/upgrade-database.php`。它读取站点当前 Laravel 数据库连接，保留数据库名、表前缀、业务 ID 和业务数据，直接执行本轮数据库重构升级。不会调用 `artisan migrate`、创建迁移记录或导入初始化 SQL。

普通财务新购开通依赖 `finance_host_purchases` 表。升级版本 `finance-host-purchases-20261230` 创建该表并校验主机唯一性。恢复开通任务前先完成升级，缺表时新购会停止在请求供应商之前。已有记录包含原单和付款状态，回退代码时保留表和数据。旧任务没有可靠的付款记录，升级不根据日志或描述自动补录。

升级保留现有未付款订单配置。驱动生命周期和独立的订单策略命令见[专项说明](driver-lifecycle-and-order-policy.md)。

升级会隐藏旧市场反馈链接及其子菜单，保留权限分配。`navigation_layout_review` 列出需要复核的根菜单。早期转换生成的布局与手工设置没有来源标记，升级保留已有布局。升级后可运行以下命令，先预览，再把示例 ID 换成确认需要修复的菜单 ID。

```bash
"$APP_PHP" artisan zjmf:repair-menu-layout
"$APP_PHP" artisan zjmf:repair-menu-layout --id=6 --id=731 --apply
```

命令只修正选中根菜单的布局并清除复核标记。若任一 ID 不在当前复核列表中，整批不写入。

## 预检

使用站点对应的 PHP，以 Web 用户运行：

```bash
runuser -u www -- /www/server/php/84/bin/php \
  -d opcache.enable_cli=0 -d opcache.jit=0 \
  scripts/upgrade-database.php --check
```

不传参数也只预检。结果包含实际目标库、表前缀、数据库版本、配置重复组、可归并权限数量和是否已升级；不会创建备份、升级表或改变维护状态。

`missing_legacy_tables` 列出待补建的 `notify_log`、`admin_menu` 和三张 `certssl_*` 表。已存在的表缺少必要列时，预检报出表名和列名，先核对旧结构与数据再升级。升级不会覆盖已有表。

## 执行

先暂停当前项目的队列 worker、定时任务和其他数据库写入者，等待正在执行的任务完成。维护模式不会停止已经开始的任务或 `--force` worker，因此 `--writers-paused` 是对这个实际前提的声明。MySQL 事件调度或独立对接程序如果会写入同一库，也包含在停写范围内。

```bash
runuser -u www -- /www/server/php/84/bin/php \
  -d opcache.enable_cli=0 -d opcache.jit=0 \
  scripts/upgrade-database.php --apply --writers-paused
```

脚本会依次完成：

1. 取得同库升级互斥锁和现有业务 Cron 锁，重新执行预检，并临时进入维护模式。
2. 记录原业务数据指纹；使用原生 mysqldump 完整备份当前库，再确认备份期间关键业务数据没有变化。
3. 归并重复配置并保存原行，升级配置唯一键、权限映射归档、资金来源列、业务约束与查找索引，为 `accounts` 补齐退款请求 ID、请求指纹和唯一索引。
4. 归并匿名重复权限，验证各角色有效授权保持；回填能够确认的历史资金来源。
5. 客户表从同一批原始行计算两份指纹。备份结束时严格核对原值，升级结束时只允许将命中下架网关名或已退役支付插件 ID 的 `clients.defaultgateway` 清为空字符串。有效网关、客户余额和其他原列均按原值校验，无需手动预清理。
6. 对原客户、实例、订单、账单、收款、余额流水、配置及可见队列和会话数据逐行核对原列指纹，验证升级结构。`laravel_jobs`、`paid_invoice_dispatches`、`paid_invoice_effects` 和 `bot_deliveries` 存在时纳入数据核验，兼容尚无这些表的旧库。`accounts` 核对升级前存在的全部列。
7. 在独立的 `database_upgrade_history` 表记录版本、执行阶段、备份路径和结果。成功时恢复进入前的维护状态；原来已经维护则保留原状态和参数。

成功后再次执行会返回 `already_current`，检查目标结构并跳过重复备份与升级。中断后可修复原因再执行，原备份和归档会保留。

## 备份与失败恢复

默认备份位于 `storage/app/private/database-upgrades/`，每次执行使用独立的 `0700` 目录。SQL 和 `manifest.json` 权限为 `0600`；数据库密码仅放在临时客户端配置文件中，结束后删除，不进入命令行和清单。

可使用 `--backup-dir=/private/path` 指定位置；公开 Web 目录和 Laravel public disk 目录均被拒绝。可使用 `--mysql=/path/to/mysql`、`--mysqldump=/path/to/mysqldump` 或 `ZJMF_MYSQL_BINARY` / `ZJMF_MYSQLDUMP_BINARY` 指定客户端。MySQL 5.7 部署应使用兼容该版本的客户端。MariaDB 部署可使用 MariaDB 自带的客户端：更新器读取 `mysqldump --version` 识别客户端，MariaDB 客户端不再传入 MySQL 专有的 `--set-gtid-purged=OFF`（该参数会让 MariaDB 的 `mysqldump` 以 `unknown variable` 退出）。升级失败时命令直接输出失败阶段、是否已有写入、备份清单路径和最底层原因，`zjmf:upgrade-database --apply` 与覆盖更新器行为一致。

备份包含基础表、视图和触发器；存在可见存储程序、事件时一并导出。权限不足导致导出失败时，升级会中止，不能把省略数据库对象的文件当成完整备份。

首个升级写入前失败会恢复原维护状态。进入数据/DDL 阶段后失败会保留维护状态，输出失败阶段及有效备份清单路径。MySQL DDL 不支持整批事务回滚，脚本不会自动开放写入。

在写入者仍暂停时，可明确恢复到该备份：

```bash
runuser -u www -- /www/server/php/84/bin/php \
  -d opcache.enable_cli=0 -d opcache.jit=0 \
  scripts/upgrade-database.php \
  --restore=/private/path/database-refactor-YYYYMMDDHHMMSS-random/manifest.json \
  --writers-paused
```

恢复会核对当前连接的主机、端口、socket、库名、表前缀、升级版本及 SQL SHA256，然后恢复同一个库，并移除备份后新增的表。恢复本身也包含非原子 DDL；失败时保留维护和备份，修复原因后重新恢复。

恢复成功后仍处于维护模式，便于核对备份时点的账务、权限、数据和待处理任务，再恢复站点、队列和调度。恢复会回到备份时点；已有新业务写入后不能直接覆盖恢复。

## 验证记录

升级流程与备份专项共 21 项 Docker MySQL 5.7 测试通过；另有 20 项原结构升级兼容回归通过。升级脚本验证了默认只读、原库升级、业务数据保留、成功重跑、原维护参数、备份失败、DDL 中断、资金指纹异常、同库恢复、备份损坏及错误目标拒绝。备份专项另覆盖视图、触发器、事件、存储程序权限不足、公开目录拒绝和凭据清理。

当前站点是否已升级，以 `--check` 返回的版本、`database_upgrade_history` 和实际部署记录为准。运行升级前应先暂停并排空当前实际运行的项目 worker。

底层旧迁移文件保留为安装兼容委托，所有结构实现统一在 `RefactorUpgradeSchema`；该脚本直接调用统一实现，不依赖 Laravel 迁移框架。
