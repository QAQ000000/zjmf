# 前台读取查询修复：第一批（2026-12-06）

本批处理工单详情、信用账单详情及发票读取。购物车、OpenAPI 批量续费、后台报表等其他已发现热点留待后续批次处理。本批不改数据库结构、资金写入、开票提交或服务器模块。

## 工单详情

Home 与 OpenAPI 的普通回复、合并工单一次读取，再分别批量查询管理员和客户昵称。保留两端原有作者回退、内容、附件、响应字段、部门及归属规则，以及详情页的标记已读 UPDATE。

OpenAPI 普通回复没有 `time`，原排序数组与完整历史长度不一致，导致 `Array sizes are inconsistent`。改用两类记录都已有的 `create_time` 排序，不增加响应字段；同时补齐合并客户工单缺失头像的缺省值。升降序及相同时间的二次排序有回归覆盖。

隔离 MySQL 下，同一作者、不同作者及合并工单三种场景，1/20/100 条历史均为 Home 11 条 SQL、OpenAPI 9 条 SQL，含原有一条标记已读 UPDATE。

## 信用账单

`/credit_limit/user_invoice_detail` 的 page/limit 现在用于数据库分页，返回的 data 增加 `count`、`page`、`limit`，默认页长仍按接口原声明为 10。先统计独立子账单再读取当前页的关联数据，排序补账单 ID 以稳定翻页。子账单和明细继续按认证客户限制。

`/creditdetail` 是完整账单文档，也是浏览器下载 PDF 的数据源。该入口显式使用完整读取，不受 API 页长截断。两种读取都使用同一个专属批量读取服务，主机、商品字段、字段值、流水与余额历史不再按子账单或商品逐条查询。已用额度文档复用关联批量读取，原账单选择条件保持。

金额和历史展示保持：原始 decimal 字符串、description2、非 host 项、已删除主机回退、showorder、首字段值，以及流水后追加余额历史的次序。历史余额记录可能缺少 relid/invoice_id，因此按说明末尾的账单号批量筛选，再核对原说明后缀；读取仅限当前客户，不按说明匹配其他客户的记录。

隔离 MySQL 下，1/20/100 条商品明细均为 14 条 SQL，1/20/100 个子账单均为 13 条 SQL。`limit=1` 只读取所选一张子账单的关联。真实 SSR 验证 1/20/100 个子账单均完整进入 HTML/PDF 容器，查询数固定，SELECT 守卫、钱包/账单不变和无任务投递检查通过。完整文档仍有随明细数量增长的 HTML/浏览器渲染成本。

## 发票读取

申请页在数据库排除已有非 Reject 发票的账单，再统计与分页，不再全量读取历史后 array_slice。使用非相关子查询，保留拒绝后重开、孤儿关联、旧排序容错及总数语义。

列表按去重后的发票与账单关联批量求和，避免重复链接重复计费；详情和开票确认预览批量读取明细。税额仍先累加原值、再按原阶段舍入，管道符替换保留原确认页差异。

隔离 MySQL 下，1/20/100 条数据的 SQL 均固定：申请 4、列表 5、详情 6、确认预览 7。申请 limit=1 不随全部历史账单数增长。

## 验证方式

新增工单、信用账单与发票的真实路由查询预算回归；信用账单历史明细和发票读取另与冻结旧实现比较完整数据。覆盖分页、排序、重复关联、缺失关联、状态、金额、认证及客户隔离。所有运行使用 Docker MySQL 5.7，未使用 SQLite，未写业务库或发起真实支付、续费及业务 Cron。

最终相关回归 248 项、8,613 个断言通过，包含旧单账单详情、完整 SSR、请求缺省值、页面/OAuth、文档、工单及文件长度检查。路由仍为 1,532 条；12 个改动 PHP 文件的语法及严格 UTF-8 检查通过。既有超限文件仅缩短，并已收紧长度基线。

```bash
runuser -u www -- env APP_PHP=/www/server/php/84/bin/php \
  bash scripts/test-mysql57.sh \
  tests/Feature/ClientTicketDetailQueryBudgetTest.php \
  tests/Feature/CreditStatementQueryBudgetTest.php \
  tests/Feature/ClientVoucherQueryBudgetTest.php \
  tests/Feature/ClientSsrQueryBudgetTest.php
```

本机 CLI INI 扫描目录另设为隔离验证目录。SQL 计数是上述夹具的对应业务路径结果，不是线上整页耗时或容量保证。
