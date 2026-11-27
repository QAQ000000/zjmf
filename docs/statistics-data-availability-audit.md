# 收入排名与年度统计无数据核验（2026-11-27）

基线 `877b09b`。核验页面：`/admin/#/revenue-ranking`、`/admin/#/annual-statistics`。

本文保留当时的只读核验结果；随后获授权修复的年度边界、币种排名和加载收尾，见 [统计边界与币种排名修复](statistics-boundaries-and-currencies-fix.md)。

## 当前结论

本机当前两个页面为空，是交易流水为空。并非先前的空响应修复隐藏了非空记录。

真实 MySQL 核验使用 `www` 用户，显式设置会话事务为只读，所有业务查询都是 SELECT，最后回滚只读事务；未插入流水或修改账单状态。只记录汇总，不保存客户身份、密钥或数据库连接信息。

| 只读证据 | 结果 |
| --- | --- |
| `shd_accounts` 全表记录，包含软删除 | 0 条 |
| 启用客户 | 6 个 |
| 默认货币 | CNY，默认标记为 PHP 原生 int 1，排除严格类型比较不匹配 |
| 未删除已支付账单 | 1 张，subtotal/credit 均为 1.00 |
| 已支付账单关联的余额抵扣流水 | 1 条，金额 1.00 |
| 全部余额变动记录 | 2 条，与交易流水不同 |

`ReportsController::rankForwardClient()` 读取启用客户关联的未删除 `accounts`，返回 `status:200, data:[]`。

`getYearIncomeStatistics()` 返回 `status:200, data:{year_count:[],year_count_num:0}`；`getYearIncomeStatisticsForChart()` 返回默认货币 CNY、空年份和空图表序列，无流水的 SQL SUM 值为 null。三项均在当前真实数据库的只读事务中直接执行现有方法核验。此操作没有创建后台登录会话，不代替登录浏览器验收。

这三个接口统计交易流水；已支付账单或余额抵扣不自动等于新增现金收款。没有为了填充页面而生成交易流水，也没有改成按账单或余额记录计算收入。

## 新旧代码和前端核对

- 排名：`GET /admin/forward_client`，没有默认日期筛选，直接消费 `data[]`。
- 年度表：`GET /admin/year_reports`，默认每页 50 条，没有年份筛选，消费 `data.year_count` 和 `year_count_num`。
- 年度图和汇总：`GET /admin/year_reports_chart`，消费 `data.all`、`chart.years`、`chart.list[].data`。
- 当前实际使用的 RevenueRanking、AnnualStatistics 两个 chunk 与 `/www/wwwroot/zjmf` 对应旧版内容完全一致。执行真实发布组件验证，非空排名、月份行、非零汇总和图表序列均能进入对应表格/图表，没有额外过滤。
- `df81a7e`、`9ad0e8a` 只初始化空返回结构，没有改变这三项统计的查询条件。
- 既有 `RevenueRankingCompatibilityTest`、`AnnualReportsCompatibilityTest` 共 8 项、212 个断言通过，包含实际路由、登录边界、空结果和正常非空统计；数据库使用 SQLite 内存库。

## 独立复现的旧版边界

这些问题在旧版也存在，且不能解释当前流水表 0 条导致的空页。本轮仅核验和记录，未改变统计口径或业务代码。

| 边界 | 隔离库复现结果 | 位置 |
| --- | --- | --- |
| 12 月 31 日中午有收入 100 | 表格和总计为 100，12 月图表为 0；年终范围结束于当天零点 | `ReportsController::getStatisticYears()` |
| 2010 年只有 USD，2025 年才有 CNY | CNY 图表出现额外的 2010 年全零序列，年份查询未限制币种 | `getStatisticYears()` 年份查询 |
| 某年只有退款标记流水 | 表格和汇总有金额，图表无该年份；年份查询与月汇总的退款条件不同 | `getStatisticYears()` 年份查询 |
| 同一客户有 CNY 100 与 USD 100 | 排名合计 200，并仅显示一个币种符号；需要明确跨币种业务口径 | `ReportsController::rankForwardClient()` |
| 统计请求失败 | 原前端部分业务失败、网络异常没有 loading 收尾；成功空响应则能结束加载 | 两个发布组件的请求处理 |

核验采用临时内存库及真实方法/组件调用，未进行真实支付、退款或登录浏览器操作。
