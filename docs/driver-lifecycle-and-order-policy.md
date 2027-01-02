# 驱动生命周期与未付款订单策略升级

本轮业务升级版本为 `finance-host-purchases-20261230`。安装迁移与现有业务库升级调用相同实现；已有业务库使用[带备份的升级入口](database-upgrade-script.md)，不要重新导入安装 SQL。易支付通道重新随包发布不改变业务升级版本号，由独立的安装迁移处理。

## 驱动生命周期

`driver_lifecycles` 用 `(module, name)` 保存驱动身份，`state` 为 `active` 或 `retired`。生命周期与插件安装、启停状态分离，卸载插件、重新扫描目录或导入旧插件行不会删除退役记录。

历史转换只为 `gateways/paypal`、`oauth/qq`、`oauth/weibo` 写入缺失的退役记录；已有显式状态保留。其他已安装驱动初始化为 `active`。运行时的支付列表、支付回调、OAuth 类解析、邮件和短信发送、实名认证方法选择和调用、插件发现、安装和启用统一消费生命周期状态，不再维护提供方黑名单。新驱动沿用现有安装流程，无需加入运行时白名单；新增退役通过 `DriverLifecycle::retire($module, $name)` 写入数据并使缓存失效。

已随包删除的支付通道（`ali_pay`、`user_custom`、`user_custom16`、`wx_pay`）由 `DriverLifecycleData::retireRemovedPackage()` 转换：把对应身份提升为 `retired` 并停用残留插件行。该转换与 `ensure()` 分开，因为 `ensure()` 必须保留管理员显式设置的状态；两者都由安装迁移 `2026_12_18_000001` 与显式数据库升级（步骤 `removed_drivers`）执行，所以只跑升级脚本的站点同样会退役。

重新随包发布的四个易支付通道（`epay_alipay`、`epay_bank`、`epay_qqpay`、`epay_wxpay`）由 `DriverLifecycleData::restoreReturnedPackage()` 重新开放：只把早期移除转换留下的退役身份改回 `active`，不会自动启用残留插件行，管理员仍需在后台安装或启用并重新填写接口参数。该转换只由安装迁移 `2026_12_27_000001` 执行一次，不进入 `ensure()`，所以管理员之后显式停用的状态会保留；`epay_usdt` 为新增通道，首次安装即为可用状态。已经被旧版本清理的客户默认支付方式不会自动恢复。

生命周期表缺失时，运行时回退到历史退役名单，未知驱动保持可用，避免未升级环境直接报错。完成生命周期数据升级后，运行时使用数据库中的显式状态。迁移保留驱动配置及客户账务数据。

## 未付款订单策略

新安装默认开启一天后取消。已有站点升级及执行迁移时保留当前设置，包括已关闭的开关、等待天数和处理动作。旧版本已经应用过的策略不会自动回退。

需要主动启用时，先指定正整数天数预览。以下示例设置为七天后取消。

```bash
"$APP_PHP" artisan zjmf:apply-unpaid-order-cancellation --days=7
"$APP_PHP" artisan zjmf:apply-unpaid-order-cancellation --days=7 --apply
```

仅 `--apply` 写入开关 `cron_order_unpaid_time_high=1`、天数 `cron_order_unpaid_time` 和动作 `cron_order_unpaid_action=Cancelled`。`configuration_policy_history` 在同一事务记录旧值、应用值和时间。沿用旧版策略标记，已应用时即使传入不同天数也不会覆盖管理员设置。后续调整请通过后台定时任务设置完成。

下一次正常业务 Cron 会处理达到阈值的存量未付款订单。不要为验收手动触发生产 Cron。

## 其他审查结论

首页缺少主题入口时的跳转按命名路由 `web.home` 判断；未知页面仍返回 404。项目自定义 Origin 校验与进程采集不再跳过测试环境，测试通过容器注入进程采集替身。

历史 Logo 迁移保持不变：精确匹配旧默认值且对应文件不存在时才替换，保留已有文件和自定义 CDN 地址。这是有边界的数据转换，安装数据源也已修正。
