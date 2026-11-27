# 前台提现与关联代码特征排查（2026-11-27）

基线：`00f0603`；迁移项目使用 Laravel 13 / PHP 8.4，旧版 `/www/wwwroot/zjmf` 只读对照。

## 从现象提取特征

本次报错是 `POST /withdraw` 返回 HTTP 405，提示仅允许 GET/HEAD。真实调用链是默认主题 `affiliates/affiliates.tpl` → `assets/js/modal.js::getModal()` → `UserAffiliateController::withdraw()`。旧版 `data/route/home.php` 明确声明大写 `Route::POST("withdraw", "home/user_affiliate/withdraw")`；当前控制器已经迁移，但路由遗漏，GET 实际由页面兜底匹配。

前台此处是推介佣金申请，使用 `affiliates`、`affiliates_withdraw`；与上一轮后台缺失实现的“收益提现”不是同一业务。恢复已有佣金处理代码，不把申请替换为 501，也不添加新的提现规则。

| 代码特征 | 组合核验方式 | 确认结果 |
| --- | --- | --- |
| 路由方法大小写不同，迁移时遗漏 | 忽略大小写对比旧显式路由；再检查实际前端 method/path、当前目标方法及鉴权分组 | `POST /withdraw`、`GET /user_logdcims` 两处确实漏迁 |
| GET 页面兜底掩盖缺失接口 | 使用真实 Laravel 路由集合和编译集合匹配，不把 GET/HEAD 当作保存接口的原方法 | 提现 POST 修复前真实 HTTP 复现 405；新接口均保留 `zjmf.check` |
| 基类只留属性，遗漏原初始化 | 搜索 `$this->lang[...]`，核对旧 HomeBase 初始化和当前前台字典配置 | 前台基类 `$lang` 一直是空字符串，六类真实构造器均复现；成功日志会报 PHP 8 类型错误 |
| `catch` 内先返回、再回滚 | 组合搜索 `catch` / `return` / `rollback`；在写入后注入数据库异常或 PHP Error | 前台/OpenAPI 申请及后台佣金处理存在不可达回滚，余额或审核状态会留在半完成状态 |
| 在反复打开的弹窗里追加委派事件 | 执行真实 JS，两次打开后单击，记录实际 AJAX 次数及错误反馈 | 原通用 modal 一次点击发送两次 POST；HTTP 错误静默；空 JSON 响应抛异常 |
| 可选请求字段直接索引、AND 后追加 OR | 使用真实 JS 参数，构造不同客户、产品、日志类型，再比较列表与总数 | 主机日志直接调用缺参数时报错；子账号 OR 条件会越过所有者或产品条件 |
| 管理后台业务客户 ID 与可信认证字段同名 | 核对 Think Request 属性读取、后台登录属性及真实前端提交字段 | 佣金修改使用 `$this->request->uid` 得不到目标客户；改读明确的业务参数，管理员仍来自会话 |

## 批量筛选与排除

对旧版 `home.php`、`openapi.php` 的显式路由进行忽略大小写、参数路径归一化的静态对照，再核对控制器与当前主题。此统计不包含 `controller/resource` 的隐式展开；其恢复由已有路由审计和回归覆盖。

- Home：旧显式声明 498 条，当前基线显式声明 392 条，初筛未匹配 164 条。复核后，150 条属于整类及默认主题均未迁移的 V10Cart，3 条属于 HTML 兜底参数形态差异，9 条目标功能或方法缺失，只有 2 条属于当前有方法且有真实调用的路由遗漏。
- OpenAPI：旧显式声明 138 条，当前基线显式声明 137 条，唯一候选 `/document` 已在 `bootstrap/app.php` 专门注册，排除。
- 前台字典消费：Home 中 11 个控制器、67 行；OpenAPI 中 7 个控制器、37 行。这是消费代码数量，不代表各条业务都完成端到端验收。
- `catch` 内直接返回后回滚精确搜索命中四处，集中在 Home/OpenAPI/Admin 的佣金控制器；逐处使用隔离故障验证后修复。
- 旧版提现模板和通用弹窗也存在重复事件、失败静默等缺陷；这些是已复现的旧缺陷，不归因为 Laravel 路由本身。

同名 `uid` 的扩展搜索共命中后台 7 行，只有佣金修改使用受可信身份保护的 Think Request。上游客户摘要/开通等代码使用全局 Laravel `request()`，实际前端也传目标客户 `uid`，排除；TestController 命中不可达调试段，排除。合同页面的两处命中也不是此 shim 问题，但真实任务队列调用只传合同 `id`、后端依赖 `uid`，属于旧版也存在且尚未隔离复现的独立候选，本轮未修改。

没有为缺失的 V10Cart、支付查询、旧发票等方法注册空路由，也没有使用 `Route::any()` 一次性放宽接口。

可复用的组合搜索：

```bash
rg -n -i 'Route::(post|any|get|put|delete)\(' /www/wwwroot/zjmf/data/route/home.php routes/home.php
rg -n -i 'withdraw|user_logdcims|getModal' routes app/Http/Controllers public/themes/clientarea/default --glob '*.php' --glob '*.tpl' --glob '*.js'
rg -n '\$this->lang\[' app/Http/Controllers/Home app/Http/Controllers/OpenApi
rg -n -U --glob '*.php' 'catch\s*\([^)]*\)\s*\{\s*return[^;]*;\s*[^\n]*rollback\(' app/Http/Controllers app/Services
rg -n 'whereOr\("usertype"|\$param\["(page|limit|orderby|id)"\]' app/Http/Controllers/Home/RecordLogController.php
rg -n 'getModal|customSureBtn|\$\(document\)\.on|error:|complete:' public/themes/clientarea/default/assets/js/modal.js
rg -n '(request\(\)|\$this->request|\$request)->uid\b' app/Http/Controllers/Admin --glob '*.php'
```

## 修复和验证

- 恢复两条实际使用的前台路由，限定旧业务所需 HTTP 方法，保持客户登录校验；测试普通与编译路由集合，确认 GET 不会执行提现写入。
- 在共享 HomeBase 初始化前台日志字典，保留现有 Home/OpenAPI 业务对 `$this->lang` 的使用，不新增旧框架 hook 或视图副作用。
- 缺少佣金账户时返回原有余额不足错误；数据库异常或 PHP Error 均先回滚再返回，覆盖前台/OpenAPI 申请、后台审核与佣金修改。
- 后台佣金修改明确读取目标客户参数，支持提交 0；缺省或清空字段保留原值。保留旧字段的数值转换，未重写提现审核或计价规则。
- 主机日志兼容真实 JS 的 `hid` 与内部视图的 `id`，补齐可选分页/排序参数；客户、主机、日志类型条件始终参与过滤；列表和总数共用相同条件。
- 通用前台弹窗仅替换本模块委派事件，提交和成功回调等待期间防重复提交；业务、HTTP、JSON 或网络失败提示原因并恢复按钮。更新模板中的脚本内容哈希，其他二次验证函数保持原样。

测试使用 SQLite 内存数据库、array cache/session/mail 和 sync queue；不执行真实提现、审核、扣款或上游调用。真实 JWT 请求进入现有前台路由及中间件；后台测试保留 AdminCheck，省略无关后台页面构造钩子。

```bash
runuser -u www -- /www/server/php/84/bin/php artisan test --compact --no-ansi --do-not-cache-result
runuser -u www -- /www/server/php/84/bin/php artisan route:list --except-vendor --json
node tests/Frontend/client-modal.cjs
node tests/Frontend/withdrawal-loading.cjs
node tests/Frontend/permissions-tree.cjs
node tests/Frontend/dashboard-charts.cjs
git -c core.whitespace=cr-at-eol diff --check
```

- 提现与佣金流程专项：22 项、371 个断言通过。修前复现冻结后写入失败不回滚、PHP Error 未捕获、缺账户空访问、后台审批状态不恢复，以及目标客户参数与零值保存错误。
- 日志专项：8 项、184 个断言通过；修前 7 项失败，复现主机日志总数 6 而非 2、通用日志总数 8 而非 6，以及真实 JS 缺省参数报错。
- 前台字典初始化：新增 6 类真实构造器检查修前全部失败、修后通过；既有语言和初始化测试一并通过。
- 真实前台弹窗 JS：15/15 通过，原脚本为 4/15；相邻前端回归为后台提现 19/19、权限树 10/10、首页图表 7/7，共 51 项。
- 路由清单成功生成 1686 条；本机匿名 `POST /withdraw` 已从框架 HTTP 405 变为原业务登录提示，`GET /user_logdcims` 同样保留登录边界。服务器返回的弹窗 JS 与磁盘和模板内容哈希一致。

PHP 全套 **673 passed / 8339 assertions**，耗时 51.39 秒；本轮增加 39 项 PHP 测试。11 个变更 PHP 文件语法检查通过，保留 CRLF 的前端文件通过 `core.whitespace=cr-at-eol` 差异检查。`storage/` 与 `bootstrap/cache/` 保持 `www:www 775`。运行仍有既有 Request 动态属性和 OpenAPI 文档参数顺序弃用提示，本轮未扩大修改。

前端验证执行实际 JS/编译组件及渲染函数，未进行登录浏览器端到端验收。
