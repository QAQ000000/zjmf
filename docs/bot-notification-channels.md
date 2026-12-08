# 机器人通知渠道

机器人与邮件、短信并列，首版支持 Telegram。使用现有 Laravel HTTP、Queue、Crypt 和 PHPMailer，没有增加依赖，也不恢复旧 addons、插件钩子或聊天业务指令。

新增平台遵守 [机器人渠道扩展标准](bot-channel-extension-standard.md)，先填写 [渠道说明模板](templates/bot-channel-adapter.md)。业务通知覆盖情况见 [邮件对照](bot-notification-parity.md)。

## 配置与绑定

后台在“通知渠道设置”下进入“机器人渠道”，保存 Bot Token，选择轮询或 Webhook，然后启用。同一分类下可查看“机器人通知日志”；原“短信邮件设置”已更名，邮件、短信原有子菜单保留。Token 不回显，留空保留原值。修改配置、Token 或接收方式前先停用。

每个平台全站一个机器人；用户和管理员可各自绑定多个不同平台。同一 Telegram 账号可以绑定一个客户及一个管理员，不能绑定两个同类站内身份。

客户主账号在安全中心管理绑定，联系人及 API 身份不可代绑；管理员在个人信息中管理本人绑定。流程为网站发起、Telegram 私聊 `/start` 验证、返回网站确认。绑定申请十分钟过期，平台用户名仅用于显示，以数字账号 ID 识别身份。

每个绑定可暂停接收并按类别订阅。渠道停用保留绑定，解绑移除当前身份的绑定。暂停、解绑或修改订阅后，旧版本队列通知跳过；重新启用不补发历史通知。

## 模板与业务通知

原邮件模板编辑页增加机器人设置，沿用模板 ID、类型、语言与变量。机器人正文为空时继承邮件正文并转换为纯文本；可单独保存机器人正文或恢复继承。邮件的 `disabled` 和机器人的 `bot_disabled` 分别生效。

正文保留现有变量内容，包括产品开通模板中的主机密码。转换在变量展开前完成，避免密码中的特殊字符被当成 HTML。附件、CC、BCC 不转发。长消息按 Telegram UTF-16 长度限制分段发送，并保存已完成分段进度。

客户通知覆盖有效待付账单生成、付款、逾期提醒，工单创建及管理员回复，产品开通、暂停、恢复、终止、续费及到期提醒。管理员通知覆盖订单付款、客户新工单及回复、明确开通失败；保留业务权限、客户归属及工单部门限制。

机器人独立投递，不依赖邮箱、手机号、SMTP、短信模板审核或其他渠道发送成功。通知在业务提交后入队；付款按整张真实账单去重，组合付款技术父账单不重复通知。产品状态以实际落库和履约完成为准，等待上游确认不算开通失败。

提醒复用现有提醒天数，独立去重，不使用邮件成功次数。普通提醒按目标日期窗口运行；信用额逾期按阶段支持漏跑补发。每批候选最多 100 条。

## 安装、升级与进程

新安装自动建立机器人表和模板扩展。已有安装使用原库升级脚本；版本为 `bot-channels-20261208`。升级前按现有升级说明备份并暂停写入者，不在普通页面请求中创建表。默认不配置或启用机器人。

新增表为 `bot_channels`、`bot_bindings`、`bot_challenges`、`bot_updates`、`bot_deliveries`。`email_templates` 新增可空 `bot_message` 和默认 0 的 `bot_disabled`，旧插入请求无需新增字段。原有模板正文不覆盖，仅补缺少的核心通知模板。

没有公网 IP 的服务器使用轮询，只需能够出站访问 `api.telegram.org`。轮询与 Webhook 互斥，不使用临时公网隧道。

以下为 Supervisor 配置示例，需按部署目录调整后安装：

```ini
[program:zjmf-bot-poll]
directory=/www/wwwroot/mf/zjmf-laravel13
command=/www/server/php/84/bin/php artisan zjmf:bots:poll telegram
user=www
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=45
redirect_stderr=true
stdout_logfile=/www/wwwroot/mf/zjmf-laravel13/storage/logs/bot-poll.log

[program:zjmf-bot-notifications]
directory=/www/wwwroot/mf/zjmf-laravel13
command=/www/server/php/84/bin/php artisan queue:work --queue=bots --sleep=1 --tries=3 --timeout=90
user=www
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=100
redirect_stderr=true
stdout_logfile=/www/wwwroot/mf/zjmf-laravel13/storage/logs/bot-notifications.log
```

现有 `zjmf:cron` 恢复未入队、租约过期的通知；也可单次执行 `zjmf:bots:dispatch`。恢复不重新发送已成功的记录。机器人失败不改变账单、开通或邮件结果。平台没有发送幂等键，网络在平台接收后丢失响应时，重试仍可能重复，不能保证外部恰好一次投递。

Webhook 使用 `https://<域名>/api/bots/telegram/webhook`，通过 Telegram Secret Token 验证，入站按机器人身份和 `update_id` 去重。长轮询持久保存 offset，并用 MySQL 命名锁限制单消费者；`zjmf:bots:poll telegram --once` 可用于一次性检查，失败返回非零状态。

同一个机器人轮换 Token 保留绑定与进度；替换成不同机器人前须解除原绑定。生产切换需重新启用完成远端接入设置。

## 扩展与接口

新平台实现 `Bots\Contracts\BotDriver`，并加入 `BotDriverRegistry` 的显式注册表。共享渠道、绑定、订阅、模板、队列及日志，平台仅负责身份验证、接入和发送格式。

- `/admin/bots/channels`：查看渠道；`/{platform}` 保存；`/{platform}/toggle` 启停；`/{platform}/test` 测试。
- `/admin/bots/deliveries`：分页查看投递结果，只返回摘要，不暴露凭据及通知正文。
- `/admin/bots/templates/{id}`：读取或保存该邮件模板的机器人设置；`/{id}/preview` 使用样例变量预览。
- `/bots/*` 和 `/admin/me/bots/*`：当前客户、管理员的绑定列表、申请、状态、确认、订阅、解绑及测试。

Token、Webhook Secret、投递上下文及正文加密存储，异常摘要不记录 Bot API Token。通知任务消费时再次核对渠道、绑定、接收状态和业务可见范围。

## 验证入口

总入口：`node scripts/test-bots-fullstack.cjs --output <空证据目录>`，输出各阶段账本，并逐类确认必选 MySQL 测试确实执行。

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  --filter 'Bot|EmailLegacyTemplateRenderingTest|EmailOptionalContextRenderingTest|LegacyNotificationQueueContractTest' \
  --fail-on-warning --fail-on-deprecation --fail-on-phpunit-deprecation --fail-on-skipped --fail-on-risky
cd resources/admin
npm test
```

从项目根目录运行 `node tests/E2E/bots-browser.cjs --candidate <临时构建目录> --output <空证据目录>`，会真实安装隔离 MySQL 5.7 应用、登录、配置、验证绑定、编辑模板、创建充值账单、消费队列并核对发送内容；仅替换 Telegram 外部 HTTP 边界。测试完清理隔离库，不接触业务库。

实现提交不自动升级当前业务库、不发布前端、不启动生产进程，也不自动推送。

## 本批验收结果

`output/playwright/bots-final-20261208/ledger.json` 的六个必选阶段全部通过：前端 178 项，实际候选构建，MySQL 核心/模板/升级 111 项与原业务回归 94 项（合计 5,233 断言），文件行数门禁，以及真实浏览器闭环。两组 MySQL 均开启警告、弃用、跳过和 risky 失败门禁。

浏览器使用真实编译前端、真实登录、PHP 和隔离 MySQL 5.7，Telegram 仅替换外部 HTTP。验证双方绑定与回站确认、订阅、模板预览/覆盖/禁用/恢复、20.66 与 22.66 真实充值账单投递，以及日志、停用、解绑。管理员和客户的异常监听记录均为零，测试数据库已删除。

最终边界修正另有专项通过：邮件 HTML 实体及变量按钮去重、账单 ID 与主机 ID 冲突隔离、暂停主机同步恢复不误报新开通；平台协议及 Token 校验移动到 Driver 后的针对回归也已通过。专项与总套件重叠，不累加为用例总数。

1k 提醒候选按 100 条批次扫描，记录耗时约 16.31 秒，其中 SQL 14.07 秒、11,036 次查询，PHP 分配峰值增量为 0 字节。该样本仍按每次通知进行权限、渲染、写入及入队，不代表无数据库成本；本地共享 Docker 环境目标为 60 秒以内。

早期失败记录原样保留：真实安装暴露权限表可选列差异，浏览器脚本暴露空白页访问 localStorage，第三次浏览器运行被 SIGTERM 中断。修复并清理后，最终完整闭环通过。扩大测试发现旧全局替身在全目录发现时污染模块测试，最终验收显式传入必选测试文件，并检查每类均执行非零用例；既有 SQLite 专用队列及触发器测试已适配本批 MySQL 验证。

未运行全项目 PHP 套件、真实 Telegram 平台投递及正式库升级/前端发布。最终源码摘要、后续专项和独立 JUnit 核对记录在同目录 `verification.json`。

## 2026-12-08 本地环境升级记录

用户授权升级后，当前 `idc` / `shd_` 业务库已原库升级到 `bot-channels-20261208`，MySQL 5.7.43 和原连接保持不变。期间暂停本项目队列、同库旧项目 PHP 7.2 队列及定时任务启动器，进入维护模式后备份并升级。

备份 SQL 为 53,404,794 字节，SHA256 与清单一致，目录 `0700`、文件 `0600`。升级脚本验证 21 张保护表，额外核对业务条数、金额、插件/付款派发与履约/续费/升降级/商品及公开设置表哈希。原有 68 份邮件模板的旧列逐行哈希完全一致，只新增 5 份默认模板，均未启用邮件。机器人五张表为空，未配置或开启实际渠道；重复升级返回 `already_current`。

数据库恢复点为 `storage/app/private/database-upgrades/database-refactor-20261208132903-2fe14a76ac0d/manifest.json`，后台回滚快照为 `storage/backups/admin-releases/bots-20261208/`，均不纳入 Git。

已将完整浏览器验收使用的同一份候选发布到 `public/admin/`，增加 3 个哈希 JS 文件，保留旧资源。475 个构建资源及 54 个引用静态文件通过发布器 HTTP 哈希验证，入口 SHA256 为 `ae12efc53ffefb87f7c09518581af23817fd194b0be80564cd6b48f3f797b87f`。`config.js` 与保护资源未改变，本次资源和入口均为 `www:www 0644`。

现有 6 个本项目 Worker 和同库旧项目 Worker 已按原用户、命令、工作目录和环境恢复，临时环境记录已移除。新增 Supervisor 配置 `/etc/supervisor/conf.d/zjmf-laravel13-bots.conf`，管理 `zjmf-laravel13-bot-poll` 和 `zjmf-laravel13-bot-notifications`，均以 `www` 和 PHP 8.4 运行。未配置渠道时轮询待机，不调用 Telegram。

维护模式已关闭，定时任务启动锁已释放，后台、健康检查、公开目录和前台绑定 JS 返回 200；未登录机器人接口按原契约返回业务 405，无有效 Secret 的回调返回 HTTP 403。操作证据为 `output/bots-upgrade-20261208/result.json`。本次未推送远端，未使用真实 Telegram Token 发送消息。

后续菜单调整已同步当前库：将“短信邮件设置”更名为“通知渠道设置”，机器人渠道与日志移入该分类。完整路径为“设置 → 系统设置 → 通知渠道设置”。规则 ID、角色授权及其他菜单字段不变；原始三行已备份，核对记录为 `output/notification-menu-20261208/result.json`。安装/升级初始化同样使用此归属。

旧前端命中固定的 `resourcesMenuVersion` 后不会重新拉取菜单，侧栏又优先使用 Vuex `subMenu` 或本地 `activeNav`，因此只更新库中菜单无法让已登录页面显示新入口。此前“无需重新构建前端”的结论遗漏了此情形。本次改为每次进入后台布局获取当前账号菜单，同步菜单与侧栏，并按当前路由激活；请求失败保留原菜单，下次进入重试。布局脚本和样式按原组件职责抽出，每个修改代码文件不超过 600 行。

前端全量测试 189/189 通过，零失败、跳过或取消。`tests/E2E/admin-notification-menu-browser.cjs` 使用真实登录、编译前端、PHP 和隔离 MySQL 5.7，验证旧缓存直达、通知分组与选中高亮、实际菜单点击、刷新和普通管理员权限缓存；五阶段全部通过，两个异常监听均为零，隔离库已删除。证据为 `output/playwright/admin-notification-menu-verified-role-20261208/`。初装三层菜单通过浏览器验收，现有库四层菜单、客户与财务分组通过状态回归；未运行整个项目 PHP 套件和独立的旧版浏览器对照套件。

已将同份验收候选重新编译发布到当前 `public/admin/`，增加 2 个哈希 JS，保留旧资源。入口 SHA256 为 `cbe8d1decec70a2d0c920a0ff169e6b03d03bfd058b2a8218ee5e20c14c44a92`；475 个构建资源及 54 个引用静态文件通过 HTTP 校验，运行时 466 个保护文件未改，`config.js` 哈希保持一致。入口、清单及新增资源为 `www:www 0644`。回滚快照为 `storage/backups/admin-releases/notification-menu-refresh-20261208/`，发布证据为 `output/notification-menu-refresh-release-20261208/`。刷新后台页面即可加载新菜单，无需再次升级数据库。

登录、账号绑定、注册、新订单、退款、升降级、工单与信用额/流量通知的后续补齐，以及同日再次发布的实际验收记录见 [机器人通知与邮件对照](bot-notification-parity.md)。
