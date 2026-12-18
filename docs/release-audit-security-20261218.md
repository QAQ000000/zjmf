# 安全与配置上线审计（t1）

- 审计日期：2026-12-18（Asia/Shanghai）
- 仓库：`/www/wwwroot/mf/zjmf-laravel13`，审计起点 HEAD `53e4f148`；审计期间其他工作流开始在 `docs/` 与部分源码产生未提交修改，本文证据取审计窗口内实际请求/命令输出。
- 运行配置（只读读取）：`APP_ENV=production`、`APP_DEBUG=true`、`APP_URL=http://localhost`、`SESSION_DRIVER=file`、`CACHE_STORE=redis`、`QUEUE_CONNECTION=database`。
- 方式：本地 HTTP 实测（`http://127.0.0.1`，nginx 反代 PHP-FPM 8.4）、`php artisan route:list --json`、git 历史检查、源码抽查、只读日志扫描。未修改 .env、业务代码、数据库或测试，未发真实支付/短信/邮件/供应商请求。

## 结论：阻塞（修复 1 项阻塞级配置缺陷并复验后可转为“需修复后上线/可上线”）

当前配置**不可直接上线**：生产环境 `APP_DEBUG=true`，会让所有非 500 且无自定义错误视图的异常（如 405、404-JSON、419-JSON）向任意匿名访问者返回完整堆栈、源码路径、请求头/请求体（含客户端提交的口令/Cookie/Authorization）。真实 500 已被 `bootstrap/app.php:83-106` 统一脱敏为 `Server Error`（带 `trace_id`），这是目前唯一被覆盖的异常；一旦放开其他状态码，泄露面很大。另有一项高危密钥问题（静态/公开密钥用于数据库凭据加密）应在上线前一起处理。

## 阻塞

### B1. 生产环境 APP_DEBUG=true，非 500 异常向匿名访问者泄露堆栈、源码与请求数据

证据（本地实测，`curl` 逐步命令）：

1. `php artisan about --only=environment` → `Environment ... production`、`Debug Mode ... ENABLED`；`config('app.debug')` 运行时为 `true`。异常处理只在 `production && status===500` 时替换响应（`bootstrap/app.php:83-106`），其他状态码仍走 Laravel 的 debug 渲染。
2. `curl -sS -X POST http://127.0.0.1/up -o /tmp/405.html` → **405**，响应体 **879,772 字节** HTML。去标签后可见 `Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException`、`LARAVEL 13.46.0`、`PHP 8.4.21`、`## Stack Trace`（34 个调用帧，含 `app/Http/Middleware/AppCheck.php:28`、`app/Http/Kernel.php:22`、`public/index.php:26` 等文件路径和行号）、`## Request`、`## Headers`；页面还嵌入 `app/Http/Middleware/DebugPagePerformance.php` 等源码片段（`<code>` 块 38 处）。
3. 请求体/请求头会被原样回显到该 debug 页面：`curl -X POST http://127.0.0.1/up -H 'Content-Type: application/json' -d '{"password":"AuditSecret123","token":"AuditToken456"}'` 后，`grep -o 'AuditSecret123' /tmp/dbody.html` 命中 2 次；带 `Cookie: zjmf_session=AuditCookieXYZ`、`Authorization: Bearer AuditBearerTokenXYZ` 时，`/tmp/dh.html` 同时出现 `AuditCookieXYZ`、`AuditBearerTokenXYZ`，`Headers` 段显示 `cookie ... authorization Bearer ...`。即任何会被框架以非 500 错误结束的请求（头部/表单中的口令、会话 Cookie、Bearer 令牌）都可能被写入可公开读取的错误页。
4. JSON 响应同样泄露：`curl -H 'Accept: application/json' http://127.0.0.1/definitely-not-a-route-xyz` → **404**，17,360 字节 JSON，键为 `message,exception,file,line,trace`，`trace` **56 帧**（含 `app/Http/Controllers/Home/ViewController.php` 等路径），且文件为 `vendor/.../Application.php`。`POST /login`（无 CSRF，`Accept: application/json`）→ 419 JSON 13,940 字节，同样返回 `exception/file/trace`。
5. 真实 500 已脱敏：`curl http://127.0.0.1/provision/custom/content` → **500**、12 字节 `Server Error`；带 `Accept: application/json` → `{"message":"Server Error","trace_id":"3302b2a7-..."}`。因此问题不是 500 页面，而是 **以外的一切异常状态**。
6. 200 页面也被注入调试指标：首页 HTML 含 `<script>console.info("[ZJMF] 页面性能", {"db_queries":13,"cache_hits":8,...})`，来自 `app/Http/Middleware/DebugPagePerformance.php:23`（`config('app.debug')` 判断）。
7. 未泄露项：在 405/404/419 的页面与 JSON 中检索 `APP_KEY`、`DB_PASSWORD`、`DB_USERNAME`、`REDIS_PASSWORD`、`MAIL_PASSWORD` 均为 0 命中；Laravel `convertExceptionToArray()` 会剔除 trace 的 `args`（`vendor/.../Handler.php:1094-1103`）。即泄露为堆栈/源码/请求元数据，不是 `.env` 原文。

影响：攻击者只需任意触发非 500 异常（改方法、破坏参数、无 CSRF 的 POST 等）即可获得应用结构、框架/PHP 版本、内部路径、代码片段、异常前后请求数据；若用户/管理员请求头或表单携带口令、令牌、会话 Cookie，泄露风险取决于客户端是否会在异常请求中提交这些数据。属于上线阻断项。

建议修复：生产将 `APP_DEBUG=false`（并保留 `APP_ENV=production`）；清配置缓存后复验：`POST /up`、`DELETE /login`、`Accept: application/json` 的 404/419 响应只允许 `Server Error`/`trace_id` 或标准错误页，不再出现 `vendor/`、`Symfony`、`trace` 字段和性能指标脚本；把 `401/403/404/405/419/422` 的 JSON 也纳入通用脱敏断言。

## 高

### H1. 数据库内凭据加密使用静态/公开密钥

- `app/Support/LegacyFunctions/Common/Cryptography.php:3-19`：`aesPasswordEncode()/aesPasswordDecode()` 使用 `md5("shundai")` 派生的固定 3DES（DES-EDE3-CBC）密钥与 IV；`app/` 中 `aesPasswordEncode(` 21 处，用于客户端 `api_password`、供应商/DCIM 密码（如 `app/Services/Clients/Admin/ClientCreation.php:117`、`app/Services/Clients/Home/SecondaryVerification.php:219`）。知道仓库源码即可离线解密所有此类密文。
- `config/zjmf.php:15-17` 的 `zjmf.aes.key/iv` 默认值 `BibrIyAiQ8kd1EsK` / `cd4b8b5f1c4305f1` 同时写死在 `app/Support/PasswordTransport.php:13` 与 `public/themes/.../public.js`（登录前端加密）；可实测 `.env` 的 `ZJMF_AES_KEY/ZJMF_AES_IV` 与公开默认值完全相同（输出 `AES_is_published_default=yes`、`AES_IV_is_published_default=yes`）。但同一组 key 又被 `app/Support/LegacyFunctions/Cmf/Identity.php:168-180` 的 `cmf_encrypt()/cmf_decrypt()`（AES-256-CBC）用于主机密码/DCIM 凭据落库（`app/` 31 处 `cmf_encrypt(`，如 `app/Services/Cart/CheckoutOrderWriter.php:117`、`app/Services/Orders/AdminOrderWriter.php:102`、`app/Services/Logic/Host.php:102`）。**公开的登录传输 key 被复用为数据库凭据加密 key**，拿到 DB 即可解密主机口令。
- `resources/legacy_config/zjmf_app.php:10` 提交了 `auth_token=037090ef3efcb1c06147a7396e318df6`（运行时 `config('auth_token')` 返回 32 位值），被 `app/Http/Controllers/Home/ViewProductDivertController.php:41` 用于转移确认 token 派生 `substr(md5(config('auth_token').$host_id),16)`；该 token 形同公开常量。
- 已确认未生效的旧值：`app/Support/ClientJwt.php:14` 的退役 JWT key 仅用于运行时拒绝；`.env` 的 `ZJMF_JWT_KEY` 非退役值且不等于 `APP_KEY`（长度 48）。

建议：把“登录传输用 AES key”（可公开、随前端发布）与“数据库凭据静态加密 key”（必须私密、与 `.env`/密钥管理绑定）彻底拆分；`cmf_encrypt` 改用独立的 `APP_CREDENTIAL_KEY`/KMS 密钥，上线前重加密存量凭据；`aesPasswordEncode` 静态 DES key 至少改为可配置并安排迁移；`auth_token` 从仓库移除并改为随机安装值；`config/crypt.php:3` 的 `cc_encryption_hash` 未见使用，建议清理。

### H2. `public/plugins` 下第三方测试脚本可被匿名执行

证据：`find public -name '*.php' | wc -l` 为 345；`curl http://127.0.0.1/plugins/oauth/alipay/lib/aop/test/AopCertificationTest.php` 返回 **200**，执行后输出“证书已经过期”；`AopClientTest.php` 返回 200，输出 `Deprecated`/`require_once(...)` 报错及绝对路径。nginx 对 `public` 下任意 `.php` 走 `enable-php-84.conf`，无目录级禁执行；`public/plugins` 未列入 nginx 敏感路径规则。

影响：公开可触发 vendor 测试/示例脚本（含外部 SDK 逻辑与硬编码测试证书）；若某测试脚本发起外呼或写文件会被匿名触发；至少也造成路径/版本信息泄露。

建议：上线前用 nginx 禁止 `/plugins/*/test/`、`/plugins/*/vendor/*/test/` 以及不必要的公开 PHP 入口；最好仅暴露 `public/index.php`，其余 `/plugins/**.php` 一律 `deny all`；清理测试文件。

### H3. 可直接执行的公开 `.php` 与 PHP `display_errors=On`

证据：`grep -E '^(display_errors|expose_php)' /www/server/php/84/etc/php.ini` → `display_errors = On`、`expose_php = Off`（PHP 8.2 同为 `On`）；直接访问 `public/plugins/.../IndexController.php` 返回 200，页面显示 `Fatal error: Uncaught Error: Class "think\Controller" not found in /www/wwwroot/.../public/plugins/.../IndexController.php:10` 及 `Stack trace`。这是 PHP 层泄露绝对路径的另一路径，与 B1 叠加会扩大泄露。

建议：生产 php.ini `display_errors=Off`、`display_startup_errors=Off`、`log_errors=On`；隐藏 `X-Powered-By`（已 Off）。

## 中

### M1. CORS 对非 web 路由反射任意 Origin 并允许凭据

`app/Http/Middleware/CrossDomain.php:16-27`：仅当路由含 `web` 中间件时校验同源；`api`/`openapi` 路由不校验，后端把请求的 `Origin` 直接写回 `Access-Control-Allow-Origin` 并固定 `Access-Control-Allow-Credentials: true`。实测 `curl -D - -H 'Origin: http://evil.example' http://127.0.0.1/openapi/products` 与 `/openapi/gateway` → `Access-Control-Allow-Origin: http://evil.example`、`Access-Control-Allow-Credentials: true`；`/api/product/proinfo` 为 `Access-Control-Allow-Origin: *`（Laravel `config/cors.php` 默认 `allowed_origins=['*']`）。

缓解事实：`Check::checkToken()`（`app/Http/Middleware/Check.php:68-76`）对 `api` 且非 `web` 路由判定为 stateless，只从 `Authorization` 头读 token；会话 Cookie 在这些路由不参与鉴权，且会话 Cookie 为 `SameSite=lax`。因此当前可利用性有限，但该配置是错误默认，建议改为显式白名单并删除 `Allow-Credentials: true`（或真正需要跨域的域名列表）。

### M2. APP_URL 仍为 http://localhost、未启用 HTTPS 强制

`.env:5` → `APP_URL=http://localhost`；`php -r "...url('/login')"` 输出 `http://localhost/login`。站内大量 URL 用请求 Host 生成（首页链接为 `http://127.0.0.1/login`），但 `url()`、通知/回调、绝对地址场景会得到 localhost。HTTP 80 也可直接返回 200（`curl -I http://127.0.0.1/` → 200），未强制跳转 HTTPS，而 `Strict-Transport-Security` 只在 HTTPS 响应上可见。建议生产设置 `APP_URL=https://<正式域名>`、`APP_ENV=production`，并在 nginx 对 80 做 301 到 HTTPS。

### M3. 本地凭据/备份文件权限过宽

- `.env`：`stat -c '%a %U:%G' .env` → `755 www:www`（其他本地用户可读，且带执行位）。
- `storage/backups/idc_before_restore_20261126_220559.sql`：14.9 MB 全库备份，`644 www:www`、位于仓库内，非 web 根且未被 git 跟踪（`git ls-files storage/backups` 为空）；同目录还有 `local-test.../idc-before-925ab4b.sql.gz` 等。
- `storage/logs/laravel.log`：265 MB、`775 www:www`，含测试/生产异常堆栈与 SQL 片段；`.env` 中 `APP_KEY/DB_PASSWORD/REDIS_PASSWORD/MAIL_PASSWORD` 的实际值在扫描 1,743,585 行日志中 **0 命中**（未把 `.env` 秘密写入日志），但日志本身不宜全局可读。建议 `chmod 600 .env`、删除或加密归档 DB 备份并移出仓库目录、日志 `640`/轮转并设上限。

### M4. 上传目录在 public 下且 .htaccess 在 nginx 无效；上传校验依赖应用层

- 路由/实现：`routes/home.php:320,423-424` 的 `uploads`（`zjmf.check`）、`upload_image`、`home/upload_file`（`user.check`）；`app/Http/Controllers/Home/UploadController.php:27,61,75,121-129` 先校验登录（`uid>0 && status==1` 或管理员会话），再处理文件；未登录实测 `POST /uploads`（带 CSRF）→ `{"status":405,"msg":"请登陆后再试"}`。
- 校验链：`app/Services/Logic/Upload.php:17-29,141-200` 同时校验扩展名与真实 MIME（`image` 只允许 png/jpg/jpeg/gif；附件白名单含文本/文档，不含 html/php），`app/Support/UploadFilename.php:7-11` 拒绝 `php/phpN/phps/pht/phtml/phar/cgi/.../htaccess/user.ini`；`store()` 对原始名与最终名都检查。PHP 片段实测：`a.php`、`a.PHP`、`a.php.jpg`、`a.phtml`、`a.phar` 全部 `blocked`，`a.jpg` 允许。
- 路径：最终写入走 Symfony `UploadedFile::move()`；`vendor/symfony/http-foundation/File/File.php:115-138` 的 `getName()` 会去掉目录部分，实测/代码均未见 `../` 穿越到目标目录之外。
- 残余风险：`public/upload`（`755 www:www`，目录及附件可被 web 直接访问）由 nginx 执行任意 `.php`；`public/upload/.htaccess` 对 nginx 无效；`public/themes`、`public/plugins` 同理。建议 nginx 对 `/upload/`（以及 `/plugins/`）禁止 PHP 解析，并收紧上传目录权限；保持扩展名+MIME 双校验。

### M5. 日志/调试信息与运行环境残留

- `storage/logs/laravel.log` 265 MB 未轮转：`php` 运行时 `config('logging.default')` 为 `stack`，`.env` 未设置 `LOG_CHANNEL/LOG_LEVEL`，framework 默认 `single` + `debug`（`vendor/.../config/logging.php:21,64`）；`debug` 级别会把异常堆栈全部落盘，日志持续增长。建议生产 `LOG_LEVEL=warning`、`LOG_CHANNEL=stack` 或按日轮转，并设置保留天数。
- `php -i` 显示 `post_max_size=1024M`、`upload_max_filesize=1024M`，但应用校验上限更小（图片 2 MB、附件 64 MB）；nginx/PHP 层大请求解析仍占用内存/磁盘，建议按业务设 64M 级别。

## 低

- `config/crypt.php:3` 的 `cc_encryption_hash` 静态哈希在 `app/`/`config/` 未见引用，属遗留死配置，建议删除。
- `app/Compat/Think/Model.php:154` 的 `save($data, $where)` 当 `$where` 为字符串时直接 `whereRaw($where)`；审计中未发现调用方传字符串（`grep` 未命中），但该 API 应加参数/标识符校验，避免未来被误用为拼接入口。
- 客户端登录密码长度仅 `min:6|max:32`（如 `app/Services/Clients/Home/ClientAuthentication.php:101`）；现代哈希已用 bcrypt（`app/Support/PasswordHashes.php:15-44`，含旧 md5 验证后自动升级），长度下限可按产品策略提升。
- 管理后台权限依赖 `AdminBaseController::initialize()` → `checkAccess()`（`app/Http/Controllers/Admin/AdminBaseController.php:46-51,91-127`）按 `auth_rule` 校验；已确认存在校验，但未进行角色越权实测（见未验证）。

## 已验证安全的部分

1. **路由挂载顺序与认证覆盖**：`bootstrap/app.php:36-53` 先挂 `admin`（`web,cross.domain,admin.check`），再在 `api` 组挂 `openapi.php`，最后挂 `home.php`；`php artisan route:list --json` 共 **1598** 条，`admin/*` **1022/1022** 含 `admin.check`，`openapi/*` **132** 条中仅 `openapi/document`（公开 API 文档）无 `user.check/zjmf.check`，其余均覆盖；无重复 method+URI。管理后台 `phpinfo` 路由（`admin/system/php_info`、`admin/system/phpinfo`）匿名访问返回 `{"status":405,"msg":"您还没有登录"}`，`POST /admin/upload` 匿名 419。`home.php` 的兜底 `{html}` 用负向正则排除了 admin 前缀（`routes/home.php` 尾部），未发现 admin 路由被前台 catch-all 遮蔽（`/admin/login_page` 正常 200）。
2. **匿名路由清点**：无认证中间件的 50 条路由主要为登录/注册/找回密码、公开商品与文档（`/api/product/*`、`/openapi/document`）、支付网关回调（`gateway/...`，由支付插件验签）、`/api/host/sync`、`/api/ticket_reply`、`/api/ticket_reply/sync`、`/api/exec_module_func`、`/api/agent-mcp/v1`、Telegram webhook、`/up`、`/storage/{path}`、前台 `{html}` 及 `logout`。实测：`/api/host/sync` 无签名 → `{"status":400,"msg":"签名验证失败"}`（`app/Support/HostSyncSignature.php` 校验 HMAC+时效+nonce）；`/api/ticket_reply` → `406 ID错误`（按 `ticket.token` + `hash_equals` 校验，`app/Http/Controllers/Api/HostController.php:296-330`）；`/api/exec_module_func` → `401 鉴权错误`（模块 `*_ApiAuth` + 禁用危险动作，`app/Http/Controllers/Api/HostController.php:379-401`）；`/api/agent-mcp/v1` → `401 {"error":"invalid_token"}`（Bearer 凭据 + 来源 + IP 白名单，`app/Http/Middleware/AuthenticateAgent.php`）；Telegram webhook 校验 `X-Telegram-Bot-Api-Secret-Token`（`app/Http/Controllers/Bots/BotWebhookController.php:19-21`）。
3. **admin 公共路径**：`app/Http/Middleware/AdminCheck.php:20-43` 放行的仅登录/二次验证/OAuth 登录/异步任务路径；`admin/agent/checktoken` 匿名实测 `{"status":400,"msg":"token错误"}`；`admin/async` 等 POST 回调需一次性缓存 token + `legacyAsyncPayloadSign` 签名（`app/Http/Controllers/Admin/PublicController.php:35-62,170-180`；token 为 `bin2hex(random_bytes(16))`，`app/Support/LegacyFunctions/Common/AsyncRequests.php:14-60`），不是裸开放。
4. **CSRF 与浏览器防护**：`bootstrap/app.php:60-64` 用自定义 `PreventBrowserRequestForgery`（校验 `Origin/Referer/Sec-Fetch-Site` 同源，`app/Http/Middleware/PreventBrowserRequestForgery.php:17-37`），并排除 `gateway/hpj_alipay_pay/index/notifyHandle`、`gateway/hpj_wechat_pay/index/notifyHandle`。实测无 CSRF 的 `POST /login` → 419；带 `Origin: http://evil.example` 的 `POST /admin/login` → 419 `Request origin mismatch.`。
5. **上传**：见 M4：登录校验、扩展名+MIME 双白名单、危险后缀（含 `.php.jpg`）拦截、Symfony 目标名 basename 处理；未发现匿名上传或路径穿越。
6. **Web 可见文件**：`curl` 测试 `/.env`、`/composer.json`、`/phpunit.xml`、`/README.md`、`/storage/backups/...sql`、`/public/upload/.htaccess` 均 404（nginx 规则或 web 根隔离）；`public/` 下不存在 `move.php`/`phpinfo*.php`（`find` 无结果）；`storage/{path}` 路由为 Laravel 本地签名文件服务，生产环境未签名访问 `/storage/foo` → 404（`ServeFile` 对 production 返回 404，`vendor/.../Filesystem/ServeFile.php:24-30`）；`/storage` 不能读取 `storage/backups` 的 SQL。
7. **git 凭据检查**：`git log --all --name-only` 中与 `.env` 相关的只有 `.env.example`；`.env` 未入库、无 `.env.bak`、无 `.sql` 备份入库（仅 `database/legacy/mysql-schema.sql`、`tests/docker/mysql57-init.sql` 两个 schema 文件）；`.gitignore` 排除 `.env`/`.env.backup`/`.env.production`/`storage/logs/*`。`.env.example` 中 `APP_KEY=`、`DB_PASSWORD=` 为空（仅占位）；`APP_KEY` 运行时为 `base64:` 值，`Crypt::encryptString/decryptString` 往返成功（`keylen` 计算结果为 0 是 `base64_decode` 对含 `base64:` 前缀的误算，加解密实际通过；不要据此判断 key 无效）。
8. **SQL 注入面（静态+局部运行验证）**：全部 `app/` 下 265 处 `whereRaw/selectRaw/orderByRaw/orderRaw/DB::raw/...` 均做了模式扫描，另做 4 行窗口扫描找出 26 处含变量的调用并逐一抽查：`InvoiceRefundAudit.php:85` 用 grammar `wrap`；`UpgradeQueryResults.php:15` 用 grammar `wrap` + 绑定；`GlobalSearch.php:64-74` 的 `$urlId` 固定为 `c.id`/`h.id` 等内部常量；`ThinkQuery/Results.php:83` 的 `$colName` 源自已通过 `Identifiers::column` 校验的字段；`HostUpstreamBinding.php:124` 用 `?` 占位；搜索排序 `order()` 在 `app/Support/ThinkQuery/QueryStructure.php:183-195` 仅接受 `[A-Za-z_][A-Za-z0-9_]*`（非法输入抛异常而不是拼 SQL）；`CreditInvoiceQueries.php:11-16`/`ClientBillingReader.php:55-63` 对 order/sort 做白名单；`AffiliateHistory.php:98-138` 的 order 进入 Think `order()` 校验。**未发现直接来自请求参数的字符串拼接 SQL**。`Admin/IndexController::searchfornameList`（`:301-325`）的 `$key` 先按 `$this->data[$table]` 白名单映射到内部字段名，再用于 `fieldRaw`，不是原始用户输入；建议后续改为参数化/字段枚举。
9. **会话与口令**：HTTPS 响应 `Set-Cookie` 含 `secure; httponly; samesite=lax`（`curl -k -D - https://127.0.0.1/login` 实测），`config/session.php:16-18` 的 `http_only=true`、`same_site=lax`；口令使用 bcrypt，旧 md5/`###` 验证成功后自动升级（`app/Support/PasswordHashes.php`）；客户端登录有 `ClientLoginAttempts`/`ClientLoginLimiter`，管理端有 `AdminLoginLimiter` + `AuthenticationPolicy` 默认策略（配对 5 次 / IP 30 次 / 300s，`app/Services/Security/AuthenticationPolicy.php:10-16`），`ad_login` 实际调用（`app/Http/Controllers/Admin/AdminLoginActions.php:223-293`）。未进行真实爆破测试。
10. **信任代理**：`bootstrap/app.php:57-59` 仅设置 `trustProxies(headers: ...)` 未指定代理；`config/trustedproxy.php` 从 `ZJMF_TRUSTED_PROXIES` 读取，该变量为空，因此 `TrustProxies` 不信任任何 `X-Forwarded-*`（`vendor/.../TrustProxies.php:101` 取 `config('trustedproxy.proxies')` 空数组），当前无法伪造客户端 IP 绕过 IP 限流；若未来前置 CDN/反代，必须补配白名单。
11. **未发现危险动态执行**：`grep -rn 'eval\|shell_exec\|system\|passthru\|popen\|proc_open'` 在 `app/` 仅命中 `PDO::exec('SET FOREIGN_KEY_CHECKS=...')`（`app/Services/Database/UpgradeSnapshot.php:135,141`）；`unserialize()` 5 处均带 `['allowed_classes' => false]`；`include/require` 路径来自本地上传/主题目录且受校验，未发现请求直接拼路径。无 `composer` 调试包（`grep` 仅 `filp/whoops` 作为框架可选依赖，无 `spatie/laravel-ignition`/`debugbar`/`telescope`/`horizon`）。

## 未验证 / 无法验证

- **认证后的越权/IDOR**：未取得管理员/客户会话，且禁止写库，未对各 admin/client/OpenAPI 的 `owner`、`uid`、`contact` 级权限做运行时越权测试；仅验证了中间件覆盖与 `AdminBaseController::checkAccess` 源码。该项标记“未验证”，不得视为通过。
- **支付/网关回调验签**：未配置真实支付网关、未触发真实回调；仅确认两个 notify 路径被 CSRF 例外放行，签名验证未实测。
- **异步任务/队列/机器人/邮件短信**：`admin/async*` 的一次性 token + 签名流程未做端到端执行（未触发写库或外呼）；Telegram webhook header 校验、`zjmf:cron`、队列 worker、短信/邮件供应商外呼均未执行。
- **上传测试套件**：`php -d memory_limit=1G artisan test --filter=UploadValidationBoundaryTest` 失败于 `Allowed memory size of 134217728 bytes exhausted`（加载 1598 条路由时 128M 限制；`-d` 未传入子进程），测试结果不可用；上传结论基于 HTTP 实测与源码，不代表该套件通过。
- **SQL 注入动态探测**：未进行时间/布尔盲注或自动化扫描；结论为静态扫描 + 15 处关键点抽查，不构成“全量无 SQLi”证明。
- **数据库现网数据**：未查询业务表内容（除只读接口返回的公开商品数据），无法确认存量 `api_password`、主机口令、供应商口令的加密状态/历史明文情况。
- **生产 FPM 与 CLI 差异**：已通过真实 405/非法插件 PHP 请求验证 `display_errors=On` 在 FPM 运行时生效；未登录 `admin/system/phpinfo` 被 405 拦截，无法读取 runtime phpinfo 的完整 `disable_functions`/`open_basedir` 列表（`.user.ini` 显示 `open_basedir` 为仓库+/tmp，但 CLI 无值）。
- **工作区状态**：审计开始时 `git status` 干净（HEAD 53e4f148）；审计过程中出现其他工作流的未提交修改（`app/Services/Database/BusinessDatabaseUpgrade.php` 等）与新增 `docs/release-audit-data-20261218.md`，非本任务产生；本报告未跟踪/未依赖那些改动，仅记录快照事实，建议合并前确认最终 diff。

## 复验建议（优先级）

1. 将 `APP_DEBUG` 改为 `false`，清配置缓存，重跑 B1 中的 405/404-JSON/419 请求直到不再出现 `vendor/`、`trace`、请求头/体回显；同时确认 500 仍只返回 `Server Error` + `trace_id`。
2. 拆分静态加密密钥并重加密存量凭据；`auth_token` 升级为安装期随机值；检查 `cmf_encrypt` 调用点。
3. nginx 禁止 `/plugins/**/test/`、`/plugins/**/vendor/**/test/` 及 `/upload/**.php` 执行；清理公开测试脚本；`display_errors=Off`。
4. CORS 改为同源/域名白名单并去掉凭据反射；补 `APP_URL`/HTTPS 跳转；收紧 `.env`、`storage/backups`、日志权限并配置日志轮转。
5. 补齐未验证项的测试：带会话越权用例、网关验签、异步 token、权限矩阵、DB 密文抽查；并在清缓存后复跑 `scripts/test-billing-fullstack.cjs --phase 3`。

---

（本报告仅新增本文件；未修改业务代码、测试、`.env`、数据库，未提交、未推送。）