# 后台开单配置、周期转换报价查询优化

日期：2026-12-06。

## 改动范围

- `GET /admin/orders/set_config` 经 Home Cart 的 `ProductOptions::getOptions()`，原先按分组、配置项和子项分别查询；现在单次调用内批量读取选项、子项及价格，在内存中按原分组和顺序组装。
- `POST /host/cycletomonyear` 使用 `Pricing::calculatedPrice()`，原先虽已读取全部主机配置，仍逐项查询选择记录和价格；现在复用选择记录，批量读取配置和价格，正常阶梯沿用 `quantityStagePrice()` 的预加载参数。
- 不增加应用层文件、共享价格缓存或数据库变更；每次报价调用重新读取数据。

## 查询证据

Docker MySQL 5.7.44，隔离随机测试库，使用 `shd_` 表前缀和原生 DECIMAL 列。新旧服务使用相同数据并严格比较完整输出；旧实现保存在测试 fixtures 中。

以下为服务调用内 SQL 数，列中的 1 / 20 / 100 指配置项数量；后台配置还另测了相同数量的独立分组。

| 场景 | 原查询数（1 / 20 / 100） | 优化后 |
| --- | --- | --- |
| 开单配置，一个分组 | 4 / 42 / 202 | 4 / 4 / 4 |
| 开单配置，每项独立分组 | 4 / 61 / 301 | 4 / 4 / 4 |
| 周期转换，普通选项，冷缓存 | 9 / 47 / 207 | 8 / 8 / 8 |
| 周期转换，普通选项，热缓存 | 8 / 46 / 206 | 7 / 7 / 7 |
| 周期转换，两个不重叠阶梯，冷缓存 | 13 / 127 / 607 | 9 / 9 / 9 |
| 周期转换，两个不重叠阶梯，热缓存 | 12 / 126 / 606 | 8 / 8 / 8 |

后台免费配置保持 3 次 SQL，不读取价格表。无配置、无子项等空路径会提前结束，次数更低。

HTTP 测量：

- 周期转换预览包含认证、中间件和控制器初始化，1 / 20 / 100 项均为冷缓存 13 次、热缓存 11 次 SELECT。
- 后台开单配置沿用已有路由测试的范围：运行 `admin.check` 和实际嵌套 Home Cart 初始化，省略后台控制器构造器。空周期与 monthly 两种请求均为冷缓存 11 次、热缓存 10 次 SELECT。该数字不代表完整后台认证初始化的总查询数。
- 预览及配置读取期间禁止写 SQL；结算仅在随机测试库中执行。

## 报价与输出兼容性

后台配置保留完整价格与单周期价格两种响应、最新价格记录、分组重复链接、排序、隐藏项规则、yes/no 首个子项规则、OS 图标、区域结构及联动/树形回调。

周期转换保留原首条价格、首条主机配置、隐藏项计费、数量乘法、阶梯递归、免费周期、负价跳过、最终非负限制、错误内容及既有浮点运算顺序。原服务不计入设置费；不引入续费优惠或新的舍入规则。

有意保留一个兼容回退：当同一配置存在相互重叠的有效价格区间（含共用端点、重复价格行）时，仍调用原阶梯查询算法。这类无显式排序的旧查询会因 MySQL 索引和执行计划改变首个匹配行，直接用批量结果可能改变金额。已使用原 `configid(config_id, hidden)`、价格索引及升级后的唯一键复现差异并加入回归。只有有歧义的配置回退；正常区间保持固定批量查询数。回退场景查询数仍可能随配置数量和阶梯深度增加。

周期转换继续保留：

- 客户身份来自认证，跨客户主机不能报价或下单；只有试用/小时/天周期及激活/暂停主机可转换。
- 小时/天订单费用包含当前主机金额，试用订单不加该金额。
- 有效预览沿用 JSON 中的 `status: 406`，HTTP 状态仍为 200。
- 结算重新读取当前价格，原账单替换、已支付账单处理、事务回滚和主机当前周期均按原行为执行。

另修复目标接口的无效输入错误：缺少或传入零主机 ID 时，原检查方法返回 JsonResponse，调用者却按数组读取，造成 Server Error。现在统一返回业务错误数组，并落实接口已有的可选 `settlement=0`、`change_cycle=''` 默认值。

## 验证

核心测试：

- `ProductOptionsBatchReadTest`：完整响应与旧实现严格一致，1 / 20 / 100 项及分组查询预算。
- `AdminOrderConfigurationLoadTest`：已有开单页面、币种、可空历史字段、周期、隐藏项、联动及权限断言，已适配 MySQL。
- `CycleConversionPricingBatchTest`：全部 19 种选项、索引下阶梯歧义、边界、重复记录、币种、错误及每次调用刷新。
- `CycleConversionIndexedTierTest`：实际索引下的重叠区间回退与正常区间预算，以及 100 项中仅一项回退的混合场景。
- `CycleConversionHttpQueryBudgetTest`：真实认证预览、报价更新后的结算、旧账单替换、回滚、权限及无效输入。
- `HomeTransactionContractTest`：原结算契约及 MySQL 故障注入回滚。

使用配置好的 PHP 8.4 与隔离 MySQL，未执行 SQLite：

```bash
runuser -u www -- env APP_PHP=/www/server/php/84/bin/php \
  PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini \
  bash scripts/test-mysql57.sh \
  tests/Feature/ProductOptionsBatchReadTest.php \
  tests/Feature/AdminOrderConfigurationLoadTest.php \
  tests/Feature/CycleConversionPricingBatchTest.php \
  tests/Feature/CycleConversionIndexedTierTest.php \
  tests/Feature/CycleConversionHttpQueryBudgetTest.php \
  tests/Feature/HomeTransactionContractTest.php \
  tests/Feature/SupportedProductCyclesTest.php
```

扩展回归还覆盖既有购物车报价/结算、续费默认值、缺失记录、主机配置展示和保存、高级配置引用。旧夹具中写死 SQLite 的连接断言、故障触发器及数字类型预期已作必要调整；主机配置展示仍用合成字符串列保留历史异常数量的测试能力，未改变业务表结构或生产逻辑。

最终核心回归 151 项、7,259 条断言通过。另有 178 项相关回归分批验证通过，本批合计覆盖 329 项；不等同于运行全项目测试集。15 个改动 PHP 文件的语法与严格 UTF-8、差异检查及 app 行数基线均通过，应用层仍为 810 个 PHP 文件，没有新增文件或扩大已有超限文件。`storage/` 和 `bootstrap/cache/` 保持 `www:www 775`。

本轮不运行真实业务库升级、账单结算、供应商调用或调度任务。路由注册、PHP 语法和 app 文件行数基线单独检查。
