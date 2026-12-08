# 内部回调认证边界修复

## 结论与范围

`/api/exec_module_func`、`/api/host/sync` 与 `/api/ticket_reply` 是服务器模块或上下游调用的入口，不能统一改成管理员会话认证。匿名能够访问路由，不等于能通过该入口的凭据校验。

本次确认并修复：

- `/api/ticket_reply` 使用 `!=` 比较工单 token。隔离 MySQL 5.7 下，JSON `token: true` 能匹配普通非空 token；`0e987654321` 能匹配存储的 `0e123456789`。修复前两条回归均实际写入回复并返回业务 200。
- `/api/exec_module_func` 原本会调用模块的 `ApiAuth`，并非完全没有认证。但认证前会泄露模块存在性、鉴权函数是否实现，而且对认证结果使用 PHP 真值判断。
- `/api/host/sync` 已有内容签名、有效期和 nonce 校验，本次保留现有协议，并增加真实 MySQL 回归。

## 调用契约

### 工单回复

- 保留 POST 路径和有效工单 token 调用，不要求客户端会话。
- ID 只接受正整数字符串或整数，token 必须为非空字符串，内容必须为非空字符串。
- 存储 token 与输入通过 `hash_equals()` 精确比较，认证失败仍返回原业务状态 406。
- 合并工单不能经此入口回复。附件处理、写入、通知均在认证通过后执行。

### 模块回调

- 保留 GET/POST 和 query 中的 `module_name`、`module_func`，服务器模块及其生命周期不移除。
- 模块名、方法名先通过字符串与标识符校验；原有生命周期和敏感方法禁用名单保留。
- 模块不存在、未实现 `ApiAuth`、凭据错误、参数非法及禁用方法，统一返回 HTTP 401 与 `{"status":401,"msg":"鉴权错误"}`，不再披露模块/方法存在性。
- **`<module>_ApiAuth(['func' => $module_func])` 必须明确返回布尔 `true`。整数 `1`、字符串或错误数组均不接受。** 自定义模块若依赖此前的宽松返回值，需在模块内改为明确布尔返回。
- 每次调用都执行认证；模块已通过 `require_once` 加载，不应跳过认证或提前被误报为外部函数。
- 认证通过后才查询目标方法是否存在并执行；支持返回响应对象及旧式直接输出。
- 模块仍负责验证自己的调用凭据、签名与重放策略。本次没有证明所有第三方模块自身认证实现安全，也未修改供应商 SDK。

## 验证

配置 PHP：`/www/server/php/84/bin/php`。数据库为 Docker 隔离 MySQL 5.7，每条用例创建并清理独立库，未使用 SQLite。

新增 `InternalCallbackAuthenticationTest`：25 项 / 1,371 条断言通过。覆盖布尔与数字 token、magic hash、数组参数、无效 ID、合并工单、精确匹配的有效 token、失败时附件/数据库/队列/通知无副作用；模块缺失/缺少鉴权/错误返回值/每次重新认证；主机同步无签名、内容篡改、过期签名和合法签名。

原有路由与工单通知回归 19 项 / 746 条断言通过，包含源码/编译路由的 GET/POST 分发、合法 token 通知及签名工单回推重试。两组共 44 项 / 2,117 条断言，零失败、零跳过。语法检查、`git diff --check` 与 app 文件大小门禁通过；控制器从 413 行减少至 403 行。

模块测试使用测试目录的真实 PHP 模块文件与 `Provision::checkAndRequire()`；仅将模块目录和模块清单切到测试夹具。工单测试使用真实路由、查询和通知入队，仅替换外部邮件传输边界，并禁止外部 HTTP。

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/InternalCallbackAuthenticationTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-phpunit-deprecation \
  --fail-on-skipped --fail-on-risky

APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/ApiRouteCompatibilityTest.php \
  tests/Feature/BotTicketNotificationParityTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-phpunit-deprecation \
  --fail-on-skipped --fail-on-risky
```

本地实际 HTTP 请求不存在的模块已返回 401，健康检查 `/up` 返回 200。本次无需数据库迁移或前端构建；未执行业务 Cron、未向真实客户发送通知，也未运行全项目 PHP 套件。
