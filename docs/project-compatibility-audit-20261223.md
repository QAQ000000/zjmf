# ZJMF 全项目兼容性与业务风险复查

2026-12-23（服务器时间 UTC+8） · 开发仓库 `master` · `2c1c95bc3d3f2acd998a33e561052638c8202f16`

## 发布判断

**暂缓从 `/www/wwwroot/127.0.0.1` 原样打包。** 测试站有 5 个 PHP 文件与本地开发版不同，涉及回调入账、服务器凭据和实名。即使改用开发版，也应先处理退款、过期任务重发和工单详情的高风险路径，或在发布期间暂停对应操作。

| 优先级 | 开发版问题组 | 建议 |
|---|---:|---|
| P1 高 | 8 | H01–H04 优先处理。H05–H06 核对中断恢复。H07–H08 按实际在售商品和模块决定是否阻断发布 |
| P2 中 | 18 | 按使用频率修复，先看实名、注册、主机操作、通知和后台首页 |
| P3 低或暂缓 | 5 | 无当前入口、已确认未使用或只在特殊维护场景出现，启用前复核 |

按同一根因或同一修复目标计组。测试站差异、日志、旧类明细单列，不重复计数。P1 表示潜在后果较重，不代表已经发生资金损失、数据泄露或主机误删。**隔离复现**指调用真实方法或独立运行关键表达式，**源码确认**指已追到调用链，**条件风险**指仍依赖配置、数据或时序。各项验收建议均为后续要做的测试。

## 测试站与开发版的差异

逐字节对比开发仓库追踪的 1,938 个非测试 PHP 文件，测试站对应路径都存在，1,933 个相同。以下行号以各自版本为准。未比较环境配置、数据库、缓存、非 PHP 构建文件或额外站点文件。

| 等级 | 测试站文件 | 差异与发布前验收 |
|---|---|---|
| P1 | `public/plugins/gateways/hpj_alipay_pay/controller/IndexController.php:32-45`、`public/plugins/gateways/hpj_wechat_pay/controller/IndexController.php:32-45` | 两个回调仍可能在本地入账失败时回复成功，渠道可能停止重发。开发版按处理结果回复。模拟入账失败再重发，应最终只入账一次 |
| P1 | `app/Http/Controllers/Admin/ConfigServersController.php:66,220,292` | 列表未剔除密码和访问密钥，编辑接口会返回解密后的密码，留空有覆盖风险。开发版在 67、221、295–300 行移除敏感字段并保留原值。验证列表、编辑响应和留空保存。数据库的 `accesshash` 另见 H08 |
| P2 | `app/Services/Clients/Admin/CertificationPlugins.php:76` | 编辑旧实名时空证件号仍可能参与查重。开发版先回填本人已有信息。测试仅改状态、全新记录缺证件、真实重复证件三种情况 |
| P2 | `app/Services/Clients/Home/CertificationApplications.php:77,284` | 个人和企业认证的可选扩展文件缺失时可能对空对象取文件信息。开发版已保护。分别验收不传可选文件和漏传必填文件 |

建议从已核对的提交制作发布包，保留站点配置、上传文件和交付数据。若以测试站为基底，先备份并逐项核对这 5 个文件，再验证两种支付、服务器编辑和实名。不要把测试站数据库、日志、凭据或缓存带入分发包。

## P1 高风险

### H01　已到账充值再退回余额，客户余额可能多记〔源码确认〕

- `app/Services/Billing/Core/PaidInvoiceFulfillment.php:430-450` 已将充值记入余额。`routes/admin.php:533` 对应 `app/Services/Billing/Admin/InvoiceRefunds.php:97,123-133`，通用退款排除了信用额还款，未见对充值原入账的冲减。选择 `addascredit` 会再次增加余额。退款请求去重无法消除首次操作的多记。
- 先限制充值单通过通用入口退回余额。验收全退、部分退、已消费、重复提交，核对原入账、退款流水与实际可用余额。

### H02　删除退款流水可能恢复可退额度〔隔离复现额度计算，完整退款链为源码确认〕

- `routes/admin.php:539` → `app/Services/Billing/Admin/InvoiceAccountingItems.php:171-188`。对可编辑的非组合、未被保留账单，删除路径未区分已发放余额的退款流水，未见对应余额冲正。权限与账单条件见 `app/Services/Billing/Admin/InvoiceMutationSupport.php:57-60`。
- 内存库调用 `app/Services/Billing/Admin/InvoiceRefundAmount.php:17-25`，原收款 100，已退 30。删除合成退款记录前可退 70，删除后变为 100。未执行实际退款接口。
- 先禁止通用删除已退款流水及有退款关联的原收款。验收删除被拒绝、额度不变、余额不变，普通可删流水不受影响。

### H03　重发旧到期任务可能暂停或释放已续费主机〔源码确认〕

- `app/Services/Cron/HostExpiry.php:54,107,156,173-214,278` 的定时处理会重新检查到期及待履约状态。`app/Http/Controllers/Admin/RunMapController.php:102-117` 对旧参数类型 2、4 直接调用暂停或释放，`app/Services/Logic/HostLifecycle.php:33-69,196-216` 未覆盖同等到期判断。旧失败任务留存期间客户可能已续费。
- 暂停批量重发此类旧任务。按任务来源复用到期复查，无法判断来源时转人工。验收续费后重发不调用供应商、仍过期时正常处理。**保留类型 5 的正常续费重试**，也应保留管理员主动操作的原有语义。

### H04　OpenAPI 工单详情混用公开编号和内部主键〔源码确认，影响范围待数据验证〕

- `routes/openapi.php:122` → `app/Http/Controllers/OpenApi/TicketController.php:236-244`。首查用 `t.tid` 和当前客户身份，随后用同一公开编号更新 `ticket.id`、查询 `ticket_reply.tid` 和 `merged_ticket_id`。回复写入在同文件 341–350 行使用内部主键。两者不等时可能漏回复、误标已读，编号碰到其他记录时存在混入其他工单内容的风险。未读取客户数据验证是否发生。
- 首查保留内部主键，后续操作始终使用已核属的主键，外部响应保持公开编号。用两套合成客户和不同编号验证回复、合并工单和已读状态彼此独立。305–307 行还需兼容关联主机已删除。

### H05　支付履约进程中断后，重发可能无法继续〔隔离复现状态行为〕

- `app/Services/Logic/PaidInvoiceEffects.php:17-42,72` 仅领取 `pending`、`failed`。非事务外部步骤在进程被终止时可能停在 `running`，异常时可能转为 `unknown`。`app/Services/Billing/Core/PaidInvoiceFulfillment.php:113-145` 的余额续费依赖该步骤。重投外层派发与确认内层步骤是两件事。
- 用合成 `balance_renewal` 步骤调用 `run()`，`failed` 回调执行 1 次并完成，`running` 和 `unknown` 均执行 0 次且状态不变。未模拟真实进程崩溃。升级另见 `app/Services/Upgrades/PaidUpgradeApplication.php:25-31,194-213` 与 `app/Http/Controllers/Admin/RunMapController.php:82-99`，已有任务可能需要人工完成。
- 保留防重复设计。先列出超时记录，核对原上游账单、期限或配置，再由管理员确认完成或重试。验收请求发出前中断、远端已扣款后中断、明确拒付三种结果，均不得重复扣款或延长本地两次。

### H06　下单即开通在订单提交后存在漏派发窗口〔条件风险〕

- `app/Services/Cart/CheckoutOrderWriter.php:161-163` 收集 `auto_setup=order` 主机。`app/Services/Cart/CheckoutOrchestrator.php:58,88` 返回写单结果后才调用 `app/Services/Cart/CheckoutCompletion.php:19,35,108-124` 准备任务。若进程在准备前中断，已提交的主机可能没有可重发记录。`app/Services/Billing/Core/PaidInvoiceFulfillment.php:351` 的付款开通只覆盖 `payment`。
- 先核对待开通且缺任务的订单。将可恢复的任务记录随订单保存，提交后再派发。验收在提交和派发之间中断，恢复后同一主机只开通一次。

### H07　资源池商品下单调用不存在的函数〔隔离复现，仅在售时阻断〕

- `routes/home.php:194`、`routes/openapi.php:127` 共用 `app/Services/Cart/CheckoutOrderWriter.php:140`。`api_type=resource` 直接调用 `resourceUserGradePercent()`，当前仓库找不到实现。`app/Services/Pricing/CustomerPriceMultiplier.php:9` 展示价有保护，因此能看到价格仍可能下单失败。普通 `zjmf_api` 不走该分支。
- 合成库存 5 的商品调用真实 `persist()`，在该行报未定义函数。回滚后订单、账单、主机均为 0，库存恢复为 5，事务深度为 0。`app/Services/Cart/CheckoutOrchestrator.php:76-77` 会将异常原文作为业务消息返回，前台业务码 406、OpenAPI 400。
- 未核实站点是否在售此类产品。未接入时在购买前明确提示不可用。若使用，先确认真实定价、开通和调用适配器，见 `app/Services/Logic/HostDriverDispatcher.php:110` 与 `app/Services/Logic/HostUpstreamBinding.php:138`。不要直接填默认折扣放行。验收两个入口的报价、写单、库存和开通。

### H08　服务器访问密钥仍缺少落库加密〔源码确认，使用该字段时生效〕

- 开发版已隐藏列表和编辑响应中的敏感值。`app/Http/Controllers/Admin/ConfigServersController.php:153,189,254,295-305,347` 对 `password` 做加密，未见 `accesshash` 获得同等处理。`app/Services/Security/ServerCredentialMigration.php:22-25` 的 `servers` 只覆盖 `password`。`public/plugins/servers/kanglehost/kanglehost.php:29` 使用该字段作为访问密钥。
- 这项结论限定于该字段的代码路径，未读取数据库，也不推断 SSH 密码为明文。若启用相关模块，复用现有凭据存储方式，兼容旧值、留空保存和驱动读取。用合成值核对写入、迁移、列表、编辑与连接测试。

## P2 中风险

### 后台、注册和实名

| 编号 | 入口、触发条件和证据 | 最小处理与验收 |
|---|---|---|
| M01 | **后台首页保存布局，隔离复现。** `resources/admin/src/views/HomePage.vue:291-296` → `routes/admin.php:383` → `app/Http/Controllers/Admin/ReportController.php:113`。非空模块列表触发 `BaseInfoModel::saveAll()`。`app/Compat/Think/Model.php:183` 回落到 Eloquent，实测抛出 `BadMethodCallException` | 只更新获准模块的排序和开关，事务内完成。验收拖动、隐藏、重置后刷新。另对历史模块名和版本记录异常做保护，避免 `ReportController.php:55-59` 调用缺失方法或 `HomePage.vue:276` 对数组调用 `split` |
| M02 | **OpenAPI 注册页，源码确认。** `routes/openapi.php:14` → `app/Http/Controllers/OpenApi/LoginController.php:144-164`。关闭国际短信后读取当前数组未设置的 `allow_login_phone`，可能报未定义键 | 初始化响应，按手机号注册开关决定是否返回国内区号。覆盖仅邮箱、仅手机、均关闭与国际短信开启 |
| M03 | **OpenAPI 实名查询与提交，条件风险。** `app/Http/Controllers/OpenApi/UserController.php:246,258` 对被拒记录直接读取可缺省的 `status`，极短证件号还会造成遮罩长度为负。`app/Services/Clients/OpenApi/CertificationApplications.php:69-70,230-231` 对缺失的可选文件调用 `getInfo()`。当前内置插件未确认有此类文件字段 | 缺省状态、空值与脱敏长度分别保护。对齐前台可选文件处理。验收被拒后重进、旧空证件、个人及企业必填和可选文件 |
| M04 | **后台实名主记录与日志可能不一致，条件风险。** `app/Services/Clients/Admin/CertificationPlugins.php:149-160,185-189` 先改主表再插日志，期间可能已解封。`database/legacy/mysql-schema.sql:5601` 的 `custom_fields_log` 为 `VARCHAR(255)`。旧库超长 JSON 在严格模式下可能写入失败，实际列宽未查 | 写入前检查序列化长度，主表与日志同事务，通知和解封放在提交后。用超长字段和模拟日志失败验证无半成功 |
| M05 | **历史实名可能展示其他认证方式的账单，条件风险。** `app/Services/Theme/Clientarea/CertificationPage.php:108-129` 在缺少关联账单时按客户和个人或企业类型取最新记录，同人同类型多插件时匹配不充分 | 有明确关联时优先使用。无法唯一确认时提示重新提交或核对。验收同一客户同类型两种插件、一笔已付一笔未付 |
| M06 | **旧后台商品分组页和改密接口缺参数，源码确认。** `routes/admin.php:13,213`。`app/Services/Admin/Pages/ClientConfigurationPages.php:39-40` 在 `seleTab=goods` 未传 `app/Http/Controllers/Admin/ProductController.php:417` 必需的请求对象。`app/Http/Controllers/Admin/SetController.php:145` 直接读取 `re_password` | 传入现有请求，并核对返回值解包。确认密码缺失先返回字段错误。验收旧页面分组翻页、缺确认密码和正确改密 |
| M07 | **后台主机编辑忽略校验失败，源码确认。** `app/Services/Admin/Hosts/HostUpdate.php:13-14,48,236` 保存了校验结果却未据此中止，后续直接读取多项字段。`app/Compat/Legacy/admin/validate/HostValidate.php:7` 声明 `ip` 规则，兼容校验器未见对应实现。仍有客户归属与商品绑定检查 | 先核准现有表单允许省略的字段，再对不合法金额、周期、日期、IP 明确拒绝。验收失败时主机、库存和模块均无变化，合法旧表单能保存 |
| M08 | **后台站内信附件点击失效，源码及构建产物确认。** `resources/admin/src/views/CustomerStationLetterList.vue:29,93` 调用未定义的 `downloadAnnex`，`app/Services/Admin/Logs/SystemMessageLogReader.php:83` 会返回附件。当前 `public/admin/js/CustomerStationLetterList~31ecd969.71da7979.js` 也有此调用 | 参考 `resources/admin/src/views/StationLetterLog.vue:112` 复用下载处理并更新构建。验收有效、失效、无附件三种消息 |

### 主机、工单与下载

| 编号 | 入口、触发条件和证据 | 最小处理与验收 |
|---|---|---|
| M09 | **本地模块自定义操作报错，隔离复现表达式。** `routes/home.php:308` → `app/Services/Provisioning/Home/ClientOperations.php:234` → `app/Services/Provisioning/Modules/ModuleOperations.php:232-238`。`public/plugins/servers/nokvm/nokvm.php:429` 与 `public/plugins/servers/bthosts/bthosts.php:610` 都返回按角色分组的数组，直接对外层做 `array_diff` 触发 `Array to string conversion` | 先取当前角色的一维列表，校验类型后排除标准操作，再严格匹配。用模拟驱动验收 NoKVM 快照、宝塔同步、无对应角色和拒绝操作。未向真实主机发请求 |
| M10 | **回复旧工单后可能报错，源码确认。** `app/Services/Logic/Host.php:417-429` 在关联主机存在、工单令牌为空时读取未定义的 `$ticket_data`。前台 `app/Services/Tickets/Home/TicketMutations.php:314`、后台 `app/Services/Tickets/Admin/TicketReplies.php:85` 和 OpenAPI `TicketController.php:385` 均调用。回复可能已写入 | 使用已查询的工单并检查是否存在，明确区分已保存和下游通知失败。用旧空令牌及正常工单验证每次只有一条回复 |
| M11 | **产品下载权限判断不一致，源码确认。** `app/Http/Controllers/OpenApi/DownloadsController.php:15-29,47,143`、`app/Http/Controllers/OpenApi/HostController.php:123,148-168`、`app/Services/Downloads/Home/ProductDownloads.php:12-25,44` 只检查首个关联产品。部分入口另从 Cookie 或 JWT 重新解析身份，无缓冲时调用 `ob_clean()` 也可能告警 | 按全部有效关联产品判断，认证入口优先使用可信身份。验证只购买第二个产品、未购、过期、仅授权头和无缓冲下载。公开文件与主机列表范围不同，需按公开规则核实，未认定越权 |
| M12 | **后台修改下载文件类型时保存失败，源码确认。** `routes/admin.php:562` → `app/Services/Downloads/Admin/ProductFiles.php:114,140-157`。下载次数变量被记录数组覆盖，次数与描述均错比标题，类型映射嵌套数组且索引不匹配。写日志描述时可能报数组转字符串或缺键 | 区分请求次数和原记录，按字段比较，使用一维类型映射。验收只改标题、改次数、改类型及不改内容，核对保存和审计日志 |
| M13 | **旧任务成功后仍可能返回错误，源码确认。** `app/Http/Controllers/Admin/RunMapController.php:144-158` 在描述未命中任何关键词时未初始化 `$cron_type`，业务动作及成功状态写入后又读取该变量。带 `paid_operation_id` 的专用分支已提前返回 | 未识别类型时保留业务结果并跳过分类统计。验收新旧描述、成功失败两种结果，避免管理员误点第二次 |
| M14 | **模块定时任务漏报失败，源码确认。** `app/Services/Cron/ModuleTasks.php:23,44-55` 只汇总抛出的异常，`app/Services/Provisioning/Modules/ModuleUsage.php:36-55` 也可能返回失败状态。另有 `public/plugins/servers/nokvm/nokvm.php:1608-1649` 在月初且配置流量限制时使用未赋值的 `$vserverid` | 区分未支持、成功和失败，按主机取得并验证远端编号。用两个模拟模块验证单个失败不影响其他模块，月初两台机器各自使用正确编号 |

### 发送渠道与到期监控

| 编号 | 入口、触发条件和证据 | 最小处理与验收 |
|---|---|---|
| M15 | **腾讯云国际短信直接退出，源码确认。** `app/Services/Logic/Sms.php:41-48` 在国际类型调用 `public/plugins/sms/qcloudsms/QcloudsmsPlugin.php:371-395`。收到响应后执行 `var_dump` 和 `exit`，可能中断请求或队列进程并输出渠道数据 | 返回统一结果并移除调试输出。用模拟成功、拒绝、超时响应确认进程可继续处理下一条。国内短信走不同方法 |
| M16 | **普通通知失败可能被当成任务完成，条件风险。** `app/Jobs/SendMailJob.php:22-24,49-55`、`app/Jobs/SendSmsJob.php:22-24,42-48` 的普通 `handle()` 忽略 `deliver()` 返回的失败。登录提醒有单独抛错分支，禁用渠道也有单独语义 | 明确记录失败和跳过，只有确定未送达且适合重试的通知才有限重试。模拟拒绝、禁用、临时故障，核对日志与队列结果 |
| M17 | **支付宝授权正常回包也可能报错，条件风险。** `public/plugins/oauth/alipay/alipay.php:82,96` 在两个响应中直接读取 `error_response->sub_msg`，成功对象可能没有该节点 | 先判断错误节点是否存在，再核对成功节点和必需字段。用成功、拒绝、空响应验证统一提示，不输出渠道原文 |
| M18 | **到期差异告警部分送达后可能不再补发，源码确认。** `app/Services/Upstream/ExpiryAlerts.php:52-83` 逐管理员、渠道记录结果。`app/Services/Upstream/ExpiryMonitor.php:72-86` 任一成功即对本批主机累计一次。若 `max_alerts=1`，失败接收方可能收不到第二次。全部失败不会计次 | 先在后台突出部分失败，按失败接收方补发即可。验收全失败、部分成功、全部成功、差异消失和重新出现 |

## P3 低风险与暂缓项

| 编号 | 证据与当前处理建议 |
|---|---|
| L01 | **旧类与 SDK 残留。** 下表逐项列出 12 个未解析名称。先核实调用者，再按功能清理。没有依据为此整包引入旧框架或删除仍有路由的控制器 |
| L02 | **旧方法和辅助函数。** `app/Services/Logic/UpperReaches.php:10` 单独执行 `getOs()` 复现 `curl()` 不存在，未找到这个方法的业务入口。`app/Services/Billing/Admin/LegacyInvoiceSettlement.php:63-68` 旧付款后处理的充值分支按账单号找客户，升级分支调用不存在的 `Cart::doUpgrade()`，未见该方法绑定付款路由。`app/Http/Controllers/Admin/ReportController.php:461-464` 的私有方法返回未定义变量。`app/Support/LegacyFunctions/Common/Files.php:244,312` 与 `app/Support/LegacyFunctions/Common/ActivityLogs.php:321` 留有旧递归函数及 WDDX 调用。先保持这些入口关闭，恢复时改用现有服务 |
| L03 | **旧校验器短名和未使用脚本。** `app/Compat/Think/Controller.php:52-61` 遇到无法解析的短名会返回通过，需在启用相应旧动作前补充明确校验。`public/themes/clientarea/QRuser/assets/js/bootstrap-select/js/bootstrap-select.js` 语法检查失败，未查到当前加载入口。不要连同另一份可解析的同名资源一起删除 |
| L04 | **KK 云暂缓。** 当前无在用机器。除下表的 `Db` 和 M09 外，`public/plugins/servers/kkyunecs/templates/Domainwhite.blade.php:174`、`public/plugins/servers/kkyunecs/templates/upgradePanel/upgrade_ins.blade.php:320` 使用 `Swal`，未见对应依赖加载。`public/plugins/servers/kkyunecs/templates/DiskList.blade.php:275` 与域名页 161 行共用全局表格选择器。重新启用前验收弹窗、两个标签页交替加载和分页 |
| L05 | **迁移中断后的重跑。** `database/migrations/2026_12_02_000004_create_paid_invoice_effects_table.php:11-14` 先改表再建表。MySQL 若只完成第一步，中断重跑可能遇到重复字段。未见当前数据库有此故障。发布前在副本验证空库、已升级库和部分完成状态 |

### 旧类和依赖名称核对表

此次识别了 117 个以小写 `app`、`think`、`cmf` 开头的不同静态类名，114 个可解析，余下 3 个见表中前三行。全范围有 12 个未解析名称，包含 SDK 示例、类型提示和异常捕获。引用数不等于运行故障数。

| 名称 | 定位 | 可达性与处理 |
|---|---|---|
| `app\admin\model\Order` | `app/Compat/Legacy/admin/event/UnitEvent.php:13` | `headCount()` 未找到现用事件注册，启用前改用当前订单查询 |
| `app\admin\validate\InvoiceItemValidate` | `app/Http/Controllers/Admin/InvoiceItemsController.php:38` | 旧 `save()` 未见当前路由。注意与在用的 `InvoiceController` 区分 |
| `app\admin\model\RouteModel` | `app/Http/Controllers/Admin/SetController.php:87` | `sitePost()` 未见路由，同控制器的改密等动作仍在使用 |
| `Punic\Exception` | `app/Http/Controllers/Admin/InvoiceItemsController.php:45` | 同一旧方法的捕获类型，不能按一次实例化失败计数 |
| `App\Services\Logic\Exception` | `app/Services/Logic/Download.php:186,190` | `getFileType()` 异常分支未限定全局名称，未见在用调用方 |
| `App\Services\Logic\PhoneNumberUtil` | `app/Services/Logic/Sms.php:239,273-287,309,320` | 未发现旧 `sendBatchSms()` 的业务调用，且在解析号码前已漏传 `getSmsOperator()` 参数，另有未赋值结果变量。不要据此判断所有短信故障 |
| `LtInflector` | `public/plugins/certification/ali/vendor/alipay/lib/aop/AopClient.php:604`、`public/plugins/oauth/alipay/lib/aop/AopClient.php:635` | 旧 `exec` 路径，当前主流程使用其他执行方法。先做驱动级回归 |
| `AlipayTradeQueryRequest` | `public/plugins/oauth/alipay/lib/aop/test/AopClientTest.php:30`、`AopCertClientTest.php:36` | SDK 测试示例 |
| `AlipayTradeAppPayRequest` | 同目录 `AopClientTest.php:55`、`AopCertClientTest.php:68` | SDK 测试示例 |
| `AlipayTradeWapPayRequest` | 同目录 `AopClientTest.php:148`、`AopCertClientTest.php:166` | SDK 测试示例 |
| `Db` | `public/plugins/servers/kkyunecs/kkyunecs.php:1464,1498,1509` 等 5 处 | 全局短名，启用 KK 云前核对实际加载环境与命名空间 |
| `Composer\Semver\VersionParser` | `public/plugins/sms/qcloudsms/vendor/composer/InstalledVersions.php:131` | Composer 生成代码的类型引用，未见发送主链调用该方法 |

已排除的典型误报包括 `app/Providers/ZjmfServiceProvider.php` 注册的请求和上传文件宏、`public/plugins/servers/bthosts/bthosts.php:14,24` 动态加载的模块函数，以及 `app/Http/Controllers/OpenApi/HostController.php:176,178` 在 `return` 后不可达的旧下载调用。

## 测试站日志中需要跟进的两类问题

只读抽查 `storage/logs/laravel-2026-12-23.log`，截至取样共 10 条 ERROR。以下时间为日志原时间。未复制身份信息、凭据、请求体或供应商响应。

- **P2 主机信息推送失败。** 02:18:52 有 1 条 `Invalid host synchronization payload`。`app/Http/Controllers/Admin/ProvisionController.php:290` 的 `pushHostInfo` 经 `app/Support/legacy_zjmf.php:148` 进入 `app/Support/HostSyncSignature.php:25,111-130`。字段需要符合类型要求且可被 JSON 编码。日志未指明具体字段。用合成空值和异常类型验证发送前检查，仅记录字段名与类型。这里是下游信息推送，不能据此判定面板登录或续费失败。
- **P2 登录短信被渠道拒绝。** 04:27:20–21 有 3 条，见 `app/Jobs/SendSmsJob.php:42-44`。可能包含同一任务重试。先对照脱敏任务标识、模板状态与渠道返回码，不能推断为 3 位客户或所有验证码不可用。
- 其余 6 条分别涉及 `idimage`、`Hpjpayy`、`Idcsmartali` 二维码，各 2 条。时间早于相应修复，未作为当前仍可复现的故障。需要对修复后的同一路径另做回归。

## 必须保留的现有业务行为

1. **客户本地续费成功后保留新期限。** `app/Services/Renewals/PaidRenewalFulfillment.php:82` 和 `app/Services/Billing/Core/RenewalBalancePayment.php:75-90` 更新本地日期。`app/Http/Controllers/Api/HostStateSync.php:88` 与 `app/Services/Cron/HostInventory.php:125` 对这两条同步路径在写入时保留较晚日期。这个结论仅覆盖日期，主机状态仍可另行同步。
2. **上游余额不足时可补款再手动重试。** `app/Services/Logic/PaidUpstreamRenewal.php:72-81,136-144` 对识别出的明确拒付记录 `payment_rejected`，重试先核实原上游账单仍可支付。127–133、171–184 行确认付款后可先完成，远端日期可能稍后更新。应以原账单和差异监控核对，勿回拨本地日期或再次下单。H05 讨论的是执行中断、结果未知的情形。
3. **已有到期差异通知。** `app/Services/Upstream/ExpiryMonitor.php:163-179` 按方向且差异严格大于配置天数时判断异常，恰好等于阈值不会触发。M18 只涉及部分投递失败后的计次。
4. 新装站点由管理员自行配置收款方式属于正常流程。直接购买 C 后保留购物车 A、B 的既定约定不变。

## 检查范围与交付边界

- 5 个子代理分别检查后台、OpenAPI、支付履约、插件、前端与主题。主审交叉核对源码、路由、静态分析、站点差异和日志，使用 PHP 8.4.21、独立进程及 SQLite 内存库进行最小验证。
- PHP 语法树解析覆盖 1,938 个 Git 追踪的非测试 PHP 文件，含内存编译的 381 个 Blade 文件及路径含 `/vendor/` 的 252 个文件。解析失败 0。共 1,404 种静态类引用，另有 38 处变量类表达式。81 个名称可在源码找到定义，依赖手工或插件加载，未逐一验证加载顺序。
- 对 `routes/*.php` 的 1,551 处静态控制器动作声明去重得到 1,469 个动作，反射未发现缺失、非公开或抽象方法。另有 8 个闭包。此检查无法判断方法体、参数传递及运行时注册是否正确。插件侧检查 26 个插件、356 个 PHP 文件，语法通过，6 个文件报告弃用警告。95 个前台非 `.min.js` 脚本中 94 个解析通过。
- 临时 PHPStan level 2 扫描 `app` 和 `routes`，得到 8,519 条文件诊断，其中 6,945 条为旧 PHPDoc 格式解析问题。其余还包含兼容层、动态方法、宏和插件加载误报。按真实入口筛查，本报告未将原始诊断数当作缺陷数。
- **现有质量检查未通过。** `bash scripts/check-source.sh` 的源码回归部分通过，方法长度检查失败。`app/Services/Clients/Home/CertificationApplications.php:15,249` 分别为 233/230 行、181/178 行，`app/Http/Controllers/Admin/ConfigServersController.php:251` 为 127/120 行。`.github/workflows/quality.yml:28` 调用该脚本。建议提取已有重复逻辑后重跑，保留现行限制。
- 本次未运行完整测试套件、浏览器操作、真实数据库查询、业务 Cron、迁移、队列重放、支付和供应商联调。未对上一份上线报告的每一项重新验收，未列出不代表已修复。业务代码、测试站和运行配置均未更改。
