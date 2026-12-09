# 前台密码传输兼容

`PasswordTransport` 负责前台密码登录和普通注册的传输解码，密码散列仍由 `PasswordHashes` 处理。

## 表单契约

| password_transport | password 内容 | 行为 |
| --- | --- | --- |
| `plain` | 明文 | 按原密码验证或注册 |
| `aes-cbc-2026` | 当前主题 AES-128-CBC / PKCS7 的 Base64 密文 | 使用与主题脚本一致的固定参数解码 |
| 未提供 | 历史表单 | 登录兼容；注册遵循下述刷新规则 |
| 其他值 | 任意 | 拒绝 |

QRuser 登录、注册模板在 `tfs` 关闭时输出 `plain` 隐藏字段；`tfs` 开启时不预填版本，由 `encryptPass()` 添加 `aes-cbc-2026`。因此缓存的旧脚本不会把加密请求误标为 `plain`。邮箱和手机注册的密码、确认密码字段使用各自唯一的 DOM ID。

浏览器 AES 参数是公开信息，仅用于兼容历史协议，不能替代 HTTPS。

## 历史登录

未标记的登录请求最多尝试配置参数、当前主题参数、旧主题参数，重复的参数只尝试一次。每个解密结果必须通过该账户实际密码散列的验证；AES 解密成功或填充有效不能决定使用哪个结果。原来未加密的主题继续支持明文。

邮箱、手机、ID 登录共享此逻辑；错误请求只沿原路径计为一次失败。第二次验证通过前不升级存量散列。预检、验证码发送、密码重置仍按原明文契约处理。

## 注册

注册没有账户散列可用于判定历史密文。QRuser 及继承其注册模板的无版本请求要求刷新后重试，避免把错误解密结果或密文本身保存为密码。自有未加密注册模板保留原明文方式。新模板有显式版本，不受此刷新要求影响。

注册接口保留 255 字符的传输上限，解码后校验原密码 6 至 32 位、最多 72 字节且无空字节，失败不写入客户。已验证 OAuth 身份创建新客户通过内部 `withoutPassword` 参数保留无本地密码流程；普通注册不接受该参数。

`password_decrypt()` 保留兼容入口，但没有账户散列时只使用显式版本或单一配置参数，不再根据 CBC 填充是否成功猜测备用参数。

## 验证与发布

MySQL 5.7 回归覆盖新旧脚本/配置交叉、错误参数产生有效填充、邮箱/手机/ID、失败计数、二次验证、注册落库和 OAuth 首次绑定。主题脚本测试执行实际 CryptoJS 与实际表单提交处理。

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/PasswordTransportCompatibilityTest.php \
  tests/Feature/EncryptedPasswordLoginCompatibilityTest.php \
  tests/Feature/HomeOauthFirstBindingTest.php tests/Feature/PasswordHashUpgradeTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky
APP_PHP=/www/server/php/84/bin/php node tests/E2E/password-transport-browser.cjs --candidate public/admin
```

浏览器脚本使用隔离应用和 MySQL 5.7，真实提交表单并验证受保护接口及客户密码；覆盖新版邮箱/ID 登录、两个旧脚本升级方向、旧注册刷新拒绝和 32 位密码注册。不会注入登录态或替换业务接口。

PHP、Blade 和主题静态脚本需随同一版本发布。无数据库迁移、无密钥轮换；静态脚本通过既有资源版本机制更新。
