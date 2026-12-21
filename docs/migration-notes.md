# Laravel 兼容层入口与升级核对

## 从调用定位实现

| 行为 | 排查入口 |
| --- | --- |
| 身份属性、请求参数类型、验证场景 | [Request](../app/Compat/Think/Request.php) · [Validate](../app/Compat/Think/Validate.php) |
| 类别名、配置与插件加载检查 | [ZjmfServiceProvider](../app/Providers/ZjmfServiceProvider.php) |
| 链式查询、分页、模型写入 | [查询契约与回归](compat/query-builder.md) |
| 旧控制器的错误中断 | [Controller](../app/Http/Controllers/Controller.php) 的 `error()` 抛出 `HttpResponseException`，检查调用方是否捕获并继续执行 |
| 旧式 Cookie 读写 | [think_cookie](../app/Support/LegacyFunctions/Cmf/Identity.php) |
| 队列任务的 `fire()` 适配 | [Queue](../app/Compat/Think/Queue.php) · [LegacyThinkJob](../app/Jobs/LegacyThinkJob.php) |
| 前台与模块视图 | [Blade 前台](blade-frontend.md) · [模块模板](theme/native-blade-plugins.md) |

## 覆盖升级前核对

- 按[原库升级指南](database-upgrade-script.md)检查数据和备份，核对[驱动生命周期](driver-lifecycle-and-order-policy.md)对已安装驱动、默认网关和历史绑定的影响。
- 旧站若用 PayPal，切换前先核对在途交易，避免依赖已经不可用的回调。核查未付账单能否切换至可用网关，以及依赖 QQ、微博登录的账号是否有[替代登录方式](alternative-logins.md)。
- 覆盖部署时核对 Web 根目录中 `mf_finance` 和 `mf_finance_dcim` 旧 ZIP 是否仍可下载，按部署范围移除遗留包。保留 DCIM 和 DCIMCloud 的供应商通信能力。
