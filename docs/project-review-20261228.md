# ZJMF Laravel 13 全项目独立代码审查报告

| 项目 | 记录 |
| --- | --- |
| 审查日期 | 2026-12-28 |
| 基准版本 | `master` · `88c8c6edb54434d795111529951a112fa52e946a` |
| 审查方式 | 一名独立子代理在独立上下文中审查，主审交叉核对关键调用链和已有测试 |
| 综合评价 | **74 / 100**，为工程判断，分数不代表测试通过率 |
| 证据范围 | 静态源码、测试断言和 CI 配置。未运行应用、测试、浏览器、数据库、队列或供应商请求，未检查生产数据 |
| 数据库验收范围 | 本报告涉及数据库的修复和回归以隔离 MySQL 为准。SQLite 兼容性不列为修复目标或验收条件。 |

## 一、结论与处理顺序

最先需要处理的是**网关超收差额已入余额，退款时仍计入可退额度**。其次是上游续费确认、增值服务账单换号和后台混合订单漏交付。现有证据能说明这些条件下的代码行为，实际发生频率和损失金额尚未确认。

项目最明显的维护问题是同一条业务规则在多个入口各自实现。前台和 OpenAPI 已经共用结算流程，后台代客下单仍独立处理免费商品、库存和开通派发。建议先统一这三条具体规则，保留各入口的权限、状态和交互差异。

| 等级 | 数量 | 判定依据 |
| --- | ---: | --- |
| P0 | 1 | 资金可能重复返还，优先核验和止损 |
| P1 | 4 | 客户确认金额可能与扣款不符，或付款后无法可靠交付 |
| P2 | 8 | 特定商品、账单组合、操作入口或异常时序下出现偏差 |
| P3 | 5 | 可维护性、性能和局部重复实现 |

独立审查提出 10 项业务问题，交叉复核补充 P2-06 至 P2-08。另列 5 项代码质量观察。原审查人 Meitner 对照基准版本复核了全部 18 项，保留原编号和分级。置信度指源码对判断的支持程度，与线上发生概率无关。

### 修复跟踪

以下为建议排期。完成修复后可在表中记录对应提交及隔离验证结果。分组按业务依赖安排，等级保持不变。

| 阶段 | 待处理编号 | 验收重点 | 修复提交与验证记录 |
| --- | --- | --- | --- |
| 第一阶段 · 资金和交付 | P0-01、P1-01、P1-02、P1-03、P2-04 | 退款金额守恒、原单恢复、付款后完整交付 | 待验证 |
| 第二阶段 · 结算和运营 | P1-04、P2-01、P2-02、P2-03、P2-08 | 确认金额一致、库存准确、续费出单及开通恢复 | 待验证 |
| 第三阶段 · 操作体验 | P2-05、P2-06、P2-07 | 释放后可清理、后台选项和报价生效 | 待验证 |
| 日常维护 | P3-01 至 P3-05、CI 门禁 | 保持兼容行为，逐项减少冗余和回归盲区 | 待评估 |

## 二、P0 资金风险

### P0-01 网关超收差额可能在退款时再次返还

**置信度高。** 适用于实际收款超过当时应收现金、差额已记入客户余额，随后对原收款退款的普通商品账单。

[网关收款](../app/Http/Controllers/Home/OrderController.php#L97) 将完整实收写入流水，并将超收差额按 `overpayment` 增加余额。[可退额度](../app/Services/Billing/Admin/InvoiceRefundAmount.php#L17) 只扣除已有退款。[后台退款](../app/Services/Billing/Admin/InvoiceRefunds.php#L110) 可以按该额度再次[增加客户余额](../app/Services/Billing/Admin/InvoiceRefunds.php#L164)。

| 示例，假定无其他收支 | 金额 |
| --- | ---: |
| 商品应付 | 100 元 |
| 网关实收 | 120 元 |
| 已转入客户余额 | 20 元 |
| 按现有公式计算的全额退款上限 | 120 元 |
| 若全部退至余额，累计增加 | 140 元 |
| 超过原实收的部分 | **20 元** |

这是账务推演。此前对充值类账单禁止再次退至余额的保护仍有效，本项涉及普通商品收款。

**仅限制退款额度仍有风险。** 示例中即使只退 100 元，[现有净收款计算](../app/Services/Logic/InvoiceBalance.php#L26)仍会得到 120 − 100 = 20 元。[退款后状态判断](../app/Services/Billing/Admin/InvoiceRefunds.php#L199)可能把这笔已转入客户余额的差额算作账单余款，令全退账单保持 `Paid`。

**最小修复**　将超收差额关联到具体收款流水。退款预览、退款写入和账单净收款计算均应扣除已返差额，保留原始实收记录。历史记录无法分摊时转人工核对。

**隔离验收**　覆盖单笔超收、分笔到账、余额混付、部分退款后全退和重复请求。逐笔确认已返差额与累计退款之和不超过实收。示例中已返 20 元后，原流水最多再退 100 元。全退后账单净收款应为零，状态为 `Refunded`，[迟到的履约任务](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L176)不得再开通或续期。

## 三、P1 核心业务

### P1-01 上游已付款可能被提前认定为续费完成

**置信度高，实际影响取决于供应商交付时序。** [上游支付](../app/Services/Logic/PaidUpstreamRenewal.php#L119) 收到符合条件的 `1001` 时，缺失的 `PayStatus` 和 `paid` 分别默认按 `Paid` 和 `1` 处理。[完成分支](../app/Services/Logic/PaidUpstreamRenewal.php#L193) 先标记完成，随后查询账单用于计算成本。[恢复分支](../app/Services/Logic/PaidUpstreamRenewal.php#L155) 则会确认远端期限。

项目自己的[余额付款](../app/Services/Billing/Home/BalancePayment.php#L103)和[支付派发](../app/Services/Billing/Core/PaidInvoicePublication.php#L32)允许履约仅入队时返回付款成功。如果供应商也采用异步交付，本地任务可能提前结束。另有一处边界，[采购前查询期限](../app/Services/Logic/PaidUpstreamRenewal.php#L93)失败时仍可继续，后续严格核对却需要有效基准日期。

**最小修复**　对于异步交付或缺少明确期限证据的响应，复用 `paid_pending`。确认原单已付后只核对交付，不再次付款。缺失可比较的原期限时保留待核查状态。避免让供应商延迟影响客户本地续期。

**本地期限的生效时点**　[自动余额续费](../app/Services/Billing/Core/RenewalBalancePayment.php#L78)在结算事务内同时更新账单和主机期限。[手动续费账单](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L212)由付款后的履约流程[更新本地期限](../app/Services/Renewals/PaidRenewalFulfillment.php#L81)，异步派发时可能晚于付款回执。两条路径都先更新本地期限，再尝试上游续期。

| 场景 | 应保留或明确的行为 |
| --- | --- |
| 客户已付、上游余额不足 | 保留已延长的本地期限、原任务、原上游账单和期限差异通知，不用较早的上游日期覆盖本地 |
| 管理员补款后重试 | 核对原账单和实例绑定，避免重复采购、重复扣客户余额、重复延长本地期限 |
| 上游已付，期限暂未更新 | 保留待确认状态，后续仅核对期限 |
| 上游付款结果未知 | 查询原单，未确认前不再扣款 |

**待明确的运营规则**　[自动余额续费](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L25)和[手动续费](../app/Services/Renewals/PaidRenewalFulfillment.php#L37)的履约任务都可能由[队列重试](../app/Jobs/InvoicePaidJob.php#L17)，也可能由 [Cron](../app/Compat/Legacy/admin/command/Cron.php#L38) 重新派发[到期的待处理任务](../app/Services/Logic/PaidInvoiceDispatches.php#L91)。若上游明确拒付且[原单仍可支付](../app/Services/Logic/PaidUpstreamRenewal.php#L72)，系统可能在管理员操作前再次尝试付款。付款结果未知时只查原单。管理员补款后可手动重试是已确认需求，是否仅允许管理员再次付款仍待决定，见 [U11](zjmf-380-upstream-tracking.md#L127)。未确认发生重复实扣。

**隔离验收**　分别验证自动余额续费和手动续费。模拟付款成功但期限未变、稍后延长、初始期限查询失败、余额不足后补款、超时后查到已付。使用模拟供应商，在隔离环境中交叉执行 Cron 恢复、队列消费和人工重试，核对客户扣款、上游实扣、采购次数及本地期限变化。现有 [recoverDispatch()](../tests/Feature/BalanceRenewalFulfillmentTest.php#L470) 直接内联派发，未验证实际调度与队列并发时序。

### P1-02 网关账单换号后 DCIM 增值服务可能漏交付

**置信度高。** 流量包或重装次数已生成购买记录，首次发起支付后改变余额抵扣，且满足[换号条件](../app/Services/Billing/Home/GatewayPayment.php#L151)时，程序迁移账单明细、订单和续费优惠，但未同步[购买记录中的 invoiceid](../app/Services/Logic/DcimAddOnOrders.php#L236)。

[增值服务交付](../app/Services/Logic/DcimAddOnDelivery.php#L67)用新编号查询不到记录，[履约判断](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L183)又允许无购买记录时完成。客户可能已付款但未获得服务，预留库存也可能未释放。

**最小修复**　在同一换号事务内迁移对应购买记录。仅对明确属于增值服务的账单要求唯一匹配。[收款回调](../app/Http/Controllers/Home/OrderController.php#L61)按账单编号查找原单，换号后还要保留旧号真实到账的对账依据。

**隔离验收**　验证新号付款只交付一次，未付取消能释放预留。分别模拟旧号真实到账、同一笔交易重复通知和新旧号各自到账。每笔实收都应可追溯，无法明确归属的款项转人工核对，同一购买记录最多交付一次。

### P1-03 后台代客创建混合订单时，免费主机可能漏开

**置信度高。** 后台创建待开通的付费与免费混合订单，生成账单且免费商品设置为付款后开通时，[免费商品分支](../app/Services/Orders/AdminOrderCreation.php#L133)直接跳过明细生成。[后台写单](../app/Services/Orders/AdminOrderWriter.php#L107)虽记录了开通列表，[有账单的分支](../app/Services/Orders/AdminOrderCreation.php#L288)仍交给[按账单明细履约](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L204)。免费主机缺少关联，可能一直处于 Pending。

**最小修复与验收**　复用[前台与 OpenAPI 的零金额交付规则](../app/Services/Cart/CheckoutOrderWriter.php#L214)，每台符合条件的免费主机生成一条零元明细。覆盖多台免费主机、普通付款、余额全付、重复履约和纯免费订单。总价及付款通知次数保持不变。

### P1-04 旧购物车页面提交时可能按新内容扣余额

**置信度高。** [结算页面](../resources/views/themes/cart/qrccart/viewcart.blade.php#L14)在[余额足够时默认勾选余额支付](../resources/views/themes/cart/qrccart/partials/viewcart/payment.blade.php#L28)。另一标签页改变购物车后，旧页面提交会[重新读取购物车](../app/Services/Cart/CheckoutCartInput.php#L37)，结算成功后[直接调用余额支付](../app/Services/Cart/Pages/CheckoutPage.php#L104)。[现有快照](../app/Services/Cart/CheckoutCartSnapshot.php#L11)保护请求处理期间的变化，未覆盖页面展示到提交之间的变化。

例如原页面显示 50 元，另一页增加 100 元商品，若余额足够，旧页可能按 150 元结算。

**最小修复与验收**　页面携带服务端生成的购物车和报价版本。商品、配置、数量、优惠或总额变化时重新确认。验证旧页面提交不生成订单、不扣余额，重新确认可正常结算。保留直购与 OpenAPI 的既有契约。

## 四、P2 条件性业务缺陷

| 编号与置信度 | 触发条件、调用链及影响 | 最小修复与隔离验收 |
| --- | --- | --- |
| P2-01 · 高 | [后台写单](../app/Services/Orders/AdminOrderWriter.php#L78)检查本地和上游库存，实际只扣本地 `qty`。供应商剩 1 件、本地剩 5 件时，两笔后台订单可能都通过。 | 共用[双重库存预留](../app/Services/Products/StockAvailability.php#L27)，保留后台对隐藏商品的合法操作。验证连续代客下单及跨入口并发只占用一次。 |
| P2-02 · 高 | [批量续费](../app/Services/Renewals/BatchRenewal.php#L119)逐台记录到期日，[账单头](../app/Services/Renewals/BatchRenewal.php#L153)使用最后一台的日期。若 A 续费后的新期限等于 B 原期限，[本期已付判断](../app/Services/Billing/Core/RenewalInvoiceCreation.php#L192)可能误阻 A 下期出单。 | 优先按该主机的有效周期记录判断，仅旧单缺记录时回退到账单头。验证日期相同的已完成批次和真正待履约的同一期。 |
| P2-03 · 高 | [自定义定价同步](../app/Services/Logic/Product.php#L441)在外币分支换算基础价，同源币种的配置项却直接累加，多个币种报价还可能混加。[成本比较](../app/Services/Logic/Product.php#L500)可能漏报亏损或清零库存。 | 选定一个报价币种后统一换算，复用十进制定价工具。验证外币配置项、多币种和售价等于成本的边界。 |
| P2-04 · 高 | [合并账单](../app/Services/Logic/InvoiceCombination.php#L79)只合并子单剩余应付。[退款分摊](../app/Services/Billing/Admin/InvoiceRefunds.php#L278)在合并份额退完时直接写入 `Refunded`，子单可能仍有独立收款或余额抵扣。 | 分别核算子单原有收款、余额抵扣和合并支付各自的未退金额，合计为零才判定全退。验证分次退款、全退后的状态、佣金和待履约处理。 |
| P2-05 · 中高 | [主机释放](../app/Services/Logic/HostLifecycle.php#L269)后不再满足[有效实例条件](../app/Services/SecurityGroups/ProxyCloud.php#L11)。[安全组删除](../app/Services/SecurityGroups/GroupLibrary.php#L73)仍检查旧关联，未见释放时清理。旧组可能持续占用每客户 50 组的额度。 | 仅在确认释放后归档对应旧绑定，保留审计记录。验证其他实例仍关联时不可删除，未确认的操作继续阻止重放。 |
| P2-06 · 高 | 后台[确认订单和发送邮件选项](../resources/admin/src/views/AddOrder.vue#L40)由[控制器接收](../app/Http/Controllers/Admin/OrderController.php#L344)，创建服务未按开关处理。取消勾选后仍可能[组装并派发新订单邮件](../app/Services/Orders/AdminOrderCreation.php#L250)，实际送达情况未验证。 | 先明确两个选项分别控制哪些行为，再落实或移除无效选项。覆盖四种勾选组合，分别核对订单状态、客户邮件和管理员通知。 |
| P2-07 · 高 | 选择或清空[已有优惠码](../resources/admin/src/views/AddOrder.vue#L32)不会主动重新报价，[提交](../resources/admin/src/views/add-order/quote-and-submit.js#L94)却使用当前表单。[新建优惠码](../resources/admin/src/views/add-order/promotion-code.js#L35)会触发报价，设置[首付覆盖价](../app/Services/Orders/AdminOrderLinePricing.php#L162)时金额也可能不变。 | 选择、切换、清空后重新报价，取得当前有效报价后再提交。验证快速切换时旧响应不会覆盖新结果，报价失败时不沿用旧金额。 |
| P2-08 · 高 | 后台下单即开通和无账单零元开通走[提交后异步请求](../app/Services/Orders/AdminOrderCreation.php#L284)。事务提交后至[消费者接手](../app/Http/Controllers/Admin/PublicController.php#L397)前若中断，可能缺少可补发的任务。[派发失败](../app/Support/LegacyFunctions/Common/AsyncRequests.php#L89)有通用日志，按订单记录失败还需要订单标识。 | 对符合条件的主机复用[事务内任务准备](../app/Services/Logic/CheckoutHostCreation.php#L24)，保留各入口的 [`is_admin` 和 IP](../app/Compat/Legacy/queue/job/AutoCreate.php#L24) 处理及资源池独立恢复路径。验证提交后中断、派发失败、重复恢复和取消订单。 |

### 两个容易误判的验收场景

- **P2-04 合并退款。** 子单分摊记录使用 `delete_time=1`，[普通净收款查询](../app/Services/Logic/InvoiceBalance.php#L27)只统计 `delete_time=0`。例如子单 100 元，已独立收款 20 元、抵扣余额 10 元，余下 70 元合并支付。退完这 70 元后，子单仍有 30 元未退。父单实际退款与子单分摊记录对应同一笔退款，汇总时只计一次。
- **P2-08 开通恢复。** 自动补发仅限[仍符合条件的 waiting 任务](../app/Services/Logic/CheckoutHostCreation.php#L67)。同一任务重复恢复只开通一次。订单已取消或实例绑定已变更时不再派发。[已开始或结果未知的任务](../app/Services/Logic/CheckoutHostCreation.php#L120)保留人工核查，未经确认不得再次开通。

## 五、P3 代码质量与过度设计

| 编号与置信度 | 观察 | 处理边界 |
| --- | --- | --- |
| P3-01 · 高 | [Invoices](../app/Services/Logic/Invoices.php#L100) 通过闭包字典接入 [InvoiceContext](../app/Services/Billing/Core/InvoiceContext.php#L8)，多个辅助方法仅转发参数。调用关系和类型约束难以追踪。 | 保留插件依赖的公开方法和可覆盖行为。只在修改相关业务时减少无收益的中转层。 |
| P3-02 · 高 | [SupplierCatalogue](../app/Services/Cron/SupplierCatalogue.php#L154) 的 `updateUpstreamBw()` 首行无条件返回，后续实现不可达。同文件还有[两套同步入口](../app/Services/Cron/SupplierCatalogue.php#L11)。 | 核实调度及兼容调用后删除不可达主体。避免因清理而重新启用旧上游请求。 |
| P3-03 · 高 | [结算资格校验](../app/Services/Cart/CheckoutEligibility.php#L15)按行读取商品、客户限购和上游限购后才合并数量。同款多配置行会重复请求。 | 单次结算内按客户、供应商及商品去重，验证调用次数及限购结果，不跨客户缓存。 |
| P3-04 · 中高 | [到期处置](../app/Services/Cron/HostExpiry.php#L146)锁定账单与主机后[调用外部模块](../app/Services/Cron/HostExpiry.php#L183)，慢响应可能阻塞续费。未实测锁等待。 | 暂缓重构。先量化锁等待，保留处置前复核，避免再次出现已续费主机被旧任务释放。 |
| P3-05 · 高 | [InvoicePaidJob](../app/Jobs/InvoicePaidJob.php#L85) 自行设置并恢复请求域名，与 [QueueRequestContext](../app/Support/QueueRequestContext.php#L16) 重复，原值为 null 时恢复行为不同。 | 复用现有工具。验证队列连续处理不同域名、非标准端口及异常退出后上下文恢复。 |

### 值得保留的设计

- [支付派发记录](../app/Services/Logic/PaidInvoiceDispatches.php#L38)和[分步履约记录](../app/Services/Logic/PaidInvoiceEffects.php#L17)分别追踪付款、执行及外部结果未知，降低重复交付风险。
- [上游实例绑定快照](../app/Services/Logic/HostUpstreamBinding.php#L72)、[开通任务状态](../app/Services/Logic/CheckoutHostCreation.php#L14)和到期前复核具有实际保护作用。已开始但结果未知的开通应保留人工核对。
- [续费解暂停条件](../app/Services/Renewals/RenewalSuspension.php#L13)区分到期、流量和违规暂停。保留上游期限差异通知及客户本地期限独立生效的规则。
- [机器人独立投递](../app/Services/Bots/BotPublisher.php#L66)支持事件去重和失败恢复。保留仍有存量调用的 ThinkPHP 桥接、插件兼容及驱动协议适配。

## 六、评分、覆盖范围与测试缺口

| 维度 | 分数 | 主要依据 |
| --- | ---: | --- |
| 商品导入、库存与定价 | 72 | 有统一库存工具，后台预留及跨币种成本仍有偏差 |
| 购物车、直购与 OpenAPI | 77 | 共用结算流程，旧页面确认与实际扣款之间仍有空档 |
| 支付、退款与优惠 | 66 | 已有锁及退款幂等控制，超收和合并退款需补齐 |
| 开通、续费与恢复 | 73 | 已有任务恢复，部分入口遗漏，付款与交付确认不一致 |
| Cron、队列和到期处置 | 81 | 有状态复核和恢复机制，部分事务包含外部调用 |
| 主机面板、NAT 与安全组 | 76 | 抽查操作请求、反馈和驱动分发，释放后的关联清理不足 |
| 后台、通知与机器人 | 78 | 独立投递较完整，部分表单选项与实际行为不一致 |
| 数据库与性能 | 73 | 抽查业务表、迁移、锁和重复查询 |
| 架构与可维护性 | 69 | 兼容约束有实际价值，部分业务规则和转发实现重复 |
| 测试设计 | 82 | 有并发、回滚、上游异常模拟，跨模块组合断言仍有缺口 |

基准版本中，Git 跟踪的 `app/` 文件共 1,121 个，其中 Services 644、Http 212、Compat 126。资源文件 1,308 个，其中后台 898 个。测试目录 745 个文件，数据库迁移 49 个。采用关键链路深读、其他模块抽样，第三方 SDK 和编译产物仅检查集成边界。文件统计不代表逐文件审阅。

### 审查基准版本的 CI 范围

[GitHub 工作流](../.github/workflows/quality.yml#L39)调用[显式回归清单](../scripts/test-regression.sh#L9)。**MySQL 任务选入 25 / 521 个 Feature 测试文件，约 4.80%**，其中 5 个只在 MySQL 任务中列出，20 个由两个任务共享。另有 29 个文件只在 SQLite 任务中列出。两个任务合计去重后为 54 个，约 10.36%。这些数字仅代表清单中的文件占比，不能推导代码行覆盖率或测试通过率。[PHPStan](../phpstan.neon#L1) 使用 Level 5，分析指定目录和文件。

| 默认门禁未直接选入的样例 | 关注场景 |
| --- | --- |
| [CheckoutHostCreationRecoveryTest](../tests/Feature/CheckoutHostCreationRecoveryTest.php)、[CheckoutChannelCompatibilityTest](../tests/Feature/CheckoutChannelCompatibilityTest.php) | 开通补发、前台与 OpenAPI 混合订单 |
| [PaidInvoiceEffectRefundTest](../tests/Feature/PaidInvoiceEffectRefundTest.php)、[CartCheckoutOsCompatibilityTest](../tests/Feature/CartCheckoutOsCompatibilityTest.php) | 退款及履约交叉、购买系统选择 |
| [PluginBladeThemeTest](../tests/Feature/PluginBladeThemeTest.php)、[QruserBladeParityTest](../tests/Feature/QruserBladeParityTest.php) | 插件模板及前台主题契约 |
| [主机模块浏览器回归](../tests/E2E/service-detail-modules-browser.cjs)、[续费优惠浏览器回归](../tests/E2E/renewal-promo-browser.cjs) | 面板加载、弹窗交互、报价切换 |

### 后续回归与验收

- **数据库测试**　按项目的 [MySQL 5.7 隔离测试说明](database-refactor-mysql57.md#隔离测试)，使用 [MySQL 测试脚本](../scripts/test-mysql57.sh#L5)验证业务用例。直接运行 PHPUnit 时，[默认配置](../phpunit.xml#L21)仍指向内存 SQLite。MySQL 环境不可用时标注未验证，不用 SQLite 结果替代。
- **迁移现有门禁**　先核对仅在 SQLite 任务中列出的 29 个文件。将网关收款、余额、自动续费、解暂停和履约恢复等关键数据库用例纳入 MySQL 任务，按需调整测试夹具。纯源码检查可独立运行。确认关键断言在新入口生效后再移除 SQLite 任务，避免丢失回归覆盖。
- **验收结果**　日常提交优先验证支付、退款、结算和开通恢复。组合用例应核对最终余额、账单状态、主机期限、任务状态和实际交付次数。页面交互另做浏览器验收。后续业务改动无需为 SQLite 单独增加兼容分支。

**历史问题复核**　基准版本已有前台和 OpenAPI 混合订单零元明细、按 JSON 字段识别开通任务，以及非标准端口保留相关修复。本报告仅将后台遗漏列入 P1-03。订单提交后邮件或短信在进程中断时可能丢失，属于已知通知残留，与 P2-08 的后台开通任务分别跟踪。

**验证边界**　本报告未确认线上是否存在相关历史账单、供应商真实回执、并发时序、实际性能或损失。所有验收场景均为后续建议，未执行修复或生产操作。
