# 登录与密码重置防护

后台入口：常规设置 → 安全。验证码触发规则和二次验证继续使用各自现有页面。

| 设置 | 默认值 | 允许范围 |
| --- | --- | --- |
| 管理员账号与 IP 失败次数 | 5 | 1–50 |
| 管理员单 IP 失败次数 | 30 | 5–500 |
| 登录计数窗口 | 300 秒 | 30–3600 秒 |
| 登录限制时长 | 300 秒 | 30–1800 秒 |
| 重置验证码有效期 | 600 秒 | 60–1800 秒 |
| 重置验证码尝试次数 | 5 | 1–10 |

配置保存在现有 `configuration` 表，未配置或数据库值无效时使用默认值。保存走现有安全设置权限及操作日志，参数由服务端校验，零值不能关闭限制。旧 `invalid_logins_banlength` 控件已退役，旧页面提交时要求刷新。

## 后台登录

密码登录与登录二次验证发送共用来源 IP 和 IP＋登录标识计数。来源取 Laravel `request()->ip()`，可信代理由部署配置决定。验证码仍先于密码验证；验证码未通过不计为一次密码错误。

失败不再创建按账号全局生效的缓存锁或三小时自动黑名单；历史自动锁不再参与后台登录判断。达到阈值后仅对应来源／来源与账号组合暂时限流，响应保留 HTTP 200＋业务 `status=400`，并附 `retry_after` 秒数，不使用阻塞等待。

不存在、密码错误和人工停用账号统一返回“账号或密码错误”，人工停用仍禁止登录。成功只清理当前 IP＋标识的计数，保留该来源对其他账号的累计；已有合法管理员会话继续工作。二次验证、角色权限、密码散列升级和登录通知保持原契约。

## 密码重置

Home 邮箱／手机与 OpenAPI 邮箱／手机共用 `PasswordResetChallenges`。新签发验证码使用 `random_int()`，绑定当前客户及缓存键所代表的用途，按后台设置存储有效期。其他注册、登录及二次验证码不使用这套预算。

失败校验在缓存锁内累计；耗尽只作废当前验证码，不冻结客户账号。重发新挑战重新计数。验证码匹配后先标记正在消费，再执行改密；成功后清除挑战，明确业务拒绝保留剩余有效期，异常保持不可再次消费，避免数据库已改密但后续日志失败时重放。

现有未过期的标量验证码兼容有限次数校验，保留原缓存到期时间。关闭图形验证码不关闭这些约束。改密复用 `ClientPasswordChange`，保留账户状态检查、密码校验和原有授权失效机制。

## 验证及部署

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/AuthenticationPolicySettingsTest.php \
  tests/Feature/AdminLoginRateLimitTest.php tests/Feature/AdminLoginMenuCompatibilityTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky
```

重置码专项包含真实 HTTP 链路、有效期、预算、重新签发、旧码兼容和独立进程的共享缓存竞争。浏览器验收入口为 `tests/E2E/authentication-policy-browser.cjs`，使用真实前端构建、PHP 和隔离 MySQL 5.7；仅通过 CLI 模拟邮件交付，重置表单及业务接口走真实请求。

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/authentication-policy-browser.cjs \
  --candidate output/admin-auth-policy-candidate-fixed-20261209 \
  --output output/playwright/auth-policy-acceptance
```

2026-12-09 本批验收：安全设置专项 35 项通过；后台登录／菜单 29 项、通知兼容 24 项、重置及密码／验证码回归 44 项通过，均使用隔离 MySQL 5.7。前端 198 项通过，真实浏览器完成配置保存回读、来源限流、已有管理会话访问、验证码耗尽及重发后改密，终验核对密码、验证码清理与管理员状态。未运行全项目 PHP 套件；失败运行与最终通过记录分别保留在 `output/playwright/auth-policy-20261209-*`。

本批不修改客户普通登录、OAuth 直接授权或资源池 API 的限流策略，也不改变商品导出与 OAuth 回调地址契约。无数据库结构迁移、无密钥轮换、无需清空缓存；发布时需同步 PHP 与后台构建产物，并重启常驻进程使新代码生效。多节点必须共用支持原子锁的缓存。
