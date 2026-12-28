---
name: zjmf-review-billing-fulfillment
description: 审查 ZJMF 支付、退款、开通、自动续费、到期处置或合并账单的资金与履约一致性，定位跨入口差异、重复执行和失败恢复问题。账单展示或样式调整无需使用。
---

# 从资金变化追到实际服务结果

先选一笔业务和预期结果。沿实际调用方比较适用的前台、后台、OpenAPI、Cron 与队列路径。`app/Services/Logic/Invoices.php` 有转发方法，继续追到写库、派发和驱动返回处。只读审查不触发实际支付、供应商请求或任务重放。

## 逐段核对

- **结算**　从 `InvoiceBalance` 或实际收款入口追到账单、客户余额、`accounts` 和 `credit`。核对客户归属、净收款、部分抵扣、退款方向和精度。比较各入口锁顺序、条件更新行数与回滚边界。合并支付还要核对 `InvoiceCombination` 的子账单。
- **退款**　按原收款拆分网关款、余额抵扣和已退金额，区分充值退款与商品退款。对照实际余额和流水检查重复请求、部分退款及删除流水后的可退上限。已经退回的钱不能因记录被隐藏或删除而再次可退。全额退款后还要检查迟到的履约任务。
- **交接**　对照 `PaidInvoiceDispatches`、`InvoicePaidJob` 和 `PaidInvoiceEffects`。区分事务内记录、提交后派发、消费者接手与步骤完成。检查同一账单支付时间、派发令牌、明细和动作在重试时如何识别。分别考虑提交后未派发、入队后中断和外部调用超时。
- **履约**　按 `PaidInvoiceFulfillment` 的实际分支核对主机期限、绑定快照、驱动能力和返回值。下单即开通另查 `CheckoutCompletion`。外部结果不明时，查是否能核对供应商订单或期限再决定重试，避免二次扣款或开通。

## 下单与开通恢复

- **直购与旧页面**　[前台和 OpenAPI](../../../tests/Feature/CheckoutChannelCompatibilityTest.php) 直购 C 后保留购物车 A、B。按[旧表单用例](../../../tests/Feature/CheckoutRetryRedirectTest.php)改变商品、数量、选配或优惠，确认报价变化需重新确认，即使总额相同也要核对明细。重复成功请求不得再扣款。
- **混合订单**　对照前台、OpenAPI 和[后台代客建单](../../../tests/Feature/AdminOrderDeliveryMysqlTest.php)的库存预留、账单和实际开通次数。混合单中待开通且设置为付款后开通的免费主机需有对应零元明细，付款后每台只开通一次。纯免费单沿用无账单流程，单独核对通知策略。
- **任务恢复**　[CheckoutHostCreation](../../../app/Services/Logic/CheckoutHostCreation.php) 在事务中登记任务。超时的 `waiting` 需重新核对订单、主机和绑定后才可补发，保留可信的后台来源与 IP。自动补发不授予人工重试权限。`started` 中断或结果未知时先查原实例，不能直接重新开通。资源池另查 `HostInventory`。用 [CheckoutHostCreationRecoveryTest](../../../tests/Feature/CheckoutHostCreationRecoveryTest.php) 核对消息丢失、迟到和取消后的结果。

## 续费与到期处置

对同一种产品比较 `RenewalBalancePayment` 与 `PaidRenewalFulfillment`，分别记录扣款次数、到期日前后值、`renew_cycle`、实际驱动调用与远端结果。区分仅本地处理、需要模块同步和上游代购。仅凭 `Paid` 或 `Completed` 无法确认外部期限已更新。

- **手动续费优惠**　按[续费优惠码](../../../docs/renewal-promotions.md)核对单台、批量及换单。试算不占次数，确认后预占、支付后只核销一次。优惠只影响本次付款，后续按所选周期正常续费。自动续费及 OpenAPI 不自动用码。
- **先区分谁的余额不足**　客户余额不足时不提前续期。沿 [InvoiceReminders](../../../app/Services/Cron/InvoiceReminders.php) 和 [RenewalInvoiceCreation](../../../app/Services/Billing/Core/RenewalInvoiceCreation.php) 检查充值或开启自动续费后的后续扫描。只复用有效的本期自动账单，扣款前在锁内复核当前授权、归属、周期和金额。手动单、合并单不能被自动替换或扣款。连续扫描应只扣一次、延期一次。
- **客户已付，上游余额不足**　保留客户本地新期限、失败任务和原上游账单。管理员补款后从原任务恢复，已付待交付时只核对实际延长结果。普通同步不得用较早的上游日期覆盖本地新期限。[差异巡检](../../../app/Services/Upstream/ExpiryMonitor.php)按配置判断方向、阈值和通知，不能用改写到期日消除差异。远端结果不明时查[上游排障](../zjmf-upstream-integration/SKILL.md)。
- **暂停与释放**　按 [RenewalSuspension](../../../app/Services/Renewals/RenewalSuspension.php) 同时核对当前期限、暂停原因及关联信用欠款。已续期也不能解除流量、违规或其他非到期限制。旧暂停、解暂停和释放任务执行前重新读取当前状态、期限及绑定，核对并发续费和待交付账单，不能沿用入队时的判断。

补扣、解除暂停和到期任务分别查 `AutomaticRenewalTest`、`RenewalSuspensionTest` 和 `CronHostExpiryTest`。差异巡检查 `UpstreamExpiryMonitorTest`，按[回归选择](../zjmf-select-regression-tests/SKILL.md)使用隔离 MySQL。

回归从 `tests/Feature/` 按问题选取 `InvoiceBalanceWorkflowTest`、`InvoiceCombinationTest`、`PaidInvoiceFulfillmentTest`、`PaidInvoiceEffectRefundTest`、`PaidRenewalRecoveryTest` 或 `RenewalAndCreditRepaymentAccountingTest`。核对已有断言，缺失的场景用模拟驱动分别验证明确失败、响应丢失和恢复后再次执行。

报告优先给出触发条件、受影响入口、文件行号与最小复核方式。标明哪些结论来自源码、哪些经过隔离测试，哪些仍缺外部结果。
