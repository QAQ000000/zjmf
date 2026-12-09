# 邮箱验证码与 Passkey 登录

## 配置与使用

后台「常规设置 → 安全」分别控制客户、管理员的邮箱验证码和 Passkey 登录。四项默认关闭，不影响原登录方式。新方式只完成第一阶段认证，账号原来要求的二次验证继续执行；邮箱登录码与二次验证码独立发送、独立消费。

邮箱登录仅匹配已有且启用的唯一邮箱账号；重复邮箱需先由管理员整理，不自动选择账号或注册客户。登录验证码使用「登录验证码」邮件模板和现有邮件驱动，六位随机码，五分钟有效，六十秒重发间隔，五次错误后作废。重发使旧挑战失效。发送结果不公开邮箱是否存在；检查邮件驱动时使用已有测试邮件功能。

客户在「安全中心」、管理员在「个人信息」管理多个 Passkey，添加、重命名、删除前输入当前密码。子账户与 API 凭证不能替主账号绑定。关闭登录开关保留已有凭据，仍可删除。丢失设备时使用原登录方式登录后删除凭据。

同一设备可分别绑定客户与管理员凭据，但两端不通用。Passkey 要求设备用户验证和可发现凭据，浏览器直接选择账号。私钥由设备管理，服务器只存公钥和协议元数据。服务器使用 web-auth/webauthn-lib，浏览器使用 @simplewebauthn/browser；不依赖外部认证服务或公网 IP。

Passkey 的 Origin 与 RP ID 来自可信的 `web_url`，未设置则取 `APP_URL`，不取请求 Host。正式站点需 HTTPS；本机测试支持 HTTP localhost。访问地址需与配置一致，IP 地址不能作为 Passkey 的 RP ID，局域网测试请配置 HTTPS 域名。更换域名后，原域名 Passkey 无法直接用于新域名。

## HTTP 接口

以下接口使用现有 web 会话及 CSRF 保护。客户前缀 `/auth`，管理员前缀为配置的后台路径加 `/auth`，不能通过参数切换身份域。

| 方法与路径 | 参数 | 返回 data |
| --- | --- | --- |
| GET `/methods` | 无 | `email_code`, `passkey` |
| POST `/email-send` | `email`，现有图形验证码字段 | `challenge`, `retry_after` |
| POST `/email-verify` | `challenge`, `code` | 登录结果或待二验信息 |
| POST `/passkey-options` | 无 | `challenge`, `publicKey` |
| POST `/passkey-verify` | `challenge`, `credential` | 登录结果或待二验信息 |
| POST `/second-send` | `pending`, `channel` | `challenge`, `retry_after` |
| POST `/second-verify` | `pending`, `challenge`, `code` | 原登录响应结构 |

继续沿用 HTTP 200 加业务 `status`。`status=200` 本身不代表已经登录：若 `data.second_required=true`，只返回 `pending` 与允许的 `channels`，此时不签发 JWT、后台 Token 或登录会话。二验完成后才返回各端原有的登录响应。

凭据管理使用客户 `/security/passkeys`、管理员 `/{后台路径}/me/passkeys`：GET 列表；POST `/options` 开始注册；POST 根路径提交注册；PUT `/{id}` 重命名；DELETE `/{id}` 删除。写请求均需 `password`；注册完成另外需要 `challenge`, `credential`, `name`。只允许管理当前认证主体的凭据。

挑战与浏览器会话、身份域、用途绑定，缓存按业务数据库隔离；密码或邮箱更改、账号停用、开关关闭会拒绝尚未完成的认证。Passkey 二验期间删除对应凭据也会拒绝最终登录。

## 升级与验证

部署时安装锁定的 Composer 依赖，按项目现有 `scripts/upgrade-database.php` 流程升级。升级脚本与新装迁移复用 `AlternativeLoginSchema`，创建 `login_passkeys` 和缺失的登录邮件模板，重复执行不覆盖已有绑定或模板编辑；全新安装基线同时包含凭据表。回滚不删除用户凭据。

后台执行 `npm ci && npm run build`；prebuild 同步锁定的 SimpleWebAuthn 浏览器产物。部署需包含 `public/alternative-auth.js`、`public/vendor/simplewebauthn/`、主题源码及后台构建产物，不能只更新后台 JS。

验证入口：

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh tests/Feature/AlternativeLoginTest.php tests/Feature/AuthenticationPolicySettingsTest.php --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky
cd resources/admin && npm test
# 回到仓库根目录执行，默认构建到隔离目录并初始化随机测试库：
node tests/E2E/alternative-logins-browser.cjs
```

浏览器验收使用真实 PHP、真实后台产物、独立 MySQL 5.7、虚拟 WebAuthn 认证器；只在外部邮件驱动边界记录测试邮件。测试不会迁移或修改业务库。证据及清理结果在 `output/playwright/alternative-logins-*`。

## 本批验收（2026-12-10）

- MySQL 5.7：新增专项 16 项／299 条断言；相邻后台登录与设置回归 112 项／2,196 条断言；新增独立开关专项 1 项／19 条断言，全部通过，无跳过。重复复测不重复计数。
- 后台前端：199 项通过，无失败、跳过或取消。
- 全栈：11 个阶段通过，真实邮箱码登录、凭据绑定、独立二验、伪造 Origin、缺少设备用户验证、重放、双向身份域隔离及删除后拒绝登录均已验证；全局异常、外网请求与长任务监测通过，隔离数据库已清理。
- 路由、PHP/JS 语法、App 文件行数门禁及 Composer audit 通过。
- 未运行：全项目 PHP 套件、真实邮件供应商投递、实体设备的人脸/指纹验收。实现阶段未升级实际业务库、未发布后台产物，后续操作见下方记录。

## 站点升级记录（2026-12-10）

已将本次结构接入原库升级脚本，版本为 `alternative-logins-20261210`。新装迁移与原库升级复用同一服务，升级入口回归 28 项／1,005 条断言通过，包含旧版本已完成时继续升级及重复执行检查。

站点 `idc` 库已备份并完成升级，21 张原业务表指纹核对通过；凭据表和登录验证码模板校验通过，四个登录开关保持关闭。备份位于 `storage/app/private/database-upgrades/`，SQL SHA256 已复核。

后台已重新构建并原子发布，HTTP 校验通过（475 个构建资产、54 个引用静态文件），前台登录、后台入口和两端登录方式接口返回正常，升级后无新增 Laravel 告警或错误。站点及本次暂停的队列、机器人轮询均已恢复。

## 安全设置菜单修复（2026-12-10）

修复安全页只有直达 URL、菜单中不可见的问题：复用既有 `getSafe` 权限 ID，在「系统设置 → 安全相关 → 安全设置」提供入口。保留原角色授权及保存权限，未获授权的管理员不显示该入口。新装和原库升级共用修复，当前站点菜单已更新并清除站点菜单缓存；已打开的后台刷新后获取新菜单。

菜单修复验收：MySQL 5.7 的权限与升级专项 13 项／731 条断言通过；真实编译后台从登录、正常导航点击到四个开关的浏览器闭环通过，异常监听通过，隔离库已清理。当前业务库复核路径为「设置 → 系统设置 → 安全相关 → 安全设置」，旧版新装菜单则显示在「系统 → 常规设置」下。
