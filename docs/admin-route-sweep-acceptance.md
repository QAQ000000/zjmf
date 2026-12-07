# 后台全路由扫页验收

更新：2026-12-08。入口 `tests/E2E/admin-sweep.cjs`，接入 `scripts/test-billing-fullstack.cjs` 的 `--phase 2` 及以上。

## 目的

前几版验收只走 5 条后台路径（登录、客户账单、账单详情、建单、主机选择），覆盖面和后台实际页面数量相差两个数量级。本阶段读取实际编译产物的路由，包含 `admin-extensions.json` 扩展，当前 **214 条后台 SPA 路由**全部打开一遍，用真实登录、真实 Laravel、真实 MySQL 5.7 和真实编译后台，把"人工逐页点一遍"压缩成可重复的门禁。

它不是功能验收：不点击按钮、不提交表单、不校验业务数值。它回答的是一个更基础的问题——**每个后台页面能不能在真实环境下加载出来**。

## 判据

每条路由记录下列信号，任一出现意外错误即失败：

| 信号 | 说明 |
| --- | --- |
| `pageerror` | 未捕获的 JS 异常；只有确切 `RouteCancel` 身份归入 `teardownRejections`，裸 `r` 必失败 |
| `consoleerrors` | `console.error` 文本；确切路由取消和已知上游缺失端点的 404 单独归类 |
| `http` | 4xx/5xx 响应，排除 `routes/admin.php` 中标注 `[missing in source]` 的前缀 |
| `requestfailed` | 非 `ERR_ABORTED` 的网络失败 |
| `business` | HTTP 200 JSON 内非成功的业务 `status` |

此外等待路由过渡完成，要求当前路径与预期一致，最深层 router-view 的目标实例已连接 DOM，并有页面正文。父级布局不能代替目标组件；`ALLOWED` 仅允许明确空正文，不豁免路径、实例、接口或异常检查。客户子页统一传 `id`，等待真实客户名；主机详情还核对选中主机，扩展监控页核对专用标题。

隔离库没有外部资源池账号，相关页面的初始化请求按页面、方法、完整路径、HTTP 200、业务 400 及精确配置提示声明，并要求对应次数全部发生，单列 `configured-refusal`，不计为资源池业务成功。其余业务错误仍失败。资源方/代理入驻审核后端在源项目中也不存在，`/resource-pool` 明确显示未提供并停止请求四个不存在的接口，单列 `unsupported-view`；它与现有资源池对接和国际资源外站入口不同。

### 允许清单

`ALLOWED` 只放"设计上就是空壳"的页面，每条都要写原因：

- `/login`、`/forbidden`、`/404`、`/500`：渲染在认证外壳之外。
- `/plug-management`：插件目录已退役。
- `/edit-configurable-option1`：新建模式需要列表页持有的 `optionId`。
- `/email-preview`：没有列表页传入的预览内容时允许空正文。
- `/resource-pool-shop`：隔离库未配置外部资源池，要求精确的接口拒绝、可见提示及没有外部 iframe；单独报告为预期拒绝。

邮件日志详情已增加真实邮件记录并传 `id`，核对正文；余额详情和高级配置分别传正确客户、商品 `id`，均不再豁免。

`/system-updata` 直接访问缺少入口的 `lastVersion` 参数，按源码验证跳回首页；这条属于守卫跳转验收，另与编译路由的两个重定向分别报告，不声称完成升级页功能。

### 上游缺失端点

`routes/admin.php` 中 34 条被注释为 `[missing in source]` 的路由，源系统同样没有实现，前缀为 `dcimauth`、`interflow`、`new_cap`。指向这些前缀的 404 记为 `upstreamMissing`，不计失败。新增前缀必须同时改 `UPSTREAM_MISSING`，否则会被当作回归。

## 数据

`tests/E2E/fixtures/sweep.php` 为每个业务实体写入一条可引用的记录：客户、商品、商品组、定价、升降级关系、服务器与分组、主机（正常/暂停/零元）、订单、账单、账单项、收款、余额流水、工单、工单回复、部门、新闻菜单与正文、知识库分类与文章、优惠码、邮件模板、自定义字段。

细节约束：

- 不写 `user.id = 1`。该行是 `zjmf:install` 创建的超级管理员，覆盖后真实登录会失败。
- 表名与列名以实际 schema 为准（`server_groups` 而非 `servers_groups`，新闻正文在 `news_menu` + `news`，邮件模板是 `email_templates`）。
- 详情页通过 query 传真实主键；列表页使用默认分页。

## 隔离与稳定性

- 每个 sweep 用独立随机库、独立随机端口、独立临时应用目录，结束后删除库与目录。
- 每 20 条路由重建一次浏览器上下文并重新登录。单页实例连续导航 200 次会累积定时器与监听器，把与当前路由无关的陈旧拒绝算到相邻页面上。
- 路由间先等 `networkidle`（4s 上限）再开始计数，使"离开页面时被取消的请求"归属到离开的那一页。
- 每页 `networkidle` 与 `goto` 都有超时上限，避免轮询页或错误页卡死整轮。
- 运行期 PHP 日志（`ERROR`/`WARNING`/`deprecated`）单独收集为 `runtime_issues`，先写产物再断言，避免日志问题吞掉失败面。

## 本次首轮结果

首轮（2026-12-07）以 213 条路由运行，暴露出并修复了下列真实缺陷：

| 位置 | 缺陷 |
| --- | --- |
| `app/Support/LegacyFunctions/Common/Files.php` | `get_files()` 对不存在的目录 `opendir()`，把警告升级成 500；商品组编辑页因此打不开 |
| `app/Services/Tickets/Admin/TicketCreation.php` | `createPage()` 在无 `tid` 时对 `null` 取下标；`/add-support-ticket` 直接 500 |
| `app/Services/Downloads/Admin/ClientFiles.php` | `getUserDownList()` 缺 `uid` 时 undefined index；客户附件页 500 |
| `app/Services/ProductOptions/Admin/OptionFormData.php` | 商品无 `pay_type` 时 `$field` 未初始化，新建配置项页 500 |
| `app/Services/Settings/RegistrationSettings.php` | `json_decode(null)` PHP 8.1+ 弃用 |
| `app/Services/Logic/Sms.php` | `$is_admin` 未声明，PHP 8.2+ 动态属性弃用 |
| `app/Http/Controllers/Admin/SendMessageBatchController.php` | `$send_method` 未声明，同上 |
| `resources/admin/src/views/BalanceDetails1.vue` | 请求返回前渲染 `userInfo.username`，头部报错 |
| `resources/admin/src/views/EmailPreview.vue` | `JSON.parse(localStorage ... \|\| {})` 把对象传给 `JSON.parse` |
| `resources/admin/src/views/AssistDetail.vue` | `agent.business_license.length` 在字段缺失时抛错 |
| `resources/admin/src/views/AddNews.vue` | 富文本 iframe 不存在时读 `contentWindow.document` |

## 路由取消的识别门禁

切页时 `router.beforeEach` 提交 `clearToken`，取消所有在途请求；`request.js` 的响应错误拦截器随后 reject。这种取消是预期行为，但此前只能靠"无 name、无 stack、单字母消息"猜测，任何压缩后的真实错误都可能被误放行。

现在 `request.js` 在拦截器里把**仅来自路由离开**的取消（`消息 === "路由跳转取消请求"`）包装成标准 `Error`：`name = "RouteCancel"`，消息前缀同为 `RouteCancel: `，保留 `__CANCEL__` 以兼容既有 `error?.__CANCEL__` 判断。同页去重取消（`"取消重复请求"`）保持原样，避免影响页面自身的 loading 状态。

门禁据此收紧：

- `pageerror`：只有 `name === "RouteCancel"` 且消息前缀匹配才归入取消；其余（含单字母压缩消息）一律失败。
- 控制台：Chrome 会为未捕获 rejection 再打一条，按同一身份放行。
- `RouteCancel` 列表是**诊断目录不是缺陷清单**：拦截器刻意保持 reject，页面自身的 `try/finally` 仍掌握 loading。门禁断言的是**每个条目的身份**，不是数量归零。

分类逻辑抽为 `isRouteCancelError` / `isRouteCancelConsole` / `isUpstreamMissing` 并由 `tests/E2E/admin-sweep-classifier.test.cjs` 覆盖负向用例（压缩成 `r` 的拒绝、丢失 name、name 对消息错、冒充同名错误都不得放行）。该自测已并入 `browser-guard` 阶段。

Chrome 的 "Failed to load resource ... 404" 控制台消息不带路径，无法按端点匹配，因此延后到路由结束时结合已记录的响应路径统一归类：只有全部 404 都属于 `[missing in source]` 端点时才放行。

## 写接口回归

扫页检查当前编译出的 214 个路由及其初始化接口，不能代替每页完整功能验收，页面背后的写接口另有 `tests/E2E/admin-write.cjs`，已接入 `--phase 3`。

| 类型 | 覆盖 |
| --- | --- |
| CRUD 往返 | `client_group`、`ticket_department`、`client_care`、`currency`、`promo_code`、`menu` |
| 只读接口 | 取消申请、社区配置、认证设置、工单预设、工单投递、开通元数据（13 条） |

每条都断言「创建后可在列表/详情读回」「更新生效」「删除后不再出现」，以及全程无 PHP 告警。

发现并修复：

| 位置 | 缺陷 |
| --- | --- |
| `ThinkQueryBuilder` | 缺 `get($id)`，`select \`1\` from ...` 导致客户组详情 500 |
| `TicketDepartmentController` | `email`/`host`/`port`/`login`/`password` 未判键 |
| `ClientCareController` | 缺少触发目录；此前转为空数组仍使合法规则全部拒绝，现按原 schema 恢复五种触发条件，并修正编辑路由和关联 ID |
| `MenuController` | 编辑导航未保存新名称，现于原事务中保存并验证改名 |

## 残留清理

崩溃或被强杀的运行不再遗留资源：

- `create()` 在 `.e2e-owned.json` 里写入宿主 `pid`。清道夫只处理"有 marker 且宿主 PID 已消失"的数据库，因此 PHPUnit 的 `zjmf_test_*` 库（从不写 marker）和仍在运行的会话都不受影响。
- 每次 `createApplication()` 启动前先跑一次清理，结果写入 `orphan-sweep.json`。
- `SIGINT`/`SIGTERM`/`SIGHUP` 会先完成 `close()`（停 PHP 服务、删库、删目录）再按原信号退出。

已验证三种边界：死宿主库与目录被删除；活宿主被保留；无 marker 的新目录被保留。PHPUnit 侧 `zjmf_test_*` 库不受影响。

## 产物

`output/playwright/admin-sweep-*/`（不提交）：`sweep.json` 逐路由明细、`result.json` 汇总、`seed.json` 种子记录、`failure.png`/`failure.html` 失败现场。

## 2026-12-08 门禁修正

原 19/19 写接口绿灯未全面检查业务成功与实际写入，不能作为六类完整 CRUD 的历史证据。当前每步断言 HTTP 与业务状态，创建按唯一 marker 定位新 ID，详情及列表核对同一记录，更新字段读回，删除后确认消失。客户关怀额外验证第二条规则关联、切为注册规则时清空旧关联。只读编辑表单先创建合法分类并传 ID。`admin-write-contract.test.cjs` 通过故障注入证明创建 400/406、写入无效、错 ID、更新无效、删除失败均使门禁失败。

扫页与 CRUD 的统一执行结果见 [本批修复验收](recent-review-fixes-20261208.md)；此前仅扫原清单、只查 HTTP 和父组件的结果保留为历史范围，不能等同本次加强后的验收。

最终分批复测：`sweep-verified` 214/214（198 条目标视图、2 条路由重定向、1 条保护跳转、12 条精确拒绝、1 条明确不支持页面），PHP 运行异常为零；`remaining-final/admin-write` 19/19 资源，客户关怀与导航改名真实读回通过。测试库清理凭证齐全。
