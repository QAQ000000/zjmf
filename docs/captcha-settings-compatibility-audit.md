# 验证码设置保存与兼容排查

后续前台并发登录排查发现 Laravel 会话整包保存会覆盖同时生成的验证码，存储现已改为按会话 ID、密钥和用途隔离的独立缓存；本页记录原设置修复过程，当前实现和并发验证见 [图形验证码并发排查](graphic-captcha-concurrency-audit.md)。

## 故障与旧版依据

用户提供的异常发生于 `ConfigGeneralController::postregister_login_captcha()`：迁移后的 `think\captcha\Captcha` 没有 `getConfig()`，但专用保存接口、通用配置转换器和旧调试控制器均调用此方法。专用接口在调用前已逐项更新开关，因此原异常可能发生在部分开关已经保存之后。

对照只读旧版 `/www/wwwroot/zjmf`：

- `vendor/topthink/think-captcha/src/Captcha.php`：具有完整的 15 项默认配置、`getConfig()`、`__isset()`；支持字体、中文、背景图片、杂点、曲线；验证码按用途存入各自 session；错误输入不删除挑战，正确输入由 `reset` 决定是否删除；导出的 `$GLOBALS['code']` 为大写。
- `app/admin/controller/ConfigGeneralController.php`：专用保存读取顶层 snake_case 字段，读取接口返回嵌套 camelCase `captcha_configuration`。
- `app/admin/common/server/ConfigGeneral.php`：通用转换器原本也存在忽略入参、使用未定义 `$params` 的缺陷。
- 当前 `public/admin/js/Captcha~f71cff67.f3515747.js` 与旧版 `public/admin/js/Captcha~f71cff67.53405094.js`：SHA256 均为 `ecd47f1ce830e39e8acbe2aa911acf3d3bb906d95b39e15df588a68c5b469cd0`；页面使用 `Object.assign(formData, response.data)`，因而重新保存会携带嵌套配置。

## 修复范围

1. `app/Compat/Think/captcha/Captcha.php` 恢复旧版完整配置和绘图逻辑，补入缺失方法；将 session 操作适配 Laravel，并显式转换 GD 所需的整数坐标以兼容 PHP 8.4。保留迁移类已有的 `random_int()` 字符选择和 `hash_equals()` 校验。没有复制原来的原生 `session_start()` / `sessionInit()` 副作用。
2. 旧版原始字体、背景和许可证迁入 `resources/legacy_captcha/`。16 个资源文件逐项 SHA256 比对通过，运行时不依赖旧站目录。
3. 验证码恢复按 Laravel 会话保存。修复迁移类非空用途 ID 使用全局 `captcha_<id>` 缓存键造成的跨访客覆盖，以及 `Cache::pull()` 导致错误输入也消费验证码的问题。
4. 专用保存支持现有顶层 snake_case 和页面回传的嵌套 camelCase / snake_case；顶层字段优先，省略字段沿用旧默认值。仅接受验证码类已知配置键。
5. 通用转换器正确使用传入配置；`postNewGeneral()` 对 `captcha_configuration` 保留明确的 `false`、`0`、空字符串，其他设置仍使用原有过滤逻辑。这两项修复也覆盖旧版已有的配置重置问题。
6. `captcha_check()` 对具名用途读取保存配置，后台 `PublicController::verify()` 同样读取该配置。修复生成端使用自定义 `seKey/expire/reset`、校验端却用默认值的配置不一致问题。后台保留用户选择的数字／混合／字母组合，和前台规则一致。

没有修改前端 bundle、插件 SDK、认证属性或路由顺序。后台登录 `/admin/verify` 和前台 `/verify` 继续按原有开关、长度和字符组合生成。旧无 ID 的 `get_verify_code` 中文接口与对应 helper 继续使用默认配置，并恢复实际中文绘图。

## 调用链核对

| 调用方 | 核对结果 |
| --- | --- |
| 后台验证码设置 | GET 读取后携带嵌套配置再 POST；不再报缺失方法或丢配置 |
| 通用 `newGeneral` 配置保存 | 使用真实入参，保留布尔关闭值和零值 |
| 前台登录、注册、找回和绑定等 | 继续使用用途 ID 与 `captcha_check()` / `cmf_captcha_check()` |
| 后台登录 | 相对 axios baseURL 解析到 `/admin/verify`，无需改前端 |
| OpenAPI `captcha` | 保持 PNG → base64、`idtoken`、大写验证码缓存契约；`getData()` 已由服务提供者注册 macro，无需另补方法 |
| 设置页示例图 | 是静态图片，不是动态预览接口 |

## 验证结果与边界

- `LegacyCaptchaCompatibilityTest`：10 项、84 断言。修复前类单独加载运行相同回归为 1 error、9 failures；修复后全部通过。覆盖完整配置、PNG/尺寸/背景、中文、杂点/曲线/背景图片、错误后重试、成功消费、reset、过期、刷新、用途与访客隔离。
- `AdminCaptchaSettingsTest`：8 项、212 断言。真实 HTTP 路由、中间件、保存 action、helper 和 SQLite 写入；覆盖 16 个开关、完整 15 项配置、平铺/嵌套、camel/snake、平铺优先级、false/0/空字符串、保存后读取，以及保存→前后台生成→两个 helper 校验的完整链路，包含自定义密钥、重复验证和过期清除。仅省略配置控制器无关的后台登录构造钩子，保留 `admin.check`，使用测试管理员会话及真实 validator；验证码生成控制器正常构造。
- 完整隔离测试：`350 passed (2918 assertions)`；SQLite `:memory:`、array cache/session、sync queue、array mail，以 `www` 运行。仍有既有 Request 动态属性弃用提示。
- 路由检查共 1683 条；相关保存为 POST，生成和读取为 GET/HEAD。
- 7 个本轮 PHP 文件语法检查、`git diff --check`、资源 hash 比对通过；运行目录为 `www:www`、775。
- 本机 nginx/PHP-FPM 实际 HTTP：`/admin/get_verify_code` 返回 PNG 250×62；`/admin/verify?name=allow_login_admin_captcha` 和 `/verify?name=allow_login_email_captcha` 按现场长度返回 PNG 50×62；`/v1/captcha` 返回 HTTP 200 / 业务 200，具有 base64 PNG 和 idtoken。未输出验证码、token 或现场配置内容。
- `/tmp/zjmf-captcha-readonly.php` 用现场配置、array session/cache 验证生成 PNG、错误码拒绝和正确码通过；执行前拒绝非 SELECT，结果为 5 条 SELECT、0 次非 SELECT 尝试。脚本未持久化会话或验证码，不等同于真实账号登录验收。

现网仅请求验证码生成接口，没有提交配置保存或改动验证码开关；保存与重新读取使用隔离库验证。没有运行生产 cron、发送短信邮件或执行真实登录、注册、订单操作。
