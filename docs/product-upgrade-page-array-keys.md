# 产品升级页数组键回归修复

基线：5fb041a。生产代码仅调整三个方法的 6 行读取，不改插件、路由或响应组装。

## 修复与契约

- OpenAPI Host 的可选 `currencyid`、Host / Product 的缺省 `id` 均按 0 处理，
  继续使用原有货币回退与 ID 错误响应。
- 三处 `getProductCycle()` 的第九个参数均取当前主机 `$oldhost['flag'] ?? ''`。
  原 `$host` 为二维商品列表。模型该参数没有标量类型限制，默认值为 `''`，用于
  将主机折扣/续费标记传递给底层计价，保留数据库原有 0/1 值而不另作类型转换。
- Host 接口继续过滤 cycle 的 `billingcycle_zh` / `amount`；两个 OpenAPI 方法
  继续过滤 old_host 的 `uid` / `flag`；Home 保留这些原有字段和计费周期投影。
- Host / Home 的货币覆盖、Product 固定采用客户货币，以及 Home 的 `need_pids`
  筛选逻辑均未改变。没有为几处空值读取增加新的公共服务或 helper。

## 测试覆盖

`ProductUpgradePageArrayKeysTest` 使用独立内存 SQLite、真实路由请求、JWT 鉴权与客户权限
中间件；未替换控制器、升级服务或 Product 模型。验证激活主机、可升级目标商品、实际
周期和价格、货币省略/覆盖/无效值回退、0/1 flag、缺省 ID、跨客户 uid 输入和筛选空列表。

当前生产入口为 `/openapi/hosts/{id}/actions/upgrade` 以及
`/upgrade/upgrade_product/{hid}`。`OpenApi\ProductController::upgradeProductPage()` 当前
没有生产路由，测试中临时挂载该 action 并应用相同鉴权/权限中间件；没有新增公开 API。`/v1` 小程序别名已于 2026-12-05 退役；本文下方数量和验证结果保留为原修复记录。

回归先在未修复代码上运行，业务成功分支复现失败；修复后新增 18 项通过（726 条断言），
相关升级/权限/主机回归合计 47 项通过（1,481 条断言）。

2026-12-01 以 www 用户完成验证，临时 PHPRC 中 `opcache.enable_cli=0`、
`opcache.jit=0`、`memory_limit=512M`，没有更改全局 PHP 配置：

- 全量 `php artisan test`：2,555 passed，56,751 assertions，0 Errors / Failures / Risky，
  24 项既有隔离 MySQL / Redis 环境用例条件跳过，耗时 411.17s。
- `php artisan route:list --except-vendor --json`：1,664 条，生产路由未改变。
- storage、bootstrap/cache 全部仍为 www:www，目录及 PHPUnit 结果缓存对 www 可写。
- 未修改 public/plugins，也未纳入既有未跟踪文件或权限模式差异。

本机日志：`/tmp/zjmf-upgrade-page-targeted.log`、`/tmp/zjmf-upgrade-page-full.log`，
JUnit：`/tmp/zjmf-upgrade-page-full.xml`。日志与临时 CLI 配置不纳入仓库。
