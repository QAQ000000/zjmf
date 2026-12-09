# JWT 公开默认密钥退役

本批修复仅针对 JWT 签名入口的密钥选择，复用 Firebase JWT 与 Laravel 配置、加密密钥校验。

## 行为

- `ClientJwt` 在每次签发、验签和生成 OAuth 密码指纹时检查实际配置。`zjmf.jwt_key` 为空或仍为旧模板公开值（包含旧 padding 形式）时，使用站点现有 `app.key`，覆盖旧 `.env` 和旧配置缓存两种情况。
- 有效自定义 JWT 密钥保留，包括原有短密钥的 `str_pad(..., 32, '0')` 规则；APP_KEY 保留现有文本签名字节，包含 `base64:` 前缀。不会顺带修改已有站点的签名格式。
- 选用 APP_KEY 时，严格解析其 Base64 格式并复用 Laravel `Encrypter::supported()` 校验当前 cipher 的密钥长度。只校验可用性，签名仍使用原文本。
- 没有可用站点密钥时，令牌操作抛固定的配置异常，消息不包含密钥；不再回退遗留 `jwtkey`，也不会由空值补成全零签名密钥。应用启动/Composer 包发现不调用此检查。
- JWT 仍要求服务端缓存登记及现有账户/IP 校验。公开密钥风险的确认不等于已证明匿名可以绕过这些附加认证边界。

## 升级

旧模板安装的站点无需改写 `.env` 即可在新入口退役公开密钥。已有自定义密钥继续使用。可以另行删除 `.env` 中的旧公开项，删除前后的有效密钥均为同一 APP_KEY。

不要轮换 APP_KEY：它还保护会话 Cookie 和应用加密数据。不要兼容接受旧公开密钥签名；升级后这部分客户端 JWT、OAuth AccessToken 及浏览器授权失效，需要重新登录/授权。自定义 JWT 密钥站点不因本批修复失效。

维护窗口内统一切换所有节点代码，再以 Web 用户重新生成配置缓存、重启常驻 Worker，验证新登录与受保护接口。不得混用新旧选钥策略；无需清空 Redis、会话、队列或业务锁。此次没有数据库迁移或前端构建。

仅回退旧 `ClientJwt` 会重新接受已退役的公开默认值。需要回退其他改动时保留本入口修复。

## 验证边界

专项使用 `/www/server/php/84/bin/php` 与 Docker 隔离 MySQL 5.7。测试只使用合成配置和账户，不读取实际 `.env` 密钥，也不向外部发送通知。

旧测试中“空部署密钥仍回退 legacy key”的断言已移除，该契约由新的 MySQL 专项替代。其他仍依赖 SQLite 的历史测试未作为本批验收依据。

合并运行 `ClientJwtSigningKeyTest`、`ClientJwtRetirementWorkflowTest`、`ApiOAuthAccountStatusTest`、`PasswordHashUpgradeTest`、`ClientPasswordChangeTest` 和 `ClientImpersonationCredentialTest`，开启 warning/deprecation/skipped/risky 失败门禁：**57 项 / 1,457 条断言通过，零失败、零跳过**。

专项包含真实旧配置缓存加载、空/缺失/损坏站点密钥、APP_KEY 原文本字节、自定义短/长密钥、旧已登记会话与 OAuth 失效、新令牌登记边界、新真实 OpenAPI 登录与授权恢复。运行时支持代码保持 57 行。

从当前 Git 源码创建临时副本，覆盖候选代码，不复制 `.env`、vendor 或现有配置缓存，清除应用环境变量后完整执行 `composer install`；自动加载与 `package:discover` 成功。没有生成或轮换实际站点 APP_KEY。

真实浏览器验收在隔离站点 `.env` 保留旧公开值，使用当前主题进行真实表单登录，从实际 Cookie 核对签名使用 APP_KEY 文本而非旧值，然后访问受保护资料接口及安全中心。无浏览器异常监听违规，未注入浏览器认证、未替换业务接口，测试库已删除。正式接受结果位于 `output/playwright/jwt-retirement-20261209-accepted/`；此前两次采集失败分别为等待了错误的登录接口、误将账单轮询业务状态当作普通成功码，未作为验收通过依据。

PHP 语法、Composer validate、app 文件大小门禁及 diff 检查通过；本地 `/up` 为 HTTP 200，storage 与 bootstrap/cache 保持 `www:www 775`。

证据位于 `output/jwt-key-retirement-20261209/`。未运行全项目 PHP 套件、实际业务 Cron 或真实供应商外呼。本批没有刷新实际站点配置缓存或重启常驻进程。
