# 统一 Vue 3 SPA 的 API 与鉴权方案

盘点基线：`0e46ba4`，2026-11-30。延续 [现有接口矩阵](../frontend-inventory/api-page-map.md) 与 [135 个模板覆盖表](../frontend-inventory/page-coverage.csv)，本文件记录统一前端的接入方案。现有注册共 1,664 条，其中 `/v1` 132 条、`/openapi` 133 条、Home 382 条；注册数包含别名、SSR 和下载入口，不能当作 JSON 能力数量。

## 认证选择

统一使用**同源 JWT Bearer Token**。SPA 的客户身份只来自 `Authorization: Bearer …`，不从查询参数、请求体、浏览器声明的 uid 或自建前端角色判断。`Check` 会同时验证服务端登录缓存、JWT 签名/有效期、改密时间、IP 配置与客户启用状态，再写入可信 `uid/contactid/is_api` attributes。新接口必须复用该链路。

- 正常客户登录复用 `POST /v1/login`，不是 `/v1/login_api`。`createJwt()` 默认标注 `credential_type=session`，表示通过用户登录取得的凭据，允许主账号改密；`login_api` 明确标注 `api`，不可替代正常客户登录。[令牌创建](../../app/Support/legacy_common.php#L59) · [认证检查](../../app/Http/Middleware/Check.php#L69) · [改密边界](../../app/Services/Logic/ClientPasswordChange.php#L12)
- API 组不读取登录 Cookie 作为身份。`fetch` 使用同源凭据，是为兼容游客 `shop_cookie`、图形验证码与二次验证上下文，不作为第二套客户认证方式。`Shop::_init()` 在登录后合并游客购物车至该客户的 `cart_session`，禁止前端直接上传“可信价格”或“可信归属”。[Cookie 优先级边界](../../app/Http/Middleware/Check.php#L73) · [购物车合并](../../app/Services/Logic/Shop.php#L23)
- 前端内存保存令牌；如需刷新后继续登录，可使用 `sessionStorage`，避免长期存放在 `localStorage`。Token 不进入 URL、日志或公共 bootstrap 缓存。退出时调用新建 JSON 退出接口撤销服务端当前 Token 缓存，然后清理前端状态。
- `RequireContactPermission` 继续在服务器逐动作执行：`products` 读产品、`manageproducts` 管理、`orders` 下单/续费/升级/取消、`invoices` 账单/支付、`tickets` 工单、`profile` 资料、`affiliates` 推广。前端隐藏入口只改善体验，不替代权限门禁。[权限枚举与中间件](../../app/Http/Middleware/RequireContactPermission.php#L12)
- JSON 请求统一发送 `Accept: application/json`。同时处理 HTTP 状态与旧 JSON `status`：200 成功，1001 业务完成/直接开通，400/406 业务错误，403 权限拒绝，405 登录失效。不得只检查 HTTP 200。

## 路由与发布边界

新统一工程只构建一份应用。建议首轮使用同源 `/client/` SPA 命名空间，全部页面（含登录、商品、购物车）由一套路由表管理。旧 SSR 地址保持可用作回归对照，完成业务闭环后再作精确重定向。Nginx 历史回退仅覆盖 `/client/*`，不覆盖 `/v1/*`、`/openapi/*`、支付回调、OAuth、验证码、下载或独立 VNC 控制台。

`/v1` 可自由扩展，但 `/openapi` 仍共享现有路由文件。首轮新增 `routes/client.php`，单独挂载 `/v1/client/*` 于 API 组、Home catch-all 之前；保留现有 `routes/openapi.php` 和已有测试契约。新模块逐步收敛为结构化客户端 API，不使用“任意控制器/方法转发”入口。不存在的 `/v10/*` 包装请求不直接接入。[路由挂载顺序](../../bootstrap/app.php#L27) · [V10 兼容表](../frontend-inventory/v10-api-compatibility.csv)

同源部署使本轮无需扩大 CORS。现有 API `CrossDomain` 仍反射 Origin 并附带 credentials，不应为静态部署新增通配凭据政策；新入口应采用同源策略，跨域如有需求另行制定白名单。[现有 CORS](../../app/Http/Middleware/CrossDomain.php#L13)

## 初始化 JSON 契约

建议新增 `GET /v1/client/bootstrap`（游客可用，登录则附加私有块），单次返回布局需要的数据，避免将 SSR 的所有 `$data` 或全表 `configuration` 原样暴露：

```json
{
  "status": 200,
  "data": {
    "site": {"name": "", "logo": "", "terms_url": "", "privacy_url": ""},
    "auth": {"authenticated": false, "contact_id": 0, "permissions": []},
    "user": null,
    "currency": {"id": 1, "prefix": "", "suffix": ""},
    "navigation": [],
    "unread": {"total": 0, "types": []},
    "features": {},
    "locale": "chinese"
  }
}
```

字段以实现和 Feature 测试为准。`user` 只投影用户名、头像等必要摘要，不包含密码、API 密钥、二次验证凭据、微信内部绑定或登录缓存。联系人 permissions 由数据库校验后返回，主账号与联系人的数据不可共享缓存。公共配置/菜单可用 `SiteDataCache`，客户、余额、未读与私人菜单可见性只做请求内复用。未读消息按 type 一次聚合，currency 复用已有服务。

## 模块迁移清单

| SPA 模块 | 可直接复用的 `/v1` JSON | 应补齐/改造的客户端 API | 必须保留的边界 |
| --- | --- | --- | --- |
| 登录/注册/找回/二次验证 | `GET/POST login,register,pwreset`、`captcha`、`code`、`second_verify` | JSON 退出、初始化摘要；规范验证错误/二次验证挑战结构 | 客户停用、验证码一次消费、登录提醒队列、正常用户凭据类型、联系人身份 |
| 商品目录与配置 | `products`、`productsconfig`、`products/total`，goods 系列 | 前端友好的单商品配置、联动选项、V10 云/DCIM 结构投影 | 旧 V10 41 包装请求中 37 个没有专用处理器；按现有 Service 补能力，不伪造调用 |
| 购物车/结算 | `cart`、`cart/products` 增删改数量、`cart/promo`、`cart/checkout` | 统一商品配置/报价形态、必要的结算摘要 | 明确 `position`；缺省键可能全车结算，显式空/失效选择必须阻止；库存/价格/优惠后端重算 |
| 支付 | `gateway`、`pay`、`invoices/{id}/status`、`fund/credit` | 结构化 redirect/form/QR/action + 状态轮询 | 现有 `pay_html` 不直接 `v-html`；必要时独立隔离付款页面；PHP 回调验签与幂等入账 |
| 仪表盘 | hosts、message、news 等部分数据 | 一次聚合仪表盘摘要/统计/公告，减少多请求 | 不把用户数据放 Redis 公共块 |
| 产品/服务/主机 | hosts、hosts/{id}、logs、renew、module、upgrade/cancel | 私有页面聚合；备注/分组等 Home 能力；模块操作状态 | 所有权、产品权限/订单权限分开；快照与业务错误码不变；VNC 独立入口 |
| 账单/交易/充值 | invoices/{id}、funds、transactions/funds | 账单列表、授信账期/记录 | 金额精度、已付状态与抵扣权限；不把税务发票当 invoices |
| 税务发票/抬头/地址 | 无完整对应 | 复用 Home Voucher 逻辑建立显式 `/v1/client/vouchers*` | 申请返回 `data.invoice_id` 与零费用 1001；各类 ID 不混用 |
| 合同 | 无完整对应 | 合同列表/申请/签字/取消与下载授权 | PDF 与附件流独立响应；所有权与签章状态 |
| 工单 | tickets、tickets/page、tickets/{id}、reply | 关闭、评价、附件上传/下载 | tickets 权限、附件归属；富文本白名单净化 |
| 实名 | real_name_auth/person/company/status | 现有 Home 方法必要的完整投影 | 插件/供应商调用、上传校验、敏感字段不入公共缓存 |
| 资料/联系人/安全/API | user、security_info、password、phone_bind、email_bind、login_notice | 联系人管理、OAuth 绑定、二次验证开关、主账号 API 设置 | profile 联系人仍不可读写主账号 API 密钥；改密凭据检查不放松 |
| 推广 | affiliates 激活/提现/记录 | 必要列表过滤/分页统一 | affiliates 权限与余额/结算状态 |
| 消息/日志 | message、log/system/login/api | 批量读取/删除（如确需） | 每条记录所有权；文本按纯文本输出 |
| 公告/知识库/下载 | news、knowledgebase、downloads 当前需登录 | 复用 Home 的公开版本到新 client 路由 | 保持公开访问与附件限制；文件响应不按 JSON 解码 |
| 模块/插件自定义 UI | hosts/{id}/module/custom 等混合内容 | 显式扩展协议/受控独立页面 | 禁止把任意插件 HTML/脚本并入 SPA；未安装插件不虚构可用性 |

`/apps`、`/appincome`、`/apptransaction`、`/applog` 当前缺 Home Developer 控制器/对应主题，不能列为已可还原功能；实施时显示明确不可用或移出导航，待真实业务依赖确认。

## 验证计划

每个闭环同时验证 API 权限负对照、响应结构、Vue 请求参数与 UI 状态；后端只使用隔离测试库。新增 Feature 覆盖 bootstrap 客户隔离/脱敏、Bearer 鉴权、联系人权限、退出撤销；前端覆盖登录挑战、非法/过期购物车选择、报价竞态、重复提交与支付状态。桌面/移动浏览器检查毛玻璃布局、资源 404、控制台异常；真实供应商、短信/支付与 OAuth 仍需实际配置环境验收。

旧路由与全量 PHPUnit 持续运行，不通过关停 CSRF、禁用权限、共享用户缓存或修改空字符串约定来适配 SPA。

## 本轮实现的客户端接口约定

`routes/client.php` 在独立的 `/v1/client` API 组复用原资源动作，新增客户端聚合与适配；原 `/v1` 和 `/openapi` 地址保留。新组采用 `ClientCheck` / `ClientUserCheck`，在可信身份附加后、执行 hook 和业务前检查联系人仍启用且属于该主账号。`SameOriginClientRequest` 拒绝跨来源请求；业务身份统一使用 Bearer，不接受登录 Cookie 或 GET/POST 的 uid。`/client/*` 仅提供构建产物静态壳，缺失 JS/CSS 不会回退为 HTML。

| 新接口 | JSON / 行为约定 |
| --- | --- |
| `GET bootstrap` | `data.site/auth/user/currency/navigation/unread/features/locale`；显式公共配置白名单，客户摘要、权限与未读只按当前请求计算，不返回 API 密钥或密码 |
| `GET dashboard` | `data.hosts/tickets/unpaid/balance/currency/unread`；无对应联系人权限的业务块为 null，避免摘要泄露 |
| `GET invoices/messages` | `data.list/total/page/limit`；按可信 uid 收窄，分页最大 100；消息额外返回未读聚合 |
| `GET profile/security` | 资料统一 `data` 包装，删除 `user.api_password`；安全配置只返回绑定状态、二次验证通道与能力，不返回凭据 |
| `POST login/register/pwreset/code/second_verify/logout` | 保留嵌套登录方式与旧业务码；注册邮件进入原生 Job；找回改密撤销旧 Bearer；验证码只在发送成功时入缓存、按原缓存协议消费；退出只撤销当前 Token |
| `GET/POST tickets`、`GET tickets/page`、`GET tickets/{id}`、`POST tickets/{id}/reply` | 新客户端 URL 的 id 统一为数据库内部 ID，tid 仅为显示工单号；详情 `data.ticket/replies/evaluate`；创建 `data.id/tid`，不返回访客凭据或上游 token |
| `POST tickets/attachments` | multipart `file`，返回 `data.savename/name`；提交工单时 `attachment: [savename]` 必须持有当前客户的短期上传收据 |
| `GET tickets/{id}/attachments/{filename}` | Bearer 文件流，校验当前客户工单及回复关联；不通过 URL 传 JWT |
| `GET public/downloads/{id}/file` | 公开文件可游客访问；客户/产品文件校验登录、权限及激活产品；本地 realpath 限定根目录，远程文件只返回安全 HTTP(S) `data.redirect` |
| `GET/POST oauth/*`、`oauth-bindings/*` | 现有 SDK 保留为边界。授权 state、HTTPOnly 浏览器 verifier、可信发起人绑定到短期服务器记录；原 callback 仅接管明确属于 SPA 的流程。回 SPA 只携带一次性 grant，JWT 由同源 POST exchange 返回。绑定只允许正常登录凭据的主账号，拒绝旧 Cookie 串号、联系人和 API 凭据；回调参数不能覆盖 SDK 配置密钥 |

新工单写入先校验商品归属、部门自定义字段、附件收据与输入形状，再进入成熟 Home 工单创建/回复流程，保留通知、hook 与上游同步。新的 JSON 读接口批量读取关联数据，不沿用旧 OpenAPI 的 tid/id 混用。联系人编辑省略的字段保持原值，显式空权限数组可以撤销最后一项权限。

OAuth 未关联身份需要先完成普通账号登录/注册，再显式确认关联；不会自动创建空邮箱、无密码账户。外部供应商、真实邮件/短信、支付网关和 OAuth 提供者的生产配置仍属于独立验收边界。接口回归使用隔离 SQLite、容器替身和临时文件；本轮没有向业务数据库或真实供应商提交写请求。具体回归覆盖见 `ClientSpaApiTest`、`ClientSpaTicketTest`、`ClientSpaOAuthTest`、`ClientSpaDownloadTest` 与 `ClientSpaResourceApiTest`。
