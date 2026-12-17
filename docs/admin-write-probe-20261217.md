# 后台写接口缺省载荷探测（2026-12-17）

## 为什么加这个工具

最近三处线上 500（支付插件配置、优惠码编辑、工单部门编辑）都是同一类问题：后台写接口直接读取请求里不存在的键，PHP 8 的 warning 被 `HandleExceptions` 转成 `ErrorException`，生产环境返回 `Server Error`。

已有测试用完整前端载荷调用接口，所以永远是绿的；页面巡检只证明页面能打开。缺的是一个「用最小载荷打每条写接口」的护栏。

## 工具

`tests/E2E/admin-write-probe.cjs`：

- 从 `php artisan route:list --except-vendor --json` 读取真实的 admin POST/PUT/DELETE/PATCH 路由；
- 在隔离应用（真实 PHP + 隔离 MySQL 5.7 + 随机库）里用真实管理员会话登录；
- 对每条路由发送 `{}`（路径参数用 `1` 占位）；
- 断言：不得出现 HTTP 500，日志不得出现 PHP warning/error。业务 400/406 属于合法拒绝，不算失败。

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/admin-write-probe.cjs --output output/playwright/admin-probe
```

## 首轮结果

先取前 25 条写路由，就发现 9 条 500，全部是缺省键/空记录：

| 路由 | 位置 | 原因 |
| --- | --- | --- |
| `add_recharge_invoice/{uid}` | `ClientInvoiceCreation.php:69` | `amount` 缺省 |
| `add_user_invoice` | `ClientInvoiceCreation.php:27` | `uid` 缺省 |
| `add_record_log` | `ClientCrm.php:78` | `uid` 缺省 |
| `add_remark_log` | `ClientCrm.php:110` | `id` 缺省 |
| `add_ticket_deliver` / `save_ticket_deliver` | `TicketDeliverController.php:45` | `departments`/`products` 缺省 |
| `advanced_options/addcondition` | `AdvancedOptionsController.php:372` | `config_id`/`relation` 缺省 |
| `advanced_options/addresult` | `AdvancedOptionsController.php:462` | `id`/`config_id` 缺省 |
| `advanced_options/deletecondition` | `AdvancedOptionsController.php:321` | `id` 缺省 |
| `advanced_options/deleteresult` | `AdvancedOptionsController.php:343` | `id` 缺省 |

## 修复原则

必填参数缺省应该是明确的业务拒绝（400/406），不是 500。只把读取改成带默认值的安全读取，让缺省继续走原有校验分支；正常输入的判断顺序与结果不变。

## 验证

- 前 25 条写路由：`0 HTTP 500, 0 PHP runtime issues`；
- 全量写路由探测结果见下方；
- 未执行真实支付、供应商请求或生产 Cron。