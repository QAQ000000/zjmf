# OpenAPI 写接口缺省载荷探测（2026-12-17）

## 工具

`tests/E2E/openapi-write-probe.cjs`，与后台/前台探针同一契约：

- 从真实路由表取 `openapi/*` 的 POST/PUT/DELETE/PATCH 路由（70 条，跳过 `login` 与 `login_api`）；
- 通过真实 `/openapi/login_api` 获取 JWT，对所有受保护路由带上 `Authorization: JWT ...`；
- 每条路由提交 `{}`；
- 断言：不得出现 HTTP 500，日志不得出现 PHP warning/error。

`CustomException` 是业务拒绝（如“当前产品无法升级或降级可配置项”）被异常处理器记录的日志，属于正常拒绝，不计为失败。

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/openapi-write-probe.cjs --output output/playwright/openapi-probe
```

## 结果

**70 routes, 0 HTTP 500, 0 PHP runtime issues**。

与后台（原 44 条 500）和前台（原 13 条 500）不同，OpenAPI 层没有这类缺陷：写接口普遍先做参数校验再读字段。

## 与 openapi-sweep 的分工

| 工具 | 覆盖 |
| --- | --- |
| `openapi-sweep.cjs` | 每个契约的合法载荷与精确拒绝（方法 + 路由 + 业务码 + 消息），另查匿名拒绝 |
| `openapi-write-probe.cjs` | 只问一件事：全字段缺省时是否返回 500 |

两者互补：一个锁定业务语义，一个锁定“缺省不得崩溃”。

## 集成

三个探针已接入 `scripts/test-billing-fullstack.cjs --phase 3` 的必选阶段：

```
admin-write-probe / client-write-probe / openapi-write-probe
```