# ZJMF 3.8.0 上游驱动兼容性跟踪

审查基线为 2026-12-23 的 Laravel 13 `master`（`5f1aa3a2`）。本项目作为下游，通过 `zjmf_api` 对接财务系统。建议沿用普通商品协议，先保证采购、续费、释放和数据同步可靠，再按在售商品决定是否接入 LocalProxy 或 V10。

**当前进度**　五项专项已完成源码核对。实施进度见各项标题及文末记录。已只读核对一家供应商的三张续费原单，未执行真实付款。优先级按潜在后果排列，不能据此认定线上已发生重复扣款、误删或交付失败。

## 使用方式

- 每项标题保留固定编号。开始修改时将「待处理」改为「进行中」，合入代码后改为「待验收」，满足该项验收条件后改为「已验收」。保留「待决策」「按需」的条目不计入当前必修范围。
- 每个编号使用文末的变更记录关联提交、实际测试结果和未验证部分。只完成模拟测试时注明联调范围。修订行号时保留原始基线。
- 文中的仓库链接指向当前项目。`380/` 代表 `/www/wwwroot/3.8.0/`，`378/` 代表 `/www/wwwroot/zjmf-manger-decoded/`。3.7.8 目录含本地定制，3.8.0 解码代码部分控制流不完整。版本差异以这两份样本为限，关键返回值需用脱敏响应复核。

## 必须保留的业务行为

1. 客户付款成功后，本地只扣款一次、延长一次到期时间。上游余额不足时，客户仍能看到新期限，后台保留失败任务和原上游账单。
2. 管理员补款后可手动重试。先核查原账单、主机及供应商绑定，再决定是否支付。已付款但交付未确认时只核查交付，不重新采购。
3. 上游较早的到期时间不得缩短客户已购买的期限。保留现有到期差异巡检、方向、阈值及管理员通知设置。定时巡检不改写客户期限。
4. 兼容已有上游。普通财务商品、资源池、本地服务器模块和直连 V10 各自遵守对应协议。新响应只在相应接口中解释，避免全局改变成功判断。

依据见 [已付款续费](../app/Services/Renewals/PaidRenewalFulfillment.php#L44)、[原账单恢复](../app/Services/Logic/PaidUpstreamRenewal.php#L72)、[回调期限保护](../app/Http/Controllers/Api/HostStateSync.php#L143)和[差异巡检](../app/Services/Upstream/ExpiryMonitor.php#L162)。

## 原生接口速查

下表的 `status` 指响应体内的业务状态。排查时同时保留 HTTP 状态、传输错误和对应业务单号，避免把超时包装出的 `400` 当成明确拒付。

| 场景 | 请求与关键返回 | 处理原则 |
|---|---|---|
| 登录与商品 | `POST /zjmf_api_login` 返回顶层 `jwt`，后续使用 Bearer。`GET /cart/all`、`/api/product/proinfo`、`/api/product/prodetail`、`/cart/get_product_config` 仍存在 | 列表可读与明细可同步分别验证。原生 `proinfo`、`prodetail` 使用 `pids[]`，全量查询省略该参数 |
| 新购 | `GET /user_info` → `POST /cart/clear` → `/cart/add_to_shop` → `/cart/settle` | 已有订单时可提前恢复原单。结算的 `1001` 可能同时带 `data.paid=0` |
| 续费 | `POST /host/renew` 传 `hostid`、`billingcycles`，按需传 `duration`，普通成功响应为 `200` 和 `data.invoiceid` | 取得账单后继续核实支付。不要把“续费成功”文案作为续期完成凭据 |
| 付款与查账 | `POST /apply_credit` 传 `invoiceid`、`use_credit=1`。`GET /get_invoices_detail?id=…` 返回 `data.detail.id/status`。备用 `GET /invoices/{id}` 返回 `data.invoices` 和按 `rel_id` 分组的 `data.host` | `200` 可能仅抵扣部分余额。续费收到 `1001` 或 `data.PayStatus=Paid` 仍需核对原单。扣款后 `400` 或超时按 U04 核账 |
| 状态与期限 | `POST /api/host/sync` 由上游推送。主动查询用 `GET /host/header?host_id=…`，批量用 `GET /cart/hostinfo` 传 `hostid[]`、`all=0` | 用实例保存的供应商绑定查询，区分本地主机 ID 和远端 `dcimid` |
| 升降级 | 配置走 `POST /upgrade/upgrade_config_post` → `/upgrade/checkout_config_upgrade`，产品走 `POST /upgrade/upgrade_product_post` → `/upgrade/checkout_upgrade_product` | 保存 `data.orderid` 以及适用时的 `data.invoiceid`。免支付订单也要核对交付结果 |

## P0　采购、交付和数据一致性

### U01　开通回调签名兼容 · 待验收

3.8.0 发送 `signature_version=2`、`timestamp`、`nonce`、`signature`、`rand_str`。审查基线下带状态的通知要求 `signed_at`、`sync_nonce`、`payload_signature`。上游收到特定签名错误后可能回退旧格式，最终 `400` 也可能记为已处理。按协议分别校验完整载荷，保留时效、防重放和绑定检查。

**验收**　两种受支持的完整签名各能开通一次。重复通知不重发欢迎消息，过期、字段被改、绑定不符及只签身份的旧通知均不能写入主机状态。

定位　`380/app/zjmf.php:138–225` · [签名验证](../app/Support/HostSyncSignature.php#L62) · [接收入口](../app/Http/Controllers/Api/HostStateSync.php#L32)

### U02　普通财务主机开通补查 · 待验收

已付款并记录 `dcimid` 后，本地可能仍为 `Pending`。审查基线下待开通补查只筛选 `resource`。对普通财务已绑定实例补查 `/host/header`，在写入前复核绑定和本地状态。

后台任务队列重试普通财务主机时，上游受理且本地仍待开通的已绑定实例立即查询一次 `/host/header`，请求超时设为 5 秒。启用异步开通时由队列执行这次查询。重试受理后任务标为成功，避免再次发起采购。主机状态以实际交付为准，待开通或查询失败时由回调及定时补查继续确认。

**验收**　丢失回调后，上游 `Active` 能补齐资料并激活一次。上游仍在开通、查询失败、无绑定或中途换绑均不激活。补查与回调并发时不重复通知、下单或付款。

定位　[新购绑定](../app/Services/Logic/ZjmfHostProvisioning.php#L331) · [重试补查](../app/Services/Logic/UpstreamHostActivation.php#L11) · [定时补查](../app/Services/Cron/HostInventory.php#L140) · [现有手动同步](../app/Services/Logic/Host.php#L76)

### U03　重复结算与原单恢复 · 待验收

`/cart/settle` 查重时可能返回 `1001`、`data.hostid[]`、`data.paid=0`。`/cart/clear` 也可能返回顶层 `400`、`code=Paid`、`paid=1`、`domainstatus=Pending`。审查基线下前者可能跳过付款，后者只识别 `Active`。分别解析两种结构，核实原订单后继续原步骤。

**验收**　未付原单只支付该单，已付待开通只查状态，已激活直接恢复。缺少新字段的旧版正常结算仍能处理。字段矛盾、订单身份不明时停止写操作。同一供应商账号并发采购两台主机时核对购物车与订单归属。

定位　`380/app/home/controller/CartController.php:3692–3707,4940–4950` · [购物车与结算](../app/Services/Logic/ZjmfHostProvisioning.php#L18) · [成功判断](../app/Services/Logic/ZjmfHostProvisioning.php#L141)

### U04　付款异常后核账 · 待验收

3.8.0 在扣款提交后若业务处理失败仍可返回 `400`。本地传输异常也可能被包装为 `400`。审查基线下新购流程在部分失败后继续尝试授信或撤销余额。应先查原账单，区分明确未结清、已付待交付和结果未知。

普通财务查单遇到 HTTP 400 HTML 错误页等接口故障时，[备用查询](../app/Services/Logic/FinanceInvoiceLookup.php)只读取原账单。业务拒绝、单号不符或明细冲突时停止。续费和新购必须匹配唯一的对应主机明细。升降级按原订单核对主机和账单，明细的 `rel_id` 指向升级记录。支付超时且原单仍未付时继续人工核对，禁止按余额不足处理。

[普通财务新购](../app/Services/Logic/FinanceHostPurchase.php)在请求扣款前保存原账单、供应商、订单和主机绑定。余额和信用额付款响应为 `1001` 时，只有主机、原账单号均匹配，且 `paid=1` 或 `PayStatus=Paid` 明确、无冲突，才能直接确认付款。仅有主机号时回查原账单及主机明细。付款超时或中断后保留 `paying`，即使原单暂时显示未付，重试也只核账。现有定时补查在付款请求发起至少 5 分钟后核对原单，两次自动核账至少间隔 5 分钟。确认原单已付后保存 `paid` 并查询实例，只有匹配的 `Active` 才完成激活。明确余额或信用额不足时保留 `rejected`，管理员补款后从原任务重试，核对原单可付后才能再次付款。缺失采购记录的历史任务仍需人工确认付款情况。

[普通财务续费](../app/Services/Logic/PaidUpstreamRenewal.php)收到 `1001` 或已付提示后，先查原单及对应实例明细。结果未确认时保留 `paying`，重试只核账。原单确认已付后进入 `paid_pending`，不再扣款。需要核对期限的周期以续费前上游期限和本次周期计算预期值，实际期限必须晚于原期限且等于预期值。`onetime`、`free` 和 `ontrial` 不做此期限比较。

原期限缺失、日期不符或查询失败时保留待核对任务，不改客户本地期限。历史已付任务缺少原期限时，先取得可核实的供应商历史记录，再按[恢复命令](../app/Console/Commands/RestoreRenewalBaselineCommand.php)核对原始明细、上游账单和实例。明确拒付后的再次付款权限见 U11。

**验收**　模拟已扣款后 `400`、`406 + Paid`、超时、部分抵扣和查账失败。已付或不确定时不再发起余额支付、授信、撤销或新购。明确未结清时保留既有允许的支付路径。查询到账单已付时仍核对交付。

定位　`380/app/home/controller/PayController.php:588–615,767–794,897` · [新购支付](../app/Services/Logic/ZjmfHostProvisioning.php#L216) · [传输错误](../app/Services/Http/LegacyHttpClient.php#L141)

### U05　主机释放异步受理 · 待验收

3.8.0 的 `POST /host/cancel` 在首次及重复申请时设计为 `202`、`pending=true`、`data.cancel_request_id`。已删除或查询不到时可返回 `200`、`completed=true`。仅普通财务释放识别这组字段。任务保留原实例、到期时间和受理号，复用现有未完成状态，描述标记为「待确认」。收到匹配原任务的签名 `Deleted` 推送或确认删除的释放响应后才清理。保留旧版无扩展字段的同步成功响应。旧财务到期任务缺少绑定快照时需人工核查。

**样本实测**　用项目的 ThinkPHP 数据库兼容层在隔离 MySQL 5.7 运行解码样本 `HostCancellation::request()`。首次、重复、已删除三个数据库分支均返回 `null`，取消申请只写入一条。注入自定义读取逻辑时重复申请返回 `202`。该差异可能来自解码缺失，无法据此推定实际发行版 HTTP 响应。空响应须核对原申请，不能按完成处理。

**验收**　首次及重复 `202` 保留 IP、凭据、绑定和库存。核对原实例并确认删除后只清理一次。旧到期任务遇本地已续费或换绑时不发起释放。其他操作的 `202` 不自动视为成功。

定位　`380/app/common/logic/HostCancellation.php:65–158,186–188` · [释放请求](../app/Services/Logic/HostDriverDispatcher.php#L150) · [本地清理](../app/Services/Logic/HostLifecycle.php#L257)

### U06　异常商品明细保护 · 待验收

3.8.0 对 `prodetail` 增加字段白名单。审查基线允许部分集合缺失，重建时可能先删旧价格和配置。写入前校验商品 ID、版本、计费类型、价格币种及配置关联，区分缺字段与合法空集合。

**验收**　错商品、版本不符、付费商品缺价、配置缺失或断链时不覆盖原价格和配置，不推进同步版本。合法免费商品和明确空配置仍能同步。单商品失败不阻断其他供应商。

定位　`380/app/common/logic/UpstreamProductExposurePolicy.php:23–35` · [明细校验](../app/Services/Products/Catalogue/SupplierInspection.php#L85) · [配置重建](../app/Services/Logic/Product.php#L330)

### U07　首次导入与定时同步库存一致 · 待验收

3.8.0 的 `proinfo` 返回直接供应商的 `stock_control/qty`。负整数库存按零处理，未返回商品或库存格式无效时保留本地快照并分别告警。放宽库存限制前校验明细。二级库存有明确限量时取各层限量的最小值。若 `prodetail` 省略 `upstream_qty`，仅在两个接口均确认直接限量且明细标明二级受控时，取两个直接库存值的较小值，否则按零可售。保留本地限售规则。

自定义定价另查[最低利润计算](../app/Services/Pricing/CustomOptionMargins.php)。有上游库存时也可能因本地亏损保护停售。按可购买周期比较同一币种下的商品与配置成本，汇总后统一换算。用[定价用例](../tests/Feature/CustomOptionMarginsTest.php)核对互斥子项、联动条件、数量区间及阶梯价。映射失败与确认亏损要分别检查同步结果、库存和管理员提示。

**验收**　同一商品各入口对限量、零库存和不限量判断一致。多级库存未知不得直接推断无限可售。前台和 OpenAPI 对缺货、隐藏、多人同时购买及购买数量超限的处理一致。客户限购 `ontrialmax` 仍独立判断。

定位　`378/app/common/logic/Product.php:61–93` · `380/app/common/logic/Product.php:882–890` · [定时同步](../app/Services/Logic/Product.php#L235) · [明细写入](../app/Services/Logic/Product.php#L308) · [可售库存](../app/Services/Products/StockAvailability.php#L7)

### U08　升降级保存原上游订单 · 待验收

审查基线下，普通财务升降级的账单号仅在本次调用中使用，订单号仅为资源池分支保留。重试可能重新报价、结算。按本地升级记录及原绑定保存目标配置、上游订单和账单，恢复时先查原单。与 U12、U16 共用订单身份。

**验收**　余额不足、建单响应丢失、支付超时、付款后进程中断分别重试。能确认的原单只补未完成步骤，无法确认的转人工核对。过期或换绑的订单不自动重建。客户金额、配置和续费价格均只应用一次。

定位　[升降级请求](../app/Services/Logic/HostPackageChange.php#L7) · [已付款升级恢复](../app/Services/Upgrades/PaidUpgradeCompletion.php#L116) · [续费恢复参考](../app/Services/Logic/PaidUpstreamRenewal.php#L36)

### U09　历史任务重试身份校验 · 待验收

审查基线下，缺少 `paid_operation_id` 的旧任务可能仅按主机 ID 重走 `/host/renew`。区分数字参数数组、`upgrade_id + legacy` 和 `paid_operation_id + arguments`，从本地已付明细和原供应商绑定核对操作身份。

**验收**　能唯一定位的旧单进入原单恢复。主机换绑、存在多个候选、参数错位、仅期限恰好增长等情况转人工核对，不发起采购。历史升级任务不能落入续费分支。

定位　[任务参数](../app/Services/Logic/RunMap.php#L56) · [重试入口](../app/Http/Controllers/Admin/RunMapController.php#L82) · [旧路径](../app/Http/Controllers/Admin/RunMapController.php#L170) · [直接续费](../app/Services/Logic/HostDriverDispatcher.php#L126)

### U10　后台直接修改配置的任务类型 · 待验收

审查基线下，后台调用 `changePackage()` 后用类型 `5` 记录任务，重试端将 `5` 解释为续费、`6` 解释为升降级。失败记录还可能随原事务回滚。改用升降级类型并确保失败可追踪，区分后台直接变更和客户已付升级。

**验收**　成功、失败均记录正确类型。失败回滚后仍能看到失败原因，重试只处理原配置，不调用续费、不改变客户期限。历史错标任务按 U09 核对。

定位　[后台配置变更](../app/Services/Upgrades/AdminConfigurationChange.php#L68) · [类型定义](../app/Services/Logic/RunMap.php#L12) · [任务分发](../app/Http/Controllers/Admin/RunMapController.php#L170)

## P1　日常对接与恢复

### U11　余额不足后的再次付款权限 · 待决策

当前 `payment_rejected` 在再次执行时会查原账单，确认可付后可能重新扣上游余额。队列恢复也可能进入此分支。**已确认的需求是补款后可手动重试。是否只允许管理员再次付款仍待决定。** 建议明确余额不足后允许自动查账，再次付款由管理员触发。网络超时等未知结果按 U04 处理。

**验收**　覆盖手动续费、自动余额续费、队列恢复和管理员重复点击。若采用人工策略，明确拒付后队列再次执行只查询，管理员补款后仅支付原单一次。所有场景均不重复扣客户余额、不重复延长或缩短本地期限。

定位　[拒付后核账](../app/Services/Logic/PaidUpstreamRenewal.php#L106) · [队列重试](../app/Jobs/InvoicePaidJob.php#L17) · [后台恢复](../app/Http/Controllers/Admin/RunMapController.php#L82)

### U12　同一订单的多项配置升级 · 待处理

3.8.0 样本会合并同订单的配置。当前按升级明细执行，CPU、内存和硬盘同时变更时存在多次结算风险。按主机、原供应商绑定和本地订单合并目标配置，保留各明细金额。

**验收**　同单三项变更一次报价、一次结算，目标值齐全。某一步失败后按 U08 恢复。不同主机或不同订单独立处理，缺少上游映射时在结算前报错。

定位　`380/app/common/logic/Host.php:3047–3136` · [升级明细](../app/Services/Logic/UpgradeOrderWriter.php#L143) · [付款履约](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L226) · [配置组装](../app/Services/Logic/Host.php#L216)

### U13　机器凭证、同步权限与概览 · 待处理

3.8.0 登录按设置检查手机号、实名及 API 资格。商品明细和配置使用 `UpstreamApiCheck`，机器账号还可能被拒绝访问 `/cart/summary`。当前账号检查依赖登录和列表，文件请求重新登录后仍使用旧请求头。

**验收**　凭证失效后只重登一次并使用新 Bearer。分别识别 API 关闭、资格不足、列表可读但明细无权限、概览不可用。仅概览失败不误报整个供应商断连。凭证及令牌不写入错误提示。

定位　`380/app/home/controller/LoginController.php:493–542` · `380/app/http/middleware/UpstreamApiCheck.php:25–49` · `380/app/http/middleware/Check.php:97–99` · [请求封装](../app/Support/legacy_zjmf.php#L200) · [账号检查](../app/Services/Upstream/AdminSupplierAccounts.php#L206)

### U14　VNC 与救援系统 · VNC 已获用户实测反馈，救援待处理

`/provision/default` 和 `/dcim/novnc` 请求 `more=1`。结构化连接信息和旧版可解析的 noVNC 链接统一换成本地一次性票据。仅返回供应商临时页面时保留其归属域名，用户确认上线后所测入口连接正常。尚未逐类核实云主机、物理机与供应商临时页。详见 [VNC 页面接入](vnc-page-compatibility-audit.md)。救援操作仍缺少从 `rescueSystem` 到 `rescue_system` 的远端名称映射。

**验收**　云主机、物理机分别验证旧 URL、新临时页及结构化响应。过期授权和非所属账号不能打开控制台。救援只向正确的远端主机发送 `func=rescue_system`，本地模块调用保持原名。

定位　`380/app/v10.php:491–552` · `380/app/home/controller/ProvisionController.php:97–114` · [云控制台](../app/Services/Logic/HostConsole.php#L98) · [物理机控制台](../app/Services/Dcim/Physical/Console.php#L38) · [操作映射](../app/Services/Logic/HostDriverDispatcher.php#L9)

### U15　工单回复与双向附件 · 待处理

上游回复使用新版签名，附件推送到 `/api/ticket_attachment/sync`，当前缺少对应接收路由。反向上传 `/upload_image` 时当前附件请求未携带正文使用的认证头，可能只送达文字。分别适配两个方向。

**验收**　双方各发送一次纯文字和带附件回复。重复推送只入库一次，工单与供应商绑定必须匹配。附件未送达时显示具体失败，不能静默丢弃或误挂其他工单。

定位　`380/app/zjmf.php:90–135` · `380/data/route/home.php:504` · [接收路由](../routes/api.php#L15) · [回复校验](../app/Support/TicketReplySyncSignature.php#L24) · [上传调用](../app/Services/Logic/UpstreamTicketDelivery.php#L127)

### U16　升降级与流量包交付查询 · 待处理

3.8.0 提供两种查询。现有支付成功分支可能提前返回完成。结合 U08 保存的订单号和流量包已有账单号，核对实际履约。

| 接口 | 识别方式 | 验收条件 |
|---|---|---|
| `GET /upgrade/order_status?orderid=…` | 业务 `200` 下读取 `data.state` | 仅 `completed` 完成，`pending` 等待，`failed` 保留失败原因，不重新结算 |
| `GET /dcim/flow_packet_order_status?invoiceid=…` | 联合判断 `code` 与 `data.fulfillment_status` | `200 + Unpaid` 未付，`202 + Pending` 待交付，`409 + manual_reconcile` 转人工，已付且 `fulfilled` 或 `fulfilled_legacy` 才完成 |

**兼容验收**　旧上游未提供查询接口时保留原协议路径，不能因缺少接口而重复购买。流量包按供应商能力验证 `flow_packet_id`、`selected_capacity` 和 `idempotency_key`。

定位　`380/app/home/controller/UpgradeController.php:882–945` · `380/app/common/logic/FlowPacketOrderService.php:318–344` · [升降级](../app/Services/Logic/HostPackageChange.php#L20) · [流量包](../app/Services/Logic/DcimAddOnDelivery.php#L121)

### U17　价格、汇率及配置映射 · 成本与映射待验收，比例和标准价待核对

[商品导入](../app/Services/Logic/Product.php#L318)用本次导入的 `$importedSubs` 解析联动条件和结果。[规则映射](../app/Services/Logic/UpstreamProductConfiguration.php#L9)找不到子项或同一规则涉及不同配置项时，导入失败并回滚。

[自定义定价](../app/Services/Logic/UpstreamProductPricing.php#L112)按同一报价币种汇总主商品和配置成本，再统一折算。[最低利润](../app/Services/Pricing/CustomOptionMargins.php)按可购组合计算，停用周期不会触发[库存清零](../app/Services/Logic/Product.php#L416)。

**待验收**　保持上游商品版本不变，仅将售价比例从 120% 调至 130%，核对手动同步后的实际报价。分别核对 3.8.0 可选的 `price_basis=standard` 标准价与代理采购成本。用两家供应商同数字 ID 的商品，核对导入的联动规则及下单参数归属。跨币种场景验证售价等于成本时保留库存。

定位　`380/app/common.php:4295–4303` · [手动同步](../app/Services/Logic/Product.php#L103) · [价格导入](../app/Services/Logic/UpstreamProductPricing.php#L18)

### U18　到期差异与查询异常 · 待决策

已有独立巡检和管理员通知。当前差异天数**严格大于**配置阈值且方向匹配才进入 `mismatch`。查询失败单列 `error`。回调取较晚期限，可能让已开通主机的 `nextduedate` 延后而 `nextinvoicedate` 未同步。需决定已开通付费主机是否只记录上游较晚期限，以及连续查询失败是否另行提醒。未核实线上开关、收件人或实际阈值。

**验收**　模拟上游更早、相同、更晚、刚好等于阈值、超过阈值、查询失败及恢复。核对方向、通知上限、恢复记录和两个本地日期。查询失败不能按零时间产生差异告警。升降级失败即使日期一致也应保留失败任务。

定位　[巡检配置](../app/Services/Upstream/ExpiryMonitorSettings.php#L9) · [上游查询](../app/Services/Upstream/ExpiryUpstream.php#L14) · [比较规则](../app/Services/Upstream/ExpiryMonitor.php#L162) · [通知](../app/Services/Upstream/ExpiryAlerts.php#L23)

## P2　按实际商品需求扩展

### U19　LocalProxy 与通用商品 · 按需

导入时按 `is_local_proxy`、`allowed_proxy_modes`、`local_proxy_module` 识别能力。`GET /api/product/{id}?mode=sync` 的 `other_params.configoptions` 与原生 `config_groups` 结构不同。部分 `mf_cloud` 商品还要求冻结报价，部分 `idcsmart_common` 商品限制跨产品升级。

**验收**　普通商品继续原流程。仅允许代理模式且当前驱动不支持时，导入前给出原因。实际接入时验证动态报价、周期、级联配置、重复结算和 `409 + manual_reconcile`，不为普通商品强加代理字段。

定位　`380/app/common/logic/UpstreamProductProxyModePolicy.php:35–98` · `380/app/api/controller/ProductController.php:528–550` · `380/data/route/openapi.php:10–55` · [导入入口](../app/Services/Upstream/AdminSupplierCatalog.php#L243)

### U20　直连 V10 · 按需

确认存在直连供应商后再适配 `POST /api/v1/auth`、`GET /api/v1/group/product` 和 `GET /api/v1/product/{id}`。3.8.0 财务提供的 `/console/v1/*` 代理路由与直连 V10 分开处理。

**验收**　同一环境分别配置普通财务与 V10，核对登录地址、令牌、商品 ID、报价、开通和续费。普通财务账号继续使用 `/zjmf_api_login`，不能因对端版本变化自动切换协议。

定位　`380/app/zjmf.php:291–316` · `380/app/v10.php:366` · [现有登录](../app/Support/legacy_zjmf.php#L200)

### U21　代理云主机安全组隔离 · 待验收

只对有有效绑定的 `Active`、`zjmf_api`、`dcimcloud` 主机展示 QRuser 本地安全组库。每位客户最多保存 50 组，每组最多 50 条 IPv4 放行规则。联系人查看需要 `products`，管理还需 `manageproducts`。前台和 OpenAPI 均拦截旧的共享安全组面板。资源池、直连模块和 NoKVM 保留原流程。

**发布前**　先在目标库备份并运行[新增迁移](../database/migrations/2026_12_26_000001_create_client_security_groups.php)，再开放入口。迁移只建两张表。旧主机保留上游现状，不按组名认领。用获授权的测试机验证供应商支持 `/console/v1/security_group`、`/{id}/rule` 和 `/{id}/host/{host_id}` 的创建、应用、换组与解绑，确认登录和业务端口可达。未验证的供应商不能仅凭旧面板可见判定支持。

**同步**　保存只更新 `client_security_groups`。客户确认应用后，按主机及版本单独创建远端组，逐条上传规则，最后切换主机关联。每个请求最多执行一个同步步骤。面板显示上次确认应用的快照，不实时读取上游。删除本地组或切换版本不会删除上游组，需留意供应商配额。回滚应用时保留两张表和已应用策略。

**异常恢复**　按原客户、主机、供应商、远端主机和版本查 `client_security_deployments`。明确拒绝后可再次应用，从已确认的组和规则继续。`unknown` 或长时间 `sending` 时停止重放，先核实请求已结束，再按 `operation`、请求对应的 `remote_name`、远端 ID、规则及实际关联核对。确认未执行才可将该步骤标为 `failed`。已执行则先补齐对应 ID 或关联，确保同一主机仅一条已关联记录，再恢复 `ready`。证据不足时保留待核对状态，禁止按名称自动接管或回退共享接口。

定位　[本地库](../app/Services/SecurityGroups/GroupLibrary.php) · [同步](../app/Services/SecurityGroups/GroupPublisher.php) · `380/app/common/logic/FinanceSecurityGroupProxyBridge.php` · `380/app/openapi/controller/LocalProxyCompatController.php`

## 回归入口与变更记录

下列为已有测试的扩展起点，尚未覆盖全部新增场景。优先使用脱敏的旧版和 3.8.0 响应模拟供应商，断言请求次数、原单号、绑定及本地写入。涉及并发、事务回滚和任务恢复时按 [README](../README.md#开发与验证) 使用隔离 MySQL。测试不得向真实供应商下单或向客户发送通知。

| 编号 | 现有测试入口 | 重点补充 |
|---|---|---|
| U01–U05、U14 | [UpstreamProvisioningStateTest](../tests/Feature/UpstreamProvisioningStateTest.php)、[ZjmfHostCreateWorkflowTest](../tests/Feature/ZjmfHostCreateWorkflowTest.php)、[HostUpstreamDispatchTest](../tests/Feature/HostUpstreamDispatchTest.php) | 双签名、补查竞争、重复订单、扣款后失败、异步释放、控制台格式 |
| U06–U07、U17 | [CustomOptionMarginsTest](../tests/Feature/CustomOptionMarginsTest.php)、[AdminProductUpstreamEditTest](../tests/Feature/AdminProductUpstreamEditTest.php)、[HomeCartUpstreamContractTest](../tests/Feature/HomeCartUpstreamContractTest.php)、[OpenApiCartUpstreamConstraintsTest](../tests/Feature/OpenApiCartUpstreamConstraintsTest.php) | 缺失与空集合、库存一致、跨币种和跨供应商映射 |
| U08–U12 | [BalanceRenewalFulfillmentTest](../tests/Feature/BalanceRenewalFulfillmentTest.php#L458)、[PaidRenewalRecoveryTest](../tests/Feature/PaidRenewalRecoveryTest.php)、[UpgradeOrderWriterTransactionTest](../tests/Feature/UpgradeOrderWriterTransactionTest.php) | 另补原生升降级原单恢复、同单多配置、失败任务回滚及历史参数分发 |
| U13、U15 | [SupplierTicketBindingWorkflowTest](../tests/Feature/SupplierTicketBindingWorkflowTest.php)、[TicketReplySyncMysqlConcurrencyTest](../tests/Feature/TicketReplySyncMysqlConcurrencyTest.php) | 明细权限、令牌刷新、双向附件及并发去重 |
| U16、U18 | [DcimAddOnDeliveryTest](../tests/Feature/DcimAddOnDeliveryTest.php)、[UpstreamExpiryMonitorTest](../tests/Feature/UpstreamExpiryMonitorTest.php) | 增加两种状态查询样本，核对阈值和恢复通知 |
| U19–U20 | [AdminUpstreamProductBoundaryTest](../tests/Feature/AdminUpstreamProductBoundaryTest.php) | 先验证导入分流，启用新协议时单独补端到端用例 |
| U21 | [ClientSecurityGroupsTest](../tests/Feature/ClientSecurityGroupsTest.php)、[QRuser 浏览器用例](../tests/E2E/service-detail-security-groups-browser.cjs) | 两客户隔离、原绑定、换组、超时及写回失败 |

### 变更记录

每次修改按编号追加一行，区分源码核对、隔离测试和实际联调。未执行、跳过或失败的项目写明原因。

| 日期 | 编号 | 修改或决策 | 提交 | 验收证据与待办 |
|---|---|---|---|---|
| 2026-12-23 | U01–U20 | 建立源码对照基线 | `5f1aa3a2`（被审查版本） | 仅静态核对，业务代码未改，未执行测试或联调 |
| 2026-12-23 | U01、U02 | 兼容 3.8 完整签名。对注册超过五分钟且已保存供应商及远端主机 ID 的待开通实例只读补查。回调和补查共用一次开通通知 | `979af71f` | [新增场景](../tests/Support/FinanceHostSyncCases.php)在 SQLite 与隔离 MySQL 5.7 各通过 15 项，另核对资源池与到期保护。待联调真实表单及主机详情。无实例绑定快照的旧主机需人工核查 |
| 2026-12-23 | U03、U04 | 按供应商账号串行操作购物车，识别重复结算、已付待开通及免单。付款异常只查原单，匹配账单号和唯一主机明细后再判断。明确余额不足或确认部分抵扣仍未付时保留新单授信 | `2154916e` | [新购测试](../tests/Feature/ZjmfHostCreateWorkflowTest.php)含[补充场景](../tests/Support/FinancePurchaseCases.php)，SQLite 与隔离 MySQL 5.7 各通过 43 项。两个独立进程使用共享文件锁、独立测试库及同一模拟购物车，均绑定正确主机并支付各自原单。待联调实际账单明细和交付回调 |
| 2026-12-23 | U05 | [释放受理与完成判定](../app/Services/Logic/UpstreamTermination.php)、[签名删除回调](../app/Services/Logic/HostLifecycle.php#L225)、[到期任务复核](../app/Services/Cron/HostExpiry.php#L138) | `5e82c6e0` | [释放用例](../tests/Support/FinanceTerminationCases.php)及生命周期共 13 项在隔离 MySQL 5.7 通过。SQLite 组合回归 195 项通过，包括到期重试、未付账单回滚、后台受理和换绑。待核对实际供应商回包以及异步删除回调的先后顺序 |
| 2026-12-23 | U06、U07 | [明细校验](../app/Services/Products/Catalogue/FinanceProductDetail.php)统一检查版本、币种和配置归属。直接库存取 proinfo，已知存在二级限量但数量缺失时按零可售处理。保留本地限售，结算事务同时预扣两种受限库存 | `b6f04afa` | SQLite 商品、购物车与结算 81 项通过。隔离 MySQL 5.7 商品与目录 51 项、[并发下单](../tests/Feature/CheckoutOrderMysqlConcurrencyTest.php) 5 项通过。待联调真实多级商品。上游库存是本地快照，下次同步会刷新，跨站库存以供应商结算为准 |
| 2026-12-23 | U08 | [财务升级原单恢复](../app/Services/Logic/FinanceUpgradeProgress.php)使用已有任务保存绑定、目标、订单、账单和支付进度。明确余额不足后核对原单才补付。支付不明只查单，缺单号转人工。旧站只有在确认同步成功且查询路由返回 HTTP 404 时回退 | `40882840` | [13 个恢复场景](../tests/Support/FinanceUpgradeCases.php)在 SQLite 及隔离 MySQL 5.7 通过，SQLite 组合回归 114 项、MySQL 升级通知 1 项通过。待核实旧站缺路由响应与 3.8 交付时序。同单多配置合并仍见 U12 |
| 2026-12-23 | U09、U10 | [任务分发](../app/Services/Logic/RunMapRetry.php)核对身份、已付明细和原单。旧任务缺凭据、错标、换绑或多候选时要求人工核查。[后台配置任务](../app/Services/Upgrades/AdminConfigurationTask.php)以类型 6 独立记录原配置与目标。普通财务先保存远端进度，确认交付后再写本地配置 | `git log --grep=U09` | SQLite 组合回归 319 项通过，含[旧任务](../tests/Feature/BalanceRenewalFulfillmentTest.php)和[后台变更](../tests/Support/AdminConfigurationCases.php)。隔离 MySQL 5.7 升级与后台 16 项、到期巡检 16 项通过。PHPStan 项目范围与专项检查通过。存量实名方法超行数基线，未调整。尚未联调实际供应商及存量任务 |
| 2026-12-25 | U04、U08、U11 | 续费、新购和升降级兼容分组账单。续费区分余额不足、查单失败和支付结果未知。保留现有任务恢复权限 | `git log --grep=原单备用查询` | [续费重试用例](../tests/Support/FinanceRenewalCases.php)覆盖补款、已付、超时、错单和混合明细。SQLite 组合回归 214 项、隔离 MySQL 5.7 专项 52 项通过。供应商三张续费原单的主接口返回 HTTP 400 HTML，备用接口均返回匹配的未付明细。未执行真实支付或重试 |
| 2026-12-26 | U21 | QRuser 本地安全组库与按主机应用 | `git log --grep=U21` | 隔离 SQLite、MySQL 5.7 和浏览器模拟通过。尚未向真实供应商写入或验证策略生效。 |
| 2026-12-28 | U04、U11 | 续费以原账单和实例期限确认交付，保留明确拒付后的原有重试权限 | `916875fd` | [续费回归](../tests/Support/FinanceRenewalCases.php)覆盖仅返回状态码、已付待交付及历史基准缺失。真实供应商的支付和交付时序仍待联调 |
| 2026-12-29 | U07、U17 | 自定义定价按可购买组合计算最低利润 | `833ae970`、`0448932e` | 隔离 MySQL 已验证可购亏损触发库存保护、联动排除亏损时保留库存。已部署定价文件，正式商品待自然调度核对 |
