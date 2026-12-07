# 前台全路由扫页验收

日期：2026-12-07。入口 `tests/E2E/home-sweep.cjs`，接入 `scripts/test-billing-fullstack.cjs` 的 `--phase 3`。

## 目的

后台已有 213 条路由的扫页门禁，前台此前只有 `checkout-browser.cjs` 走一条加购结算路径。本阶段把公开页与用户中心全部页面各打开一遍，**分游客态与已登录态两轮**，用真实登录、真实 Laravel、隔离 MySQL 5.7 与真实 `QRuser` / `qrccart` 主题。

## 判据

前台与后台不同：大量失败不返回 4xx，而是 302 回上一页、或渲染提示框、或 jQuery 静默失败。因此判据包含：

| 信号 | 说明 |
| --- | --- |
| HTTP 4xx/5xx | 任何非预期状态码 |
| `pageerror` | 未捕获 JS 异常（`RouteCancel` 除外） |
| `console.error` | 控制台错误 |
| `requestfailed` | 非 `ERR_ABORTED` 的网络失败 |
| 登录跳转 | 已登录页面被重定向到 `/login` 即会话被拒 |
| 空正文 | `body` 文本为空说明页面没有渲染 |
| PHP 日志 | `ERROR`/`WARNING`/`deprecated` 零容忍 |

### 为什么不用 `.alert-danger`

第一版把 `.alert-danger` 当作失败信号，结果 `/apimanage`、`/servicedetail`、`/addfunds` 全部误报。核实后发现该 class 在 QRuser 主题里是**通用提示框**：`addfunds` 用它显示"超出允许的余额上限"，`servicedetail` 用它显示关机警告，都是正常业务提示。

失败改由 HTTP 状态、JS 异常、请求失败与 PHP 日志判定；提示框只匹配真正表示页面崩溃的选择器。

### 退役路由

`/apps`、`/appincome`、`/apptransaction`、`/applog` 属已退役的应用商店/开发者市场，**必须返回 404**。它们此前返回 500，原因见下。这类路由在 `EXPECTED_GONE` 中显式列出，并校验恰好一个 404；404 自身触发的 Chrome 控制台日志在该检查内豁免。

## 数据

`tests/E2E/fixtures/home.php` 写入前台所需的全部实体：客户（含邮箱与真实密码）、商品组、普通/一次性商品与定价、正常与暂停主机、未付与已付账单及账单项、收款、余额流水、工单与回复、新闻与知识库文章、下载分类。

配置要点：

- `allow_login_phone=0`。登录模板的邮件标签靠 `allow_login_phone==0` 或 `$Get['action']=="email"` 激活，而 `$Get` 在视图里**从未被注入**，所以 `?action=email` 不生效。这是既有缺陷，本阶段以配置绕开，未修改模板。
- 客户端列名以实际 schema 为准（`region` 而非 `area`，`phone_code` 而非 `mobile`）。

## 本次首轮发现并修复

| 位置 | 缺陷 |
| --- | --- |
| `routes/home.php` + `ViewClientsController` | `apps`/`appincome`/`apptransaction`/`applog` 调用已不存在的 `DeveloperController`，返回 500 并记录 binding 错误。`b208657` 退役应用商店时删除 `DeveloperCatalogue`，遗漏了这 4 条路由与对应方法 |

修复后这 4 条路由返回 404，`Developer` 引用归零，PHP 运行时问题从 4 条降为 0。

## 覆盖范围

游客态 8 个公开页 + 5 个限权页的跳转校验；登录态 32 个用户中心与购物车页面，含带主键的详情页（`/servicedetail`、`/viewbilling`、`/viewticket`）与购物车两种状态（默认分组页、空车、配置页）。

## 结果

2026-12-07：**48/48 页通过，0 个 PHP 运行时问题**，退出码 0。

## 四条交互闭环

扫页只保证页面能加载；下面四条闭环点击、提交并核对数据库：

| 入口 | 覆盖 | 结果 |
| --- | --- | --- |
| `tests/E2E/cart-loop.cjs` | 配置联动、周期、数量、金额累加、游客加购→登录接管、多件维护与删除 | Pass |
| `tests/E2E/host-lifecycle.cjs` | `/service` → `/servicedetail` → 跨客户 ID 拒绝 → 续费报价与账单 → 停用申请与撤销 | Pass |
| `tests/E2E/billing-loop.cjs` | 账单列表 → 合并预览 33.00 → 合并两单 → 合并单未付 → 充值账单 → 发票列表 | Pass |
| `tests/E2E/ticket-loop.cjs` | 部门 → 真实附件上传 → 带附件提单 → 回复 → 附件下载 → 资料/API → 错误密码拒绝 → 登出失效 | Pass |

全部接入 `--phase 3`。

### 闭环发现并修复的缺陷

| 位置 | 缺陷 |
| --- | --- |
| `ViewClientsController::service` | `explode(',', '')` 得到 `['']`（真值），导致 `p.id in ('')` 恒不匹配，服务列表在导航项无 `relid` 时永远为空 |
| `SeniorConf::aloneCheckConf` | `$conf[$config_id]` 未判键；主机配置项被移除后整页 500 |
| `Billing/Home/Recharge` | `$credit + $amount` 浮点相加，`999999.90 + 0.10` 变成 `1000000`，恰好达上限的账户被误拒；改用 `bcadd`/`bccomp` |
| `TicketController::downloadAttachment` | `rid`/`index` 未判存在、`$reply` 为空仍取下标，附件下载 500 |

金额断言统一使用 `.11`/`.22`/`.33`/`.66` 这类重复数字，bcscale 截断会直接表现为错误总额。

## 写接口回归

扫页与闭环都只碰页面上的少数按钮。下面两套直接调用控制器，覆盖写动作本身。

| 入口 | 范围 | 结果 |
| --- | --- | --- |
| `tests/E2E/client-write.cjs` | 前台 20 步：备注、自动续费、升级下单、停用申请、转移、退出、提单校验、批量续费、合同签署、发票申请、联系人、实名认证 | Pass |
| `tests/E2E/admin-write.cjs` | 后台 19 项：6 组 CRUD 往返 + 13 个只读接口 | Pass |

两者均接入 `--phase 3`。

### 前台写接口覆盖清单

| 动作 | 断言 |
| --- | --- |
| `host/remark` | 备注落库 |
| `host/autorenew` | `initiative_renew` 变 1（参数是 `hostid`，不是 `id`） |
| `upgrade/upgrade_product_post` + `checkout_upgrade_product` | 生成未付升级账单 |
| `host/cancel` | 写入 `cancel_requests`（需商品 `cancel_control`） |
| `host/transfer` | 未知 UID 拒绝 406 |
| `host/batchrenewpage` + `host/batchrenew` | 两台主机报价 → 下单产生未付续费账单 |
| `contract/contract_sign` | 签名文件写入 `sign_addr` |
| `voucher/issuevoucher` | `voucher_invoices` 建立关联（1001 = 已开费用账单，属正常协议态） |
| `contacts/save` + `contacts/index` | 创建后经 GET 列表读回 |
| `person_certifi_post` | 未知方式 400、空身份证 406 |
| `modify_password` / `modify_api_pwd` / `toggle_second_verify` / `bind_phone_handle` | 空载荷一律业务拒绝，不 500 |
| `withdraw` / `voucher/voucherpost` | 超额、缺字段被拒 |

**能力边界**：短信/邮件验证码类接口（绑定手机、改密、二次验证）与实名认证成功路径依赖外部驱动，本环境只验证其校验契约，不代表成功路径已验证。

### 写接口发现并修复的缺陷

| 位置 | 缺陷 |
| --- | --- |
| `ThinkQueryBuilder` | 缺 `get($id)`；TP5 语法落到 Laravel `get($columns)`，生成 ``select `1` from ...`` |
| `HostController::postTransfer` | `host_id`/`remarks`/`transfer_uid` 未判键 |
| `TicketDepartmentController` | `email`/`host`/`port`/`login`/`password` 未判键，而自身校验只要求 `name` |
| `ClientCareController` | 对全项目不存在的 `config("app.client_care_trigger")` 调 `array_column()` |
| `VoucherController` | 地址八字段未判键 |
| `ContractController` | `hid`/`tplid` 未判键，而下一行就把「两者都空」当 400 |
| `CertificationController` | `real_name`/`card_type` 未判键，随后才交给 validate scene |
| `OpenApi/UserController` | `certifi_type`/`type` 在无认证记录时未判键 |
| `OpenApi/News|Knowledgebase` | 对返回 `false` 的结果取键赋值 |

九个缺陷同一模式：**沿用 TP5 宽松数组访问，PHP 8 下变成致命错误**。凡「先取值再校验」的写法都属此类。
