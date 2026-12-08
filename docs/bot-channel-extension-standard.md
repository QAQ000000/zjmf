# 机器人通知渠道扩展标准

版本：1.0；生效日期：2026-12-08。新增机器人平台、调整驱动接口或接收协议时遵守本标准。接入前填写 [渠道说明模板](templates/bot-channel-adapter.md)，在对应提交中保留协议依据和验收结果。

“必须”是接入门槛；“应”允许记录具体理由后调整；“可”按平台实际能力选择。本标准固定共同业务约定，并记录当前 v1 的实现边界；表中“接入时扩展”尚未实现。

## 1. 范围与职责

机器人是与邮件、短信并列的通知渠道。新增平台复用既有业务事件、模板、受众、绑定、队列和投递日志。当前每个平台全站一份机器人配置，每个客户或管理员可绑定多个不同平台；同一身份在同一平台最多一个绑定。

| 层 | 负责 | 新增渠道时的规则 |
| --- | --- | --- |
| `BotAccountNotifications`、`BotCommerceNotifications`、`BotNotifications`、提醒服务 | 业务结果、事件时间、对象 ID、模板与 occurrence | 同一事件只维护一个触发点，禁止按平台复制登录、付款或工单逻辑 |
| `BotPublisher`、`BotAudience`、`BotTemplates` | 受众、订阅、模板渲染、去重、提交后入队 | 复用共享实现，平台 Driver 不直接决定谁收到通知 |
| `BotBindings`、`BotUpdates`、`BotPoller` | 绑定状态、入站去重、接收进度 | 复用状态机；协议差异在入站适配层转换 |
| `BotDelivery`、`SendBotJob` | 当前权限复核、发送进度、重试与状态 | 保留一套投递编排和日志，不在 Driver 内再建队列 |
| `Contracts/BotDriver` 与平台 Driver | 平台身份校验、绑定协议解析、外部 API | 封装平台格式和错误，不访问业务表或发送邮件/短信 |
| 配置接口、前端、Webhook 入口 | 平台配置项、支持方式、入站认证 | 按真实能力显示和校验；接入差异必须同时覆盖服务端和页面 |

驱动通过 [BotDriverRegistry](../app/Services/Bots/BotDriverRegistry.php) 显式注册，`platform` 使用稳定的小写键，建议格式 `[a-z][a-z0-9_]{1,31}`；显示名称与平台键分离。不能用租户 ID 或机器人实例 ID 拼出新平台键来绕过数量约束。

优先复用 Laravel HTTP、Queue、Crypt 与已有模板渲染。官方或成熟 SDK 在协议支持、维护状态和接入成本上合适时可引入，记录依赖版本及用途。不得恢复 addons、插件扫描或事件钩子。

## 2. 接入能力说明

每个渠道必须说明凭据字段、机器人稳定身份、用户稳定身份、绑定证明、接收方式、事件 ID/游标、消息计长及错误映射；用官方协议链接或实际响应证明。不能把“尚未支持”写成空实现成功。

| 能力 | 当前 v1 | 新平台不符合时 |
| --- | --- | --- |
| 配置 | 一份加密 Token，留空保留现值 | App ID/Secret、租户或 OAuth 凭据需先定义字段、校验、加密保存及脱敏响应，不拼进 Token |
| 机器人身份 | 非空 `id`、`username`，`is_bot=true` | 不具备 username 的平台需先调整身份契约及展示，不能伪造用户名 |
| 接收 | `polling` 或 `webhook` | 只启用实际支持的方式；WebSocket、Socket Mode 等需单独实现生命周期与进度 |
| 事件与游标 | 非负整数 `update_id`、整数 offset | 字符串/UUID 事件 ID 或不透明游标需无损保存及去重，禁止截断、强转或哈希成整数 |
| 绑定 | HTTPS 地址携带站内 challenge，可信私聊消息证明控制权 | OAuth 或其他证明方式需适配到同一确认状态机；群机器人地址不能代替个人身份验证 |
| 正文 | 纯文本，当前共用 4,000 UTF-16 单位分片 | 字节计长、不同限额或格式需先扩充分片契约，不能沿用 Telegram 限额 |
| 错误 | `BotTransportException(status, retryAfter)` | 平台原生错误必须映射到共享失败语义，不直接塞任意业务码 |
| Webhook | Telegram 路由及 Secret Token 认证 | 新平台须有自己的签名/握手适配，不能复用 Telegram 认证头冒充验证 |

无公网环境可用平台实际支持的出站轮询；只支持公网回调的平台不能宣称本地可接收。能力扩展在首个真实平台需要时实施，同时保留 Telegram 回归；本次标准不新增运行时能力接口或平台实现。

## 3. 当前 Driver v1 契约

接口见 [BotDriver.php](../app/Services/Bots/Contracts/BotDriver.php)，Telegram 实现见 [TelegramDriver.php](../app/Services/Bots/TelegramDriver.php)。下面的数据形状是当前核心可接受的协议，不是所有平台的天然字段。

| 方法 | 输入与正常结果 | 失败与副作用边界 |
| --- | --- | --- |
| `key()` | 与注册表相同的稳定平台键 | 不按配置、语言或凭据改变 |
| `identity(token)` | `{id: int\|string, username: string, is_bot: bool}`；当前要求 ID/用户名非空且 `is_bot=true` | 校验凭据并调用平台身份接口；参数无效抛 `InvalidArgumentException`，传输/业务失败抛脱敏异常；`BotChannels` 会再次校验身份 |
| `bindingUrl(username, secret)` | 含该次 challenge 的 HTTPS 地址 | secret 为站内生成的 48 位十六进制字符串，不能自行换成站内 uid 或邮箱 |
| `bindingMessage(update, username)` | `null` 或下面的绑定消息结构 | 无关、非本人、群聊、畸形或无法证明控制权的消息返回 `null`；只解析、不写绑定 |
| `receive(token, offset)` | 按处理顺序返回更新数组；无更新返回 `[]` | 每项含非负整数 `update_id`；不吞异常、不擅自写本地 offset；当前 Poller 遇首个无效项停止本批 |
| `send(token, chatId, text)` | 平台确认接受后返回数组；当前结果未被核心使用 | HTTP 200 中的业务拒绝也必须抛异常，不能返回错误数组或 `[]` 表示失败；不能把返回当已读回执 |
| `configure(token, mode, url, secret)` | 按 `polling`/`webhook` 配置，成功返回 `void` | 平台拒绝必须抛异常。目前仅启用渠道时调用；停用为本地停用，不自动撤销远端 Webhook |

绑定消息结构：

```php
[
    'secret' => '网站生成的48位十六进制challenge',
    'external_id' => '平台稳定用户ID',
    'chat_id' => '已证明属于该用户的投递目标ID',
    'display_name' => '显示名称',
]
```

`external_id`、`chat_id` 是不透明字符串，各不超过 64 字符；显示名称不超过 255 字符。用户名、昵称或用户提供的任意会话 ID 都不能作为稳定身份依据。`bindingMessage()` 接收的平台原文可以包含额外字段；驱动只向绑定核心返回上述结构。

当前数据列上限另包括：`platform` 32、`bot_id` 64、`username` 80、`webhook_url` 2,048 字符；Token 请求上限 256 字符。若实际协议超出，必须通过原库升级脚本调整契约及存量数据校验，不能静默截断标识。`update_id` 必须能由当前 PHP 整数及数据库列完整表示。

Driver 的 HTTP 调用必须有连接和总超时，并处理平台业务状态。禁止把 Token、签名密钥、带凭据 URL 或平台完整响应拼入异常/日志；SDK 原异常可能含敏感请求信息，不能未经处理直接向外抛出。平台调用必须限定在该平台预期端点。

## 4. 配置、绑定与入站

配置权限与本人绑定权限分开。客户主账号通过安全中心管理本人绑定，管理员通过个人信息管理本人绑定；联系人和 API 身份不能代绑，身份只读取可信认证属性。

必须保留以下状态机：

```mermaid
stateDiagram-v2
    [*] --> pending: 网站发起
    pending --> verified: 平台证明本人控制权
    verified --> confirmed: 原站内身份回站确认
    pending --> expired: 超过10分钟
    verified --> expired: 超过10分钟
    pending --> cancelled: 渠道停用或版本变化
    verified --> cancelled: 渠道停用或版本变化
```

`expired/cancelled` 可以是状态接口计算出的有效状态；当前实现并非所有变化都改写 challenge 的持久化 `status`。平台验证只到 `verified`，不得直接创建正式绑定。secret 原文只用于当次跳转，数据库仅保存其哈希。

同一平台外部身份可分别绑定一个客户和一个管理员，不能绑定两个同类站内身份。多平台绑定与订阅独立。解绑只操作当前身份和渠道；重新绑定取得新绑定 ID，旧任务不得转投新身份。

修改配置前先停用。轮换同一机器人 Token 保留已有绑定与接收进度；替换成不同机器人前须先解绑。共享层管理 channel/binding revision，迟到响应、旧 challenge 和旧投递任务不得跨 revision 生效。

轮询对同库同平台只允许一个消费者。入站去重、业务处理和进度提交由共享事务负责，失败不能跳过未处理事件；不能先推进 offset 再验证绑定。Webhook 验证必须在处理事件之前完成，按官方协议处理签名、原始请求体、时间或握手；不适用的字段不能照搬其他平台。

当前唯一回调为 `POST /api/bots/telegram/webhook`，通过 `X-Telegram-Bot-Api-Secret-Token` 验证。新增平台须明确自己的回调路径、认证、确认响应和重放规则；共享接收核心不能承担平台专有的验签猜测。

## 5. 业务事件、模板与订阅

业务入口必须提交平台无关的事件。付款、退款、开通和升降级按真实落库与履约结果触发；外部等待确认不当作成功或最终失败。事务回滚不能留下可投递记录。

`occurrence` 标识业务发生次数：账单、退款流水、工单回复等优先使用稳定业务 ID，重复回调复用同一值；两次真实登录使用不同事件值，并快照当次时间和 IP。平台键不得进入 occurrence。当前去重键为：

```text
SHA256(binding_id | category | template_name | occurrence)
```

因此同一业务事件可以分发多个绑定，每个绑定单独去重。事件键应不超过当前 191 字符存储上限；新增事件应采用稳定短 ID，不依赖截断长文本区分事件。

平台 Driver 不生成账单、修改业务状态或重新查收件人，也不把平台分支散落到登录、订单、退款和工单控制器中。

| 接收身份 | 现有订阅键 |
| --- | --- |
| 客户 | `invoice`、`ticket`、`product`、`security`、`account` |
| 管理员 | `order`、`ticket`、`product`、`security` |

新增平台直接复用上述订阅。新增类别属于业务契约调整，必须同时处理 defaults、FormRequest、前后台、受众与回归；旧绑定缺键补默认值，明确的 `false` 不复开。管理员安全通知仅发本人；订单、产品、工单保留客户可见范围、操作权限、部门及“仅本人客户”等既有规则。

复用 `email_templates` 的 ID、类型、语言和变量。`bot_message` 空时继承邮件正文并转纯文本，`bot_disabled` 独立于邮件 `disabled`。金额、舍入阶段、币种、原业务 ID 与事件快照不能因平台变化而改变。邮件 HTML 在变量展开前转换，变量中的特殊字符必须保真。附件、CC、BCC 不自动转发；安全提醒不携带密码、验证码或重置链接，已有产品开通模板的变量语义另按原契约保留。

模板在通知准备时渲染并加密保存；当前投递时重查的是渠道、绑定、偏好和受众，不重新渲染或重新查询 `bot_disabled`。模板修改影响后续准备的通知，不能在文档中承诺会撤销已准备好的正文。

普通到期/逾期提醒按日期窗口运行；信用额逾期支持按阶段漏跑补发。两者都使用机器人独立事件与有界批次，不借用邮件成功次数；新平台不得另跑一份 Cron 扫描或改变原业务提醒进度。

## 6. 消息长度、重试与投递语义

当前 `BotText::parts()` 按 4,000 UTF-16 code units 拆分纯文本，emoji 可能占两个单位；UTF-8 字节数、Unicode 字符数和此单位不能混用。每次任务最多发送三段，成功片段推进 `part`，后续从该进度继续。新平台必须声明长度单位和上限，并测试中文、emoji、特殊字符及边界长度；需要不同分片时，在实际接入中扩展共享策略，Driver 不额外偷偷拆段。

业务投递的共享状态为 `pending → queued → sending → sent/failed/skipped`；需要续发或重试时可以回到 `pending`。每次外呼前复核当前 channel/binding revision、启用状态、偏好及受众；其中任一条件变化可跳过旧投递。

| 标准化失败 | 当前共享层动作 | 驱动责任 |
| --- | --- | --- |
| `400/401/403/404` | 结束为 `failed` | 将明确不可重试的请求、凭据、目标或权限错误映射到对应语义 |
| 限流，`retryAfter > 0` | 按秒等待指定时长 | 从官方响应解析等待时间，不自己睡眠重试 |
| 网络/平台暂时错误 | 默认等待 15、30 秒，第三次失败终止 | 抛脱敏 `BotTransportException`，不把拒绝吞成成功 |
| 长消息正常续作 | 保留已成功片段，继续下一批 | 不消耗失败次数，也不重发第一段 |

不能把平台任意原生数字业务码直接当共享 HTTP 语义。Driver 不再叠加一套自动发送重试，避免重试次数相乘。上述策略针对 `BotDelivery` 业务通知；绑定确认提示由 `BotReplyJob` 的队列策略处理，轮询失败由轮询命令退避，不能把三者的次数混写成一个保证。

无异常只表示平台确认接受，不代表用户已读。平台接受后响应丢失仍可能导致再次发送；只有平台提供且实际接入了幂等能力时，才能提出更强保证。某个平台失败必须保留其他平台独立的投递状态，也不得改变付款、履约或登录结果。

## 7. 必须提交的验收证据

| 范围 | 必须证明 | 当前参考测试 |
| --- | --- | --- |
| 配置与身份 | 无效凭据/身份拒绝、空 Token 保留、远端配置失败不启用、轮换保进度、替换身份不串绑 | `BotChannelHttpTest`、`BotPollingTransportTest` |
| 绑定与认证 | 可信站内身份、双确认、过期、非本人/群聊/畸形消息拒绝、同类外部身份占用、客户/管理员隔离 | `BotBindingWorkflowTest`、`BotChannelHttpTest` |
| 入站与进度 | 重放只处理一次、异常不跳过、重启续接、单消费者、迟到响应与模式切换 | `BotPollingTransportTest` |
| 平台协议 | 每个声明模式的成功/失败；HTTP 200 业务拒绝、限流、超时、永久错误、凭据脱敏 | 为新增 Driver 编写协议专项，参考 `BotPollingTransportTest` |
| 模板与正文 | 继承/覆盖/禁用/语言、非整数金额与币种、变量保真、长消息及片段续传 | `BotTemplateAndDeliveryTest`、`BotCommerceParityTest` |
| 订阅与受众 | 旧偏好兼容、明确关闭不复开、投递前重检归属/角色/部门、管理员安全通知仅本人 | `BotNotificationPreferencesTest`、`BotAudienceTest`、`BotAccountNotificationsTest` |
| 事务与事件 | 提交后入队、回滚无通知、真实状态后触发、重复付款/回调不重复 | `BotBusinessNotificationsTest`、`BotTicketNotificationParityTest` |
| 两平台并存 | 同一业务事件各发一份、只停用/解绑/失败一边不影响另一边、原 Telegram 继续可用 | 第二个平台接入时新增真实场景，当前单平台测试不能替代 |
| 页面与闭环 | 真登录、配置/绑定/订阅、模板、消费队列、日志与数据库终验 | `tests/E2E/bots-browser.cjs`、`tests/E2E/bot-login-browser.cjs` |

数据库测试使用隔离 MySQL 5.7，禁止业务库和 SQLite 替代。全栈验收使用真实编译前端、PHP、真实登录与同一隔离库，只在平台外部 HTTP 边界使用替身；不伪造 token 或拦内部业务接口。

浏览器同时监测 `pageerror`、`console.error`、HTTP 状态和 JSON 业务状态。反向用例只按具体步骤放行预期失败。JUnit 必须证明每个指定类实际执行非零用例，报告 `Pass/Fail/Skip/Not Run`；低查询数不能代替数据量、SQL 耗时和内存验收。代码文件保持不超过 600 行。

完整机器人总入口：

```bash
APP_PHP=/www/server/php/84/bin/php node scripts/test-bots-fullstack.cjs \
  --output output/playwright/<本次唯一目录>
```

新增 Driver 协议专项和双平台场景必须加入总入口，保留每阶段日志。已有测试是复用起点，不能以只断言注册表/方法存在的镜像测试代替协议和业务验证。真实平台人工投递另记结果，不与外部 HTTP 替身验收混为一项。

## 8. 接入与交付顺序

1. 填写 [渠道说明模板](templates/bot-channel-adapter.md)，核对官方能力与当前 v1 的差异。
2. 兼容当前契约则实现 Driver 并显式注册；不兼容则先明确最小公共契约调整和存量兼容方案，再接入该平台。
3. 实现必要的配置字段、入站认证和页面差异；保留共同绑定、模板、订阅、受众和业务触发点。
4. 补齐 Driver 协议、两个平台并存及共用业务回归，完成真实浏览器闭环。
5. 如需表结构变化，提供原库升级脚本、备份和存量数据核对；普通页面请求不得建表。仅缺默认模板可用 `zjmf:bots:templates`，保留已有正文、覆盖和开关。
6. 发布通过验收的同一候选构建，保留当前 `config.js`、凭据、绑定与旧资源，核对 HTTP 哈希及文件权限；让长驻进程加载新代码。
7. 记录支持能力、测试账本、未运行项、当前版本和回滚方式。按项目约定创建本地任务提交，推送另需明确指令。

本版标准仅新增约定、接口注释和接入模板，不修改运行时 API、表结构、前端产物或现有机器人配置。
