# 视图控制器缺省参数与 OAuth 会话兼容修复（第 1 批）

## 范围与依据

本批依据 `/tmp/live_report.tsv` 的运行期记录核查指定的 6 个控制器，共对应 56 个位置、327 次记录。该文件包含其他控制器的记录，未纳入本批的业务入口不作为已修复或已验收项目。

实际工作基线为 `master` 的 `6cf4f34`，其父提交为任务所述的 `652b329`；保留已完成的上游购物车响应契约修复。本批不改 Vue、构建产物、迁移、本机 `.env` 或业务数据库。

| 控制器 | 记录位置数 | 记录次数 | 处理 |
| --- | ---: | ---: | --- |
| Admin/ViewClientsController | 40 | 220 | 18 个客户 ID 守卫、分页/币种/标签/类型缺省值、时间类型和优惠码响应来源 |
| Admin/ViewBusinessController | 4 | 30 | 分页、订单 ID、按钮标题，稀疏筛选参数与空搜索列表 |
| Admin/ViewWorkorderController | 4 | 24 | 分页、状态、部门 ID，部门不存在时的空编辑数据 |
| Admin/ViewResourceController | 2 | 14 | 标签、分页和资源 ID 缺省值 |
| Home/ViewClientsController | 4 | 23 | 账单/工单/信用账单/批量续费缺 data 的返回 |
| Home/OauthController | 2 | 16 | 未初始化或部分 OAuth 会话 |

## 行为与边界

- 后台缺失、空值或零值 `uid` 继续返回“缺少必须参数”，在加载客户业务数据之前结束；已有客户范围与业务控制器鉴权保持有效。
- 分页及标签保留原有缺省值和显式输入的含义。订单详情缺 ID 时仍由 `Order::read(0)` 返回业务错误；不读取任意订单。
- 时间类型取自 `getTimetype()`，优惠码取自 `getPromoCode()`，不再从销售列表或支付网关响应读取无关字段。
- 前台详情及相邻同模式接口缺失 `data` 时使用空数组，货币符号与二维码字符串使用空字符串；推介激活标记为标量 `0`，列表同步处理缺失的行集和分页元数据。信用账单补充可信认证 `uid` 条件；不存在或不属于当前客户的账单跳转信用账单列表。
- 对 `useCreditPage()` 的拒绝响应停止后续支付拼装，显示原业务错误并保留账单原额，不用零金额掩盖接口失败，也不继续调用 `startPay()`。
- OAuth 未经过初始化时返回站点，缺少绑定模式时保留既有模式 `0`；邮箱/手机绑定缺少 OAuth 标识时按原错误契约拒绝，不进入账户绑定。
- 未增加 Warning 屏蔽，也未更改金额计算、认证属性来源或空字符串兼容策略。

## 回归证据

| 新增回归文件 | 测试数 | 断言数 |
| --- | ---: | ---: |
| AdminClientViewDefaultsTest | 34 | 360 |
| AdminAuxiliaryViewDefaultsTest | 27 | 274 |
| HomeViewOAuthDefaultsTest | 68 | 569 |
| 合计 | 129 | 1,203 |

后台回归经过 Laravel HTTP 路由及后台登录中间件，业务接口响应使用受控夹具。前台回归调用真实视图方法，并使用原生 Blade 渲染五类缺数据详情及四类余额预览片段；同时校验正向数据与金额字段、跨客户访问和 OAuth 会话空态。相邻入口覆盖充值、提交工单、发票详情/抬头编辑、下载、API 管理、认证失败、推介及消息/工单空列表。隐藏的 Developer apps/appincome 方法仅作同模式默认值处理，未新增路由或声明动态验收。这里不声明真实供应商、第三方 OAuth 平台或独立浏览器的验收结果。

## 全量验证与收尾

所有 PHP 验证使用 `www`、PHP **8.4.21**、`memory_limit=512M`、`opcache.enable_cli=0`、`opcache.jit=0`。临时 `PHPRC` 同时关闭 PHPUnit 子进程的 CLI OPcache/JIT；本机 `.env` 不变。

| 检查 | 实测结果 |
| --- | --- |
| `artisan test` | **3,579 passed / 82,948 assertions**，0 failures / errors / skipped；Artisan 报告耗时 **730.77 秒** |
| 运行时输出 | PHP Warning / Deprecated / Fatal 均为 0；JUnit 非空 system-err 为 0 |
| 隔离数据库/缓存 | 7 类 MySQL guard 与 Redis 用例均启用；独立 MySQL **5.7.43** socket 实例，全局模式 `STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY` |
| `route:list --except-vendor --json` | **1,670 条**，exit 0 |
| `view:cache` | `Blade templates cached successfully`，exit 0 |
| PHP 语法与 diff | 6 个控制器、3 个新增测试文件语法通过；`git diff --check` 通过 |
| `storage/` | 5,966 个目录/文件，属主异常 0，不可读写/遍历项 0 |
| `bootstrap/cache/` | 3 个目录/文件，属主异常 0，不可读写/遍历项 0 |
| `public/admin/` | 995 个目录/文件，属主异常 0，不可读/遍历项 0；内容未修改 |
| 环境保持 | `.env` SHA256 与 mtime 均未变；最终测试后 9 个 PHP 源码/测试文件哈希均未变 |

临时测试使用 SQLite 内存库与独立 MySQL/Redis，未修改业务数据库。收尾关闭独立 MySQL，删除本批临时配置、日志、测试结果与实例目录；保留用户提供的 `/tmp/live_report.tsv` 和历史未跟踪 `output/`。仅本批源码、测试和此说明纳入本地提交，不推送。
