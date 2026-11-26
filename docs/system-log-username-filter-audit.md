# 系统日志用户名筛选排查

## 现场复现与请求定位

用户提供页面路径：`admin/#/system-log?searchObj&page=1&limit=50&search_name=0&uid=1&request_time=1795710883063&languagesys=CN`。

系统日志页面同时支持 WEB 和 API 两种数据源。以该时间参数对应 Nginx 访问记录，`2026-11-27 00:34:43 +0800` 实际请求的是 `/admin/zjmf_finance_api/logs`。此前 `00:34:32`、`00:34:49` 同一接口请求了 `uid=0`，`00:34:35` 请求了 `uid=1`。因此应修复 API 日志接口上的缺名和零值筛选问题。

生产数据只读核验发现：

- WEB 系统日志 `activity_log.user` 有 5 个去重用户名，均为非数字；接口返回与数据库集合完全一致。
- 管理员日志 `admin_log.admin_username` 返回 1 个正常用户名。
- API 日志有 2 个去重 UID：`0` 没有关联客户，返回 `username=null`；`1` 对应客户表中的真实用户名字符串 `"1"`。
- 当前 API 日志下拉使用 `label=username,value=uid`。ElementUI 的 `currentLabel` 为 `this.label || (this.isObject ? '' : this.value)`，空用户名会回退到数字 UID。因此 `0` 来自空标签回退，`1` 是现有客户名，应保留。

CLI 与网站 PHP-FPM 核验结果一致。80、8000 端口实际提供的后台首页、SystemLog JS 均与工作区文件一致。

## 旧版对照

只读对照旧项目 `/www/wwwroot/zjmf`：

- `app/admin/controller/LogRecordController.php` 的系统、自动任务、管理员日志用户名列表，同样分别从日志字段分组取值。
- `app/admin/controller/ZjmfFinanceApiController.php:1173` 的 API 用户名列表，同样将 `api_resource_log.uid` 左连接 `clients.id`。未关联记录同样会得到空用户名。
- `app/zjmf.php:479` 的 `apiResourceLog()` 与迁移后的 `app/Support/legacy_zjmf.php:495` 一致，仅保存调用者传入的 UID；调用点使用客户身份。不能把 UID 1 推断为管理员 1，也不能把 UID 0 一律推断为系统任务。
- 旧版与当前 SystemLog、SystemAdminLog、CustomerLog、automaticTaskLog bundle 对应内容相同。WEB 下拉用用户名自身作标签和值，没有把数组索引当标签。
- 两个 API 日志接口原有 `!empty(uid)`，会把显式 `0` 当成未筛选。系统、自动任务、管理员日志的 `!empty(search_name)` 也会忽略合法用户名字符串 `"0"`。这些是沿用的旧逻辑缺陷，本次不将其描述为迁移层损坏用户名。

## 修复内容

1. 新增 `App\Support\ApiLogUser::label()`。已有名字按字符串原样显示，包括 `"0"`、`"1"`；仅 `null` 或空字符串显示 `未关联客户（UID:X）`。
2. 后台 `/admin/zjmf_finance_api/logs` 的列表及下拉共用此显示逻辑，保留 UID，并允许明确筛选 `uid=0`。
3. 后台 `/admin/log_record/api_log` 的列表及下拉采用相同显示逻辑。下拉包含实际日志中的未关联 UID，仍保持 `{id,username}` 返回结构；另一个接口仍保持 `{uid,username}`。
4. 两个 API 接口均将缺省／空字符串视为无 UID 筛选，将数字零和字符串 `"0"` 视为有效条件，列表及总数共用条件。
5. 系统、自动任务、管理员日志的 6 处用户名筛选条件改为“已传入且不为空字符串”，使用户名 `"0"` 能正常筛选。

没有修改历史日志 UID、客户姓名、管理员归属或日志写入逻辑，也没有改动全局查询兼容层。下拉继续列出相关日志中全部去重身份，不随当前页或已选择的筛选项缩小。

## 同类排查与边界

| 页面／接口 | 结果 |
| --- | --- |
| 系统日志 WEB | 原用户名列表正确；修复字符串 `"0"` 筛选 |
| 自动任务日志 | 原用户名列表与 WEB 系统日志同源；修复字符串 `"0"` 筛选条件 |
| 管理员日志 | 原用户名列表正确；修复字符串 `"0"` 筛选 |
| 系统日志 API／客户详情 API 日志 | 共用 `/admin/zjmf_finance_api/logs`，缺名显示及 UID 0 筛选已修复 |
| API 日志页 | `/admin/log_record/api_log` 的同类问题已修复 |
| 邮件、短信日志 | 使用客户对象数组等不同返回契约，未将其替换为字符串用户名数组 |

还核对了旧前端的两个状态行为：`apiType` 不写入／恢复 URL，刷新会默认 WEB；API 分支先更新 URL、后将 `search_name` 写入 `uid`，所以地址可能保留上一次 UID，而实际请求使用新 UID。以上行为旧版也存在，解释了路径与页面模式的复现差异；本次保留编译后的前端资源，未修改这些状态行为。

## 验证

- `AdminApiLogUsernameFilterTest`：两个真实 HTTP 路由共 10 个用例，覆盖缺名标签、合法数字姓名、UID 0／普通客户筛选、缺省及清空条件、分页、下拉去重；日志及客户快照保持一致，HTTP SQL 全为 SELECT。
- `AdminTextLogUsernameFilterTest`：三个真实 HTTP 路由共 6 个用例，覆盖用户名 `"0"`、清空筛选、总数与列表、下拉字符串契约及分页。修改前 3 失败、3 通过。
- 使用 SQLite 内存数据库、array 缓存及会话、sync 队列、array 邮件，由 `www` 运行，不使用生产业务数据库做写入测试。
- 真实数据只读脚本 `/tmp/zjmf-log-filter-readonly.php` 在 SQL 执行前禁止非 SELECT，验证两个 API 接口的全部／UID 0／UID 1／清空共 8 组请求，校验总数、列表归属及下拉标签。
- 生产动作核验省略会更新 `last_act_time` 的后台构造，仅运行真实查询 action；真实中间件及 HTTP 契约由隔离回归覆盖。未执行日志清理或业务写入。
- 修复后完整测试：`332 passed (2622 assertions)`；新增 16 项回归均通过。
- 修复后网站 PHP-FPM 的 8 组真实数据核验全部通过：73 条 SELECT、0 次非 SELECT 尝试、0 个缺失标签、无 FPM 错误输出。
- 路由共 1683 条，涉及的 5 个日志读取接口均保持 `GET|HEAD`；本次 5 个 PHP 文件语法及 `git diff --check` 通过。
- `storage/`、`storage/logs/`、`storage/framework/views/`、`bootstrap/cache/` 均保持 `www:www 775`。完整测试仍有既有 Request 动态属性弃用提示，未扩改该逻辑。
