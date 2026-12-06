# 交易、余额及充值记录的退款查询优化

日期：2026-12-06。

## 范围与实现

本批处理以下记录列表中的逐条退款查询：

- Home：`GET /accounts_record`、`GET /credit_record`、`GET /recharge_record`。
- OpenAPI：`GET /openapi/transactions/funds`。
- SSR：`GET /transaction` 的交易、余额和充值三个页签，通过上述 Home 服务自动使用批量结果。

先完成原列表分页，再只为当前页查询关联退款。交易及充值复用既有 `AccountHistory` 中的 `withAccountRefunds()`；OpenAPI 也调用该方法。余额记录使用当前客户和本页 `relid` 集合查询。所有关联在调用内组装，没有共享缓存、金额聚合或新的应用层文件。空页跳过退款查询。

## 查询预算

Docker MySQL 5.7.44，随机隔离测试库，`shd_` 前缀和原生 DECIMAL 列；测试包含原业务索引及升级索引的兼容验证。新旧实现使用相同数据，对照完整响应和数据类型。

服务查询次数包含本服务读取的网关、配置和币种等元数据，1 / 20 / 100 表示当前页父记录数：

| 服务 | 原冷缓存查询（1 / 20 / 100） | 新冷缓存查询 | 新热缓存查询 |
| --- | --- | --- | --- |
| Home 交易记录 | 7 / 26 / 106 | 7 / 7 / 7 | 3 / 3 / 3 |
| Home 充值记录 | 7 / 26 / 106 | 7 / 7 / 7 | 3 / 3 / 3 |
| Home 余额记录 | 6 / 25 / 105 | 6 / 6 / 6 | 3 / 3 / 3 |

普通记录的每页退款关联查询从 1 / 20 / 100 次降为 1 / 1 / 1 次；不管该页是否实际存在退款，查询次数固定。1000 笔退款属于同一父记录时完整返回，不截断、不累加成总额。

另测真实认证 HTTP 与真实 QRuser 页面，不省略控制器构造器：

| 请求 | 冷缓存 SQL | 热缓存 SQL |
| --- | --- | --- |
| Home 交易、充值接口 | 7，1 / 20 / 100 条固定 | 4，固定 |
| Home 余额接口 | 6，1 / 20 / 100 条固定 | 4，固定 |
| OpenAPI 交易接口 | 7，独立账单/共享账单均固定 | 4，固定 |
| QRuser `/transaction` 三个页签 | 14，1 / 20 / 100 条固定 | 本批未单独测量 |

服务与 HTTP 的测量边界不同，不直接混用。所有测量路径启用 SELECT 守卫，未触发写 SQL；查询数不代表线上整页耗时。

## 保留的记录口径

- 交易及充值的退款按“原流水 ID + 账单 ID”双键归属，继续筛选 `delete_time=0`、`refund>0`。原查询没有退款行的客户或网关条件；本批保留原筛选口径。
- 余额退款匹配认证客户、父记录 `relid` 和原 SQL `LIKE '%Credit Removed from Invoice #%'`。保留 MySQL 大小写匹配规则、`relid=0` 和同账单多条支付记录共享退款集合的行为；不改用新的来源字段重新分类历史数据。
- 保留父列表原有的过滤差异：交易列表不筛流水删除字段；充值列表不筛账单删除字段，也可能展示退款流水本身。排序、页码、总数、网关及类型标签均不改动。
- 原生金额字符串、正负号和零值原样返回，不执行货币换算、舍入或符号转换。
- 无退款保持 JSON `{}`，有退款保持明细数组；退款子项不暴露批量分组用的 `refund`、`invoice_id`、`relid`、`aff_refund` 内部关联列。QRuser 模板依赖空对象的真值显示原入账金额，已用真实页面 DOM 验证无退款及有退款两种记录均显示 `¥13.55`。
- OpenAPI 保留额外的充值类型、较少的字段、`trans_id=null` 转空字符串及原 `json()` 包装；Home 继续使用 `jsons()`。
- 身份来自认证，用户输入 `uid` 无法切换记录归属；OpenAPI 联系人仍需账单权限。每次调用重新查询退款，后续请求可立即看到新增或删除的退款。

余额退款有一个兼容回退：同一 `relid` 的匹配退款若混有不同 `aff_refund` 历史标记，原 `(relid, aff_refund)` 索引可能让逐账单查询与批量查询返回不同的子项顺序。已在带升级索引的隔离库中复现 20 / 100 条记录时的差异。现在仅对混合标记的账单重跑原查询，同账单多条支付记录共享该次回退；金额、成员和顺序都保持。普通记录仍固定一次批量退款查询，混合标记场景额外查询数随受影响的不同账单数增长。

## 验证

新增测试：

- `AccountHistoryBatchReadTest`：冻结旧实现完整 JSON 对照，真实索引、双键匹配、删除与客户条件、负数/零、`relid=0`、SQL LIKE、1000 条退款、页内读取及每次调用刷新。
- `HomeAccountHistoryQueryBudgetTest`：三类真实认证接口的 1 / 20 / 100 条记录预算，有/无退款、金额类型、分页、空对象、输入身份隔离及新退款可见性。
- `OpenApiAccountHistoryBatchTest`：真实接口与冻结旧实现对照，共享及独立账单、全部原类型、过滤差异、空流水号及联系人权限。
- `TransactionHistorySsrQueryBudgetTest`：三个真实页签、1 / 20 / 100 条记录的查询预算，模板数据与旧实现一致，并检查 DOM 金额、行数及页面框架。

```bash
runuser -u www -- env APP_PHP=/www/server/php/84/bin/php \
  PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini \
  bash scripts/test-mysql57.sh \
  tests/Feature/AccountHistoryBatchReadTest.php \
  tests/Feature/HomeAccountHistoryQueryBudgetTest.php \
  tests/Feature/OpenApiAccountHistoryBatchTest.php \
  tests/Feature/TransactionHistorySsrQueryBudgetTest.php
```

最终核心回归 62 项通过，连同原余额支付、退款入账/回滚、资金来源字段兼容、充值标签及页面缺省行为，分批去重共验证 197 项相关测试。核心及资金来源兼容一组为 71 项、7808 条断言，另补的退款并发删除空对象回归为 1 项、14 条断言；这不等同于运行全项目测试集。

旧 `HomeOptionalPageDefaultsTest` 仅作必要夹具调整：改用隔离数据库断言，并给合成合同补齐 `base` 列，保留业务断言。9 个改动 PHP 文件通过语法及严格 UTF-8 检查，差异及 app 行数基线通过。路由仍为 1532 条；应用层仍为 810 个 PHP 文件，没有新增应用层文件或扩大已有超限文件。`storage/` 和 `bootstrap/cache/` 保持 `www:www 775`。

未执行 SQLite，未变更业务库结构或数据，未运行业务 Cron。

充值中心 `/recharge_page` 和 OpenAPI `/funds` 仍有逐条读取账单类型的独立路径，不属于本批退款关联；本批没有修改其充值和支付写入逻辑。
