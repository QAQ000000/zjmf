# 接口与扩展

从 `routes/` 定位注册入口。需要确认实际匹配时，在[项目验证环境](../../README.md#开发与验证)执行 `"$APP_PHP" artisan route:list --except-vendor`，再核对中间件、控制器与测试。

| 任务 | 入口 |
| --- | --- |
| 请求、模型与查询兼容 | [兼容层入口](../migration-notes.md) · [查询语义与写保护](../compat/query-builder.md) |
| 驱动安装、配置、状态与升级 | [驱动生命周期](../driver-lifecycle-and-order-policy.md#驱动生命周期) |
| 服务器模块的开通、暂停与续费 | [能力判断](../../app/Services/Logic/HostDriverCapabilities.php) · [驱动分发](../../app/Services/Logic/HostDriverDispatcher.php) |
| 前台页面与接口 | [Blade 主题](../blade-frontend.md) · [页面与 API 对照](../frontend-inventory/api-page-map.md) |
| MCP 连接、后台授权、业务工具与审计 | [Agent 接入](../agent-integration.md) |

## 驱动调用边界

- 共享 `pl_*` 接口管理本地驱动。`/openapi` 提供本站开放接口。供应商 URL 中的 `/v1` 和 `/modules/addons/` 由对方协议定义，不能据此推断本站路由。
- [`zjmfhook()`](../../app/Support/LegacyFunctions/Common/Plugins.php) 解析并调用指定驱动方法，[`shook()`](../../app/Support/legacy_home_common.php) 调用网关方法。排查失败时检查具体驱动与方法返回值。
- 核查存量账单时，[履约步骤判定](../../app/Services/Logic/PaidInvoiceEffects.php)忽略 `paid_hook` 与 `before_email_hook`，其余开通、续费和通知步骤仍须核对完成状态。

[后台商品接口原始注释](admin-products.md)仅供对照旧版调用方。
