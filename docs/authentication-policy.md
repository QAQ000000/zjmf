# 登录与密码重置防护

后台入口：常规设置 → 安全。验证码触发规则和二次验证继续使用各自现有页面。

| 设置 | 默认值 | 允许范围 |
| --- | --- | --- |
| 管理员账号与 IP 失败次数 | 5 | 1–50 |
| 管理员单 IP 失败次数 | 30 | 5–500 |
| 登录计数窗口 | 300 秒 | 30–3600 秒 |
| 登录限制时长 | 300 秒 | 30–1800 秒 |
| 客户账号与 IP 失败次数 | 5 | 1–50 |
| 客户单 IP 失败次数 | 30 | 5–500 |
| 客户登录计数窗口 | 300 秒 | 30–3600 秒 |
| 客户登录限制时长 | 300 秒 | 30–1800 秒 |
| 资源池账号与 IP 失败次数 | 5 | 1–50 |
| 资源池单 IP 失败次数 | 30 | 5–500 |
| 资源池登录计数窗口 | 300 秒 | 30–3600 秒 |
| 资源池登录限制时长 | 300 秒 | 30–1800 秒 |
| 重置验证码有效期 | 600 秒 | 60–1800 秒 |
| 重置验证码尝试次数 | 5 | 1–10 |

配置保存在现有 `configuration` 表，未配置或数据库值无效时使用默认值。保存走现有安全设置权限及操作日志，参数由服务端校验，零值不能关闭限制。旧 `invalid_logins_banlength` 控件已退役，旧页面提交时要求刷新。

## 后台登录

密码登录与登录二次验证发送共用来源 IP 和 IP＋登录标识计数。来源取 Laravel `request()->ip()`，可信代理由部署配置决定。验证码仍先于密码验证；验证码未通过不计为一次密码错误。

失败不再创建按账号全局生效的缓存锁或三小时自动黑名单；历史自动锁不再参与后台登录判断。达到阈值后仅对应来源／来源与账号组合暂时限流，响应保留 HTTP 200＋业务 `status=400`，并附 `retry_after` 秒数，不使用阻塞等待。

不存在、密码错误和人工停用账号统一返回“账号或密码错误”，人工停用仍禁止登录。成功只清理当前 IP＋标识的计数，保留该来源对其他账号的累计；已有合法管理员会话继续工作。二次验证、角色权限、密码散列升级和登录通知保持原契约。

## 客户登录

Home、OpenAPI 与 OAuth 直接口令授权共用客户登录预算。按来源 IP 和 IP＋输入标识计数，标识区分邮箱、ID 与手机号；邮箱忽略大小写，ID 去掉前导零。后台及资源池保持独立预算，三类入口复用 Laravel `RateLimiter` 和同一缓存锁实现。

旧 `cwxt_home_login_*` 计数和最长 30 天 IP 锁不再参与这些客户登录，不删除旧缓存、不清空合法会话。达到阈值只限制当前来源或来源与标识组合，返回业务 400 和 `retry_after`；完整登录成功仅清当前组合，保留来源累计。

未知账户、停用账户及错误凭据返回统一认证错误并计入失败。图形验证码仍由现有 `CaptchaManager` 控制，未通过时不计为凭据失败。子账户、密码传输兼容与哈希升级、二次验证、会话与通知继续沿用各自入口；正确密码之后的二次验证提示保留，查询／发送验证的成功不清登录预算。OAuth 直接口令授权保持机器调用方式，不增加交互验证码。

## 密码重置

Home 邮箱／手机与 OpenAPI 邮箱／手机共用 `PasswordResetChallenges`。新签发验证码使用 `random_int()`，绑定当前客户及缓存键所代表的用途，按后台设置存储有效期。其他注册、登录及二次验证码不使用这套预算。

失败校验在缓存锁内累计；耗尽只作废当前验证码，不冻结客户账号。重发新挑战重新计数。验证码匹配后先标记正在消费，再执行改密；成功后清除挑战，明确业务拒绝保留剩余有效期，异常保持不可再次消费，避免数据库已改密但后续日志失败时重放。

现有未过期的标量验证码兼容有限次数校验，保留原缓存到期时间。关闭图形验证码不关闭这些约束。改密复用 `ClientPasswordChange`，保留账户状态检查、密码校验和原有授权失效机制。

## OAuth 回调白名单

`oauth_redirect_allowlist` 在同一安全页面配置，一行一个完整的 HTTP／HTTPS 回调地址，最多 50 条、8192 字节。留空仍仅允许规范站点同源地址，不提供关闭校验开关。本站来源优先取 `web_url`，未配置时取 `app.url`，不从请求 Host 推导。

站外地址按规范化后的完整 URL 精确匹配，包括路径、查询和 fragment；不支持通配符、域名后缀或自动放行子域。拒绝用户信息、协议相对地址、控制字符和反斜杠等歧义形式。复用现有 Guzzle URI 组件，附加令牌时保留其余查询与 fragment，并替换已有 `access_token`。

API 登录授权、自动授权及 `/loginaccesstoken` 网页授权共用规则，在密码验证和令牌签发前拒绝无效回调。API 返回业务 400，网页返回 HTTP 400；合法网页授权保留 302 跳转。

原有站外回调需要在升级时登记到白名单；未登记的站外授权会被拒绝。第三方 OAuth 登录驱动自己的回调协议不在本次变更范围。

## 资源池 API 登录

`/zjmf_api_login` 原来只读取旧客户限流状态，未在错误口令时累计失败。现使用独立的 IP＋账号及单 IP 计数，未知账号、关闭 API 的账号和错误口令均计入失败；成功仅清当前组合，保留来源总失败数。资源池功能关闭时不消费该预算。

限流参数由上表四项控制，达到阈值返回业务 400 和 `retry_after`，不阻塞等待。保留 API 开关、凭据格式、JWT 的 `is_api`、日志、手机号及邮箱调用方式，不增加交互验证码，也不修改客户普通登录的旧限流。

## 验证及部署

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/AuthenticationPolicySettingsTest.php \
  tests/Feature/AdminLoginRateLimitTest.php tests/Feature/AdminLoginMenuCompatibilityTest.php \
  tests/Feature/OAuthRedirectPolicyTest.php tests/Feature/ResourceApiLoginRateLimitTest.php \
  tests/Feature/HomeClientLoginRateLimitTest.php tests/Feature/ApiClientLoginRateLimitTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky
```

重置码专项包含真实 HTTP 链路、有效期、预算、重新签发、旧码兼容和独立进程的共享缓存竞争。浏览器验收入口为 `tests/E2E/authentication-policy-browser.cjs`，使用真实前端构建、PHP 和隔离 MySQL 5.7；仅通过 CLI 模拟邮件交付，重置表单及业务接口走真实请求。

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/authentication-policy-browser.cjs \
  --candidate output/admin-auth-phase3-candidate-20261210 \
  --output output/playwright/auth-policy-acceptance

APP_PHP=/www/server/php/84/bin/php node tests/E2E/oauth-callback-browser.cjs \
  --candidate output/admin-auth-phase3-candidate-20261210 \
  --output output/playwright/oauth-callback-acceptance
```

2026-12-09 本批验收：安全设置专项 35 项通过；后台登录／菜单 29 项、通知兼容 24 项、重置及密码／验证码回归 44 项通过，均使用隔离 MySQL 5.7。前端 198 项通过，真实浏览器完成配置保存回读、来源限流、已有管理会话访问、验证码耗尽及重发后改密，终验核对密码、验证码清理与管理员状态。未运行全项目 PHP 套件；失败运行与最终通过记录分别保留在 `output/playwright/auth-policy-20261209-*`。

2026-12-10 第二批验收：MySQL 5.7 安全设置 63 项／1232 断言、OAuth 回调 26 项／364 断言、资源池限流 12 项／206 断言通过，严格门禁无告警或跳过。相邻四类共 48 项用例经夹具适配通过，其中首跑 3 项旧注册夹具未声明明文协议，补齐协议后逐项复测通过，原失败记录保留。前端 199 项全过。

两条真实 PHP＋MySQL 浏览器闭环均通过：`auth-phase2-policy-20261209-final` 验证十项数值配置及原认证流程；`auth-phase2-oauth-20261209-third` 验证白名单保存、非法回调无认证副作用、实际网页授权及两类 API 授权。终验浏览器／PHP 零异常，隔离库已清理。首轮发现的授权动作名大小写拦截及 QRuser `Oauth` 缺省渲染 500 已修复；原失败运行保留在相邻 `output/playwright/auth-phase2-*` 目录。重置成功的原自动跳转也纳入等待与断言，避免在导航中执行监测导致假失败。全项目 PHP 套件未运行。

2026-12-10 第三批验收按测试类去重共覆盖 352 项 MySQL 5.7 用例：安全设置／后台／资源池 103 项、Home 登录 16 项、OpenAPI／direct 13 项、OAuth 账号状态／客户改密 20 项、密码传输 17 项、加密登录 21 项、机器人账号通知 10 项、验证码消费 12 项，及验证码／MFA／通知／JWT 等相邻回归 140 项。均已通过专项或失败项复测，严格启用 warning／deprecation／skipped／risky 门禁。

其中原相邻回归首跑包含锁定 SQLite 的旧夹具、缺失 contacts 表、旧缓存计数断言等失败；本批将涉及的 MFA、验证码并发、通知及验证码消费测试迁入真实 MySQL，子进程强制校验与父测试相同的随机隔离库。MFA 测试去掉弃用告警屏蔽，以显式声明的可信身份属性代替测试动态属性。修正后只复测相关失败项，首跑日志保留在 `output/auth-phase3-authentication-regressions.log` 等文件，未把失败或 SQLite 子进程计作最终通过。

前端 199 项通过；`auth-phase3-policy-20261210-first` 浏览器实际保存回读 14 项数值配置，并验证 Home 一次失败、OpenAPI 再次失败触发同一预算、正确口令的 OAuth direct 也被来源冷却拒绝，且旧 30 天缓存锁保持原值而不拦合法登录。`auth-phase3-oauth-20261210-first` 授权闭环继续通过。两条流程均为真实 PHP／MySQL，浏览器与运行日志零异常、隔离库已清理。本批另修正国内手机 OTP 被拼成 `86-手机号` 而无法登录、子账户 `contactid/uid` 字段引用问题；相关成功及通知边界已有专项覆盖。全项目 PHP 套件未运行。

OpenAPI 的 API 密钥登录 `login_api` 需在后续按机器凭据策略接入，不与客户口令预算混用；本轮不调整商品公开规则与 CORS 策略。无数据库结构迁移、无密钥轮换、无需清空缓存；发布时需同步 PHP 与后台构建产物，并重启常驻进程使新代码生效。多节点必须共用支持原子锁的缓存。
