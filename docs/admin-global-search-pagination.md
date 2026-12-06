# 后台全局搜索分页与容量修复

日期：2026-12-06。修复前基线：`c345024`。范围为后台顶部搜索与 `GET /admin/searchlist`；不修改同路径 POST 群发受众搜索、前台购物车搜索、进阶搜索、`searchlist1` 或共享 `second_array_unique_bykey()`。

## 接口和页面契约

首次请求 `GET /admin/searchlist?value=关键词` 返回原 `data[0]` 中五个分类：`Client`、`Products`、`Tickets`、`Invoice`、`Customfields`。各类固定最多 20 条；外部 `limit` 不能放大结果。不返回全量结果或精确总数。

每类保留 `name`、`list`，新增：

```json
{
  "page": 1,
  "page_size": 20,
  "has_more": true,
  "next_page": 2,
  "prev_page": null
}
```

继续查看用 `GET /admin/searchlist?value=关键词&category=Products&page=2`。`category` 必须为上述大小写精确的分类名，`page` 必须为正整数；无效输入返回业务状态 400。单分类请求仅返回 `data[0]` 中的目标分类，不查询其余分类结果；正常认证和页面初始化仍执行。

后台各类尾部提供上一页和“查看更多”。翻页替换本类当前页，不追加；五类最多常驻 100 个详情建议项。翻页失败保留已显示结果并允许重试，按钮避免双击重复请求；关键词变更或旧请求延迟返回不会覆盖新结果。详情链接继续沿用原值。复用既有 Vue2、Element autocomplete 与请求客户端，没有新增前端依赖。

## 查询、排序和去重

复用已有 `GlobalSearch`。数据库对匹配候选的窄 ID 排序，最多返回 21 个 ID，再读取当前页的展示字段；第 21 条用于 `has_more`。主机、工单、账单的 ID 排序不携带 TEXT 展示字段，避免全部匹配数据的文本排序临时表落盘。

原 `sort()` 比较结果数组，先比较客户整数 ID，再比较固定前缀的详情 URL。因此客户端和自定义字段按客户 ID 数值排序；主机、工单、账单按客户 ID 加实体 ID 的字节字符串排序，保留 `1、10、2`，不改成数字 `1、2、10`。

本路径用最多 21 条的哈希集合替代逐条扫描增长数组的 `in_array()`，再对页内小集合使用原 PHP 排序。整数 ID 的 canonical 键和固定非数字前缀的 URL 在这些投影中与原松比较相同；没有将这一假设推广到共享 helper。

自定义字段先分页去重后的客户 ID，避免多个字段占用同一页；对选中的最多 21 位客户，用原过滤条件的独立 `LIMIT 1` 分支合并读取，保留一个匹配字段。完整旧响应测试覆盖 InnoDB/MyISAM、原生 `fieldid_relid`/`serviceid` 和升级 unique 索引，验证首匹配字段、去重、排序与分页；没有用最小字段 ID 代替旧首条规则。

认证姓名命中使用 SQL 子查询，不再先把所有认证客户 ID 取回 PHP。分页读取复用 `AdminClientScope` 的现有归属条件，避免把销售员全部客户 ID 在自定义字段分支重复展开；非分页服务调用保留原输入和范围。已对照“仅自己／允许无归属客户”的四种组合，另以 4,000 客户测试 SQL 参数不会随权限列表复制增长。

## 验证结果

全部 PHP 验证使用 PHP8.4.21、512M、www 用户和 Docker MySQL5.7.44 随机隔离库，没有 SQLite、业务库写入、真实供应商、通知或 Cron。

规模夹具五类各有 N 个匹配候选，主机／工单／账单共享同一客户，关键词 `%` 保留原 LIKE 通配符语义。原生 secondary keys 来自 legacy SQL，升级组调用实际升级服务。

| 每类候选 | 原生热请求 ms | 升级索引热请求 ms | 总响应 | 热 PHP used 峰值增量 |
|---:|---:|---:|---:|---:|
| 1,000 | 约 34 | 约 32 | 约 20 KB | 约 0.5 MB |
| 10,000 | 约 105 | 约 99 | 约 20 KB | 约 0.5 MB |
| 50,000 | p50 442.28 | p50 400.16 | 20,510 bytes | 约 0.5 MB |

1k/10k 热请求各为单样本；50k 每种索引有 10 次热样本。50k 达到本轮建议的热 p50 <500ms、峰值增量 <=16MiB；各类均 <=20 条、响应 <=256KiB。热请求实际 PDO 返回 192 行，包含各类候选 ID、页内正文、认证／配置等；候选集合不在 PHP 全量排序。所测热请求磁盘临时表为 0。初版仍携带文本排序时约 504–587ms，逐 SQL 测量定位后缩小排序投影，不通过删除慢样本达标。

50k 测量先以独立 PHP bootstrap 加载候选类，应用该同字节版本后复用有效证据；最后仅抽取销售员归属条件，超级管理员的 SQL 与排序路径未变，并另做完整权限对照和大权限列表验证。原始测量、源码哈希及此范围在 `output/f2-global-search-20261206/` 中保留，未重复跑 50k 刷新结果。

后端共 39 项、6111 次断言通过，包括：五类全分页无重复／遗漏、旧结果排序分片对照、特殊字符和 LIKE、认证姓名、重复自定义字段、隐藏商品／孤儿关联、销售权限、空范围、伪造身份拒绝、无效参数、客户数据更新、缺失工单状态、1k/10k/50k 容量预算。路由仍为 1532 条；应用仍为 811 个 PHP 文件，未新增应用类或依赖，文件长度基线没有放宽。

前端 9 项 Node 单测及真实 Chromium 流程通过，覆盖分类翻页、错误重试、双击、旧响应、详情跳转；JS API 替身不连接数据库。隔离构建及模块图／依赖图／路由／CSS 字节／资源哈希等核心断言通过。完整 `build.test.cjs` 在既有 checkout 浏览器脚本缺少必要参数处失败，该无关 SQLite 路径未运行，不能称完整前端测试集通过。

只更新顶部搜索的 Home 分包、引用该哈希的 runtime、入口和构建清单；现有 CSS、部署 config.js 和旧哈希资源保留。通过原发布工具 verify 检查本地 HTTP 入口、475 个资源哈希、54 个静态引用及 www 可读权限。

## 使用与复测

```bash
export APP_PHP=/www/server/php/84/bin/php
export PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/AdminGlobalSearchBatchQueryTest.php tests/Feature/AdminSearchScopeWorkflowTest.php
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/AdminGlobalSearchScaleTest.php
/www/server/nodejs/v24.16.0/bin/node --test resources/admin/tests/global-search.test.cjs
```

## 结果的适用范围

延迟来自本机单用户 Laravel 内核请求，缓存为 array；cold 只清应用缓存，没有清 MySQL／OS 缓存，不是生产 FPM／Redis／网络并发 SLO。索引、分布、深页 OFFSET 和 LIKE 扫描仍影响数据库成本。没有运行全项目测试集。

20 条上限限制的是记录数；保留原字段内容，未截断自定义 TEXT 或详情链接，256KiB 是所列合成字段宽度下的验收结果，不保证任意超长字段仍低于该体积。原自定义字段首条没有 ORDER BY，虽通过所列引擎／索引对照，其选择仍依赖优化计划。候选 ID 与正文是两次读取，并发变更时不提供跨语句快照保证。

仅校验当前页及第 21 条候选的状态等展示数据；没有恢复对未查询全部匹配记录的校验。共享 helper 的其他调用、进阶搜索和已退役功能均不在本批改动范围。
