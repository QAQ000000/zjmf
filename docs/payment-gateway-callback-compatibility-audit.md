# 支付回调 404 排查（2026-11-27）

用户反馈易支付支付宝的 `/gateway/epay_alipay/index/returnHandle` 返回 404。排查未重放用户提供的成功交易 URL。

## 根因与旧版依据

旧版 `/www/wwwroot/zjmf/vendor/thinkcmf/cmf/src/behavior/InitHookBehavior.php` 注册匿名 `Route::any('gateway/[:_plugin]/[:_controller]/[:_action]', ...)`，由同目录下的 `controller/GatewayController.php` 转换控制器名称并调用网关插件。迁移版缺少这条通用路由及派发控制器，四段回调地址也无法匹配前台页面兜底。

进一步组合搜索网关生成的 `notify_url`、`return_url`、`jsapipay` 地址和回调方法，确认支付宝、微信、PayPal、虎皮椒及四种易支付插件均依赖同一入口。它们普遍直接实例化 `app\home\controller\OrderController`，迁移版只有新命名空间的控制器，缺少旧类映射；隔离启动确认旧类不存在，新类存在。这会在修复路由后阻断合法付款的入账调用。

旧版没有易支付支付宝插件本体；本次以旧版通用路由和派发契约为依据，并检查当前真实插件及 SDK 的输入输出约定。

## 修复

- 在前台认证分组及页面兜底之外恢复通用网关路由，保留匿名 GET/POST 和其他旧版允许的请求方法。插件自行验签，不增加登录或插件启用状态检查。
- 新增网关派发控制器，插件名保留下划线，控制器名转换为 StudlyCase，action 保留 camelCase/snake_case。仅派发插件控制器自身公开的实例方法，非法或不存在的目标返回 404。
- 派发目标只从路由参数获取，不把这些参数混入签名查询串。保留原始 GET、POST 和 XML body，兼容插件回显 `success` / `fail`、字符串和重定向；插件抛异常时清理回显，避免提前输出成功确认。
- 在现有兼容别名注册处补上旧付款控制器到迁移控制器的精确映射，不修改网关 SDK、密钥或账单处理逻辑。

## 验证

自动化测试使用 SQLite 内存库和 array 缓存/会话。真实易支付插件读取合成商户配置，合法付款交给隔离替身，仅核对调用字段，不执行实际入账。另有独立用例确认生产旧类名确实映射到新控制器。

- 通用路由测试覆盖匿名 GET/POST、普通及内存编译路由、控制器名称转换、两类 action 命名、签名输入与原始 body、回显/返回值/响应头/重定向，以及失败回显清理。
- 真实易支付测试覆盖合法、篡改及缺失签名、非付款成功状态和 POST 兼容。
- 两组专项共 **34 项通过、254 个断言**。完整测试套件 **1021 项通过、12739 个断言**，耗时 184.34 秒；保留中间件已有的 Request 动态属性弃用提示。
- 本机 nginx/PHP-FPM 使用合成无效签名：同步回调 HTTP 200、正文“签名验证失败”；POST 异步通知 HTTP 200、正文 `fail`。未使用用户交易参数，也未触发入账。
- `route:list --except-vendor` 正常加载 1687 条路由，新增路由仅有 `web`、`cross.domain` 中间件；API 文档生成器已有的参数顺序弃用提示仍存在。

PHP 语法及差异检查通过，`storage/`、`bootstrap/cache/` 保持 `www:www 775`，视图、会话及日志目录可由 `www` 写入。PHP 命令使用 `www` 用户和 `/www/server/php/84/bin/php`。不执行业务 cron、上游付款请求或真实交易重放。
