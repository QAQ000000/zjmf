# 机器人通知与邮件业务通知对照

2026-12-08 源码盘点。机器人作为独立通知渠道，沿用邮件模板与变量，独立读取绑定订阅和 `bot_disabled`，不以邮箱、SMTP 或邮件开关为发送前提。

| 事件 | 邮件触发点 | 原机器人覆盖 | 本轮补齐位置 / 分类 |
| --- | --- | --- | --- |
| 客户登录成功 | `ClientNotifications::remindLogin`，Home 密码/验证码/OAuth 与 OpenAPI 复用 | 无 | 同成功入口 / `security` |
| 管理员登录成功、已识别账号的登录失败 | `Admin/PublicController` 成功登录与 `reportFailedLogin` | 无 | 本人安全通知 / `security`，不依赖客户可见范围 |
| 注册成功 | Legacy `ClientsModel::register`、OpenAPI `LoginController::register` | 无 | 注册成功后 / `account`；新注册者通常尚无机器人绑定 |
| 手机、邮箱、微信绑定成功 | Home/OpenAPI `UserController` 调用 `Email::sendEmailBind`，模板“邮箱绑定通知” | 无 | 绑定数据成功保存后 / `security` |
| 客户、管理员密码修改/找回成功 | 原流程只有验证码邮件，没有成功通知 | 无 | 本轮不新增此类事件，验证码与重置链接保持原渠道 |
| 新订单（用户与管理员） | `CheckoutCompletion::notify`、后台 `OrderController` | 仅账单生成 | 独立订单通知，保留客户/管理员受众差异 |
| 账单生成、付款完成 | 各开单入口、`PaidInvoiceFulfillment` | 已覆盖 | 保留原幂等事件，组合支付技术父账单不重复 |
| 退款 | `InvoiceRefunds` 的“账单退款提醒” | 无 | 成功落账后，使用真实退款流水和币种 |
| 升降级完成 | `PaidUpgradeCompletion` 使用商品 `upgrade_email` | 无 | 模块与本地履约均完成后 / `product` |
| 工单创建、回复 | Home/Admin 已接入；OpenAPI 和上游 Api 回调仍仅邮件 | 部分 | OpenAPI 新建/客户回复、两种上游回复回调；准确保存的回复 ID，签名重放不重复 |
| 自动回复 | Home/OpenAPI 立即回复、Cron 延迟回复 | 无；原邮件也未发送 | 按实际新回复通知客户 / `ticket` |
| 工单自动关闭 | `Cron/TicketTasks::ticket`，“工单自动关闭提醒” | 无 | 保存关闭状态后通知 / `ticket` |
| 产品开通、失败、暂停、恢复、删除、续费完成 | `HostCreation`、`HostLifecycle`、续费履约 | 已覆盖 | 保留状态回读与履约语义 |
| 普通产品到期、账单三阶段逾期 | `Cron/InvoiceReminders` | 已有独立 `BotReminders` | 保留原配置与日次幂等 |
| 信用额账单生成、逾期 | `Cron/CreditBilling` | 仅普通账单事件，未覆盖独立信用额配置 | 按信用额配置与实际账单触发 / `invoice` |
| 未实名暂停、未付信用额暂停 | `Cron/HostRestrictions`、`CreditEnforcement` 的专用邮件 | 通用暂停已覆盖，专用原因模板遗漏 | 使用实际暂停状态与原因，避免重复通用通知 |
| 流量阈值提醒 | `Cron/PhysicalTraffic::updateHostFlow` 使用配置模板 | 无 | 独立机器人去重，保留阈值/绑定/状态读取；不复用邮件发送成功标志 |

新增订阅为客户“账号安全”“账户”和管理员“账号安全”。旧绑定读取时补齐新增默认项，不改原 JSON 或重绑；用户明确关闭的任何项仍保持关闭。准备通知和实际投递时都校验同一偏好与收件范围，管理员登录仅发给本人。登录时间和 IP 在事件发生时保存，失败登录使用单独模板；验证码和密码不进入安全提醒。

新订单金额取 `orders.amount`，不误用抵扣余额后的账单应付金额；退款同时补充 `{REFUND_AMOUNT}` 并让旧模板的 `{ORDER_TOTAL_FEE}` 使用该次真实退款额，币种取退款流水。升降级只在履约完成后通知，并复用商品指定模板；终止通知同样沿用指定模板。信用额逾期按原阶段顺序每轮推进一个已到期阶段，支持漏跑补发，独立事件去重，不读写邮件 `due_email_times`。流量提醒在跨越阈值时产生，按主机当前供应商绑定复核；重新清零后的跨越可再次提醒，不补发开启前已持续超额的旧状态。

无需修改表结构。已安装机器人模块的环境在发布前执行下面命令，只补缺少的默认模板，不覆盖现有邮件正文、机器人覆盖内容或开关，也不会触发投递：

```bash
APP_PHP=/www/server/php/84/bin/php
"$APP_PHP" artisan zjmf:bots:templates
```

后台改动需重新编译发布，前台使用现有静态资源版本机制。长驻队列进程需加载本次代码。

边界：实名认证审核通过现有实现只有短信（`CertificationReview`），并不存在对应成功邮件，不能当作邮件已覆盖的事件。上游到期差异监控（`Upstream/ExpiryAlerts`）以及数据库备份使用专用收件地址或附件，保持原配置语义。本轮不把营销群发、客户关怀、手动邮件、测试邮件、验证码、二次验证或数据库备份附件自动转发到机器人，也不在邮件发送总入口做无差别桥接。

工单补齐使用真实 MySQL 5.7 的 `BotTicketNotificationParityTest`：真实 OpenAPI 客户鉴权、创建与回复；Home/OpenAPI 立即自动回复；上游签名、重试与错误签名；旧 token 回调；自动关闭和延迟自动回复。仅替换旧邮件的 HTTP 回环传输边界，机器人记录、模板渲染、订阅、权限及入队均使用实际代码。

工单专项与既有 InnoDB/MyISAM 自动回复配置对照共 33 项、2,403 断言通过（PHP 8.4.21 / MySQL 5.7），启用警告、弃用、跳过与 risky 失败门禁。机器人未安装时，每请求第一次调用增加一次 schema 检查，同请求后续样本没有新增检查；既有性能测试显式计入该常数查询和返回行，保留业务 SQL 与快照对照。日志为 `output/bot-ticket-parity-mysql-verified.log`。本轮总验收另行记录。

## 本批验收与本地发布

`output/bot-email-parity-20261208/ledger.json` 记录全部必选阶段通过：前端 190 项，机器人 MySQL 核心 90 项 / 3,111 断言，购物车、账单、退款、升降级与邮件渲染回归 73 项 / 1,110 断言，另有原 Cron 邮件兼容 3 项 / 19 断言。上面的 33 项工单对照中有 7 项与核心套件重叠，不累计。12 个指定机器人测试类均执行非零用例，所有 MySQL 验收启用严格警告、弃用、跳过与 risky 门禁。

`tests/E2E/bot-login-browser.cjs` 真实浏览器连接编译产物、PHP 与隔离 MySQL 5.7。旧绑定不包含新增安全偏好时，客户和管理员登录仍各自产生正确通知；实际队列消费后核对平台收件身份、事件时间和 IP；真实页面关闭安全订阅、禁用/恢复机器人登录模板均按预期生效，既有产品/工单关闭项保留。管理员 115、客户 624 个真实响应，两个异常监听均为零，隔离库已删除。唯一替身是外部 Telegram HTTP 边界，没有拦截内部业务接口。

浏览器发现邮件编辑器会请求未展开的 Logo 变量图片并产生 404。本次仅在邮件模板编辑器启用 TinyMCE 原生解析/序列化机制，展示占位图但保存原变量；实际源码编辑验证原变量与普通图片 URL 往返不变，邮件原文哈希相同。失败记录保留在早期 E2E 目录，最终证据为 `output/playwright/bot-login-parity-20261208-accepted/`。

扩大旧回归时，`LoginSecondVerificationCompatibilityTest` 和 `AdminLoginMenuCompatibilityTest` 的 SQLite 专用环境断言在 MySQL 下失败，`AdminAddOrderMysqlContractTest` 因专用 socket 未配置跳过；这些均未计入本批通过结果。`CronNotificationCompatibilityTest` 已适配真实 MySQL 后通过。未运行全项目 PHP 套件、原完整机器人 E2E 或真实 Telegram 投递；总入口 `scripts/test-bots-fullstack.cjs` 已纳入新增用例与登录浏览器阶段，本轮分别执行各验收阶段。

当前库仅增加“产品升降级成功”“【管理员】登录失败提醒”两份缺失默认模板，邮件均禁用，机器人默认启用；原有 73 份模板逐行核对未变，重复刷新新增零条，未修改表结构。原始模板备份在 `storage/backups/bot-template-defaults/notification-parity-20261208/`。

已发布同份浏览器验收候选到 `public/admin/`，新增 3 个哈希 JS，旧资源保留。入口 SHA256 为 `15d60565d64fcd06ece3387b5c6eebdbb31d2b76c66539aead81ebadf27ecb0c`，475 个构建资源及 54 个引用通过 HTTP 哈希验证；468 个运行时保护文件与 `config.js` 未改。入口、清单、新资源及前台绑定 JS 为 `www:www 0644`。回滚快照在 `storage/backups/admin-releases/bot-notification-parity-20261208/`。

机器人投递和主队列两个 Supervisor 进程已重载，另外 5 个手工 Worker 按原命令、工作目录、用户、用户组和环境恢复；未触碰同库旧 PHP 7.2 队列与机器人轮询进程。健康检查、后台入口和前台绑定 JS 返回 200，`storage/`、`bootstrap/cache/` 仍为 `www:www 0775`。刷新页面即可使用，无需重新绑定；本次未推送。
