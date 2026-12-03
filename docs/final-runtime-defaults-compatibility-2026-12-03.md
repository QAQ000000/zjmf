# 剩余运行期缺省值、语言及商品周期兼容修复

## 基线与范围

基于 `master@e4d1e33`，处理 `/tmp/live_report.tsv` 剩余 **21 个位置、59 次记录**，以及任务明确要求的 API 工单日志字典和 Product 模型空保护。另修复正向回归实际暴露的下载视图常量、工单正文及相邻字段读取；不更改 Vue、构建产物、迁移、本机 `.env` 或业务数据。

| 范围 | 记录位置 / 次数 | 处理 |
| --- | ---: | --- |
| Home/Ticket | 3 / 10 | 部门缺省、可选产品关联、必填工单编号、保留客户/访客归属校验 |
| Home/UserInvoice | 2 / 13 | 必填账单 ID，充值流水 `type_zh` 使用投影回调值 |
| Home/Login | 3 / 9 | 商品类型及字典、空目录数组，二次验证缺凭据及失败追踪 |
| Home/Voucher | 3 / 6 | 详情 ID、关键词、GET 开票预览可选账单集，关联空记录 |
| Home/ViewCart | 2 / 6 | 保留已有默认参数集合，保护显式 action/keywords 读取 |
| Home/Wechat、Contract、KnowledgeBase、Down | 4 / 9 | 状态码、合同 ID、标签、下载搜索缺省 |
| OpenApi/Downloads、Api/Oauth | 2 / 3 | 缺省分类与空分类集，两个授权入口的缺省回调地址 |
| Logic/DcimCloud | 2 / 3 | 服务器 ID 回退，缺失/非数组配置项的客户端能力菜单 |

## 契约与边界

- 必填工单、账单、凭据等缺失时返回既有业务错误；部门、服务和筛选项按其原有可选语义处理。工单、账单、发票、合同保持可信登录客户范围，query 中的 `uid` 不能替换认证身份。
- 工单创建关联所请求的 `service`，按当前客户过滤；打开工单页读取当前客户，而不是第一条客户记录。详情缺头像、姓名、关联产品或字典值时返回安全空态。
- `ticketContent()` 初始化拼接字符串并接受空正文，保留原段落格式；没有用测试替身隐藏实际详情解析。
- 充值记录查询为 `b.type as type_zh`，映射直接使用闭包 `$value`，金额表达式不变。GET 开票预览未传 `invoice_ids` 仍为正常空态，提交操作继续要求有效客户资料和账单。
- 二次验证缺失/非字符串凭据保留统一错误与验证码追踪；已有加密密码、图形挑战、发送渠道及缓存用例继续验证。
- API 工单回复读取已经存在于 `get_system_langs()` 后台字典的 `Ticket_admin_reply`，不再读取不存在的控制器属性；解析用户使用当前工单 ID，SMS 参数不再覆盖回复附件。
- 下载 API 的非空列表不再直接读取未定义的视图常量；有定义时保留原链接格式。
- Product 缺商品、无效/非数组 JSON 或缺少有效周期配置返回空周期/false；周期价格需存在且为非负数，设置费需为数字。合法零价周期、明确免费模式和原有小时/天等直接周期保留；不扩大价格校验原有接受的商品模式，不改价格计算。
- DCIM 云客户端菜单先将配置项归一为数组，保留数值 `0` 的有效能力；服务器 ID 按 `serverid`、`id`、`0` 回退。
- 未扩大 Warning 屏蔽范围，未改空字符串中间件策略、鉴权属性来源或金额计算公式。

## 回归证据

新增 **141 项 PHPUnit 回归、2,566 次断言**，分布于：

| 测试文件 | 用例数 | 断言数 |
| --- | ---: | ---: |
| HomeTicketInvoiceFinalDefaultsTest | 33 | 1,036 |
| HomeLoginCartFinalDefaultsTest | 35 | 487 |
| HomeDocumentsFinalDefaultsTest | 26 | 675 |
| FinalProductCloudDefaultsTest | 36 | 210 |
| FinalApiLanguageDefaultsTest | 11 | 158 |

主要前台/API 用例经过真实 Laravel HTTP 路由、JWT/会话/客户归属条件和真实 SQLite 查询；访客内部条件另直接调用控制器验证，HTTP 入口仍保持未登录 405。异步通知、微信等出站传输使用隔离替身，不声明真实第三方平台验收。Product 调用真实 Eloquent 方法；DCIM 非数组配置在独立 PHP 进程中提供受控模块参数，未更改真实 Host 模型。语言回归使用原始 API 控制器和实际字典，覆盖 SMS 开关两种情况及附件不丢失。

## 全量验证与收尾

以 `www`、PHP **8.4.21**、`memory_limit=512M` 验证，`opcache.enable_cli=0`、`opcache.jit=0`；临时 `PHPRC` 同时约束测试子进程，本机 PHP 配置不变。

| 检查 | 实测结果 |
| --- | --- |
| `artisan test` | **3,869 passed / 90,058 assertions**；0 failures / errors / skipped；Artisan 报告耗时 **719.87 秒** |
| 运行输出 | PHP Warning / Deprecated / Fatal 均为 0；JUnit 非空 system-err 为 0 |
| 隔离 MySQL / Redis | 7 类 MySQL guard 与 Redis 用例启用，无跳过；MySQL **5.7.43**，`ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES`，独立 socket 且不监听 TCP |
| `route:list --except-vendor --json` | **1,670 条**，exit 0 |
| `view:cache` | `Blade templates cached successfully`，exit 0 |
| 语法与差异 | 16 个业务 PHP 文件、5 个测试文件、2 个夹具语法通过；`git diff --check` 通过 |
| 测试后源码核对 | 23 个 PHP 文件与启动全量测试时的 SHA256 一致 |
| `storage/` | 5,967 个目录/文件，非 `www:www` 为 0，不可读写/遍历项为 0 |
| `bootstrap/cache/` | 3 个目录/文件，非 `www:www` 为 0，不可读写/遍历项为 0 |
| `public/admin/` | 995 个目录/文件，非 `www:www` 为 0，不可读/遍历项为 0；构建未修改 |
| 本机 `.env` | SHA256 与 mtime 均未改变 |

独立数据库用例结束后仅剩 4 个系统数据库；收尾关闭实例并删除本批临时配置、Redis 副本、日志、JUnit 和实例目录。保留输入 `/tmp/live_report.tsv`、历史未跟踪 `output/` 和既有 Laravel 日志。不更新业务数据库、不推送，仅创建本批本地提交。
