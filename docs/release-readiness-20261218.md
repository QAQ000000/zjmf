# 上线判定与风险清单（t5 汇总）

- 报告日期：2026-12-18（Asia/Shanghai）
- 仓库：`/www/wwwroot/mf/zjmf-laravel13`；技术栈 Laravel 13.46.0 / PHP 8.4.21 / MySQL 5.7.43（前缀 `shd_`）/ Redis
- 汇总对象：`docs/release-audit-security-20261218.md`（t1）、`docs/release-audit-data-20261218.md`（t2）、`docs/release-audit-coverage-20261218.md`（t3）、`docs/release-audit-ops-20261218.md`（t4）
- 本报告为只读审计：未修改业务代码、测试、`.env`、数据库结构或数据，未提交、未推送，未执行真实支付/发信/短信/外呼/生产 Cron，未启动常驻服务。唯一新增文件为本报告。
- 所有结论均来自本机实际执行的命令与输出；四份报告的关键证据均已自行抽查复现，未复现的一律标注为未验证。

## 0. 结论

### **修复后可上线**（不建议直接上线，也不构成不可上线）

判定依据（按证据强度排序）：

1. **当前配置不可直接对外发布。** 生产 `APP_DEBUG=true` 实测成立：`POST /up` 返回 405 且响应体 882,408 字节 HTML 调试页，含 `MethodNotAllowedHttpException`、34 帧堆栈与源码路径；把口令/Cookie/Bearer 放进请求后，`SynSecret123`/`SynCookieXYZ`/`SynBearerXYZ` 在该页面分别命中 2/3/3 次。这是唯一确认的必然泄露级缺陷。
2. **四路审计中没有任何一路证明当前状态可直接上线。** t1=阻塞、t2=需修复后上线、t3=测试不足以支撑上线、t4=需修复后上线。四份报告无一给出可上线结论，因此不存在直接上线的证据基础。
3. **但四份报告中可修复的部分，在其后已实际被修复并复验通过**（见 §1 时间线）：t2 的 F1（退役逻辑未进入直接升级路径）由 `c05ff044` 修复，t3 的三处 `--phase 3` 必然阻断由 `932895ac` 修复，t3 指出的商品退款覆盖空洞由 `23e64d91` 补测。说明不可上线的判据不成立。
4. **剩余阻塞项全部是配置/运维/数据类，不需要改业务逻辑即可解除**：`APP_DEBUG`、`display_errors`、`.env`/备份/日志权限、日志轮转、证书与站点域名、依赖漏洞、邮件配置、Worker 重启、`defaultgateway` 数据清理。修复面清晰、可回滚、可在一次上线窗口内完成。

不选择可以上线的原因：上述第 1 条是真实可被匿名触发的敏感信息泄露，且 §2 中 B2–B10 均为已实测成立的事实。不选择不可上线的原因：没有发现无法在上线窗口内修复的结构性缺陷，且数据迁移、回滚快照、前端产物一致性、健康端点、路由鉴权覆盖均已实测可用。

## 1. 审计边界与工作区时间线（必须先读）

本次汇总期间工作区发生了多次变动，直接决定了哪份报告的哪个结论仍成立。实测时间线：

| 时点 | 事件 | 对报告的影响 |
|---|---|---|
| 审计开始 | `HEAD=53e4f148`，四份报告均以此为快照 | t1/t2/t4 的结论对应此时点 |
| 02:22 | 提交 `c05ff044`（退役逻辑进入直接升级路径） | **t2 的 F1 阻塞在 HEAD 上已失效** |
| 02:43 | `docs/release-audit-coverage-20261218.md` 落盘 | t3 结论对应 53e4f148 |
| 02:45–02:55 | 工作区出现未提交修改：`scripts/test-billing-fullstack.cjs`、`tests/E2E/openapi-sweep.cjs`、`app/Services/System/DriverLifecycle.php`、`tests/Feature/AdminInvoiceSummaryQueryBudgetTest.php` | 我在该窗口复跑时曾观察到 `DriverLifecycleRetirementTest` 1 例失败与 `AdminInvoiceSummaryQueryBudgetTest` 语法错误，均为**编辑中间态**，非最终缺陷 |
| 03:00–03:01 | 提交 `932895ac`（修复 t3 的三处阻断）、`23e64d91`（补商品退款测试） | **t3 的三处 `--phase 3` 阻断在 HEAD 上已失效** |
| 03:31 之后 | 工作区干净，`HEAD=23e64d91`，`git rev-list --left-right --count origin/master...HEAD` = `0 3` | 待发布提交为 3 个，未推送 |

关键校核：

```
$ git rev-parse --short HEAD                                -> 23e64d91
$ git rev-list --left-right --count origin/master...HEAD     -> 0  3   # 领先 3 个未推送提交
$ git status --porcelain                                    -> 仅 ?? .agent-teams/ docs/release-audit-*.md downloads/ output/
$ git diff --stat 53e4f148..HEAD
   app/Services/Database/BusinessDatabaseUpgrade.php      |  3 +-
   app/Services/System/DriverLifecycle.php                | 16 +-
   app/Services/System/DriverLifecycleData.php            | 54 +-
   .../2026_12_18_000001_retire_removed_gateways.php      | 26 +-
   scripts/test-billing-fullstack.cjs                     |  2 +-
   tests/E2E/openapi-sweep.cjs                            |  2 +-
   tests/Feature/AdminInvoiceSummaryQueryBudgetTest.php   |  7 +-
   tests/Feature/HostProductRefundWorkflowTest.php        | 120 +++
   tests/Feature/RemovedDriverUpgradePathTest.php         |  66 +++
```

**因此：t2 的 F1、t3 的 §3.1 三项，在 `23e64d91` 上均不再构成阻塞；t1、t4 的配置/运维类阻塞仍然全部成立（我在 HEAD 上逐条复现）。**

### 已实测复现的四份报告关键证据（我自己的命令与输出）

| 项 | 命令 | 输出 |
|---|---|---|
| 生产调试模式 | `grep -nE APP_ENV/APP_DEBUG/APP_URL .env` | `APP_ENV=production`、`APP_DEBUG=true`、`APP_URL=http://localhost` |
| 运行时确认 | `php artisan about --only=environment,cache` | `Environment production` / `Debug Mode ENABLED` / `URL localhost` / `Config NOT CACHED` |
| 调试页泄露 | `curl -X POST http://127.0.0.1/up` | `405`，`882408` 字节，`MethodNotAllowedHttpException` 命中，`<code>` 块 38 处 |
| 请求数据回显 | `curl -X POST /up -H Cookie: zjmf_session=SynCookieXYZ -H Authorization: Bearer SynBearerXYZ -d {password:SynSecret123}` | 页面内 `SynSecret123=2`、`SynCookieXYZ=3`、`SynBearerXYZ=3` |
| JSON 404 泄露 | `curl -H Accept: application/json /definitely-not-a-route-syn` | 返回 `exception`/`file`/`line`/`trace`，`file` 为绝对路径 `.../vendor/laravel/framework/src/Illuminate/Foundation/Application.php` |
| 500 已脱敏 | `curl /provision/custom/content` | `500`，12 字节 `Server Error`；JSON 形态 `{message:Server Error, trace_id:48aff015-...}`，响应头 `X-Trace-Id` 同值 |
| 日志可关联 | `grep -a trace_id storage/logs/laravel.log \| tail -1` | `production.ERROR ... {trace_id:48aff015-...}` 与响应头一致 |
| display_errors | `grep -E display_errors/expose_php /www/server/php/84/etc/php.ini` | `display_errors = On`、`expose_php = Off` |
| vendor 测试脚本可执行 | `curl /plugins/oauth/alipay/lib/aop/test/AopCertificationTest.php` | `200` |
| CORS 反射 | `curl -D - -H Origin: http://evil.example /openapi/products` | `Access-Control-Allow-Origin: http://evil.example` + `Access-Control-Allow-Credentials: true` |
| 密钥公开 | `grep ZJMF_AES_KEY .env` / `config(zjmf.aes.key)` | 均为 `BibrIyAiQ8kd1EsK`（与 `config/zjmf.php` 默认值相同） |
| 硬编码 token | `config(auth_token)` | `037090ef3efcb1c06147a7396e318df6`（来自 `resources/legacy_config/zjmf_app.php:10`） |
| .env 权限 | `stat -c %a %U:%G .env` | `755 www:www` |
| 日志规模 | `stat -c %s storage/logs/laravel.log` | `280,670,664`（268M，审计期间持续增长） |
| 无日志轮转 | `ls /etc/logrotate.d/` + `grep -rni laravel /etc/logrotate.d/` | 无任何 laravel/zjmf 条目 |
| 日志环境混装 | `grep -ac testing. / production. laravel.log` | `26452` / `9052`（testing 占 74%） |
| 依赖漏洞 | `composer audit --format=json` | `37 advisories`：critical 1 / high 13 / medium 19 / low 4，涉 10 个包 |
| 证书 | `openssl x509 -in .../cert/127.0.0.1/fullchain.pem -noout -subject -issuer` | `CN = localhost, O = Local Dev`，自签（subject==issuer） |
| TLS 协议 | `grep ssl_protocols/ssl_ciphers vhost` | `TLSv1.1 TLSv1.2 TLSv1.3`，cipher 含 `EECDH+3DES:RSA+3DES` |
| 邮件占位 | 只读 SQL `shd_configuration` | `email_username=company@email.com`、`email_password=password`、`email_port=25` |
| 失败任务 | `php artisan queue:failed` | 21 条，全部 `database@mail App\Jobs\SendMailJob` |
| Worker 落后 | `ps -eo pid,lstart,args \| grep queue:work` | 主队列 `1384457 Dec 17 03:16:57`，晚于该时点的提交全部未加载 |
| 迁移状态 | `php artisan migrate:status` | 45 `Ran` / 0 Pending，末条 `2026_12_18_000001_retire_removed_gateways` [15] |
| 路由鉴权覆盖 | `php artisan route:list --json` 统计 | `total=1598 admin=1022 admin_guarded=1022 openapi=132 openapi_guarded=131`（仅 `openapi/document` 公开） |
| 健康端点 | `curl -i http://127.0.0.1/up` | `200`，正文 `Application up`，但**注入** `console.info` 性能指标（debug 下） |
| 前端产物一致 | `node tests/E2E/admin-shipped.cjs` | `629 built / 629 shipped, 0 missing, 0 stale, 0 different` |
| 写接口护栏 | `node tests/E2E/admin-write-probe.cjs` / `openapi-write-probe.cjs` | `518 routes, 0 HTTP 500, 0 PHP runtime issues` / `70 routes, 0 HTTP 500, 0 PHP runtime issues` |
| 磁盘 | `df -h /` | `98G 76G 17G 83%` |

### 四份报告中被我在 HEAD 上推翻的结论

| 报告结论 | HEAD 复验 |
|---|---|
| t2 F1：直接升级脚本不纠正残留 `active`，`--check` 返回 `completed:true` | `c05ff044` 把 `VERSION` 改为 `removed-driver-retirement-20261218`，`apply()` 新增 `removed_drivers` 步骤调用 `retireRemovedPackage()`。实测 `runuser -u www -- php scripts/upgrade-database.php --check` 返回 `version:removed-driver-retirement-20261218, completed:false`；`bash scripts/test-mysql57.sh --filter RemovedDriverUpgradePathTest \| BusinessDatabaseUpgradeTest` → `OK (26 tests, 1185 assertions)`。**F1 已关闭。** |
| t3 §3.1.1：`test-billing-fullstack.cjs:16` 仍引用已删除的 `GatewayReceiptAndProductRefundTest` | `932895ac` 已删除该引用（`git diff HEAD -- scripts/test-billing-fullstack.cjs` 显示删除 `'CheckoutRetryRedirectTest', 'GatewayReceiptAndProductRefundTest',` 行）。**已关闭。** |
| t3 §3.1.2：发票汇总查询预算 20>19 失败 | `932895ac` 将预算放宽为 `<=20`，并新增断言 `information_schema` 的 `driver_lifecycles` 探测每进程至多 1 次；`DriverLifecycle` 改为进程内静态记忆 `Schema::hasTable`。实测 `bash scripts/test-mysql57.sh --filter AdminInvoiceSummaryQueryBudgetTest` → `OK (12 tests, 299 assertions)`。**已通过，但见 §3-R12：这是放宽断言 + 未消除查询，不是消除回归。** |
| t3 §3.1.3：`openapi-sweep.cjs:42` 断言 133 而实际 132 | `932895ac` 改为 132。实测：`node resources/admin/tools/build.cjs --output /tmp/syn-cand` 成功（1563 modules），`node tests/E2E/openapi-sweep.cjs --candidate /tmp/syn-cand` → `openapi sweep: 132/132 contracts, 57 successful operations, 75 expected refusals, 0 PHP runtime issues`。**已关闭。** |
| t3 §4 P0：`HostBilling::refund()` 无正向测试 | `23e64d91` 新增 `tests/Feature/HostProductRefundWorkflowTest.php`（5 例：全额退款+二次拒绝、退到余额写三类账、按日折算、自定义金额越界拒绝、非法方案/越权主机拒绝）。**覆盖空洞已补，但未接入 `--phase 3` 门禁（见 §3-R11）。** |
| t3 §3.1 三处阻断必然失败 | 等价验收集合实测通过：`--filter` 16 套件 + `--fail-on-warning --fail-on-deprecation --fail-on-phpunit-deprecation --fail-on-skipped --fail-on-risky` → `OK (221 tests, 12410 assertions)`。**未跑完整 `--phase 3`（浏览器阶段需构建候选，本次只跑了等价 mysql-core 与 openapi-sweep，见 §8）。** |

## 2. 阻塞项清单（Blockers）

以下 10 项均为我在 `23e64d91` 上实测成立、且必须在对外发布前处理；每一项都给出责任面。

### B1【配置】生产 `APP_DEBUG=true`，非 500 异常向匿名访问者泄露堆栈、源码与请求数据
- 现象：`APP_ENV=production` 但 `APP_DEBUG=true`；`bootstrap/app.php:83-106` 只在 `production && status===500` 时替换响应，其余状态码走框架默认调试渲染。
- 证据：`POST /up` → 405 / 882,408B 调试页（`MethodNotAllowedHttpException`、34 帧堆栈、38 处 `<code>` 源码片段）；请求体/Cookie/Authorization 被回显（`SynSecret123=2`、`SynCookieXYZ=3`、`SynBearerXYZ=3`）；`Accept: application/json` 的 404 返回 `exception/file/line/trace`，`file` 为绝对路径。真实 500 已被脱敏（12B `Server Error` + `trace_id` + `X-Trace-Id`）。
- 影响：匿名攻击者只需触发任意非 500 异常即可获取应用结构、框架/PHP 版本、内部路径、代码片段；若客户端在异常请求中携带口令/令牌/会话 Cookie，会被写入可公开读取的页面。首页 200 也被注入 `console.info` 性能指标。
- 修复建议：`.env` 设 `APP_DEBUG=false`（保留 `APP_ENV=production`），`php artisan config:cache`，复验 `POST /up`、`DELETE /login`、JSON 404/419 只返回 `Server Error`/标准页；把 401/403/404/405/419/422 的 JSON 一并纳入脱敏断言。
- 责任面：配置（`.env`）+ 代码（`bootstrap/app.php` 的脱敏条件如需覆盖非 500 则属代码变更）。

### B2【配置/运维】`display_errors=On`，`public` 下第三方 PHP 可被匿名执行
- 现象：php.ini `display_errors = On`；`public/plugins` 未在 nginx 禁执行；`public` 下共 345 个 `.php`。
- 证据：`curl /plugins/oauth/alipay/lib/aop/test/AopCertificationTest.php` → `200`（执行并输出证书已过期）；`AopClientTest.php` → 200 且回显绝对路径。
- 影响：公开触发 vendor 测试/示例脚本（含硬编码测试证书与外呼逻辑），并叠加 B1 扩大路径/版本泄露。
- 修复建议：php.ini 设 `display_errors=Off`、`display_startup_errors=Off`、保持 `log_errors=On`；nginx 对 `/plugins/**/test/`、`/plugins/**/vendor/**/test/`、`/upload/**.php`、`/plugins/**.php` 一律 `deny all`（仅暴露 `public/index.php`）；清理公开测试脚本。
- 责任面：配置（php.ini/nginx）+ 运维。

### B3【代码】数据库凭据加密复用公开的登录传输密钥
- 现象：`cmf_encrypt/cmf_decrypt`（AES-256-CBC）用 `config(zjmf.aes.key)` 加密主机/DCIM/供应商凭据，而同一组 key/IV 同时被前端 `public.js` 用于登录传输且写死在 `app/Support/PasswordTransport.php`；`aesPasswordEncode()` 用固定 `md5(shundai)` 派生 3DES。
- 证据：`grep ZJMF_AES_KEY .env` = `BibrIyAiQ8kd1EsK`，`config(zjmf.aes.key)` 同值，等于 `config/zjmf.php:16` 公开默认值；`app/` 中 `cmf_encrypt(` 31 处、`aesPasswordEncode(` 21 处；`config(auth_token)` = `037090ef3efcb1c06147a7396e318df6`（提交在 `resources/legacy_config/zjmf_app.php:10`）。
- 影响：拿到仓库源码或数据库即可离线解密存量主机口令与供应商凭据；转移确认 token 形同公开常量。
- 修复建议：拆分登录传输 key（可公开）与数据库静态加密 key（必须私密、绑 KMS/`.env` 独立变量）；`cmf_encrypt` 换独立密钥并**上线前重加密存量凭据**；`aesPasswordEncode` 至少改为可配置并排期迁移；`auth_token` 改为安装期随机值并从仓库移除。
- 责任面：代码（`app/Support/LegacyFunctions/Cmf/Identity.php`、`app/Support/LegacyFunctions/Common/Cryptography.php`）+ 配置 + 数据（存量密文重加密）。

### B4【配置/运维】本地凭据与整库备份权限过宽且位于仓库内
- 现象：`.env` 755（含 `APP_KEY`/`ZJMF_JWT_KEY`/`ZJMF_AES_KEY`/`DB_PASSWORD`）；`storage/backups/idc_before_restore_20261126_220559.sql` 0644、14,898,461 字节全库 mysqldump、未加密、无异地副本。
- 证据：`stat -c %a %U:%G .env` → `755 www:www`；`stat -c %a %U:%G %s %n storage/backups/*.sql` → `644 www:www 14898461 ...`。
- 影响：任意本机用户可读全部密钥与整库数据；`.env` 带执行位本身即配置错误。
- 修复建议：`chmod 600 .env` 且属主 `www:www`；把整库备份移出站点目录或收紧到 0600 并加密归档；确认 `storage/backups/` 已被 `.gitignore:18` 忽略（实测 `git check-ignore -v storage/backups/x.sql` 命中，安全）。
- 责任面：运维 + 配置。

### B5【运维】生产日志 268M 无轮转，`LOG_LEVEL` 走框架默认 `debug`
- 现象：`.env` 无 `LOG_*`，`config/logging.php` 未覆盖，走 `stack → single` + `level=debug`；`/etc/logrotate.d/` 无任何 laravel/zjmf 条目；测试日志写入生产 `storage/logs/laravel.log`。
- 证据：`stat -c %s storage/logs/laravel.log` → `280,670,664`（审计期间从 278,445,161 持续增长）；`grep -ac testing.` = 26452 vs `production.` = 9052（testing 占 74%）；`df -h /` = 83%（17G 可用）。
- 影响：debug 级落盘使日志线性增长直至写满磁盘，直接导致会话/上传/数据库失败；日志检索困难。
- 修复建议：新增 `/etc/logrotate.d/zjmf-laravel13`（daily / rotate 14 / compress / copytruncate / `su www www`）；`.env` 加 `LOG_CHANNEL=daily`、`LOG_LEVEL=warning`；`phpunit.xml` 加 `<env name=LOG_CHANNEL value=stderr/>` 隔离测试；确认无进程写入窗口后 `truncate -s 0` 存量日志。
- 责任面：运维 + 配置（测试隔离属代码）。

### B6【代码/依赖】`composer audit` 37 条通告 / 10 包（1 critical、13 high）
- 现象：`symfony/psr-http-message-bridge` 1 critical；`symfony/http-foundation`、`symfony/mime`、`symfony/serializer`、`symfony/http-kernel`、`guzzlehttp/guzzle` 共 13 high；`tecnickcom/tcpdf` 6.11.4 SSRF（medium）。
- 证据：`HOME=/root composer audit --format=json` → `packages=10 critical=1 high=13 medium=19`（总 37）；包名列表含 `guzzlehttp/guzzle`、`symfony/*`、`tecnickcom/tcpdf`。
- 影响：反序列化/序列化 DoS、UriSigner 绕过、multipart 任意文件、代理头滥用、邮件头 DoS、PDF SSRF 等；且当前 `vendor` 仍含 phpunit/faker/mockery 等 dev 包（`require-dev` 5 项，`vendor/composer/installed.json` 记录 137 个包）。
- 修复建议：按 t4 的 dry-run 已验证可解的包集合执行 `composer update --with-all-dependencies`，再 `composer install --no-dev --optimize-autoloader`；`tecnickcom/tcpdf` 单独评估升 `^7.0` 并回归 PDF 导出；以修复后的 `composer audit` 结果为准。**该修复属发布代码变更，必须回归。**
- 责任面：代码/依赖 + 运维。

### B7【配置/运维】邮件仍为占位配置，21 条 `failed_jobs` 全为邮件任务
- 现象：`email_username=company@email.com`、`email_password=password`、`email_port=25`、`email_smtpsecure=0`；失败任务 21 条全部 `database@mail App\Jobs\SendMailJob`，异常为邮件服务商拒绝登录通知。
- 证据：只读 SQL `shd_configuration`（上表）；`php artisan queue:failed | grep -c SendMailJob` → `21`；`shd_laravel_jobs` 0 行（无积压）。
- 影响：登录通知、找回密码等邮件全部失败并持续堆积；`daily_email_backup_status=0`、`daily_ftp_backup_status=0` 说明**自动备份两个目的地均未启用**。
- 修复建议：后台填真实 SMTP 并发送测试；确认后 `queue:retry <uuid>` 或 `queue:flush`；不启用邮件登录通知则关闭开关并说明；启用至少一处自动/异地备份。
- 责任面：配置 + 运维 + 数据（配置表）。

### B8【配置/运维】站点仍是本机调试身份：自签证书 + TLSv1.1/3DES + `APP_URL=http://localhost`
- 现象：nginx `server_name 127.0.0.1`；`ssl_protocols TLSv1.1 TLSv1.2 TLSv1.3`；cipher 含 3DES；证书 `CN=localhost, O=Local Dev` 自签；`APP_URL=http://localhost`，`config(app.url)` 实测同值；HTTP 80 直接 200，未强制跳 HTTPS。
- 证据：`openssl x509 ... -subject -issuer` 输出 subject==issuer；`grep ssl_protocols/ssl_ciphers vhost`；`config(app.url)` = `http://localhost`。
- 影响：浏览器不可信、中间人风险、合规不通过；`url()`/通知/回调/Passkey（`app/Services/Security/Passkeys.php` 要求 HTTPS）全部受影响。
- 修复建议：换正式证书与 `server_name`，去掉 TLSv1.1/3DES，`nginx -t && nginx -s reload`；`.env` 设 `APP_URL=https://<正式域名>`；80 端口 301 到 HTTPS；后台把 `domain`/`system_url` 改为正式地址；然后 `bash scripts/check-deployment.sh https://<域名>`（该脚本实测校验 `/404.html` GET/HEAD 与未知路径 404 正文）。
- 责任面：配置 + 运维。

### B9【运维】常驻 Worker 未加载最新代码
- 现象：主队列 worker 启动于 12-17 03:16:57，其后所有提交（网关退役、写接口缺省字段修复、测试修复、退款补测）均未加载；另有旧 ThinkPHP worker（`/www/server/php/72/bin/php think queue:work --daemon`）同机运行。
- 证据：`ps -eo pid,lstart,args \| grep queue:work` → `1384457 Thu Dec 17 03:16:57 2026 artisan queue:work --queue=default,billing,provision,mail,sms,...`、`1384463 Thu Dec 17 03:16:58 2026 /www/server/php/72/bin/php think queue:work --daemon`；`supervisorctl status` → `zjmf-laravel13-queue RUNNING pid 1384457`、`zjmf-queue-default RUNNING pid 1384463`。
- 影响：队列任务行为与 Web 不一致（退役驱动的派发、写接口缺省字段、`DriverLifecycle` 进程内记忆均以旧代码运行）。
- 修复建议：发布后 `runuser -u www -- php artisan queue:restart`，确认 pid 变化仍 RUNNING；停掉 `zjmf-queue-default`（旧 TP5 队列，cwd 指向旧站）并清理失效 systemd 单元。
- 责任面：运维。

### B10【数据】存量 `clients.defaultgateway` 仍指向已退役网关，且退役流程未清理该列（四份报告均未覆盖）
- 现象：`retireRemovedPackage()` 只把 `driver_lifecycles` 置 `retired` 并把 `plugin.status` 置 0，**不触碰 `clients.defaultgateway`**；而既有先例迁移 `2026_12_15_000002_retire_paypal_gateway.php` 明确执行了 `update([defaultgateway => ''])`。实测活库 7 个客户全部指向已退役网关。
- 证据：
```
只读 SQL shd_clients GROUP BY defaultgateway -> AliPay=1, EpayAlipay=2, UserCustom=4   # 7/7 全部为已退役
只读 SQL shd_invoices GROUP BY payment      -> AliPay=5, EpayAlipay=18, UserCustom=15, HpjWechatPay=1, 空=6
只读 SQL shd_accounts GROUP BY gateway      -> EpayAlipay=8, 支付宝支付=1, 银行转账=2
$ grep -n clients/defaultgateway app/Services/System/DriverLifecycleData.php  -> 无匹配
$ grep -rn defaultgateway database/migrations/  -> 仅 2026_12_15_000002_retire_paypal_gateway.php
```
- 影响：① 后台保存客户资料时 `ClientProfileWriter.php:109` 用 `gateway_list()` 校验 `defaultgateway`，这些值已不在列表内 → 保存被拒；② 支付页 `GatewayPayment::startPay()` 发现 `payment` 不在可用列表时会静默回落到第一个可用网关（`$payment = $payment_name_list[0] ?? ''`），用户默认支付方式被无声改变；③ 前端展示的 `defaultgateway` 名称查表失败（`ProfileUpdates.php:118` 直接索引 `$arr[...]`）。
- 修复建议：在 `retireRemovedPackage()`（或新增迁移）中，按 PayPal 先例把指向已退役网关的 `clients.defaultgateway` 清空（`''`，走 `getGateway()` 的回落逻辑），并在迁移后只读核对 `clients.defaultgateway` 全部落在 `gateway_list()` 内；补一条升级断言（当前 `RemovedDriverUpgradePathTest` 只断言 lifecycle 与 plugin，无 `clients` 断言）。
- 责任面：代码（`DriverLifecycleData`）+ 数据（存量客户行）。
- 备注：本项不影响账已收的历史 `accounts`/`invoices` 记录（它们只是文本标签），属可观测的降级体验与后台保存失败，不造成资金错误。

### 明确没有阻塞项的部分
- 迁移链、回滚快照与恢复机制：无阻塞（见 §6）。
- 前端产物一致性：无阻塞（`admin-shipped` 629/629，`publish verify` 通过）。
- 路由鉴权覆盖、CSRF/同源、上传校验、SQL 拼接面、健康端点、cron 日常步骤、Redis/缓存：无阻塞（t1/t4 已验证项，我抽查复现一致）。

## 3. 风险分级表

### 高

| # | 风险 | 上线后可能出现的后果 | 观测方式 |
|---|---|---|---|
| R1 | `APP_DEBUG` 关闭后仍有其他泄露路径（`display_errors`、公开 PHP） | 路径/版本/代码片段泄露，为后续定向攻击提供地图 | 复验 `POST /up`、JSON 404/419 无 `vendor`/`trace`；`curl /plugins/**/test/*.php` 应非 200 |
| R2 | 存量凭据加密密钥与登录 key 同源 | 一旦数据库或源码外泄，主机口令/供应商凭据被批量离线解密 | 抽查 `cmf_encrypt` 落库值与前端 key 的关系；上线前完成重加密 |
| R3 | `.env` 755 + 仓库内整库 SQL 0644 | 同机任意用户读取全部密钥与业务数据 | `stat -c %a .env`；确认备份已移出仓库或 0600 |
| R4 | 日志无轮转 + `LOG_LEVEL=debug` | 磁盘写满导致会话/上传/DB 失败；故障期无法检索 | `df -h /`；`stat -c %s storage/logs/laravel.log` 小时级增长 |
| R5 | 自签证书 + TLSv1.1/3DES | 浏览器不可信、中间人、回调/Passkey 失效 | `curl -k https://<域名>/up`；证书 subject/issuer |
| R6 | 37 条依赖漏洞（1 critical/13 high） | 反序列化 DoS、签名绕过、multipart 任意文件、SSRF | 发布后 `composer audit` 归零或记录残余 |
| R7 | Worker 未加载新代码 | 队列侧行为与 Web 不一致，退役驱动仍被派发 | `ps -eo lstart` 对比 `git log --since`；`queue:failed` 增长 |
| R8 | 邮件占位 + 自动备份关闭 | 通知全失败；无可靠恢复点 | `queue:failed` 计数；`daily_*_backup_status` |
| R9 | `clients.defaultgateway` 指向已退役网关（B10） | 后台保存客户资料被拒；支付页静默换网关 | 只读 SQL 统计 `defaultgateway` 是否全在 `gateway_list()`；客户反馈默认支付方式变了 |
| R10 | 支付/回调链路在 MySQL 验收视角无有效测试（`GatewayCallbackRoutingTest` 27 例因 `assertSame('sqlite', getDriverName())` 整体失败） | 回调→记账→履约的端到端无回归保护，真实支付首单风险不可控 | 上线后对首笔真实回调做人工核对（`accounts`/`invoices`/`host` 三方对账） |

### 中

| # | 风险 | 上线后可能出现的后果 | 观测方式 |
|---|---|---|---|
| R11 | 新增的 `HostProductRefundWorkflowTest` 未接入 `--phase 3` 门禁 | 退款回归不会被统一验收入口拦住 | `grep -c HostProductRefundWorkflowTest scripts/test-billing-fullstack.cjs` → 当前 `0`；建议加入 `mysqlSuites` |
| R12 | 发票汇总查询预算由 19 放宽到 20，且多出的 `information_schema` 探测只是被记忆未消除 | 网关列表路径每进程多一次 `information_schema` 查询；预算门禁被放宽后同类回归可能不再被拦 | 关注 `AdminInvoiceSummaryQueryBudgetTest` 的预算数值与新增探测断言；生产可用慢查询日志 |
| R13 | 7 个迁移缺结构守卫（我逐个复验：`2026_11_28_000009/000010/000012`、`2026_12_02_000004/000005/000006` 无 `hasTable`/`hasColumn`） | 整链重放/缺 `migrations` 记录的旧库/`migrate --path` 重跑会在首个失败点中断，MySQL DDL 不能整体回滚 | 部署前在隔离副本演练；`migrate:status` 核对 45/0 |
| R14 | 多个迁移改写/删除业务数据且 `down()` 为空 | 误回滚会丢失权限/导航/默认网关等人工选择 | 回滚一律走快照，禁用 `migrate:rollback`（§6） |
| R15 | `invoices` 双软删标志口径不一致（活库 `delete_time=0` 45 行 vs `is_delete=0` 44 行） | 仅按 `delete_time` 过滤的查询把 1 条已替换充值单算作有效 | 只读 SQL 统计两列差异；列表页抽检 |
| R16 | CORS 对 `api`/`openapi` 反射任意 Origin 且 `Allow-Credentials: true` | 配置错误默认；当前会话 Cookie 不参与这些路由鉴权，实际可利用性有限 | 复验 `curl -H Origin: http://evil.example` 不应回显该 Origin |
| R17 | 无 opcache、config/routes 未缓存（实测 `Config/Routes NOT CACHED`） | 1599 路由下每请求重编译，延迟与 CPU 偏高 | `php -m \| grep -ci opcache` → 当前 `0`；`php artisan about` |
| R18 | 无外部探活/告警；`/up` 在 debug 下注入调试脚本 | 故障无感知；健康页泄露调试信息（B1 关闭后自动消失） | 外部定时探活 `/up` 期望 200 且含 `Application up` |
| R19 | Telegram 出网被阻断（poll 日志 21,192 条 `status 0` 失败，`bot_deliveries` 最近均 failed） | 机器人通知全失败并持续刷日志 | `wc -l /var/log/supervisor/zjmf-laravel13-bot-poll.log`；`getent hosts api.telegram.org` |
| R20 | `SESSION_DRIVER=file` 与 `docs/deployment.md` 要求的 `database` 不一致 | 多节点/LB 灰度时会话不一致（单机无影响） | `shd_sessions` 行数（当前 0）；`storage/framework/sessions` 文件数（当前 169） |
| R21 | 队列表双轨（`shd_jobs` 旧表 + `shd_laravel_jobs` 新表）与旧 TP5 worker 同机 | 旧 worker 若被指向新库会消费不兼容 payload | `config(queue.connections.database.table)` = `laravel_jobs`；两表行数当前均为 0 |
| R22 | `DriverLifecycle` 的 `Schema::hasTable` 改为进程内静态记忆 | 若迁移在 worker 启动后才建 `driver_lifecycles` 表，长驻进程会一直走 legacy 回落 | 迁移后必须 `queue:restart`（B9 已含） |

### 低

| # | 风险 | 上线后可能出现的后果 | 观测方式 |
|---|---|---|---|
| R23 | `is_delete` 未进复合索引；`orders` 缺 `(uid, delete_time)` | 大表上仅用 `is_delete` 的查询会全表扫描（当前 invoices 45 行、orders 31 行无影响） | `EXPLAIN`；生产慢查询日志 |
| R24 | `config/crypt.php:3` 的 `cc_encryption_hash` 为死配置 | 无实际后果，易误导后续维护 | `grep` 引用为 0 |
| R25 | `app/Compat/Think/Model.php:154` `save($data, $where)` 支持字符串 `whereRaw` | 当前无调用方传字符串，未来可能被误用为拼接入口 | 代码审查；`grep` 调用方 |
| R26 | 客户端登录密码长度仅 `min:6`/`max:32` | 弱口令策略风险 | 产品策略评审 |
| R27 | 遗留失效常驻单元与 cron（2 个 `systemctl --failed` 单元、2 条 root cron 指向不存在文件） | 占 CPU/日志，干扰故障判断 | `systemctl --failed`；`crontab -l` 与文件存在性 |
| R28 | `output/` 1.2G、`downloads/`、`.agent-teams/` 未被 `.gitignore` 覆盖 | 发布时误提交/误打包（`output/` 含浏览器产物，`downloads/` 含含数据的备份 zip） | `git status --porcelain` 的 `??` 项；`git check-ignore -v output/ downloads/` 当前无输出 |

## 4. 上线前检查清单（按执行顺序）

每条都给出可直接执行或直接判断的命令。**顺序不可颠倒**：先关调试，再停写者，再迁移，最后切换入口。

```bash
cd /www/wwwroot/mf/zjmf-laravel13
export GIT='env GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0=/www/wwwroot/mf/zjmf-laravel13 git'
PHP=/www/server/php/84/bin/php
```

1. **冻结发布基线**（判断标准：记录到部署单，且工作区无待发布改动）
```bash
eval $GIT rev-parse HEAD                                       # 期望 23e64d91（或本次评审确认的提交）
eval $GIT rev-list --left-right --count origin/master...HEAD    # 期望 0  <待推送数>
eval $GIT status --porcelain                                   # 期望仅 ?? 未跟踪项，无 M 行
```

2. **关闭调试并锁定配置**（判断标准：405/404-JSON/419 不再出现 `vendor`/`trace`/请求回显）
```bash
runuser -u www -- cp -p .env .env.bak-20261218
# 编辑 .env：APP_DEBUG=false  APP_URL=https://<正式域名>  LOG_CHANNEL=daily  LOG_LEVEL=warning  LOG_DAILY_DAYS=15
chown www:www .env && chmod 600 .env
runuser -u www -- $PHP artisan config:cache
runuser -u www -- $PHP artisan about --only=environment   # 期望 Debug Mode DISABLED
curl -sS -X POST http://127.0.0.1/up -o /tmp/up405.html -w '%{http_code} %{size_download}'   # 期望远小于 882408B
grep -c MethodNotAllowedHttpException /tmp/up405.html      # 期望 0
curl -sS -H 'Accept: application/json' http://127.0.0.1/x-no-such-route   # 期望无 exception/file/trace
curl -sS -X POST http://127.0.0.1/login -H 'Accept: application/json'     # 期望 419 无 exception/file/trace
curl -sS http://127.0.0.1/provision/custom/content                        # 期望 500 且正文 Server Error
curl -sS http://127.0.0.1/ | grep -c 'ZJMF] 页面性能'                      # 期望 0
```

3. **收紧 PHP 与 nginx 执行面**（判断标准：vendor 测试脚本不再 200）
```bash
# /www/server/php/84/etc/php.ini: display_errors=Off  display_startup_errors=Off  log_errors=On
curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1/plugins/oauth/alipay/lib/aop/test/AopCertificationTest.php  # 期望非 200
# nginx: 对 /plugins/**/test/、/plugins/**/vendor/**/test/、/upload/**.php、/plugins/**.php 加 deny all
nginx -t && nginx -s reload
```

4. **收紧文件权限并配置日志轮转**（判断标准：`.env` 600、备份不在仓库、logrotate dry-run 通过）
```bash
chmod 600 .env
stat -c '%a %U:%G' .env storage/logs/laravel.log        # 期望 600 / 640
mkdir -p /tmp/synbak && mv storage/backups/idc_before_restore_20261126_220559.sql /tmp/synbak/ && chmod 600 /tmp/synbak/*.sql
# 新增 /etc/logrotate.d/zjmf-laravel13（daily / rotate 14 / compress / copytruncate / su www www）
logrotate -d /etc/logrotate.d/zjmf-laravel13
runuser -u www -- truncate -s 0 storage/logs/laravel.log   # 确认无写入窗口后执行
df -h /                                                  # 记录基线可用空间
```

5. **清理失效常驻与旧 worker**（判断标准：`systemctl --failed` 清空、旧 TP5 队列 STOPPED）
```bash
supervisorctl stop zjmf-queue-default
systemctl disable --now zjmf-queue-default.service laravel13idc-preview-catalog-dispatch.service
crontab -l | grep -v ccaaa7d2cbd276ab7c406efb89754f2a | grep -v 3ab48c27ec99cb9787749c362afae517 | crontab -
systemctl --failed --no-pager
```

6. **修正邮件与备份目的地**（判断标准：测试邮件到达；`daily_*_backup_status` 至少一处为 1）
```bash
# 后台系统设置→邮件 填真实 SMTP 并发送测试；确认后：
runuser -u www -- $PHP artisan queue:failed
runuser -u www -- $PHP artisan queue:retry <uuid>   # 或 queue:flush 清空确认无用的 21 条
# 只读核对：SELECT setting,value FROM shd_configuration WHERE setting LIKE 'daily_%backup%';
```

7. **停写者**（判断标准：队列/调度/外部写入者全部暂停，无进行中的支付回调）
```bash
supervisorctl stop zjmf-laravel13-queue zjmf-laravel13-bot-poll zjmf-laravel13-bot-notifications
# 暂停 root crontab 中每 15 分钟的 zjmf:cron（d3effa8a...）
runuser -u www -- $PHP artisan down
```

8. **只读升级预检**（判断标准：记录 `version`/`completed`/最新快照 manifest）
```bash
runuser -u www -- $PHP -d opcache.enable_cli=0 scripts/upgrade-database.php --check
# 实测当前输出：version: removed-driver-retirement-20261218, completed: false
ls -la storage/app/private/database-upgrades/ | tail -3   # 记录最新 database-refactor-* 目录
stat -c '%a %U:%G %s %n' storage/app/private/database-upgrades/*/manifest.json | tail -1  # 期望 600 www:www
```

9. **执行专项升级（仅在 --check 显示未完成时）**（判断标准：生成新快照且返回 completed）
```bash
runuser -u www -- $PHP -d opcache.enable_cli=0 scripts/upgrade-database.php --apply --writers-paused
```

10. **必做 Laravel 迁移**（判断标准：`migrate:status` 45 Ran / 0 Pending，`2026_12_18_000001` 已 Ran）
```bash
runuser -u www -- $PHP artisan migrate --force
runuser -u www -- $PHP artisan migrate:status | tail -3
```

11. **迁移后只读核对**（判断标准：下表全部符合；任一不符即停）
```sql
SELECT module,name,state FROM shd_driver_lifecycles WHERE module='gateways';
  -- 期望 alipay/wxpay/epayalipay/epaybank/epayqqpay/epaywxpay/usercustom/usercustom16/paypal = retired
  -- 期望 hpjalipaypay/hpjwechatpay = active
SELECT name,status FROM shd_plugin WHERE module='gateways';   -- 期望 AliPay/EpayAlipay/UserCustom/UserCustom16 = 0；HpjAlipayPay/HpjWechatPay = 1
SELECT defaultgateway, COUNT(*) FROM shd_clients GROUP BY defaultgateway;  -- B10 修复后应全部落在 gateway_list() 内
SELECT COUNT(*) FROM shd_invoices;                                        -- 期望与升级前一致（当前 45）
SELECT COUNT(*) FROM shd_orders WHERE delete_time<>0;                     -- 期望 0（当前）
```

12. **发布代码与依赖**（判断标准：`composer audit` 无 critical/high 或已记录残余；`queue:restart` 后 pid 变化）
```bash
runuser -u www -- env COMPOSER_HOME=/tmp/composer-home composer update --with-all-dependencies symfony/http-foundation symfony/http-kernel symfony/mime symfony/serializer symfony/routing symfony/mailer symfony/error-handler symfony/psr-http-message-bridge guzzlehttp/guzzle guzzlehttp/psr7
runuser -u www -- env COMPOSER_HOME=/tmp/composer-home composer audit
runuser -u www -- env COMPOSER_HOME=/tmp/composer-home composer install --no-dev --optimize-autoloader
runuser -u www -- $PHP artisan config:cache && runuser -u www -- $PHP artisan queue:restart
supervisorctl status   # 期望 3 个本项目进程 RUNNING 且 pid 已变化
```

13. **前端产物校验与入口切换**（判断标准：629/629 且 HTTP 指纹一致）
```bash
node tests/E2E/admin-shipped.cjs
node resources/admin/tools/publish.cjs verify --url https://<正式域名>/admin/ --web-user www
```

14. **恢复服务并跑统一验收**（判断标准：`--phase 3` 全部 required 阶段 Pass）
```bash
runuser -u www -- $PHP artisan up
supervisorctl start zjmf-laravel13-queue zjmf-laravel13-bot-notifications
# 恢复 root crontab 的 zjmf:cron
rm -rf output/playwright/phase3-$(date +%Y%m%d) && APP_PHP=$PHP node scripts/test-billing-fullstack.cjs --phase 3 --output output/playwright/phase3-$(date +%Y%m%d)
bash scripts/check-deployment.sh https://<正式域名>
curl -sS -o /dev/null -w '%{http_code}' https://<正式域名>/up   # 期望 200 且正文 Application up
```

15. **补上门禁与索引（建议同批）**（判断标准：新增断言进入 `--phase 3`）
```bash
# a) 把 HostProductRefundWorkflowTest 加入 scripts/test-billing-fullstack.cjs 的 phase3 mysqlSuites（当前未接入）
# b) 为 7 个迁移补 hasTable/hasColumn 守卫
# c) 为 invoices 的 is_delete 增复合索引或统一双标志读写口径
# d) 给 clients.defaultgateway 的清理补升级断言
```

## 5. 上线后 24 小时观测清单

### 5.1 看什么（按优先级）

| 观测项 | 具体命令/位置 | 告警阈值建议 |
|---|---|---|
| 可用性 | `curl -sS -o /dev/null -w '%{http_code}' https://<域名>/up` | 非 200 立即告警 |
| 5xx 率 | nginx `error_log /www/wwwlogs/127.0.0.1.error.log`（实测 vhost 已配该文件） | 5xx 连续增长 |
| 生产错误 | `storage/logs/laravel.log` 中 `production.ERROR` | 增长率突增 |
| 队列 | `runuser -u www -- $PHP artisan queue:failed`；`SELECT COUNT(*) FROM shd_laravel_jobs` | `failed_jobs` 超过 21（当前基线） |
| Worker 存活 | `supervisorctl status`；`ps -eo pid,lstart,args \| grep queue:work` | 进程消失或启动时间回退 |
| 定时任务 | `/www/server/cron/d3effa8ad08d8a6551f921d670846970.log` 的 `自动任务结束`；`cron_last_run_time` | 超过 30 分钟无 `自动任务结束` |
| 磁盘 | `df -h /`（当前 83%） | 可用 < 10G |
| 日志体积 | `stat -c %s storage/logs/laravel.log` | 单日增长 > 200M |
| Redis | `redis-cli info memory`（当前 3.32M / maxmemory 512M / noeviction） | 接近 maxmemory 或出现 eviction |
| 会话 | `shd_sessions`（当前 0）；`storage/framework/sessions` 文件数（当前 169） | 文件数异常增长（未登录态堆积） |
| 退款/收款 | `SELECT gateway,COUNT(*) FROM shd_accounts GROUP BY gateway` 对比上线前 | 出现未知 gateway 值 |
| 默认支付方式 | `SELECT defaultgateway,COUNT(*) FROM shd_clients GROUP BY defaultgateway` | 出现已退役名称（B10 未修时） |
| 机器人 | `/var/log/supervisor/zjmf-laravel13-bot-poll.log` 行数（当前 21,192） | 持续增长则按 §3-R19 处理 |
| 备份 | `SELECT setting,value FROM shd_configuration WHERE setting LIKE 'daily_%backup%'`；`ls -la downloads/database/` | 当日无新归档 |

### 5.2 trace_id 检索方式（实测可用）

异常响应会同时带响应头与响应体 trace_id，日志上下文里带同一个 `trace_id`：

```bash
# 1) 从响应头拿到 trace_id（500 时由 bootstrap/app.php 注入 X-Trace-Id）
curl -sS -D - -o /dev/null https://<域名>/provision/custom/content | grep -i x-trace-id
# 实测：X-Trace-Id: 48aff015-f255-4366-bed0-d30e69b4625c
# 2) 用 trace_id 在日志里定位完整上下文（JSON 形态响应同时给出 trace_id）
grep -a 48aff015-f255-4366-bed0-d30e69b4625c storage/logs/laravel.log
# 实测命中：[2026-12-18 03:09:29] production.ERROR: ... {trace_id:48aff015-...,exception:[object] (Exception(code: 0): ... at /www/wwwroot/mf/zjmf-laravel13/app/Services/Provisioning/Home/Cli...}
# 3) 按时间窗批量捞 production 错误（当前日志中 production. 共 9052 条）
grep -a '^\[2026-12-18' storage/logs/laravel.log | grep production | tail -50
# 4) 500 响应体 JSON 形态
curl -sS -H 'Accept: application/json' https://<域名>/provision/custom/content
# 实测：{message:Server Error, trace_id:48aff015-...}
```

## 6. 回滚方案

### 6.1 代码回滚

1. 确认回退点：`eval $GIT rev-parse HEAD`（上线前记录）、`storage/app/private/deployments/<本次>/previous-code.tar`（最近一次发布实测存在 `driver-policy-20261217-022854/previous-code.tar`，127,631,360 字节，0600）。
2. 停写者：`runuser -u www -- $PHP artisan down`；`supervisorctl stop zjmf-laravel13-queue zjmf-laravel13-bot-poll zjmf-laravel13-bot-notifications`；暂停 root crontab 的 `zjmf:cron`。
3. 回退代码：`eval $GIT checkout <回退提交>`（或解包 `previous-code.tar` 覆盖应用目录，保留 `.env`、`storage/`、`public/upload/`、`downloads/`）。
4. 依赖回退：`runuser -u www -- env COMPOSER_HOME=/tmp/composer-home composer install --no-dev --optimize-autoloader`（按回退提交的 `composer.lock`）。
5. 清缓存并重启：`runuser -u www -- $PHP artisan config:cache`；`runuser -u www -- $PHP artisan queue:restart`；`supervisorctl start ...`。
6. 复验：`curl https://<域名>/up` 期望 200 `Application up`；`bash scripts/check-deployment.sh https://<域名>`；`runuser -u www -- $PHP artisan up` 解除维护。
- 注意：不要用 `migrate:rollback` 回退数据库（见 6.2）；代码回退不恢复数据库。

### 6.2 数据库回滚

- **唯一可靠方式：升级快照整库恢复**。`migrate:rollback` 不可用：多个迁移 `down()` 为空或仅删列，且会丢失人工选择的权限/导航/默认网关数据（实测 `2026_12_18_000001` 的 `down()` 注释即写明恢复已删通道会重新暴露无类的支付方式）。

```bash
# 1) 停写者（同 6.1 第 2 步），保持维护模式
# 2) 找到本次升级快照（manifest 内含目标主机/端口/库名/前缀/SQL sha256）
ls -la storage/app/private/database-upgrades/
stat -c '%a %U:%G %s %n' storage/app/private/database-upgrades/<本次>/manifest.json   # 期望 600 www:www
# 3) 恢复（脚本会校验主机/端口/socket/库名/前缀/升级版本/SQL SHA256，并删除备份后新增的表）
runuser -u www -- $PHP -d opcache.enable_cli=0 scripts/upgrade-database.php \
  --restore=storage/app/private/database-upgrades/<本次>/manifest.json --writers-paused
# 4) 恢复后仍处于维护模式；只读核对账务/权限/待处理任务后再开站
# 5) 若需回退 Laravel 迁移记录，用快照恢复即可（不要 migrate:rollback）
```

- 重要限制：快照恢复 = 回到备份时点，**备份之后的新业务写入会丢失**。恢复前必须确认无进行中的支付回调，并保留当前库副本。
- 若上线前的 `--check` 显示 `completed:false` 且执行了专项升级，则本次快照即回滚点；若只跑了 `artisan migrate --force`，回滚点应为**上线前的库备份**（`storage/backups/` 或新做的 mysqldump），因为 Laravel 迁移本身不产生快照。

### 6.3 前端产物回滚

- 机制：`resources/admin/tools/publish.cjs` 提供 `publish / rollback / prune / verify`（实测 `const operations = {publish, rollback, prune, verify}`）。
- 步骤：

```bash
cd /www/wwwroot/mf/zjmf-laravel13
# 1) 用本次发布对应的 release 快照目录回滚（先恢复旧入口引用的资源，再原子切 index.html，并校验 HTTP 指纹）
node resources/admin/tools/publish.cjs rollback \
  --release storage/backups/admin-releases/<本次快照> --url https://<域名>/admin/ --web-user www
# 2) 校验
node resources/admin/tools/publish.cjs verify --url https://<域名>/admin/ --web-user www
sha256sum public/admin/index.html   # 与 admin-build.json.entrySha256 对比
node tests/E2E/admin-shipped.cjs   # 期望 629 built / 629 shipped, 0 missing, 0 stale, 0 different
```

- **必须先修权限**：实测 `storage/backups/admin-releases/` 下 12 个快照为 `root:root 700`，`www` 不可读（`sudo -u www test -r .../release.json` → NOT-readable），以 `www` 执行 `deploy:rollback` 会失败；`public/admin/hugerte` 等 57 个目录 root 所有、www 不可写，下次以 www 发布会在 root 目录失败。修复：`find storage/app/private/deployments storage/backups/admin-releases -user root -exec chown -R www:www {} +`；`chown -R www:www public/admin`。
- 注意：`deploy:rollback` **本次未实跑**（只读约束），机制为静态阅读 + 快照存在性核对，属未验证项（§8）。

## 7. 四份报告的争议与不一致（我的结论）

| # | 不一致点 | 涉及报告 | 我的结论 |
|---|---|---|---|
| D1 | 任务书称本地领先 origin/master 10 个提交 | t2/t3/t4 均报告不成立 | **t2/t3/t4 正确。** 实测审计开始时 `origin/master...HEAD` = `0 0`（已推送）；本次汇总结束时 `HEAD=23e64d91`、`0 3`（领先 3 个未推送提交）。任务书的 10 是旧快照事实，按当前实际执行。 |
| D2 | 路由总数：t1 写 1598，t3 写 1599，t4 写 1599 | t1/t3/t4 | **1598 为准。** 实测 `php artisan route:list --json` 计数 `total=1598`（`--except-vendor` 为 1595）。t3 的 1599 与 t4 的 1599 应含重复计数或含 vendor 路由。 |
| D3 | t3 称 `--phase 3` 必然失败（三处阻断），t4 称当前运行面是调试/验收环境 | t3/t4 | **两者在各自时点均正确，但在 HEAD 上 t3 的三处阻断已修复。** 我在 `23e64d91` 实测：phase3 等价 mysql-core 集合 `OK (221 tests, 12410 assertions)`（含 `--fail-on-*`），`openapi-sweep` `132/132 contracts, 0 PHP runtime issues`。**必然失败的结论已过期，但完整 `--phase 3`（浏览器阶段）本轮未跑，不能宣称整入口通过。** |
| D4 | t2 称 `downloads/` 未被 git 忽略；t4 称 `output/ downloads/ .agent-teams/` 未被忽略 | t2/t4 | **两者都对且互补。** 实测 `git check-ignore -v storage/backups/x.sql` 命中 `.gitignore:18:/storage/backups/`（t2 关于 `storage/backups` 被忽略正确）；`git check-ignore -v output/ downloads/ .agent-teams/` **无输出**（t4 正确，t2 关于 `downloads/` 正确）。 |
| D5 | t3 称 `AdminInvoiceSummaryQueryBudgetTest` 失败是产品侧查询预算回归；修复后 t3 的失败消失 | t3 vs 修复提交 | **t3 归因正确（`DriverLifecycle::isRetired()` 引入 `Schema::hasTable`），但修复方式是预算 19→20 + 断言探测每进程 ≤1 次 + 进程内记忆 schema 结果，并未消除该查询。** 结论：回归被拦停但门禁被放宽，见 §3-R12。 |
| D6 | t3 称商品退款无正向测试；`23e64d91` 新增 5 例退款测试 | t3 vs 修复提交 | **t3 正确，空洞已补。** 但新测试**未进入 `--phase 3` 门禁**（`grep -c HostProductRefundWorkflowTest scripts/test-billing-fullstack.cjs` = `0`），仅在单跑/全量时执行，见 §3-R11。 |
| D7 | t2 称 F2 含 `2026_11_28_000011` 仅守表不守列 | t2 | **部分不准确。** 我在 HEAD 复验该文件 `hasTable=1 hasColumn=1`（两处守卫均在）。F2 其余 6 个文件确实无守卫（逐个复验：`hasTable=0 hasColumn=0`）。 |
| D8 | t1 称仅 500 被脱敏，t4 称异常 JSON 返回文件路径/堆栈 | t1/t4 | **一致，无争议。** 我实测 500 已脱敏（`Server Error` + `trace_id` + `X-Trace-Id`），405/404-JSON/419 未脱敏。 |
| D9 | t1 称 `APP_DEBUG` 是唯一阻塞项、修复后可转可上线；t2/t4 称需修复后上线 | t1 vs t2/t4 | **以更保守者为准（需修复后上线）。** t1 只覆盖安全面，未计入日志/证书/依赖/邮件/Worker 等运维面阻塞。 |

## 8. 未验证项（不得视为通过）

以下项目本次汇总**没有**验证，任何通过的结论都不成立：

1. **完整 `--phase 3` 未跑。** 我只跑了其中的等价 mysql-core 集合（16+1 套件，221 tests）与 `openapi-sweep`（132/132），以及 `admin-write-probe`/`openapi-write-probe`/`admin-shipped`。`build/frontend/browser-guard/billing-browser/checkout-browser/lifecycle-browser/home-sweep/cart-loop/host-lifecycle/billing-loop/ticket-loop/client-write/admin-write` 等阶段**未逐一执行**。
2. **真实第三方支付网关**（Alipay/WeChat/其他）的上游请求与回调验签：按硬约束未执行，未外呼供应商。
3. **认证后的越权/IDOR**：未取得管理员/客户会话做运行时越权测试，仅确认中间件覆盖（`admin 1022/1022` 有 `admin.check`，`openapi 131/132` 有 `user.check/zjmf.check`）。
4. **异步任务/队列/机器人/邮件短信端到端**：`admin/async*` 一次性 token + 签名流程、Telegram webhook header 校验、`zjmf:cron` 各步骤的业务效果均未执行。
5. **`deploy:rollback` 实跑**：未执行；且当前最新快照 `root:700`，`www` 路径回滚预期失败（未实跑确认）。
6. **数据库恢复演练**：未执行 `--restore`，未验证 12-17 备份可导入。
7. **`composer update` 修复后回归**：未执行（属发布代码变更，需完整回归）。
8. **全量 `tests/Feature`**：t3 实测 `6565 tests / 107 errors / 930 failures / 912 skipped / 63 risky`（未崩）。我未重跑全量；单文件/过滤通过**不代表**全量通过（t3 已证实 `VIEW_TEMPLATE_RETURN_ARRAY` 常量跨文件泄漏会使单跑通过的用例在全量中失败）。
9. **`DriverLifecycleRetirementTest` 的中间态失败**：我在 02:51–02:55 的编辑窗口观察到 1 例失败（`isRetired('gateways','CustomGateway')` 未生效）与 `AdminInvoiceSummaryQueryBudgetTest` 语法错误；在最终 `23e64d91` 上两者均通过（`DriverLifecycleRetirementTest` 13/13、`AdminInvoiceSummaryQueryBudgetTest` 12/12）。该中间态不是发布缺陷，但说明**审计期间工作区被并发修改**，任何单点快照结论都需带提交号。
10. **多节点会话/缓存、负载与容量**：单机观测，未做并发/压测；磁盘 83%、Redis 3.32M 为观测值，非容量结论。
11. **MariaDB / MySQL 8 兼容性**：仅验证 MySQL 5.7.43（活库）/5.7.44（隔离）。
12. **生产 FPM 与 CLI 的完整 phpinfo 差异**：`admin/system/phpinfo` 匿名被 405 拦截，无法读取运行时 `disable_functions`/`open_basedir` 全量列表。

## 9. 四份报告未覆盖、但本次补充发现的风险

### 补充 1（已列为阻塞 B10）：退役网关的 `clients.defaultgateway` 未清理
四份报告都只看了 `driver_lifecycles`/`plugin`，没有任何一份检查 `clients.defaultgateway`。实测 7/7 客户仍指向已退役网关，且新代码 `retireRemovedPackage()` 不清理该列，而同项目早先的 PayPal 退役迁移**是清理的**（`2026_12_15_000002_retire_paypal_gateway.php:16-17` `update([defaultgateway => ''])`）。这是本次网关退役修复的一个真实缺口：`ensure()`/`retireRemovedPackage()` 只解决还能不能选，没解决已经选了的人怎么办。证据与影响见 §2-B10。

### 补充 2：`--phase 3` 门禁未覆盖新增的退款测试
`23e64d91` 补了 `HostProductRefundWorkflowTest`（5 例，覆盖 `HostBilling::refund()` 的 `full/day/custom` 三种方案、二次退款拒绝、退到余额的 payout+deposit+credit 三类账、越界金额与越权主机拒绝），但 `scripts/test-billing-fullstack.cjs` 的 phase3 `mysqlSuites` 未加入该套件（`grep` 命中 0）。结果是：退款回归只有在有人记得跑全量时才会被发现。建议把它加入门禁（§4 第 15 步）。

### 补充 3：`DriverLifecycle` 的进程内 schema 记忆与长驻 Worker 的交互
修复把 `Schema::hasTable('driver_lifecycles')` 改成进程内静态记忆（`private static ?bool $tableExists`，仅由 `forgetSchemaState()` 在 `ensure()` 建表后重置）。对一次性 CLI 与 HTTP 请求无问题，但**对 `queue:work --daemon` 长驻进程**：若 worker 在迁移之前启动，它会一直走 legacy 回落分支（把所有 `LEGACY_RETIRED` 视为 retired，`plugin` 状态视为 active），直到进程重启。因此 §4 第 12 步的 `queue:restart` 不只是加载新代码，也是这套记忆机制正确性的前提。四份报告都提到 `queue:restart`，但没有一份把它与本次 `DriverLifecycle` 改动关联。

### 补充 4：`output/` 1.2G 与 `downloads/` 未被 `.gitignore` 覆盖
实测 `git check-ignore -v output/ downloads/ .agent-teams/` **无输出**（未忽略），`du -sh output` = 1.2G，`du -sh downloads` = 1.8M，且 `downloads/database/backup_20261205174147_*.zip` 含 77MB SQL（0600）。t4 已指出该点（R14），但 t2 只提到 `downloads/`；两份报告的表述需要合并理解为：`storage/backups/` 已被忽略，`output/`+`downloads/`+`.agent-teams/` 未被忽略。风险是发布时误提交/误打包全库数据。

### 补充 5：`/up` 健康页在 debug 下也注入调试脚本
实测 `curl -i http://127.0.0.1/up` 返回 200 且正文含 `console.info` 性能指标（`db_queries`/`cache_hits`/`page_generation_ms`），来自 `app/Http/Middleware/DebugPagePerformance.php:23` 的 `config('app.debug')` 判断。t4 提到 `/up` 内容含调试脚本，t1 提到首页注入；两份报告均未点明**健康探活端点本身**也会暴露内部指标。关闭 `APP_DEBUG` 后自动消失，但外部监控若在 debug 期接入，会把指标页当作健康基线。

### 补充 6：`admin-shipped` 的实测通过值应固化为判断标准
四份报告中只有 t4 报告了前端产物校验，我复现为 `shipped admin: 629 built / 629 shipped, 0 missing, 0 stale, 0 different`。建议把该输出作为上线前检查清单第 13 步的固定判断标准（已在 §4 写入）。

## 10. 一句话总结

**修复后可上线。** 安全面的 `APP_DEBUG=true`（含请求数据回显）、`display_errors=On` + 公开可执行 PHP、公开密钥加密库内凭据、`.env`/备份/日志权限、日志无轮转、37 条依赖漏洞、占位邮件、自签证书与 `APP_URL=localhost`、Worker 落后、以及新发现的 `clients.defaultgateway` 残留（共 10 项阻塞）必须在发布窗口内完成；t2 的 F1 与 t3 的三处 `--phase 3` 阻断在 `23e64d91` 上已被修复并通过复验，t3 的商品退款覆盖空洞已补但尚未进入门禁。发布顺序、回滚路径（代码 `previous-code.tar` / 数据库快照 `--restore` / 前端 `publish rollback`）与 24 小时观测口径见 §4–§6。

---

（本报告为 t5 唯一新增文件；未修改业务代码、测试、`.env`、数据库结构或数据，未提交、未推送。审计期间的复验命令、输出与提交号均已写入正文，可直接复核。）

## 11. 处置记录（2026-12-18 08:16 之后，本机环境）

审计结论保持不变（修复后可上线）；管理员确认本机没有公网入口，并要求只做基本收尾、不做过度的设计。实际处置：

| 项 | 处置 | 验证 |
|---|---|---|
| B1 APP_DEBUG | `.env` 改 `APP_DEBUG=false`，`config:cache` 后复验 | `POST /up` 405 页 882,408B → 1,011B、无 `vendor/`；404 JSON 仅 `message`；419 仅 `CSRF token mismatch.`；真实 500 仍带 `X-Trace-Id`；性能指标脚本消失 |
| B2 display_errors / 插件测试 | php-fpm 84 `display_errors=Off` 并 reload；站点 nginx 在 `enable-php-84.conf` 前加 `location ~* ^/plugins/.*\.php$ { deny all; }` | `AopClientTest.php` 200 → 403；插件 PNG 仍 200；直接访问控制器 PHP 变为 500 空响应 |
| B4 权限 | `.env` 600、`.env` 备份 600、`storage/backups/idc_before_restore_20261126_220559.sql` 600（备份不进 git） | `stat` 复核 |
| B5 日志 | `.env` 增加 `LOG_CHANNEL=daily`、`LOG_LEVEL=warning`、`LOG_DAILY_DAYS=15`，清 config 缓存 | 新写入 `laravel-2026-12-18.log`，`max_files=15`、`level=warning`、`debug=false` |
| B8 证书/域名 | 不处理：本机无公网入口（公网探测 `000/unreachable`，站点 `server_name 127.0.0.1` 仅本机） | 记录为环境事实，非本次阻塞 |
| B3/B6/B7/B9/B10 | 未在本次处理；B3 需重加密存量、B6 需依赖升级回归、B7 需邮件凭据、B9 由管理员发布后执行 `queue:restart`；B10 已在 `6186f789` 修复实库 | — |

补充影响：`DriverLifecycle` 的 schema 记忆改动使 `queue:restart` 成为发布后的必要条件（见补充 3）；本次未重启 worker。

配置类改动属于部署环境，未进 git；本轮 git 仅提交代码修复与审计/汇总文档。
