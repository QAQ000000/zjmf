# ZJMF Laravel 13 全项目独立代码审查报告

| 项目 | 记录 |
| --- | --- |
| 审查日期 | 2026-12-28 |
| 基准版本 | `master` · `88c8c6edb54434d795111529951a112fa52e946a` |
| 审查方式 | 一名独立子代理在独立上下文中审查，主审交叉核对关键调用链和已有测试 |
| 综合评价 | **74 / 100**，为工程判断，分数不代表测试通过率 |
| 实测版本 | `b617de8e` · 隔离 MySQL 8.0.46，全程未使用 SQLite。与基准版本相比仅新增本报告，业务代码相同。 |
| 证据范围 | 初审和复核基于源码、测试断言与 CI 配置。下文的实测数据来自项目方提供的测试结果，整理时未独立重跑。修复后的验收仍待执行。 |
| 数据库验收范围 | 本报告涉及数据库的修复和回归以隔离 MySQL 为准。SQLite 兼容性不列为修复目标或验收条件。 |

## 一、结论与处理顺序

**首先修复超收差额重复返还。** 实测中，商品应付 100 元、实收 120 元，客户余额最终增加 140 元。其次处理扣款金额与页面不符、后台漏开、增值服务换号和上游续费误判。后台开通在正常请求中就能触发 HTTP 500，无需进程中断。

项目最明显的维护问题是同一条业务规则在多个入口各自实现。前台和 OpenAPI 已经共用结算流程，后台代客下单仍独立处理免费商品、库存和开通派发。建议先统一这三条具体规则，保留各入口的权限、状态和交互差异。

| 等级 | 数量 | 判定依据 |
| --- | ---: | --- |
| P0 | 1 | 超收差额重复返还 |
| P1 | 5 | 扣款超过页面确认金额或核心交付失败，含上调的 P2-08 |
| P2 | 7 | 特定商品、账单组合或操作入口出现偏差 |
| P3 | 5 | 可维护性、性能和局部重复实现 |

原审查人 Meitner 复核了 13 项业务问题和 5 项代码质量观察。根据后续实测，本报告建议把 **P2-08 提至 P1**，保留原编号便于跟踪。其余等级及初审评分不变。置信度指源码对判断的支持程度，与线上发生概率无关。

### 修复跟踪

以下为建议排期，表中状态指修复进度。每项修复完成后记录提交和隔离回归结果。

| 阶段 | 待处理编号 | 验收重点 | 修复状态 |
| --- | --- | --- | --- |
| 第一阶段 · 资金和交付 | P0-01、P2-04、P1-04、P1-03 与 P2-08、P1-02、P1-01 | 资金守恒、旧报价不扣款、后台两条开通路径、换号与原单恢复 | 待修复 |
| 第二阶段 · 库存和续费 | P2-01、P2-02、P2-03 | 双重库存预留、不同顺序的批量续费、跨币种成本 | 待修复 |
| 第三阶段 · 操作体验 | P2-05、P2-06、P2-07 | 释放后可清理、后台选项和报价生效 | 待修复 |
| 日常维护 | P3-01 至 P3-05 | 减少冗余，保持兼容行为，按实际影响处理 | 待评估 |

各阶段同步补入能够复现对应缺陷的 MySQL 回归。优先将 P1-03 和 P2-08 放在同一次后台下单修复中，分别验证有账单和无账单的交付路径。

### 后续复核与实际发布范围（2026-12-29）

第二节起保留基准版本的审查结论和实测数据。以下按功能记录后续验证和发布情况，开发仓库以 `0ba36d54` 为复核点。分批发布的正式站需按实际文件核对。

| 关联项 | 后续证据 | 发布边界 |
| --- | --- | --- |
| P2-03 商品成本 | `fbe9257a` 统一报价币种和汇率换算，`833ae970`、`0448932e` 补齐互斥、联动和数量型配置。[最低利润回归](../tests/Feature/CustomOptionMarginsTest.php)在隔离 MySQL 5.7、8.0 通过，覆盖可购亏损和不可购组合 | 定价文件已部署，线上商品的实际库存与告警待自然调度确认 |
| P1-03、P2-08、P2-01 后台建单 | `88233ea6` 的开通任务与库存预留依赖配套写入服务，见[后台交付回归](../tests/Feature/AdminOrderDeliveryMysqlTest.php) | 此次仅向线上建单文件合入默认值和金额参数等修正，未切换整套履约流程 |
| P1-01 上游续费 | `916875fd` 增加原单查账与期限确认，见[上游跟踪 U04](zjmf-380-upstream-tracking.md) | 不在此次定价与面板发布清单内，不能据此认定已上线 |

## 二、P0 资金风险

### P0-01 网关超收差额可能在退款时再次返还

**置信度高。** 适用于实际收款超过当时应收现金、差额已记入客户余额，随后对原收款退款的普通商品账单。

[网关收款](../app/Http/Controllers/Home/OrderController.php#L97) 将完整实收写入流水，并将超收差额按 `overpayment` 增加余额。[可退额度](../app/Services/Billing/Admin/InvoiceRefundAmount.php#L17) 只扣除已有退款。[后台退款](../app/Services/Billing/Admin/InvoiceRefunds.php#L110) 可以按该额度再次[增加客户余额](../app/Services/Billing/Admin/InvoiceRefunds.php#L164)。

**MySQL 实测**　普通商品应付 100 元，网关实收 120 元。下表区分钱包余额与本次累计入账，起始余额 10 元由实测数值反推。

| 操作 | 客户余额 | 本次累计增加 | 观察结果 |
| --- | ---: | ---: | --- |
| 超收差额 20 元返还余额 | 30 元 | 20 元 | 系统仍允许按原流水退 120 元 |
| 再退 100 元至余额 | 130 元 | 120 元 | 商品应付部分已退完，账单仍为 `Paid`，迟到履约使主机变为 `Active` |
| 再退 20 元至余额 | 150 元 | 140 元 | 累计返还超过网关实收 **20 元** |

[现有净收款计算](../app/Services/Logic/InvoiceBalance.php#L26)在退 100 元后仍得到 120 − 100 = 20 元。[退款后状态判断](../app/Services/Billing/Admin/InvoiceRefunds.php#L199)将已返差额算作账单余款。只限制退款金额会留下状态错误。实测中原流水上限、充值账单禁止退至余额、`Refunded` 阻止迟到履约三项保护均有效，应保留。

**最小修复**　将超收差额关联到具体收款流水。退款预览、退款写入和账单净收款计算均应扣除已返差额，保留原始实收记录。历史记录无法分摊时转人工核对。

**修复后隔离验收**　覆盖单笔超收、分笔到账、余额混付、部分退款后全退和重复请求。逐笔确认已返差额与累计退款之和不超过实收。上述场景已返 20 元后，原流水最多再退 100 元。全退后账单净收款应为零，状态为 `Refunded`，[迟到的履约任务](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L176)不得再开通或续期。

## 三、P1 核心业务

### P1-01 上游已付款可能被提前认定为续费完成

**置信度高，实际影响取决于供应商交付时序。** [上游支付](../app/Services/Logic/PaidUpstreamRenewal.php#L119) 收到符合条件的 `1001` 时，缺失的 `PayStatus` 和 `paid` 分别默认按 `Paid` 和 `1` 处理。[完成分支](../app/Services/Logic/PaidUpstreamRenewal.php#L193) 先标记完成，随后查询账单用于计算成本。[恢复分支](../app/Services/Logic/PaidUpstreamRenewal.php#L155) 则会确认远端期限。

项目自己的[余额付款](../app/Services/Billing/Home/BalancePayment.php#L103)和[支付派发](../app/Services/Billing/Core/PaidInvoicePublication.php#L32)允许履约仅入队时返回付款成功。如果供应商也采用异步交付，本地任务可能提前结束。另有一处边界，[采购前查询期限](../app/Services/Logic/PaidUpstreamRenewal.php#L93)失败时仍可继续，后续严格核对却需要有效基准日期。

**MySQL 实测**　手动与自动续费都把仅含 `{"status":1001}` 的响应当作完成。另一组用例中，`remote_due_before=0` 且已确认付款，[期限核对](../app/Services/Logic/PaidUpstreamRenewal.php#L165)因缺少基准值持续失败，人工重试仍停在 `paid_pending`。明确拒付后重试复用原单，未重复实扣。结果未知的 `paying` 在测试中未自动重付。

**最小修复**　去掉缺失支付字段时默认已付的判断。仅有状态码时先查原单，付款不明时继续只查账，确认已付后核对交付。对需要比较期限的续费，采购前缺少有效基准时先补查。对已有的零基准已付记录，提供基于原单与实例证据的人工核对完成路径，禁止再次付款或重复延长本地期限。保留现有原单复用与防重逻辑。

**本地期限的生效时点**　[自动余额续费](../app/Services/Billing/Core/RenewalBalancePayment.php#L78)在结算事务内同时更新账单和主机期限。[手动续费账单](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L212)由付款后的履约流程[更新本地期限](../app/Services/Renewals/PaidRenewalFulfillment.php#L81)，异步派发时可能晚于付款回执。两条路径都先更新本地期限，再尝试上游续期。

| 场景 | 应保留或明确的行为 |
| --- | --- |
| 客户已付、上游余额不足 | 保留已延长的本地期限、原任务、原上游账单和期限差异通知，不用较早的上游日期覆盖本地 |
| 管理员补款后重试 | 核对原账单和实例绑定，避免重复采购、重复扣客户余额、重复延长本地期限 |
| 上游已付，期限暂未更新 | 保留待确认状态，后续仅核对期限 |
| 上游付款结果未知 | 查询原单，未确认前不再扣款 |

**待明确的运营规则**　[自动余额续费](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L25)和[手动续费](../app/Services/Renewals/PaidRenewalFulfillment.php#L37)的履约任务都可能由[队列重试](../app/Jobs/InvoicePaidJob.php#L17)，也可能由 [Cron](../app/Compat/Legacy/admin/command/Cron.php#L38) 重新派发[到期的待处理任务](../app/Services/Logic/PaidInvoiceDispatches.php#L91)。若上游明确拒付且[原单仍可支付](../app/Services/Logic/PaidUpstreamRenewal.php#L114)，系统可能在管理员操作前再次尝试付款。付款结果未知时只查原单。管理员补款后可手动重试是已确认需求，是否仅允许管理员再次付款仍待决定，见 [U11](zjmf-380-upstream-tracking.md)。未确认发生重复实扣。

**修复后隔离验收**　分别验证自动余额续费和手动续费。模拟付款成功但期限未变、稍后延长、初始期限查询失败、余额不足后补款、超时后查到已付。使用模拟供应商，在隔离环境中交叉执行 Cron 恢复、队列消费和人工重试，核对客户扣款、上游实扣、采购次数及本地期限变化。现有 [recoverDispatch()](../tests/Feature/BalanceRenewalFulfillmentTest.php#L470) 直接内联派发，未验证实际调度与队列并发时序。

### P1-02 网关账单换号后 DCIM 增值服务可能漏交付

**置信度高。** 流量包或重装次数已生成购买记录，首次发起支付后改变余额抵扣，且满足[换号条件](../app/Services/Billing/Home/GatewayPayment.php#L151)时，程序迁移账单明细、订单和续费优惠，但未同步[购买记录中的 invoiceid](../app/Services/Logic/DcimAddOnOrders.php#L236)。

[增值服务交付](../app/Services/Logic/DcimAddOnDelivery.php#L67)用新编号查询不到记录，[履约判断](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L183)又允许无购买记录时完成。客户可能已付款但未获得服务，预留库存也可能未释放。

**HTTP 全链路实测**　流量包账单从 `800006` 换为 `800007` 后，旧码付款 20 元的回调返回 `fail`，本地无收款流水。新码付款后 `dcim_add_on` 被标为 `completed`，流量包未交付。另测三类取消或删除入口均未释放库存预留，其中客户删除已将账单改为 `Cancelled`。重装次数共用购买记录逻辑，本次只提供了流量包实测。

**最小修复**　在换号事务中迁移购买记录，对增值服务账单缺失或无法唯一匹配购买记录的情况保留待核查状态，并核对所有[取消](../app/Services/Logic/DcimAddOnCancellation.php#L38)和[释放预留](../app/Services/Logic/DcimAddOnCancellation.php#L96)入口。[收款回调](../app/Http/Controllers/Home/OrderController.php#L61)按账单编号查找原单，换号后还要保留旧号真实到账的对账依据。

**修复后隔离验收**　验证新号付款只交付一次，未付取消能释放预留。分别模拟旧号真实到账、同一笔交易重复通知和新旧号各自到账。每笔实收都应可追溯，无法明确归属的款项转人工核对，同一购买记录最多交付一次。

### P1-03 后台代客创建混合订单时，免费主机可能漏开

**置信度高。** 后台创建待开通的付费与免费混合订单，生成账单且免费商品设置为付款后开通时，[免费商品分支](../app/Services/Orders/AdminOrderCreation.php#L133)直接跳过明细生成。[后台写单](../app/Services/Orders/AdminOrderWriter.php#L107)虽记录了开通列表，[有账单的分支](../app/Services/Orders/AdminOrderCreation.php#L288)仍交给[按账单明细履约](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L204)。免费主机缺少关联，可能一直处于 Pending。

**MySQL 与 SMTP 实测**　混合订单付款后付费主机为 `Active`，免费主机为 `Pending`，没有对应的 `create` 履约步骤。重复履约或发布 4 次，未重复开通，订单总价始终为 12.34 元，付款通知共 2 封。

**最小修复与验收**　复用[前台与 OpenAPI 的零金额交付规则](../app/Services/Cart/CheckoutOrderWriter.php#L214)，为每台符合条件的免费主机生成一条零元明细。验证普通付款、余额全付、多台免费主机及重复派发。付款前不提前开通，付款后每台只开通一次，总价和付款通知次数保持不变。

### P2-08 后台异步开通缺少必填字段，正常下单也会失败（上调至 P1）

**HTTP 实测**　外层返回创建订单成功，异步消费者却返回 HTTP 500，主机停在 `Pending` 且未补发。补齐字段重发后，所测主机均变为 `Active`。两条路径在消费者接手后就会失败，另有提交后至派发前中断的恢复风险。

| 后台入口 | 实际载荷缺项 | 消费端行为 |
| --- | --- | --- |
| [付费商品下单即开通](../app/Services/Orders/AdminOrderCreation.php#L284) | 缺 `ip` | [旧消费者](../app/Http/Controllers/Admin/PublicController.php#L405)直接读取该键 |
| [纯免费、无账单、付款后开通](../app/Services/Orders/AdminOrderCreation.php#L297) | 缺 `is_admin` 和 `ip` | 生成 0 张账单，所测免费主机均未开通 |

**与 P1-03 一并修复**　混合单依靠零元明细随付款履约。下单即开通及无账单的零元开通应补全可信的 [`is_admin` 和 IP](../app/Compat/Legacy/queue/job/AutoCreate.php#L24)，对符合条件的主机复用[事务内任务准备](../app/Services/Logic/CheckoutHostCreation.php#L24)，保留资源池的独立恢复路径。[现有通用失败日志](../app/Support/LegacyFunctions/Common/AsyncRequests.php#L89)不能替代带订单标识的可恢复任务。

**修复后隔离验收**　覆盖正常请求、提交后中断、派发失败和重复恢复。验证消费者无 500、纯免费单仍不建账单、每台主机仅开通一次。实测已有任务保护有效。仅补发[符合条件的 waiting 任务](../app/Services/Logic/CheckoutHostCreation.php#L67)，取消订单或实例换绑后不得补发，[已开始或结果未知的任务](../app/Services/Logic/CheckoutHostCreation.php#L120)须人工核查。

### P1-04 旧购物车页面提交时可能按新内容扣余额

**置信度高。** [结算页面](../resources/views/themes/cart/qrccart/viewcart.blade.php#L14)在[余额足够时默认勾选余额支付](../resources/views/themes/cart/qrccart/partials/viewcart/payment.blade.php#L28)。另一标签页改变购物车后，旧页面提交会[重新读取购物车](../app/Services/Cart/CheckoutCartInput.php#L37)，结算成功后[直接调用余额支付](../app/Services/Cart/Pages/CheckoutPage.php#L104)。[现有快照](../app/Services/Cart/CheckoutCartSnapshot.php#L11)保护请求处理期间的变化，未覆盖页面展示到提交之间的变化。

**MySQL 实测**　旧页显示 50 元并默认勾选余额支付。另一会话加购 100 元商品或将原商品数量改为 3 后，原样提交旧表单，两组用例均扣款 150 元，余额从 1,000 元降至 850 元。直购未改动原购物车。允许调整数量时，旧表单传入[商品索引 `i`](../resources/views/themes/cart/qrccart/partials/viewcart/items.blade.php#L11)，前台结算读取 [`pos`](../app/Services/Cart/CheckoutOrchestrator.php#L41)。仅修正字段名仍无法识别同一行数量或价格变化。

**最小修复与验收**　页面携带服务端生成的购物车和报价版本。商品、配置、数量、优惠或总额变化时重新确认。验证旧页面提交不生成订单、不扣余额，重新确认可正常结算。保留直购与 OpenAPI 的既有契约。

## 四、P2 条件性业务缺陷

| 编号与置信度 | 触发条件、调用链及影响 | 最小修复与隔离验收 |
| --- | --- | --- |
| P2-01 · 高 | [后台写单](../app/Services/Orders/AdminOrderWriter.php#L78)检查本地和上游库存，实际只扣本地 `qty`。这会使连续订单反复使用同一份供应商库存。 | 共用[双重库存预留](../app/Services/Products/StockAvailability.php#L27)，保留后台对隐藏商品的合法操作。验证连续代客下单及跨入口并发只占用一次。 |
| P2-02 · 高 | [批量续费](../app/Services/Renewals/BatchRenewal.php#L119)逐台记录到期日，[账单头](../app/Services/Renewals/BatchRenewal.php#L153)使用最后一台的日期。若 A 续费后的新期限等于 B 原期限，[本期已付判断](../app/Services/Billing/Core/RenewalInvoiceCreation.php#L192)可能误阻 A 下期出单。 | 优先按该主机的有效周期记录判断，仅旧单缺记录时回退到账单头。验证日期相同的已完成批次和真正待履约的同一期。 |
| P2-03 · 高 | 基准版本 `Product.php:441–500` 的自定义定价同步在外币分支换算基础价，同源币种的配置项却直接累加，多个币种报价还可能混加。成本比较可能漏报亏损或清零库存。 | 选定一个报价币种后统一换算，复用十进制定价工具。验证外币配置项、多币种和售价等于成本的边界。 |
| P2-04 · 高 | [合并账单](../app/Services/Logic/InvoiceCombination.php#L79)只合并子单剩余应付。[退款分摊](../app/Services/Billing/Admin/InvoiceRefunds.php#L278)在合并份额退完时直接写入 `Refunded`，子单可能仍有独立收款或余额抵扣。 | 分别核算子单原有收款、余额抵扣和合并支付各自的未退金额，只有原来已收款且合计未退金额为零才判定全退。验证分次退款、全退后的状态、佣金和待履约处理。 |
| P2-05 · 中高 | [主机释放](../app/Services/Logic/HostLifecycle.php#L269)后不再满足[有效实例条件](../app/Services/SecurityGroups/ProxyCloud.php#L11)。[安全组删除](../app/Services/SecurityGroups/GroupLibrary.php#L73)仍检查旧关联，未见释放时清理。旧组可能持续占用每客户 50 组的额度。 | 仅在确认释放后归档对应旧绑定，保留审计记录。验证其他实例仍关联时不可删除，未确认的操作继续阻止重放。 |
| P2-06 · 高 | 后台[确认订单和发送邮件选项](../resources/admin/src/views/AddOrder.vue#L40)由[控制器接收](../app/Http/Controllers/Admin/OrderController.php#L344)，创建服务未按开关处理。取消勾选后仍可能[组装并派发新订单邮件](../app/Services/Orders/AdminOrderCreation.php#L250)。 | 先明确两个选项分别控制哪些行为，再落实或移除无效选项。覆盖四种勾选组合，分别核对订单状态、客户邮件和管理员通知。 |
| P2-07 · 高 | 选择或清空[已有优惠码](../resources/admin/src/views/AddOrder.vue#L32)不会主动重新报价，[提交](../resources/admin/src/views/add-order/quote-and-submit.js#L94)却使用当前表单。[新建优惠码](../resources/admin/src/views/add-order/promotion-code.js#L35)会触发报价，设置[首付覆盖价](../app/Services/Orders/AdminOrderLinePricing.php#L162)时金额也可能不变。 | 选择、切换、清空后重新报价，取得当前有效报价后再提交。验证快速切换时旧响应不会覆盖新结果，报价失败时不沿用旧金额。 |

### MySQL 实测与对照结果

| 编号 | 已复现的行为 | 修复时保留的边界 |
| --- | --- | --- |
| P2-01 | 上游库存 1，后台连续 3 单均成功。本地库存从 5 依次降至 4、3、2，上游库存始终为 1。 | 后台允许对隐藏商品下单是合法操作。 |
| P2-02 | A 的新期限恰好等于 B 的原期限。按 A、B 顺序批量续费后，后台为 A 调用 `createRenew` 返回 400，Cron 也未生成下一期账单。 | 反序 B、A 正常，前台单台手动续费未受影响。应验证两种顺序结果一致。 |
| P2-03 | 汇率 7，基础价 10 美元、配置项 2 美元，成本 84 元被算成 72 元。售价 78 元时每单亏 6 元却无告警。 | 另两组成本 70 元和 49 元分别被算为 140 元和 133 元，均误清库存并触发告警。要同时防止高估和低估。 |
| P2-04 | 父单退款后，子单原有余额抵扣 10 元和独立净收款 20 元均未退，却被标为 `Refunded`。另有未付子单也被改为全退。 | 原未付子单应单独复核。分摊行的 `delete_time=1` 使其不计入[普通净收款](../app/Services/Logic/InvoiceBalance.php#L27)。父单退款与子单分摊对应同一笔钱，只计一次。 |
| P2-05 | 安全组满 50 个时释放主机，残留 `linked=1`。原机入口返回 400，其他活跃主机也不能删除旧组或新建组。 | 仍有关联的存活主机及同步未确认时拒删有效，无关联组可删除并释放额度。 |
| P2-06 | 真实 SMTP 下两开关的四种组合均发出 1 封客户待支付通知和 1 封管理员新订单通知。 | 纯免费单受 `subtotal != 0` 限制，即使全开也没有订单邮件。免费单应否通知仍需明确。 |
| P2-07 | 切换或清空优惠码不重报价，出现页面 80 元、实际账单 100 元。报价失败显示 0.00 仍可提交。 | 后端按当前表单计价，慢旧响应未覆盖新价。首付覆盖价下优惠码不生效且缺少提示。 |

## 五、P3 代码质量与过度设计

| 编号与置信度 | 观察 | 处理边界 |
| --- | --- | --- |
| P3-01 · 高 | [Invoices](../app/Services/Logic/Invoices.php#L100) 通过闭包字典接入 [InvoiceContext](../app/Services/Billing/Core/InvoiceContext.php#L8)，复核确认 12 个闭包只转发参数。调用关系和类型约束难以追踪。 | 保留插件依赖的公开方法和可覆盖行为。只在修改相关业务时减少无收益的中转层。 |
| P3-02 · 高 | [SupplierCatalogue](../app/Services/Cron/SupplierCatalogue.php#L154) 的 `updateUpstreamBw()` 首行无条件返回，实测执行 0 条 SQL，后续 37 行不可达。同文件还有[两套同步入口](../app/Services/Cron/SupplierCatalogue.php#L11)。 | 核实调度及兼容调用后删除不可达主体。避免因清理而重新启用旧上游请求。 |
| P3-03 · 高 | [结算资格校验](../app/Services/Cart/CheckoutEligibility.php#L15)按行读取商品、客户限购和上游限购后才合并数量。同款拆为 N 行时实测 `products` 查询 2N 次，限购结果正确。 | 单次结算内按客户、供应商及商品去重，验证调用次数及限购结果，不跨客户缓存。 |
| P3-04 · 中高 | [到期处置](../app/Services/Cron/HostExpiry.php#L146)锁定账单与主机后[调用外部模块](../app/Services/Cron/HostExpiry.php#L183)，慢响应可能阻塞续费。模拟终止调用耗时 1.5 秒时，并发更新主机行等待 1.4224 秒。 | 暂缓重构。评估实际负载，保留处置前复核，避免再次出现已续费主机被旧任务释放。 |
| P3-05 · 高 | [InvoicePaidJob](../app/Jobs/InvoicePaidJob.php#L85) 自行设置并恢复请求域名，与 [QueueRequestContext](../app/Support/QueueRequestContext.php#L16) 重复，仅原键存在且值为 `null` 时，Job 会删键，通用工具保留该键。其他已测场景一致，未发现实际业务影响。 | 复用现有工具。验证队列连续处理不同域名、非标准端口及异常退出后上下文恢复。 |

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

基准版本中，Git 跟踪的 `app/` 文件共 1,121 个，其中 Services 644、Http 212、Compat 126。资源文件 1,308 个，其中后台 898 个。测试目录 745 个文件，其中 PHP 文件 678 个，数据库迁移 49 个。采用关键链路深读、其他模块抽样，第三方 SDK 和编译产物仅检查集成边界。文件统计不代表逐文件审阅。

### 审查基准版本的 CI 范围

[GitHub 工作流](../.github/workflows/quality.yml#L39)调用[显式回归清单](../scripts/test-regression.sh#L9)。**MySQL 任务选入 25 / 521 个 Feature 测试文件，约 4.80%**，其中 5 个只在 MySQL 任务中列出，20 个由两个任务共享。SQLite 任务选入 49 个文件，其中 29 个仅在该任务中列出。两个任务合计去重后为 54 个，约 10.36%。这些数字仅代表清单中的文件占比，不能推导代码行覆盖率或测试通过率。[PHPStan](../phpstan.neon#L1) 使用 Level 5，分析路径包括 1 个目录和 32 个文件。[Pint](../.github/workflows/quality.yml#L30) 只检查新增 PHP 文件。

| 默认门禁未直接选入的样例 | 关注场景 |
| --- | --- |
| [CheckoutHostCreationRecoveryTest](../tests/Feature/CheckoutHostCreationRecoveryTest.php)、[CheckoutChannelCompatibilityTest](../tests/Feature/CheckoutChannelCompatibilityTest.php) | 开通补发、前台与 OpenAPI 混合订单 |
| [PaidInvoiceEffectRefundTest](../tests/Feature/PaidInvoiceEffectRefundTest.php)、[CartCheckoutOsCompatibilityTest](../tests/Feature/CartCheckoutOsCompatibilityTest.php) | 退款及履约交叉、购买系统选择 |
| [PluginBladeThemeTest](../tests/Feature/PluginBladeThemeTest.php)、[QruserBladeParityTest](../tests/Feature/QruserBladeParityTest.php) | 插件模板及前台主题契约 |
| [主机模块浏览器回归](../tests/E2E/service-detail-modules-browser.cjs)、[续费优惠浏览器回归](../tests/E2E/renewal-promo-browser.cjs) | 面板加载、弹窗交互、报价切换 |

### 隔离 MySQL 8.0.46 的 PHPUnit 实测

| 不在默认 CI 清单中的用例 | 测试数 | 断言数 | 结果 |
| --- | ---: | ---: | --- |
| 上表前 3 行共 6 个 Feature 文件 | 104 | 4,214 | 退出码 0，失败、错误、跳过均为 0 |
| [TemplatePaymentWorkflowTest](../tests/Feature/TemplatePaymentWorkflowTest.php#L182) | 30 | 275 | 退出码 0，全部通过 |

**现有断言的缺口**　上述 134 个测试、4,489 个断言全部通过，仍未覆盖本次发现的业务组合。建议将这 7 个文件加入 MySQL 任务，并同步补充以下断言。

- **P1-02**　换号专项的[测试建表清单](../tests/Feature/TemplatePaymentWorkflowTest.php#L419)缺少 `dcim_buy_record`。补齐购买记录与库存预留，核对换号、到账、交付、取消各环节的最终状态。
- **P2-05**　[ClientSecurityGroupsTest](../tests/Feature/ClientSecurityGroupsTest.php#L123) 已在 CI 中，但缺少主机释放后的验证。补测满额、释放、删除、重新创建及其他主机仍关联的场景。

### 后续回归与验收

- **数据库测试**　项目 CI 当前使用 [MySQL 5.7.44](../tests/docker/mysql57.compose.yml#L3)，新增用例应在该版本单独验证。本次 MySQL 8.0.46 的结果只适用于所测版本。按项目的 [MySQL 5.7 隔离测试说明](database-refactor-mysql57.md#隔离测试)，使用 [MySQL 测试脚本](../scripts/test-mysql57.sh#L5)验证业务用例。直接运行 PHPUnit 时，[默认配置](../phpunit.xml#L21)仍指向内存 SQLite。MySQL 环境不可用时标注未验证，不用 SQLite 结果替代。
- **门禁复核**　`0ba36d54` 的[显式名单](../scripts/test-regression.sh)选入 52 个 MySQL 文件和 48 个 SQLite 文件，交集 22 个。已包括网关收款、自动续费、余额续费、开通恢复和后台交付等 MySQL 用例。余下 26 个仅列入 SQLite 的文件按业务价值迁移，优先复核解暂停和已付续费恢复。入选数量只表示配置范围，执行结果另看对应 CI 日志。
- **验收结果**　日常提交优先验证支付、退款、结算和开通恢复。组合用例应核对最终余额、账单状态、主机期限、任务状态和实际交付次数。页面交互另做浏览器验收。后续业务改动无需为 SQLite 单独增加兼容分支。

**历史问题复核**　基准版本已有前台和 OpenAPI 混合订单零元明细、按 JSON 字段识别开通任务，以及非标准端口保留相关修复。本报告仅将后台遗漏列入 P1-03。订单提交后邮件或短信在进程中断时可能丢失，属于已知通知残留，与 P2-08 的后台开通任务分别跟踪。

**验证边界**　上述实测反映项目方提供的隔离环境结果，不能据此判断生产发生频率、实际损失、供应商真实交付时序或线上锁等待。本次仅整理证据和修复建议，未改业务代码、CI 或生产环境。
