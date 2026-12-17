# 前台下单区写接口缺省载荷探测（2026-12-17）

## 工具

`tests/E2E/client-write-probe.cjs`，与 `admin-write-probe.cjs` 同一契约：

- 从真实路由表取前台（`user.check` / `zjmf.check` 中间件）POST/PUT/DELETE/PATCH 路由；
- 在隔离应用（真实 PHP + 隔离 MySQL 5.7 + 随机库）里用真实客户账号登录；
- 每条路由提交 `{}`；
- 断言：不得出现 HTTP 500，日志不得出现 PHP warning/error；业务 400/406/200 属于合法结果。

跳过会改变会话或只接受 multipart 的路由（登录、注册、找回密码、绑定/换绑、上传），共 161 条参与探测。

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/client-write-probe.cjs --output output/playwright/client-probe
```

## 首轮结果：13 / 161 返回 500

| 路由 | 位置 | 根因 |
| --- | --- | --- |
| `addindex_post` / `addindex_del` | `CommonController.php:61/87` | 直接读取 `id` |
| `toggle_second_verify` | `SecondaryVerification.php:29` | 直接读取 `second_verify` |
| `host/renew` | `HostRenewal.php:266` | 直接读取 `hostid`，并继续深入续费逻辑 |
| `host/hourdayrenew` | `HostRenewal.php:394` | 读取 `host_id` / `settlement` |
| `host/transfercate` | `HostList.php:327` | 读取 `host_id` / `cate_id` |
| `host/setdownstream` | `HostController.php:249` | 读取 `id` |
| `check_order` | `OrderController.php:183` | 抛裸 `\Exception` 而非业务响应 |
| `voucher/voucherinfo` | `VoucherProfiles.php:59` | 读取 `issue_type` |
| `affbuyrecord` | `Affiliate.php:268` | `affiliates` 记录为空时读 `id` |
| `cart/productsgroups` | `ResourceProductImport.php:61` | 无资源池时读 `$resource["id"]`；循环变量 `$second` 未初始化 |
| `cart/remove_promo` | `CartPromotions.php:93` | `getShopPageData()` 无 `total_price` |
| `product_divert/postNameToUser` | `ViewBaseController.php:38` | `VIEW_TEMPLATE_DIRECTORY` 未定义常量 |

另有 1 条 `knowledge_base/search` 触发 `trim(null)` deprecation，一并修掉。

## 修复

- 必填参数补安全读取，缺省走既有业务拒绝（400/406）；
- `check_order` 改为返回 `json(["status" => 400, ...])`，不再抛裸异常；
- `ViewBaseController` 增加 `templateDirectory()` 帮助方法，用 `defined()` 保护该常量（`ViewCartController` 之外都不定义）；
- `ResourceProductImport` 初始化循环变量并按空资源池给出默认分组；
- `CartPromotions` 对 `getShopPageData()` 结果补默认值；
- `KnowledgeBaseController` 的 `trim()` 加字符串转换。

## 结果

- 前台探针：**161 routes, 0 HTTP 500, 0 PHP runtime issues**；
- 后台探针：**518 routes, 0 HTTP 500, 0 PHP runtime issues**；
- 新增 `tests/Feature/ClientWriteMissingFieldProbeTest.php`（11 项 / 352 断言），真实 HTTP + JWT 会话断言不返回 500 且业务码符合预期；
- 相关客户端回归 `ClientOwnershipWorkflowTest`、`ClientHostSiblingReadTest` 共 34 项 / 1081 断言通过；
- `ClientOptionalRequestDefaultsTest` 的 2 项在 SQLite 下因缺少 `SUBSTRING_INDEX` 报错，属既有驱动差异，与本轮无关。