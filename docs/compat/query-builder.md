# ThinkPHP 查询兼容接口

本文记录 Laravel 迁移项目当前的查询契约，核对日期为 2026-12-08。旧调用入口仍为 `think\Db`、`think\db\Query`、`think\Model` 和 `App\Support\ThinkQueryBuilder`，实际 SQL 构造、绑定和执行继续使用 Laravel Query Builder。兼容层不补齐完整 ThinkPHP ORM。2026-12-08 起普通字段/条件接口拒绝隐式 SQL，原始表达式调用须显式迁移，见下文。

## 实现与入口

| 入口或职责 | 实现 | 用途 |
| --- | --- | --- |
| 静态数据库桥 | [ThinkDbBridge](../../app/Support/ThinkDbBridge.php) | `name`、`table`、原生 SQL、事务 |
| 旧查询对象 | [ThinkQueryBuilder](../../app/Support/ThinkQueryBuilder.php) | 保留 fluent API、状态和受保护覆写 |
| 条件翻译 | [Conditions](../../app/Support/ThinkQuery/Conditions.php) | 数组、闭包、逻辑分组、操作符和绑定 |
| 时间条件 | [TimeConditions](../../app/Support/ThinkQuery/TimeConditions.php) | 日期表达式与时间戳范围 |
| SQL 结构 | [QueryStructure](../../app/Support/ThinkQuery/QueryStructure.php) | 字段、连接、排序、UNION |
| 分页 | [Pagination](../../app/Support/ThinkQuery/Pagination.php) | 延迟 `page` / `limit` 状态应用 |
| 结果与聚合 | [Results](../../app/Support/ThinkQuery/Results.php)、[Aggregates](../../app/Support/ThinkQuery/Aggregates.php) | 数组行、列映射、分组计数 |
| SQL 渲染 | [SqlRendering](../../app/Support/ThinkQuery/SqlRendering.php) | 旧 `buildSql` 内联表达 |
| 集合与模型 | [ThinkCollection](../../app/Support/ThinkCollection.php)、[think\Model](../../app/Compat/Think/Model.php) | 旧集合和模型保存接口 |

`ThinkDbBridge::name('Products')` 按 snake_case 归一化名称，连接使用 Laravel 当前连接的表前缀。字符串内可附别名，例如 `name('host h')`。`table('shd_host')` 会按 MySQL 配置前缀移除一次前缀；包含 `(` 的 `table()` 参数作为已渲染的派生表，交给 `fromSubquery()`，不作为普通表名拼接。别名与原始表/字段表达式来自应用代码。

`getBuilder()` 返回当前的同一个 Laravel Builder；修改它立即影响旧查询对象。`name()` 更换查询来源，保留字段、过滤及绑定。`fromSubquery()` 使用 late static class 创建实例，不调用构造，并初始化兼容状态。没有额外的查询缓存层。

## 条件与绑定

| 形式 | 当前含义 |
| --- | --- |
| `where('id', 7)` | 等值条件，值由 Laravel 绑定 |
| `where('deleted_at', null)` | 显式 null 等值，转换为 null 条件 |
| `where('id > 7')` | 拒绝并抛 `InvalidArgumentException`，改用 `where('id', '>', 7)` 或 `whereRaw('id > ?', [7])` |
| `where(['uid' => 7, 'status' => ['neq', 'Closed']])` | 关联数组各项按外层 AND 连接 |
| `where([['uid', '=', 7], ['status', '<>', 'Closed']])` | tuple 数组；每项需 2–4 个元素 |
| `where([['uid', '=', 7, 'OR'], ...])` | 第四项仅验证为 AND/OR；外层仍按调用的 `where` / `whereOr` 语义连接 |
| `where('status', ['neq', 'Closed'], ['neq', 'Deleted'])` | 同一字段的多个比较 |
| `where('sender\|receiver', 7)` | 字段间 OR，整体加括号并保留外层条件 |
| `where(fn (\think\db\Query $q) => ...)` | Laravel 子查询 Builder 的旧类型包装；用于逻辑分组 |
| `whereOr([...])` | 数组各项在一个括号组内以 OR 连接 |
| `whereRaw('uid=:uid OR parent=:uid', ['uid' => 7])` | 按占位符出现顺序转换为 `?`，重复名重复绑定 |

字段中的竖线是实际的 `|`，表格转义不属于调用文本。`where([])` 是空操作；没有条件的数组不会形成写入范围。tuple 的列/操作符类型或数量不合法时，先完整规范化数组再抛 `InvalidArgumentException`，避免部分条件已加入。`exp` 操作符明确拒绝。

支持的旧操作符包括 `eq`、`neq/ne`、`gt`、`egt/gte`、`lt`、`elt/lte`、`in/not in/notin`、`between/not between/notbetween`、`null/not null/notnull`、`like/not like/notlike`。未列出的操作符按现有实现交给 Laravel；这不是接受任意 SQL 的接口承诺。`whereIn` / `whereNotIn` 接收数组、逗号字符串或 null，空串/null 变为空数组；经一般 `where` 的 `in` 分支对字符串使用逗号切分，边界不要与专用方法混同。

只有 `whereRaw` 将命名参数转换为位置参数；缺少的命名键绑定 null。`where(sql, bindings)` 的隐式原始 SQL 重载已经移除。同字段多比较 tuple 重载保留。普通列名（含限定列名和反引号引用）通过 `Identifiers` 白名单校验，非法字段抛异常；字段竖线的每个成员也要通过校验。`where([])`、`where('')` 仍为空操作。动态字段还须由调用方做业务白名单，标识符合法不等于允许用户读取该字段。

空字符串与 null 不互换；`0`、`'0'`、`false` 的比较值保持传入类型后交给 Laravel/数据库。应用的空字符串中间件约定见 [AGENTS.md](../../AGENTS.md)。数据库的类型转换/排序规则由所选连接决定。

三参数的末值为 null 也保留旧重载规则：例如 `where('label', '<>', null)` 会把第二参数 `<>` 当作等值比较的值，不能用来表达 IS NOT NULL；明确使用 `whereNotNull('label')` 或对应 null 操作符。

## 时间、字段、连接与排序

`whereBetweenTime(field, start, end)` 以时间戳或 `strtotime` 解析，省略 end 时是 `start + 86399`。`whereTime(field, [start,end])` 等价于 between；`between/not between` 少于两个边界时不添加条件。`whereTime(field, 'today')` 是 `field > 当日零点`，不是自动补全到当日末尾的范围。`today/d`、`yesterday`、`week/w`、`month/m`、`year/y` 按 PHP 当前时区归一化；无法解析的时间在 `normalizeTimeBound` 中变为 0。

`field(true|'*'|'')` 选全部列；普通投影只接受列名、`table.*`、可选别名与列名列表。数组可使用 `['a.id' => 'host_id']` 别名，键和值均校验。表达式须使用 `fieldRaw(sql, bindings)`；不再因为包含括号就执行 `selectRaw`。`field(field, true)` 校验排除列后读取表结构，没有保留列会抛异常，不再回退到全部列。投影方法会修改当前 Builder。

`join` / `leftJoin` / `rightJoin` 支持表别名和 `__TABLE__` token；简单比较的右侧是限定列名时使用列 ON 比较，字面值使用绑定；不匹配该语法的片段作为原始 ON SQL。表前缀由兼容层归一化，详细模式见 `QueryStructure`，不要将复杂用户表达式当作连接字段传入。

`order(null|'')` 不增加排序。`order` 只接受简单字段/限定字段及 asc/desc，支持逗号串和数组；不匹配的片段被忽略。表达式明确使用 `orderRaw`。`orderField` 用绑定参数构造 `FIELD(column, ...)`，空值列表不排序；MySQL `FIELD` 不属于可移植 SQL。`group` 只接受列名列表；`having(column, operator, value)` 使用列名校验与值绑定。聚合函数放在 `fieldRaw`，再按聚合别名筛选；复杂条件使用显式 `havingRaw`，表达式分组使用显式 `groupByRaw`。

## 分页与 UNION

兼容分页状态延迟到 `find`、`select`、`cursor` 及加入 UNION 分支时应用，保留如下优先级：

| 调用 | 应用时 offset / limit |
| --- | --- |
| `page(2)->limit(5)` 或 `limit(5)->page(2)` | 5 / 5 |
| `page(2, 3)->limit(5)` | 3 / 3；显式 page rows 优先 |
| `page('2,3')` | 3 / 3 |
| `page(2)` | 10 / 10；无 rows 和 limit 时每页 10 |
| `limit(4, 3)` 或 `limit('4,3')` | 4 / 3 |

页数至少 1；显式 page rows 至少 1。只要设置 page，其偏移规则优先于 offset。`getBuilder()`、`value`、`column`、普通聚合和 `buildSql` 不主动调用兼容分页应用器；若之前已执行 `select`，底层 Builder 上已应用的分页仍存在。不要根据仅 `page()` 后取出的底层 SQL 推断执行时分页。

`paginate(listRows, simple, config)` 直接委托 Laravel `paginate`，不是旧 `page` 状态的终结器；整数或数组 `list_rows` 决定每页数量，默认 15。`simple` 和 `config` 未在该实现中使用，结果为 Laravel paginator，未套用 `ThinkCollection` / `withAttr` 转换。

`union` 支持旧查询对象、Laravel Builder、闭包、字符串 SQL 和分支数组。闭包得到 `think\db\Query`，继承来源表而不继承主查询条件/投影；可用 `name()` 切表。Builder 分支直接交给 Laravel以保留绑定。字符串分支展开 `__TABLE__` token。第一次 UNION 将原排序及其绑定移到组合结果；最后一次 `union` / `unionAll` 的 all 标志应用于全部分支。排序、分页与计数应针对组合结果验收，不要把每分支 limit 与最终 limit 混用。

没有 `__clone` 深拷贝：`clone $query` 复制兼容对象属性，但仍共享同一个 Laravel Builder。若需要独立 Builder，调用方应显式 clone `getBuilder()` 后构造包装或重新建立查询；不要假设旧 facade 的 clone 能隔离条件。分页值属性虽独立，执行后仍可能修改共享 Builder。

## 结果转换与聚合

| 方法 | 返回值及转换边界 |
| --- | --- |
| `find(id?)` | 数组或 null；可选 id 加入当前 WHERE；`withAttr` 生效 |
| `select()` | `ThinkCollection`；每行数组，`withAttr` 生效 |
| `cursor()` | 惰性 `Generator`，逐行数组，`withAttr` 生效；不会预装载全集 |
| `withAttr(name, callback)` | 按注册顺序设置字段；callback 接收当前字段值及当前行，前一个 callback 的变更可被后一个观察；缺列初值为 null |
| `value(field, default)` | 标量；null/缺失回退 default，0/空串不回退；限定字段安全引用；函数须先用 fieldRaw 投影到别名；不应用 `withAttr` |
| `column(field, key?)` | 数组；不应用 `withAttr`，具体分支见下文 |
| `count(field)` | int；分组查询使用 Laravel 分页计数，在 SQL 中计算组数 |
| `sum` / `min` / `max` / `avg` | 委托 Laravel 聚合及原字段包装；不格式化成资金小数字符串 |

`withAttr` 重复注册同一字段会替换 callback，保留 PHP 数组键原顺序。`fetchSql(true)->find()` 返回 `['sql' => SQL]`，`select()` 返回含 `?` 的 SQL 字符串，均不执行查询；`cursor()` 没有 fetchSql 特例，仍执行查询。与此相对，`buildSql()` 内联绑定值并加外层括号，用于旧派生表拼接；它不是 SQL+bindings 对象。内联复用 Laravel `toRawSql()`，由连接按 MySQL 当前 SQL mode 转义并识别字符串字面量里的问号。新查询仍优先直接传 Builder 保留绑定。

`column` 的旧分支不是同一个 `pluck` 重载：

- 函数表达式字符串被拒绝：先用 `fieldRaw` 投影到显式别名，再调用 `column`。
- 逗号字符串且给 key：返回以结果行 key 列为键的整行数组；key 要在投影中存在。
- 逗号字符串正好两列且未给 key：以第一列值为键、第二列值为值；多于两列返回行列表。
- 单个限定字段且未给 key：投影并按列名取列表；其余使用 Laravel `pluck(field, key)`。重复键按底层 pluck/数组赋值规则覆盖。

分组 `count()` 克隆底层 Builder，保留显式投影与 HAVING 别名；仅无 UNION、无 DISTINCT、无显式投影时改选常量 `1`。计数不会把分组结果先全量读到 PHP。MySQL `ONLY_FULL_GROUP_BY` 用独立测试库覆盖，SQLite 通过不等于严格 MySQL 或锁验收。

`ThinkCollection` 支持数组访问、迭代、计数、`first/isEmpty/toArray/all` 和 JSON。`order()` 返回 `new static`，使用 PHP 比较并重新索引，不会再查询数据库；它与 SQL 排序的 collation/null 规则可能不同。

## 写入、事务与模型

`data()` 保存待写数组。`insert` / `insertGetId` / `update` 的显式数组非空时优先，否则使用待写数据。`insertAll([])` 返回 0，其余返回输入记录数量。`insert(..., replace: true)` 当前没有替换分支，仍执行普通 insert，不能据签名推断 REPLACE 语义。

`update` 没有已有 WHERE 且 payload 带 `id` 时，取 id 加入条件并从更新字段中去除。`delete(id|ids)` 追加主键条件。`update/delete/setField/setInc/setDec` 均要求底层 Builder 至少有 WHERE；缺失时抛 `InvalidArgumentException`。这只是阻止无条件写入，不验证业务用户范围或 WHERE 是否恒真。`inc/dec` 立即写入再返回原包装对象，不是延迟表达式。

`lock(true|string)` 的任意真值使用 `lockForUpdate()`；`lock(false)` 不增加锁，也不清除已经设置的锁。`strict()` 是兼容空操作。`ThinkDbBridge` 的事务方法直接委托 Laravel 当前连接；查询对象不会自行开始事务，异常和重试次数由业务用例决定。`__call` 将其他方法交给底层 Builder：返回 Builder 时转回原 facade，其余结果原样返回，未声明方法不代表已覆盖所有 ThinkPHP 语义。

`think\Model::get()` 返回已存在的模型实例或 null，省略 data 返回 null；with/cache 参数目前未用于关联装载或缓存。`name/db` 返回兼容查询对象；模型中登记的查询方法也经它执行。`save(data, where)` 保留旧分支：显式 where、已存在模型主键、payload 主键自动更新，以及显式 `isUpdate(false)` 插入；`allowField` 使用白名单或 schema 列过滤。模型实例的裸 `save()` 委托 Eloquent，不能与 Builder `update()` 的受影响行数返回混同。

## 验证定位

- [ThinkQuerySqlBoundaryTest](../../tests/Feature/ThinkQuerySqlBoundaryTest.php)：真实 MySQL 下拒绝隐式 SQL、反引号逃逸，核对无 SQL 执行及合法绑定。
- [ThinkQueryCallsiteContractTest](../../tests/Feature/ThinkQueryCallsiteContractTest.php)：AST 扫描 app 的字面量字段、单字符串及插值/拼接条件，防止新增旧契约调用。
- [QueryCompatibilityTest](../../tests/Feature/QueryCompatibilityTest.php)：显式 null、原始 where、OR 参与者及同字段多比较。
- [UnionQueryCompatibilityTest](../../tests/Feature/UnionQueryCompatibilityTest.php)：绑定、切表、UNION 类型、排序和分页。
- [ThinkQueryGroupingTest](../../tests/Feature/ThinkQueryGroupingTest.php)：分组 SQL 计数及严格 MySQL 条件测试。
- [ThinkQueryWriteGuardTest](../../tests/Feature/ThinkQueryWriteGuardTest.php)：非法条件预检、空 WHERE 和主键写保护。
- [NativeEloquentModelsTest](../../tests/Feature/NativeEloquentModelsTest.php)、[PluginLifecycleCompatibilityTest](../../tests/Feature/PluginLifecycleCompatibilityTest.php)：原模型名/空字符串及 `data()->isUpdate(false)->save()` 插入。
- [ThinkQueryResponsibilityCompatibilityTest](../../tests/Feature/ThinkQueryResponsibilityCompatibilityTest.php)、[QueryReadProjectionCompatibilityTest](../../tests/Feature/QueryReadProjectionCompatibilityTest.php)：拆分时的覆写链、共享 Builder 和结果转换边界。

以上是接口与测试位置说明；运行结果由 [拆分记录](../app-refactor.md) 记录。MySQL 专用条件未满足时的 skip 不计作通过；此文不声称覆盖业务数据库或真实并发。
