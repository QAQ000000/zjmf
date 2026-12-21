---
name: zjmf-review-billing-fulfillment
description: 审查 ZJMF 支付、退款、开通、续费或合并账单的资金与履约一致性，定位跨入口差异、重复执行和失败恢复问题。账单展示或样式调整无需使用。
---

# 从资金变化追到实际服务结果

先选一笔业务和预期结果。沿实际调用方比较适用的前台、后台、OpenAPI、Cron 与队列路径。`app/Services/Logic/Invoices.php` 有转发方法，继续追到写库、派发和驱动返回处。只读审查不触发实际支付、供应商请求或任务重放。

## 逐段核对

- **结算**　从 `InvoiceBalance` 或实际收款入口追到账单、客户余额、`accounts` 和 `credit`。核对客户归属、净收款、部分抵扣、退款方向和精度。比较各入口锁顺序、条件更新行数与回滚边界。合并支付还要核对 `InvoiceCombination` 的子账单。
- **交接**　对照 `PaidInvoiceDispatches`、`InvoicePaidJob` 和 `PaidInvoiceEffects`。区分事务内记录、提交后派发、消费者接手与步骤完成。检查同一账单支付时间、派发令牌、明细和动作在重试时如何识别。分别考虑提交后未派发、入队后中断和外部调用超时。
- **履约**　按 `PaidInvoiceFulfillment` 的实际分支核对主机期限、绑定快照、驱动能力和返回值。下单即开通另查 `CheckoutCompletion`。外部结果不明时，查是否能核对供应商订单或期限再决定重试，避免二次扣款或开通。

## 续费示例

对同一种产品比较 `RenewalBalancePayment` 与 `PaidRenewalFulfillment`，分别记录扣款次数、到期日前后值、`renew_cycle`、实际驱动调用与远端结果。区分仅本地处理、需要模块同步和上游代购。仅凭 `Paid` 或 `Completed` 无法确认外部期限已更新。

回归从 `tests/Feature/` 按问题选取 `InvoiceBalanceWorkflowTest`、`InvoiceCombinationTest`、`PaidInvoiceFulfillmentTest`、`PaidInvoiceEffectRefundTest`、`PaidRenewalRecoveryTest` 或 `RenewalAndCreditRepaymentAccountingTest`。核对已有断言，缺失的场景用模拟驱动分别验证明确失败、响应丢失和恢复后再次执行。

报告优先给出触发条件、受影响入口、文件行号与最小复核方式。标明哪些结论来自源码、哪些经过隔离测试，哪些仍缺外部结果。
