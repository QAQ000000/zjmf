---
name: zjmf-upstream-integration
description: 对比 ZJMF 上游 API 版本、开发或排查供应商驱动、商品库存同步、自定义定价与亏损保护、主机开通回调、远端续期与重试。仅检查本地账务、展示或插件安装状态时无需使用。
---

# 核对上游协议与实际交付

先定位一个商品或实例及实际驱动。区分普通财务、资源池、本地服务器模块和直连 V10。按实例保存的绑定核对供应商、远端商品、`dcimid` 和本地主机 ID，存量实例不能直接套用商品当前绑定。缺少绑定时先找原订单和历史记录，身份不唯一时停止写操作。

默认用源码、脱敏响应和模拟驱动。真实联调只在授权的供应商、对象和动作内进行，留意查询可能刷新登录令牌。允许查询商品不含同步写库、清空购物车、下单或支付。

## 找到第一个结果不一致的环节

1. 对照调用方、驱动和上游版本的实际实现。按接口记录请求字段、标量或数组、响应层级、缺失字段和标识含义。参考 [3.8.0 跟踪文档](../../../docs/zjmf-380-upstream-tracking.md)的对应条目，区分版本样本、本地定制和真实脱敏回执。
2. 分开记下传输错误、HTTP 状态、业务状态、订单号、账单付款、实例交付和本地写回。缺证据的阶段标为未知。例如普通财务结算的 `1001` 仍可能带有 `paid=0`，不能把同一状态码的含义推广到其他接口。
3. 超时或中断后先按原绑定和原单核对。区分明确拒绝、支付结果不明、已付待交付和已交付未写回。支付超时后原单暂时未付也不能直接重扣。涉及客户余额、账单或本地期限时，结合[账务履约审查](../zjmf-review-billing-fulfillment/SKILL.md)。

## 按现象选择入口

| 现象 | 核对位置和判断 |
| --- | --- |
| 后台开通重试成功，本地仍待开通 | 从 `RunMapController` 或 `AutoCreate` 追到 [UpstreamHostActivation](../../../app/Services/Logic/UpstreamHostActivation.php)。对照即时查询、[回调](../../../app/Http/Controllers/Api/HostStateSync.php)和 `HostInventory` 补查。区分入队、受理和 `Active`。并发写回时核对原绑定及当前状态，欢迎通知只发一次。 |
| 同步误报已删除或整组售罄 | 沿 [Product](../../../app/Services/Logic/Product.php)、[FinanceProductDetail](../../../app/Services/Products/Catalogue/FinanceProductDetail.php) 和 [StockAvailability](../../../app/Services/Products/StockAvailability.php) 比较导入、手动同步、Cron 与结算。核对请求的商品集合和返回映射，分别检查直接库存、二级限量和本地限售。普通财务的负整数库存按零处理，缺项或格式错误保留快照并区分告警。二级数量缺失按跟踪文档 U07 核对，不能推为无限库存。 |
| 上游有货但本地库存为零 | 先分开核对本地限售、上游快照和 `info_notice` 的亏损提示，再查 [customMargins](../../../app/Services/Logic/UpstreamProductPricing.php) 与 [CustomOptionMargins](../../../app/Services/Pricing/CustomOptionMargins.php)。跨币种先汇总同一币种的成本再换算。仅比较启用周期与可购买组合，互斥选项不能相加，联动要满足全部关联结果。数量型覆盖区间边界、阶梯累加和一次性费用。确认亏损才触发保护，映射失败应报告并保留库存。用 [CustomOptionMarginsTest](../../../tests/Feature/CustomOptionMarginsTest.php) 同时验证亏损告警与排除不可购组合后的库存。 |
| 续期、升级或释放任务卡住 | 查原任务保存的目标、原单和最新实例，按对应操作核实交付。续费查实际延长的期限，升级查目标配置，异步释放在确认删除前保留绑定与库存。重试旧任务前重新检查续费、换绑和限制状态。 |

从 `tests/Feature/` 按入口选择 `ZjmfHostCreateWorkflowTest`、`UpstreamProvisioningStateTest`、`AdminProductUpstreamEditTest` 或 `PaidRenewalRecoveryTest`。模拟成功、缺字段、响应丢失、并发回调或换绑中相关的分支，检查调用次数和最终写回。交付时分别记录本地证据、远端证据和仍需联调的假设。
