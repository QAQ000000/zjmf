# 全站计划任务仅允许命令行执行

`POST /admin/cron/exec` 原先受 `admin.check` 的登录检查保护，但 `CronUrlController` 直接继承 `think\Controller`，没有执行 `AdminBaseController::checkAccess()`。因此零权限管理员也可进入完整 Cron 执行路径。

按本次决定，不新增手动执行权限节点，而是直接下线该 HTTP 能力：

- 删除 `/admin/cron/exec` 路由及 `CronUrlController`，同步更新路由清单与写方法测试。
- 匿名、零权限管理员和超级管理员均无法通过 HTTP 触发，任何请求体中的 `uid` / `admin_id` 都不能恢复入口。
- 保留 `/admin/cron_page` 与 `/admin/save_cron`，继续使用既有 RBAC；获得查看设置权限不等于执行任务权限。
- 保留 `artisan zjmf:cron`、系统 crontab / Supervisor 调度与 Laravel `schedule:run` 的 CLI 调度链。

部署后如启用了 Laravel 路由缓存，清理或重新生成缓存；新旧路由集合均有隔离测试。旧缓存不应保留被删除的入口。

服务器仍按原部署文档配置：

```bash
/usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:cron
```

## 验证

`CronHttpRetirementTest` 使用 Docker MySQL 5.7 隔离库，验证真实密码登录的 `lablimited` 返回空菜单权限，客户列表继续拒绝，旧执行入口返回 404；匿名/零权限/超管三种会话分别覆盖 GET、HEAD、POST、PUT、PATCH、DELETE。核对配置记录不变、底层 Cron 执行次数为零，并验证源路由与编译后路由均无此入口。

正向测试只在命令执行边界使用计数替身验证 Artisan 分发，没有执行真实停机、删除或群发。后台计划任务设置仍受 RBAC，查看权限不会恢复 HTTP 执行能力。

本轮 MySQL 5.7 回归 97 项、900 条断言通过，警告、弃用、跳过与 risky 均作为失败。PHP 语法、文件行数、路由清单与 CLI `--help` 检查通过；本地清理路由缓存后，旧 HTTP 地址实际返回 404，`/up` 返回 200。无前端改动，未跑全量前端与全项目 PHP 套件。

本轮证据：`output/cron-cli-only-20261208/`。未在业务库执行完整 Cron，也未用真实通知渠道发信。
