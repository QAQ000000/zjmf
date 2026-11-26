# 路由迁移兼容性排查（2026-11-26）

本轮从 `POST /admin/clients_services/info` 的 HTTP 405 出发，交叉检查旧 TP5 路由、当前 Laravel 路由、控制器实现和已发布前端中的请求声明。修复范围是接口地址、HTTP 方法、分发目标与原有鉴权分组。

## 1. 已确认并修复的问题

| 问题 | 证据与表现 | 修复 |
| --- | --- | --- |
| TP5 控制器路由未展开 | 旧 `data/route/admin.php:598` 使用 `Route::controller("clients_services", "admin/ClientsServices")`；旧框架 `think/Route.php:709` 按 HTTP 动词拼接 action。当前有 `postInfo()`，却没有对应 POST 路由。 | 显式恢复有真实实现的控制器端点。后台恢复 131 条标准路径，并补 12 条实际前端使用的大小写变体。 |
| TP5 资源路由未展开 | 旧后台 `client_group`、`credit`、`user_remark` 使用 `Route::resource()`；迁移后对应列表、保存和按 ID 更新删除入口缺失。 | 恢复 15 条有实现的资源操作，ID 使用数字约束。 |
| 大小写不同的路由声明遗漏 | 旧 `Route::POST`、`Route::ANY`、`Route::Any` 中的上传、销售阶梯、上游管理和群发搜索接口未完整迁移。 | 按前端实际请求与旧实现补齐 17 条明确的 GET/POST 契约。保留 `GET searchlist → Index::search`，新增 `POST searchlist → SendMessageBatch::searchList`。 |
| 后台升级接口被移到其他前缀 | 原后台资源仍请求 `upgrade/version` 等六个地址，而迁移后仅有 `/api/upgrade/*`。 | 在可配置的后台前缀下恢复六条原地址，并保留 `admin.check`。 |
| 动态参数抢先匹配静态动作 | 后台 `zjmf_finance_api/{id}` 抢占 11 个 GET 静态地址和 `DELETE freepage`；OpenAPI 的 `tickets/{id}` 抢占 `tickets/page`；客户中心 `news/{alias}` 抢占两条通知接口。 | finance ID 按旧数字规则约束；工单创建页和通知静态路由放在动态路由之前。 |
| 内部模块回调多出一层前缀 | Laravel 已为 `routes/api.php` 添加 `/api`，文件内再次声明 `api/exec_module_func`，实际变成 `/api/api/exec_module_func`。 | 恢复 `/api/exec_module_func` 的 GET/POST 分发。 |
| OpenAPI 原入口未保留 | 旧系统使用 `/v1/*`、`/document`；迁移后仅有 `/openapi/*`。旧地址会落入前台页面路由，POST 常返回 405。 | 恢复 `/v1/*` 与 `/document`，保留现有 `/openapi/*`，复用原来的中间件分组。 |
| 客户中心同类控制器路由遗漏 | 旧 `home.php` 为 Host、Voucher、News 注册了控制器路由。 | 恢复 Host 36 条、Voucher 16 条、News 2 条；分别保留 `zjmf.check` 和 `user.check`。 |

后台合计新增 **181** 条精确路由，客户中心新增 **54** 条；另外恢复旧 OpenAPI 地址并修正既有路由的匹配。

错误中显示的 `Supported methods: GET, HEAD` 并不表示保存接口原本应该用 GET：修复前的 GET 实际匹配了客户中心 `{html}/{html2}/{html3}` 页面兜底，POST 才触发框架的 MethodNotAllowed。

## 2. 回归验证范围

- 后台测试请求来自发布包中可确认的 method/path，并与旧路由和现存方法交叉核对。通过真实 HTTP、中间件与 Laravel controller dispatcher，使用替代业务动作验证分发，避免执行删除、支付、开通等实际动作。
- 单独验证产品保存能收到 `think\Request` 和 POST 字段；另用 SQLite 内存表执行真实 `postInfo()` 的“产品未找到”分支。
- 验证匿名后台写请求仍返回原登录业务错误；客户中心写请求保留原鉴权边界。
- 验证普通路由集合和编译缓存集合的匹配结果，并检查原有 GET 搜索和显式下载路由的优先级。
- 所有自动化测试使用 `www` 用户、显式 `APP_ENV=testing`、SQLite `:memory:`、数组缓存/会话、同步队列和数组邮件。测试命令中的 Cron smoke 在空库直接跳过，未执行实际业务调度。

这些结果证明路由、方法、分发与所测中间件边界正确；真实账务事务、支付网关、上游机器及后台角色权限不属于本轮端到端验收。

最终验证：`php artisan test --compact --no-ansi --do-not-cache-result` 在上述隔离环境中 **254 项通过、1,352 个断言**；`route:list --except-vendor` 成功加载 **1,683** 条路由。变更的 10 个 PHP 文件通过语法检查，`git diff --check` 通过，运行目录保持 `www:www` 可写。

运行中仍观察到原有 PHP 8.4 弃用提示：`Check/UserCheck` 为 Laravel Request 创建动态属性，旧 API 文档生成器存在可选参数置于必填参数之前的声明。本轮记录现象，未修改这些实现。

## 3. 原版缺失或需另行处理的项目

| 状态 | 项目 | 原因 |
| --- | --- | --- |
| 原版空实现 | `Agent::getRenewSearchPage()`；`ClientGroup/UserRemark::create/edit()` | 方法为空；注册后返回空内容无法完成业务，因此没有当作可用功能补入。 |
| 原版占位实现 | `Home\Host::postSecondVerify()` | 仅 `return 1;`，没有业务流程。 |
| 保留现有 POST | `AdvancedOptions::create()` | 虽旧 resource 会生成 GET `/advanced_options/create`，该方法实际写业务；本轮没有新增此 GET 入口。 |
| 待处理资源入口 | 客户中心 invoices 资源 | 旧 `create/read` 直接读取输入 `uid`；需要按可信身份规则处理后再恢复，未直接开放这些入口。 |
| 新旧版本均缺方法 | Home `Certification::personQueryPost/companyQueryPost`、`Contract::postCancel`、`OauthBind::bind`、`Cart::postResourceProduct`、`Test::shell_scipt`；OpenAPI `Host::upgradeConfigSelect`；内部 API `Product::getUpgradeProduct` | 活动路由目标没有实现，应根据实际页面需求补业务或移除旧死路由。数字商品路由也可能抢占内部 API 的 `product/upgrade_product`，但单纯重排无法补出缺失方法。 |
| 保留旧显式语义 | `GET downloads/userfile → deleteUserFile` | 这是旧版显式路由的行为，优先于控制器隐式映射；本轮未擅自替换目标方法。 |

后台前端扫描中的其他候选包括旧版就缺失的 app_store/developer 等功能；未把扫描候选数量当作已证实的迁移缺陷数量。

## 4. 代码位置

- `routes/admin.php`：后台契约恢复与 finance ID 约束。
- `routes/home.php`：客户中心控制器契约恢复。
- `routes/api.php`、`routes/openapi.php`、`bootstrap/app.php`：模块回调路径、工单静态路径、OpenAPI 旧地址。
- `tests/Feature/AdminRouteCompatibilityTest.php`、`tests/Fixtures/admin_frontend_requests.php`：后台前端请求分发、原语义和登录边界。
- `tests/Feature/ApiRouteCompatibilityTest.php`、`tests/Feature/HomeRouteCompatibilityTest.php`：API 与客户中心路由回归。
