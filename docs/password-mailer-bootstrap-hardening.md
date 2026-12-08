# 口令哈希、邮件依赖与安装目录修复

## 口令写入与兼容升级

`cmf_password()` 统一调用 Laravel 的 bcrypt driver，使用随机盐及现有 `BCRYPT_ROUNDS` 配置。安装超管、管理员/客户新增与改密、联系人新口令随公共 helper 写入 bcrypt。`api.password` 的后台手动创建和 DCIM 自动创建/更新也改用 bcrypt。

`PasswordHashes` 保留精确验证旧 `###` + 双 MD5 的 CMF 口令；只有 API 认证额外接受旧裸 MD5。旧哈希使用 `hash_equals()`，不使用 PHP 松比较或数据库大小写不敏感的密码匹配。

透明升级覆盖：

- 后台登录：账户/角色、验证码及二次验证均通过后升级。
- 前台主账户邮箱、ID、手机密码登录：完整校验后升级，并使用新哈希签发当前 JWT。
- OpenAPI 人工密码登录及 OAuth 直接密码授权：完整校验后升级；验证码登录不改写口令。
- DCIM API Basic 认证：口令及 IP 白名单均通过后升级；保留原限流和报错契约。

更新以主键和原哈希为条件，MySQL 使用二进制比较。并发登录已升级时复用当前有效哈希；并发改密时不覆盖新密码，拒绝旧凭据。bcrypt 成本参数变化时同样按此规则升级。不会把透明 rehash 标记为一次用户主动改密。

随机加盐后不能再以“生成一个哈希再做字符串比较”判断密码是否相同。本批修正管理员改密日志/令牌轮换判断、前台重置同密码判断，以及依赖确定性哈希的 OAuth 测试夹具。

### 边界

- bcrypt 只能完整处理至多 72 字节，不能包含 NUL。新密码超出范围返回 Laravel 校验错误；不会默默截断。
- 旧 CMF/API MD5 超长密码仍完整验证，暂缓自动转换，直到用户改为可安全 bcrypt 的密码。没有引入自制预哈希格式或批量强制重置。
- 无明文时不能直接将现有 MD5 换成 bcrypt；未登录账户保留原哈希，随后成功登录或改密时更新。
- 主账户旧 JWT/OAuth 凭据若绑定了旧哈希指纹，rehash 后可能需要重新登录；当前登录签发的新 JWT/AccessToken 已核对有效。
- 客户对接密钥 `clients.api_password`、供应商及主机凭据需要解密使用，保留其原存储协议，不作为登录口令误改为 bcrypt。

## PHPMailer

`composer.json` 要求 `phpmailer/phpmailer:^7.4`，锁定版本从 6.12.0 更新至 **7.5.0**。本次锁文件只有该包变更。

本机修复前 `composer audit --locked --format=json` 返回 8 条 PHPMailer advisory，均涉及 `<7.4.0`；修复后锁文件审计无告警。此数量以本次实际审计为准，不将此前的 16 条报告作为本次实测结果。

保留现有 SMTP 驱动和 `Email` 服务，未修改 `public/plugins/` SDK。兼容测试使用本机 SMTP sink，真实执行 SMTP AUTH、发送中文 HTML、检查收件人和 MIME；另验证纯文本替代正文、中文附件名、附件编码和收件人清理。测试未向外部邮件服务投递，也未验收真实服务商的 TLS/投递结果。

## 仓库运行目录

添加占位文件：`bootstrap/cache`、`storage/framework/cache` 及其 `data`、`sessions`、`views`、`testing`，以及 `storage/logs`、`storage/app/public`、`storage/app/private`。忽略运行时文件，仅提交占位文件。

从 Git 源码创建独立临时目录，覆盖本批候选代码，不复制现有 `vendor`、`.env` 或运行缓存，实际执行完整 `composer install` 与 `package:discover`。又在无 `.env`、清除应用/数据库环境变量后验证安装，避免依赖本机环境掩盖问题。Composer 仍输出仓库已有的部分测试夹具 PSR-4 警告，这些与缺目录失败无关。

## 验收与部署

使用 `/www/server/php/84/bin/php`、隔离 Docker MySQL 5.7，PHPUnit 开启 warning/deprecation/skipped/risky 失败门禁。没有使用 SQLite，也没有执行实际业务 Cron 或向客户发送通知。

最终在 PHPMailer 7.5.0 下合并运行 11 个测试类，**91 项 / 2,450 条断言通过，零失败、零跳过**，耗时 3 分 22 秒。覆盖口令升级/边界、API Basic/IP/限流、手动及自动 API 创建、空库安装两种表前缀、OAuth、客户改密、机器人登录通知、受控邮件队列及到期摘要、SMTP 和附件 MIME。整个项目 PHP 套件没有运行。

真实编译前端的账单闭环通过：真实登录 → 空账单 → 列表 → 修改明细 → 部分入账 → 结清 → MySQL 账务核对；浏览器无异常监听违规，隔离库已删除。未注入浏览器登录凭据、未替换业务接口。没有前端源码变更，复用当前 `public/admin` 产物。

锁文件与已安装依赖的 Composer 审计均无告警；Composer validate、PHP 语法、文件大小门禁及 diff 检查通过，本地 `/up` 为 HTTP 200。`storage`、`bootstrap/cache` 保持 `www:www 775`，本批占位文件为 `www:www 644`。

证据保存在 `output/password-dependency-bootstrap-20261208/`；真实浏览器账单验收保存在 `output/playwright/password-bcrypt-20261208/`。

无需数据库结构迁移或前端重新构建。部署时随代码安装锁定依赖，并重启常驻队列进程以加载新的邮件依赖。旧版 `ApiCheck` 无法验证已升级的 API bcrypt 口令，回退时应同时保留双格式校验，不能仅回退到旧 MD5 查询。
