# 主机交易历史参数容量修复

日期：2026-12-06。修复前基线：`8c6510f`。范围仅为 `GET /host/hostrecharge`，复用现有 `Billing/Home/AccountHistory`，不新增应用类、依赖、索引或业务库升级步骤。

## 问题与修改

原实现把所有关联账单 ID 取回 PHP，每个 ID 再生成一个 IN 参数和两个余额文案参数。5 万个 ID 会生成 150,005 个绑定、约 3.05 MB SQL；MySQL 5.7 原生预处理报 1390，首屏失败。该错误与是否安装既有升级索引无关。

现在保留原 DISTINCT 查询，使用 Laravel cursor 最多收集 257 个 ID。未给该查询加 LIMIT：小规模对照已证实 LIMIT 可能改变首个零 ID 的位置，进而改变是否读取余额来源。

- 最多 256 个 ID：保留原 literal IN/OR 查询形状，余额查询最多 773 个绑定。这是有界的兼容分支，用于保留旧优化计划下的原生返回顺序。
- 超过 256 个 ID：账单成员关系使用固定子查询；两种精确余额文案用 CONCAT 子查询匹配。最大绑定数为 16，不再逐账单生成 SQL。

大历史的成员 IN 包在标量 COALESCE 中，阻止 MySQL 5.7 将它提升为半连接并重排原余额／明细联表。文案子查询不依赖外层逐行执行；实际 EXPLAIN 没有 DEPENDENT 步骤。精确文案仍可引用另一张关联账单，不局限于当前余额记录的 relid；原宽泛 Applied LIKE、大小写与尾空格的数据库比较规则也保留，没有改用数字后缀解析。

账户来源在前、余额来源在后；金额和字段类型、重复明细展开、首 ID 为零的门槛、负页码／负长度、原正文物化后分页继续沿用。可信 uid、联系人权限与返回前二次主机归属校验仍由原控制器执行。

## 验证

使用 PHP 8.4.21、实际 512M 内存上限、www 用户、Docker MySQL 5.7.44 随机隔离库，没有使用 SQLite、业务数据、供应商、支付或通知。

`HostRechargeQueryBudgetTest` 扩展了 InnoDB/MyISAM × 原生/升级索引完整响应对照，包括 256/257 边界、真实 credit 索引、交错余额记录、跨账单文案、重复明细、大小写、尾空格、前导零和无效后缀。夹具写完后 ANALYZE，再在相同统计条件下比较无显式排序的旧、新实现。

`HostRechargeScaleTest` 使用原始 secondary keys，并分别调用实际升级服务。每种结构各测 1k/10k/50k，覆盖首屏、收款中页、余额起始页、联系人余额中页，共 24 次真实认证 HTTP。余额文案混合 Applied、Removed 和 Renew，避免只测 LIKE 短路路径。

| 每来源账单数 | 最大绑定 | PHP 收集 ID | 正文行 | 5 万规模内存增量 |
|---:|---:|---:|---:|---:|
| 1,000 | 16 | 257 | 20 | — |
| 10,000 | 16 | 257 | 20 | — |
| 50,000 | 16 | 257 | 20 | 约 1.33 MB |

本次 50k 样本在原生索引下四页约 1.63/1.51/2.54/2.30 秒，升级索引约 1.74/1.43/2.42/2.35 秒，均成功返回。原失败样本约 13.5–14.9 秒后报参数上限；两轮文案分布不同，不能将其当成严格延迟对照。

正式规模验证 6 项、4920 次断言通过；相关账务／主机历史回归 77 项、9032 次断言通过。另有原生／升级索引 1k 大历史完整 2000 行及来源交界／余额中页的冻结响应对照，2 项、92 次断言通过。合计 85 项、14044 次断言。路由仍为 1532 条；应用仍为 811 个 PHP 文件，文件长度检查通过，AccountHistory 450 行，没有放宽大型文件基线。完整本地测量见 `output/host-history-capacity-fix-20261206/`，调试产物不进入提交。

复现命令：

```bash
APP_PHP=/www/server/php/84/bin/php
export APP_PHP PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/HostRechargeScaleTest.php
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/HostRechargeQueryBudgetTest.php tests/Feature/HomeAccountHistoryQueryBudgetTest.php tests/Feature/AccountHistoryBatchReadTest.php
```

这是相关回归范围，没有运行全项目测试集或真实 Cron。

## 保留的成本和一致性边界

本批解决 SQL 参数上限及 PHP 全量 ID 数组。PDO 默认 buffered 模式仍可能接收／缓冲完整紧凑 ID 结果；准确总数和保留原生顺序的派生表物化仍扫描全部匹配来源，部分请求仍产生磁盘临时表。不能把 PHP fetch 257 行解释为数据库只读取或传输 257 个 ID，也不能宣称整个请求内存、扫描和耗时恒定。

50k 请求没有达到上次审计提出的 500 ms 建议门槛；本次各页是清应用缓存后的单样本，未清 MySQL/OS 缓存，不是生产 p50/p95。后续扫描／物化优化需另做等价验证。

大历史分支在 count 和正文 SQL 中重新读取关联 ID 集合，替代了原先完整 PHP ID 快照；请求期间若关联明细被并发修改，可能观察到不同集合。本接口原本没有跨语句事务，本批未新增事务或锁，未证明并发修改时逐行等价。无 ORDER BY 的历史结果也依赖引擎、索引和统计；上述冻结对照覆盖所列布局，不构成所有数据分布的顺序保证。
