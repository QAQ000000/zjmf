# 后台全路由扫页验收

日期：2026-12-07。入口 `tests/E2E/admin-sweep.cjs`，接入 `scripts/test-billing-fullstack.cjs` 的 `--phase 2` 及以上。

## 目的

前几版验收只走 5 条后台路径（登录、客户账单、账单详情、建单、主机选择），覆盖面和后台实际页面数量相差两个数量级。本阶段把 `resources/admin/src/restore-manifest.json` 里的 **213 条后台 SPA 路由**全部打开一遍，用真实登录、真实 Laravel、真实 MySQL 5.7 和真实编译后台，把"人工逐页点一遍"压缩成可重复的门禁。

它不是功能验收：不点击按钮、不提交表单、不校验业务数值。它回答的是一个更基础的问题——**每个后台页面能不能在真实环境下加载出来**。

## 判据

每条路由记录四类信号，任一非空即失败：

| 信号 | 说明 |
| --- | --- |
| `pageerror` | 未捕获的 JS 异常（含压缩后只剩 `r` 的裸拒绝，归入 `teardownRejections`） |
| `consoleerrors` | `console.error` 文本；裸压缩标记与已知上游缺失端点的 404 单独归类 |
| `http` | 4xx/5xx 响应，排除 `routes/admin.php` 中标注 `[missing in source]` 的前缀 |
| `requestfailed` | 非 `ERR_ABORTED` 的网络失败 |

此外要求 `.el-main` 已挂载且路由组件实例化（`mounted`），或该路由在 `ALLOWED` 中登记了空壳原因。

### 允许清单

`ALLOWED` 只放"设计上就是空壳"的页面，每条都要写原因：

- `/login`、`/forbidden`、`/404`、`/500`：渲染在认证外壳之外。
- `/plug-management`：插件目录已退役。
- `/edit-configurable-option1`：新建模式需要列表页持有的 `optionId`。
- `/email-log-detail1`、`/email-preview`、`/senior-config`：靠列表页通过 `localStorage` 或 query 传参。
- `/balance-details1`：账务流水页需要客户 ID，无 ID 时表格为空。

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

## 残留清理

崩溃或被强杀的运行不再遗留资源：

- `create()` 在 `.e2e-owned.json` 里写入宿主 `pid`。清道夫只处理"有 marker 且宿主 PID 已消失"的数据库，因此 PHPUnit 的 `zjmf_test_*` 库（从不写 marker）和仍在运行的会话都不受影响。
- 每次 `createApplication()` 启动前先跑一次清理，结果写入 `orphan-sweep.json`。
- `SIGINT`/`SIGTERM`/`SIGHUP` 会先完成 `close()`（停 PHP 服务、删库、删目录）再按原信号退出。

已验证三种边界：死宿主库与目录被删除；活宿主被保留；无 marker 的新目录被保留。PHPUnit 侧 `zjmf_test_*` 库不受影响。

## 产物

`output/playwright/admin-sweep-*/`（不提交）：`sweep.json` 逐路由明细、`result.json` 汇总、`seed.json` 种子记录、`failure.png`/`failure.html` 失败现场。
