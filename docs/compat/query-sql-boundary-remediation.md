# 查询兼容层隐式 SQL 边界修复

本轮确认的是通用查询 API 能执行调用方提供的 SQL，不是已证明有未授权 HTTP 注入点。修复让列名/普通条件参数与原始 SQL 分开，保留受信任代码所需的显式 Raw 能力。

## 收紧的接口

- 非空单字符串 `where(sql)` 及 `where(sql, bindings)` 不再隐式调用 `whereRaw`。键值、tuple、闭包、显式 null 和同字段多比较保留。
- `field` 只接受简单列名、限定列名、通配符和可选别名；数组键和值同样验证。函数、子查询、注释、任意表达式必须使用 `fieldRaw`。
- `wrapCol` 验证标识符每个片段后再引用，不再将含未转义反引号的字符串包入 `DB::raw`。同一规则覆盖 WHERE/NULL/IN/BETWEEN/时间条件、聚合、限定列读取、分组和 FIELD 排序；布尔连接词限定 AND/OR。
- `value`、`column` 移除检测到括号即执行原始投影的分支；先 `fieldRaw('表达式 AS alias', bindings)`，再 `value('alias')` 或 `column('alias')`。
- `having(column, operator, value)` 使用结构化条件；复杂表达式用显式 `havingRaw`。排除投影无保留列/表结构读取失败时不再回退 `*`。
- 表/别名及 JOIN 表别名通过标识符校验。保持限定列引用不被 Laravel 表前缀改写为不存在的别名。
- `buildSql()` 内联复用 Laravel 的 `toRawSql()`，避免自行 addslashes/逐个替换问号。测试覆盖引号、反斜线、值中的问号、普通与 `NO_BACKSLASH_ESCAPES` 模式，以及派生表中的嵌套条件。

## 调用迁移

硬编码的汇总、日期、拼接表达式迁移到 `fieldRaw`；原字面量条件改为 `whereRaw`。Cron 的动态时间条件改用参数绑定。旧报表对照夹具只调整 API 拼法，不改表达式或计算公式。

优惠码有效期筛选改为绑定当前时间；同步候选排除名单改用 `whereNotIn`。

主题商品筛选不再拼接 `IN (...)` SQL 后缀，一级/二级分组和商品 ID 使用 `whereIn` 绑定；按二级分组筛商品改传结构化参数。顺带移除两处投影末尾逗号，使其符合普通字段契约。

新增 `ThinkQueryCallsiteContractTest` 使用现有 PHP Parser 扫描 app 字面量字段、单字符串条件，防止旧契约重新进入源码。它不是完整的数据流或污点分析，不能替代动态输入来源审查。

本轮没有改动第三方业务驱动或 servers 模块，没有新增生产依赖、数据库迁移或前端代码。已有超长文件中的调用点只改 API 名称，不增加其行数；文件行数基线检查保持无增长。新增实现和测试均小于 600 行。

## 原始 SQL 的边界

`fieldRaw`、`whereRaw`、`orderRaw`、`havingRaw`、`groupByRaw`、`getBuilder`、原生 query/execute 仍是受信任代码接口，不会把传入 SQL 变安全。旧 JOIN 条件字符串、字符串 UNION 分支、派生表 SQL 也仍属于 SQL 接口，禁止接收或拼接未验证的外部输入。普通标识符通过语法校验也不表示获得读取任意字段的业务权限，动态列必须有业务白名单。

此修复不声称“全项目不可能 SQL 注入”，也没有把扫描描述的查询原语误记为线上被利用事件。

## 验证

证据目录：`output/query-sql-boundaries-20261208/`。

- `security.log`：首轮 39 项、236 条断言通过；攻击参数在执行查询之前抛异常，验证查询日志为空。
- `regression-final.log`：12 个指定测试文件，144 项、5091 条断言通过，无失败/跳过。涵盖查询行为、写保护、分页、UNION、商品目录、报表与 Cron 候选语义；报表与旧逻辑逐值比较。
- `callsites-theme.log`：31 项、812 条断言通过，验证 app 字面量调用与结构化主题分组筛选。
- `rendering-final.log`：补充内联渲染和派生表后，59 项、359 条断言通过。
- `business-final.log`：8 个业务专项文件，147 项、17355 条断言通过，无失败/跳过。覆盖开单、账单汇总、主机选择、购物车、流量、工单自动回复、全局搜索及列表分页。
- 真实后台：`output/playwright/query-sql-admin-sweep-final-20261208/result.json`，216/216 路由通过，零 PHP 运行时问题；首轮实际抓出的优惠码条件遗漏已修复。
- 真实前台：`output/playwright/query-sql-home-sweep-20261208/result.json`，48/48 页通过，零 PHP 运行时问题。

以上使用 PHP 8.4 和隔离 Docker MySQL 5.7；没有使用 SQLite，也没有对业务库运行攻击探测或业务 Cron。前端没有修改，未重复跑全量前端单测；全项目 PHP 套件未全跑。

早期失败报告保留：旧 MySQL 对照夹具的隐式表达式调用已迁移，MySQL 聚合返回类型按实际值核对；扩展业务回归曾因旧测试写共享 `/tmp` 文件的权限中断，增加可指定的测试产物路径后复测，未跳过任何失败用例。
