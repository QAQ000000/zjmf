# 合同列表、新闻与帮助分类的关联查询优化

日期：2026-12-06。

## 改动范围

- Home `/contract/host`：分页后一次读取本页已有有效合同的主机 ID，保留原来排除主机与扣减总数的行为。
- Home `/contract/contract`：批量读取本页待邮寄合同的账单关联，保持原联表首条匹配的取值规则。
- Admin `/admin/contract/tpl`：当前页模板的已签/待签数量分别聚合，商品名一次读取，按原 CSV 顺序组装链接。读取编排复用现有 `Logic\Contract`，后台控制器由 656 行缩至 617 行。
- `ContentViewData::cateList()`：新闻、帮助的可见文章数量按分类聚合，供主题、前台页面和 OpenAPI 复用。
- Home `/news/catelist`：批量统计每个分类的全部文章数，保留原分类树组装行为。
- Home `/news/notice`：用现有 Laravel Builder 的 `unionAll()` 合并原“每类最多 5 篇”的查询。

没有新增应用层文件、依赖、共享缓存或数据库结构。关联读取仅使用当前页或当前分类集合；每次调用重新读取。

## 查询证据

全部数据库验证使用 Docker MySQL 5.7.44 的随机隔离数据库、`shd_` 前缀及原生列。测试保留旧实现作完整响应对照，并使用原索引、升级索引及原 MyISAM 引擎验证顺序兼容。

| 场景 | 原查询数（1 / 20 / 100） | 优化后 |
| --- | --- | --- |
| 合同实例列表，同一已认证请求内调用 | 5 / 24 / 104 | 5 / 5 / 5 |
| 合同申请主机列表，同一已认证请求内调用 | 5 / 24 / 104 | 5 / 5 / 5 |
| 后台模板核心读取，每模板一个商品 | 5 / 62 / 302 | 4 / 4 / 4 |
| 新闻或帮助分类核心读取 | 2 / 21 / 101 | 2 / 2 / 2 |
| 每类最多 5 篇帮助，核心读取 | 2 / 21 / 101 | 2 / 2 / 2 |

后台同模板 20 个商品也只查询商品表一次。空页、空分类会跳过关联查询。

真实 HTTP 预算包含认证、中间件和控制器构造器：

- Home 两个合同接口：1 / 20 / 100 条记录均为冷缓存 8 次、热缓存 6 次 SQL。
- 后台模板接口：1 / 20 / 100 个模板及独立/共享商品，均为 7 次冷缓存 SQL。
- QRuser `/contract`、`/contracthost`：真实页面和布局在 1 / 20 / 100 条记录时均为 19 次冷缓存 SQL。
- OpenAPI `/openapi/news`、`/openapi/knowledgebase`：1 / 20 / 100 个分类均为 7 次冷缓存 SQL。
- QRuser `/news`、`/knowledgebase`：真实页面、布局和分页在 1 / 20 / 100 个分类时均为 15 次冷缓存 SQL，每页 20 篇文章。

核心读取、同请求重复调用和完整 HTTP 的计数边界不同，不能直接混用。测试对读取路径启用 SELECT 守卫。

`/news/notice` 固定的是 SQL 往返次数：UNION 分支数仍随分类数量增长，最多返回 5N 条文章。MySQL 5.7 无窗口函数；使用原查询分支保留无显式排序时的选取顺序，同时避免把每类所有文章读入 PHP。没有声称此路径数据库工作量恒定。

## 保留的行为

合同关联保持原过滤差异：主机列表仍在分页后排除有非零状态合同的主机，总数仍按当前页排除数扣减；待邮寄账单关联不增加原先不存在的明细客户、删除标志或账单状态筛选。多条账单关联沿用原联表的首条结果，缺失关联保持 `null`，其他状态不增加 `invoice_id` 字段。

首账单的选择会受既有索引影响，不能擅自改为最小明细 ID 或账单 ID。已分别用原索引与升级后的 `(rel_id, type, invoice_id)` 索引、逆序账单验证新旧完整响应一致。

后台模板计数仍为 `signed = [1,3,4,5]`、`sign = 2`，不加客户或删除筛选。商品名和模板字段保留原 HTML 实体解码；CSV 顺序、重复商品和链接中的原 ID 文本均保持，缺失商品跳过。非标准历史 ID 文本继续使用原 MySQL 比较查询，同次调用按不同文本复用结果；普通数字 ID 批量读取，因此这类异常历史文本可能增加少量查询。

分类统计只计直接分类的文章，不递归合并后代；主题分类只筛分类/文章 `hidden`，不新增 `status` 筛选；`/news/catelist` 仍统计全部文章。该接口原来的同父节点只保留最后一个子节点的组装行为保持，本批不改变分类响应结构。每类帮助的上限、原记录顺序、空分类和文章字段也保持。

客户身份仍来自认证；合同客户筛选、基础合同、状态标签、日期格式、金额字符串、分页与输入身份隔离都有旧实现对照。签署、邮寄、取消、下载和 PDF 生成逻辑不属于本批修改范围。

## 验证

新增核心回归：

- `ContractListBatchReadTest`、`ContractListsBeforeBatch`：合同与申请主机的完整旧响应、1 / 20 / 100 查询预算、两种索引、缺失关联、状态、过滤和权限。
- `AdminContractTemplateQueryBudgetTest`、`AdminContractTemplatesBeforeBatch`：完整后台认证、状态聚合、商品链接、CSV 异常、分页与当前页关联范围。
- `ContentCategoryBatchReadTest`、`ContentCategoriesBeforeBatch`：新闻/帮助统计、树形兼容、每类前 5 篇、InnoDB/MyISAM、真实索引及 OpenAPI 响应。
- `ContractListSsrQueryBudgetTest`、`ContentCategoriesSsrQueryBudgetTest`：真实页面数据与旧实现一致，DOM 行数、金额、分类数量、转义及框架验证。

```bash
runuser -u www -- env APP_PHP=/www/server/php/84/bin/php \
  PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini \
  bash scripts/test-mysql57.sh \
  tests/Feature/AdminContractTemplateQueryBudgetTest.php \
  tests/Feature/ContractListBatchReadTest.php \
  tests/Feature/ContentCategoryBatchReadTest.php \
  tests/Feature/ContractListSsrQueryBudgetTest.php \
  tests/Feature/ContentCategoriesSsrQueryBudgetTest.php
```

相关旧测试只做必要 MySQL 夹具适配，保留业务断言。未执行 SQLite，未写业务库或执行真实签署、邮寄、供应商和 Cron 操作。

最终相关回归分批共 126 项、8644 条断言通过：合同核心及相关兼容 92 项，内容及真实 SSR 33 项，OpenAPI 新闻/帮助缺省参数 1 项。不是全项目测试集。15 个改动 PHP 文件的语法与严格 UTF-8、差异检查及 app 行数基线均通过；路由仍为 1532 条，应用层仍为 810 个 PHP 文件。`storage/`、`bootstrap/cache/` 保持 `www:www 775`。
