# 后台业务控制器缺省值兼容修复（第 2 批）

## 基线与范围

基于 `master@d628f71`，核对 `/tmp/live_report.tsv` 中本批 15 个后台控制器的 **48 个位置、185 次运行期记录**。修复参数转换前的缺键读取，以及所涉方法相邻的空记录、字典和上游响应读取。本批不更改前台、Vue、发布产物、数据库迁移或本机 `.env`。

| 控制器 | 位置 / 记录次数 | 修复范围 |
| --- | ---: | --- |
| UserManage | 16 / 64 | 客户/记录 ID、分页、排序、用户名、币种；认证、备注、跟踪的空记录 |
| Ticket | 10 / 21 | 分页先默认再转整数；客户/主机/工单 ID、统计日期、字典及币种缺省 |
| ClientsServices | 4 / 17 | 客户及主机 ID、上游空响应、转移判空顺序和缺失语言项 |
| ZjmfFinanceApi | 3 / 15 | 可选豁免项 ID、供应商不存在、上游响应缺字段 |
| Index | 3 / 15 | 全局搜索值、日志开关类型 |
| News | 2 / 8 | 别名检查、分类保存的可选字段 |
| ConfigMessage | 2 / 10 | SMS 插件名、邮件模板关联主机缺省 |
| Common / CreditLimit / Downloads | 3 / 16 | 邮件模板类型、客户不存在、分类 ID 和相邻信用日志筛选 |
| Contract / ConfigOptions / ConfigGeneral / Sale / AdvancedOptions | 5 / 19 | 合同、配置联动、推广/销售阶梯及产品 ID |

## 业务与权限边界

- 必填客户/记录 ID 缺失时先返回对应业务错误，不选择默认客户或放宽查询；可选的豁免项编辑 ID 保留新建页面空数据语义。
- 分页在 `intval()` 前使用已有 `config('page')` / `config('limit')`，并保留显式分页、筛选和排序值；不以 `intval()` 后的 `??` 代替缺省值处理。
- 所涉客户、主机、跟踪、备注、认证和工单子接口复用现有客户范围 helper；工单转移候选部门保留来源部门可见性校验。认证身份仍来自后台会话与可信请求属性。
- 客户产品缺 `uid` 返回原有客户不存在类错误；转移先核验主机记录，再读取 `uid` 和校验客户范围；续费缺失/失效主机 ID 返回业务错误。
- 上游主机头响应失败、缺 `data.host_data`、控制按钮或部分字段时返回安全空态，保留本地主机金额，不捏造成功的远端结果。
- 转移成功路径中，旧 `useSoftDelete()` 调用在当前兼容层不可用；本地改为更新同一 `delete_time` 字段。回归断言未付账单按原意标记、已付账单不动、金额不变，未改共享查询构建器。
- 后台合同预览从合同记录读取客户 ID，替换原来只在前台存在的 `request()->uid`；检查销售范围并忽略 query 中的 `uid`。缺客户、模板或合同返回业务错误。
- 联动配置缺必填 ID 不查询根节点；无下级或父配置已删除时保留空层级响应，并保留正常 `sub_pid` 回显类型。
- 保留空字符串策略、原有错误状态风格、有效数据及金额计算；未新增 Warning 屏蔽。

## 回归与证据边界

新增 4 个 PHPUnit 文件，共 **149 项回归、4,544 次断言**：

| 文件 | 测试数 | 断言数 |
| --- | ---: | ---: |
| AdminUserManageMissingDefaultsTest | 46 | 1,017 |
| AdminTicketHostMissingDefaultsTest | 43 | 1,962 |
| AdminBusinessMissingDefaultsTest | 26 | 663 |
| AdminConfigurationMissingDefaultsTest | 34 | 902 |

回归使用 SQLite 内存库、真实 Laravel HTTP 路由和受控服务响应，覆盖缺参/失效 ID、默认及显式分页、跨客户/部门拒绝、上游失败和部分响应、正向主机转移，以及正常币种金额。控制器夹具在需要时跳过旧初始化中的外部/授权依赖；HTTP 测试保留后台登录中间件，完整 RBAC 与业务权限另外由既有全量测试覆盖。没有把这些测试声明为真实供应商或浏览器验收。

`news_type.alias` 和合同模板的 `email` / `inscribe_custom` 在隔离夹具中按既有读写契约补充；已只读核对本机数据库具有这些字段。本批不修改业务表或 Schema。信用日志的 SQLite 用例使用已有支持的 `order=a.id` 避免连接查询的排序歧义。

## 全量验证与收尾

所有 PHP 验证以 `www`、PHP **8.4.21**、`memory_limit=512M` 执行，关闭 `opcache.enable_cli` 和 `opcache.jit`；临时 `PHPRC` 同时覆盖 PHPUnit 子进程，未修改本机 PHP 配置或 `.env`。

| 检查 | 实测结果 |
| --- | --- |
| `artisan test` | **3,728 passed / 87,493 assertions**；0 failures / errors / skipped；Artisan 报告耗时 **1,247.35 秒** |
| 输出检查 | PHP Warning / Deprecated / Fatal 均为 0；JUnit 非空 system-err 为 0 |
| 隔离后端 | 7 类 MySQL guard 及 Redis 用例启用，无 Guard 跳过；独立 MySQL 5.7 socket 实例不监听 TCP |
| `route:list --except-vendor --json` | **1,670 条**，exit 0 |
| `view:cache` | `Blade templates cached successfully`，exit 0 |
| 语法及差异检查 | 15 个控制器 + 4 个测试文件 PHP 语法通过；`git diff --check` 通过 |
| 测试后源码核对 | 19 个 PHP 源码/测试文件与启动全量测试时的 SHA256 一致 |
| `storage/` | 5,967 个目录/文件，非 `www:www` 为 0，不可读写/遍历项为 0 |
| `bootstrap/cache/` | 3 个目录/文件，非 `www:www` 为 0，不可读写/遍历项为 0 |
| `public/admin/` | 995 个目录/文件，非 `www:www` 为 0，不可读/遍历项为 0；未发布或修改构建 |
| 本机 `.env` | SHA256 与 mtime 均未改变 |

收尾确认独立 MySQL 中仅剩 4 个系统数据库，关闭实例并删除本批临时 ini、Redis 可执行副本、日志、JUnit 文件和实例目录。保留输入 `/tmp/live_report.tsv` 与原有未跟踪 `output/`；不修改业务数据，不截断既有 Laravel 日志。仅本批 15 个控制器、4 个测试文件及本说明纳入本地提交，不推送。
