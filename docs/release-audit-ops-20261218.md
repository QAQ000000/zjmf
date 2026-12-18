# 上线前运维与部署就绪审计（2026-12-18）

- 审计对象：`/www/wwwroot/mf/zjmf-laravel13`，HEAD `53e4f148`（与 `origin/master` 一致，`git status` 仅 3 个未跟踪目录；与任务书“本地领先 10 个提交”不符，见 §已验证项第 1 条）
- 时间：2026-12-18 01:40–02:15 CST；方法：只读命令 + 只读数据库/Redis 查询 + `admin-shipped`/`publish verify` 校验；未改代码、`.env`、数据库结构/数据，未启动常驻进程，未 commit/push
- 结论标注格式：`命令` → 关键输出，或 `文件:行号`

## 一、结论：**需修复后上线**（当前运行面是 127.0.0.1 本机调试/验收环境，不是可对外发布的生产环境）

| 维度 | 判定 | 关键依据 |
|---|---|---|
| 生产配置 | ❌ 阻塞 | `APP_DEBUG=true` 且异常 JSON 返回文件路径/堆栈；`APP_URL=http://localhost`；站点证书为自签 `CN=localhost`；`.env` 权限 755 |
| 日志与轮转 | ❌ 阻塞 | `storage/logs/laravel.log` 278,445,161 字节（265M），无 logrotate、无 `LOG_*` 配置，`LOG_LEVEL` 默认 debug |
| 队列/Worker | ⚠️ 需动作 | Supervisor 4 个程序运行中；Worker 启动于 12-17 03:16:57，之后有 11 个提交，需 `queue:restart`；失败任务 21 条全为 mail |
| 定时任务 | ✅ 可用（带注记） | 根 crontab 以 www 每 15 分钟执行 `zjmf:cron`，今日全部日常步骤 succeeded；Laravel scheduler 已注册但未挂 crontab（文档二选一） |
| 后台前端产物 | ✅ 同步；⚠️ 回滚快照不可读 | `admin-shipped` 629/629 Pass；`publish verify` Pass；最近 12 个 release 快照为 root:700，www 不可读 |
| 目录权限 | ⚠️ 需动作 | storage/bootstrap cache 主目录 www:www 可写；`storage/framework/views` 有 172 个 root 所有测试产物；`public/admin` 460 个 root 文件，`hugerte/` 目录 www 不可写 |
| 依赖健康 | ❌ 阻塞 | `composer audit`：37 条通告/10 个包，含 1 critical、13 high；PHP 扩展齐备；opcache 未安装 |
| 回滚/监控 | ⚠️ 部分 | 后台产物有 `deploy:rollback`（未实跑）；数据库有 `--restore` 文档与备份；无代码回滚脚本、无告警通道；`/up` 200、trace_id 已实现 |

## 二、上线前必须完成的运维动作（按顺序）

### 1. 关闭调试、修正站点地址、收紧 `.env`（阻塞）

证据：`grep -nE '^(APP_ENV|APP_DEBUG|APP_URL|SESSION_DRIVER|CACHE_STORE|QUEUE_CONNECTION)=' .env` → `2:APP_ENV=production`、`4:APP_DEBUG=true`、`5:APP_URL=http://localhost`、`20:SESSION_DRIVER=file`、`25:CACHE_STORE=redis`、`26:QUEUE_CONNECTION=database`；`php artisan about` → `Debug Mode ENABLED / URL localhost`。
`curl -sS -H 'Accept: application/json' http://127.0.0.1/admin/no-such-route-xyz` → 404 JSON 含 `file`、`trace` 与绝对路径（打开 debug 后真实 500/404 会泄露路径与堆栈）；`curl http://127.0.0.1/` → 首页注入 `console.info("[ZJMF] 页面性能", {...})`，由 `app/Http/Middleware/DebugPagePerformance.php:23` 在 `app.debug` 为真时输出。
`stat -c '%a %U:%G' .env` → `755 www:www`（密钥世界可读）。

```bash
cd /www/wwwroot/mf/zjmf-laravel13
sudo -u www cp -p .env .env.bak-20261218
# 编辑 .env（或 sed）：APP_DEBUG=false；APP_URL=https://你的域名；追加 LOG_CHANNEL=daily / LOG_DAILY_DAYS=15 / LOG_LEVEL=warning
sudo chown www:www .env && sudo chmod 600 .env
sudo -u www /www/server/php/84/bin/php artisan config:cache
```

说明：`php artisan about` 显示 `Config NOT CACHED / Routes NOT CACHED / Views CACHED`；已用临时目录验证 `config:cache`、`route:cache` 均可成功（13 条闭包路由不影响缓存）。

### 2. 替换自签证书与站点域名（阻塞）

证据：`/www/server/panel/vhost/nginx/127.0.0.1.conf` → `8:server_name 127.0.0.1`、`21:ssl_protocols TLSv1.1 TLSv1.2 TLSv1.3`、`22:ssl_ciphers ... 3DES`；`openssl x509 -in .../cert/127.0.0.1/fullchain.pem -noout -subject -issuer` → `CN=localhost, O=Local Dev`，自签；数据库设置 `domain=http://127.0.0.1`、`system_url=http://127.0.0.1`（`shd_configuration`，354 行）。

动作：换正式证书与 `server_name`；去掉 TLSv1.1/3DES；`nginx -t && nginx -s reload`；后台把站点域名改为正式 HTTPS 地址；然后 `bash scripts/check-deployment.sh https://<域名>`（校验 /404.html GET/HEAD 与未知路径 404 正文）。

### 3. 修正邮件配置并处理 21 条失败任务（阻塞邮件类功能）

证据：`shd_configuration` → `email_host=smtp.163.com`、`email_username=company@email.com`、`email_password`（8 字节占位）、`email_port=25`、`email_smtpsecure=0`；`php artisan queue:failed` → 21 条 `database@mail App\Jobs\SendMailJob`，2026-12-01 14:40:32 至 2026-12-18 00:05:46；异常均为 `The mail provider rejected the login notification.`（`app/Jobs/SendMailJob.php:50`）；`/var/log/supervisor/zjmf-laravel13-queue.log` 12-18 00:05:46 三条 `SendMailJob FAIL`。当前 `shd_laravel_jobs` 0 行，无待处理积压。

动作：在后台“系统设置→邮件”填真实 SMTP（用户名/授权码/端口/加密）并发送测试；确认后 `runuser -u www -- /www/server/php/84/bin/php artisan queue:failed` 核对，再对确认仍需要的任务 `... artisan queue:retry <uuid>`；不需要的旧登录通知可 `... artisan queue:flush`（会清空全部 21 条）。若不启用邮件登录通知，应关闭对应开关并说明。

### 4. 修复依赖漏洞（阻塞；属发布代码变更，需回归测试）

证据：`HOME=/root composer audit --format=json` → 37 advisories / 10 packages：`symfony/psr-http-message-bridge` 1 critical（PKSA-q25n-5mw6-kn7b，CVE-2026-149647，装 8.2.1）；`symfony/http-foundation` 3 high（含 CVE-2026-149603 multipart 任意文件）、`symfony/mime` 3 high、`symfony/serializer` 5 high、`guzzlehttp/guzzle` 1 high（7.18.0，PKSA-m2sm-vwsc-j9wy）、`symfony/http-kernel` 1 high、`tecnickcom/tcpdf` 1 medium（6.11.4 < 7.0.0，SSRF）。
已用 dry-run 验证可解：`composer update --dry-run --with-all-dependencies symfony/http-foundation symfony/http-kernel symfony/mime symfony/serializer symfony/routing symfony/mailer symfony/error-handler symfony/psr-http-message-bridge guzzlehttp/guzzle guzzlehttp/psr7` → 成功，解析到 `http-foundation 8.2.2 / psr-http-message-bridge 8.2.2 / guzzle 7.19.1 / psr7 2.13.8 / mime 8.2.2 / serializer 8.1.15 / http-kernel 8.1.15 / routing 8.1.15 / mailer 8.1.15 / error-handler 8.2.2`。

```bash
cd /www/wwwroot/mf/zjmf-laravel13
sudo -u www env COMPOSER_HOME=/tmp/composer-home composer update --with-all-dependencies \
  symfony/http-foundation symfony/http-kernel symfony/mime symfony/serializer \
  symfony/routing symfony/mailer symfony/error-handler symfony/psr-http-message-bridge \
  guzzlehttp/guzzle guzzlehttp/psr7
sudo -u www env COMPOSER_HOME=/tmp/composer-home composer audit
# 生产安装（当前 vendor 仍含 30 个 dev 包：phpunit/faker/mockery）
sudo -u www env COMPOSER_HOME=/tmp/composer-home composer install --no-dev --optimize-autoloader
```

`tecnickcom/tcpdf` 约束为 `^6.7`（`composer.json:22`），需单独评估升 `^7.0`（`app/Services/Logic/Pdf.php:26` 使用 `new \TCPDF()`）并回归 PDF 导出；风险以修复后的 `composer audit` 结果为准。

### 5. 修正属主、清理 root 测试产物、恢复回滚快照可读性

证据：`find storage/framework/views -user root -type f | wc -l` → 172（均来自 `/tmp/zjmf-*` 测试模板目录，无仓库源，当前无覆盖冲突）；`find storage -user root -type f -not -path 'storage/backups/*'` → 187；`find public/admin -user root -type f` → 460、`-user www` 789；`public/admin/hugerte` 等 57 个目录 root 所有，`sudo -u www test -w public/admin/hugerte` → NOT-writable；最近 release 快照 `storage/backups/admin-releases/navigation-20261217-005324` → 目录 `700 root:root`、`release.json 600`，`sudo -u www test -r .../release.json` → NOT-readable（33 个快照中 12 个 root 所有）。

```bash
cd /www/wwwroot/mf/zjmf-laravel13
find storage/framework/views -user root -type f -delete
find storage/app/private/deployments storage/backups/admin-releases -user root -exec chown -R www:www {} +
chown -R www:www public/admin
# 复核：应无 root 所有文件，且 www 可读快照
find storage bootstrap/cache public/admin -user root | wc -l
```

同时：`phpunit.xml` 未设置 `LOG_CHANNEL`，测试日志写入生产 `storage/logs/laravel.log`（见 §风险 3）；后续根用户执行 artisan/phpunit 后需再执行上述 chown。

### 6. 发布后重启队列 Worker（读取新代码）

证据：`ps -eo pid,lstart,args | grep queue:work` → `1384376 Dec 17 03:16:54` bots、`1384457 Dec 17 03:16:57` 主队列、`1384463 Dec 17 03:16:58`（旧 ThinkPHP）；`git log --oneline --since='2026-12-17 03:16:58' | wc -l` → 11 个提交未加载。`supervisorctl status` → 4 个 RUNNING；`storage/framework/runtime-processes-*.json` → `queue supervised=1, bot_queue=1, bot_poll=1`。

```bash
sudo -u www /www/server/php/84/bin/php artisan queue:restart
supervisorctl status   # 确认 pid 变化、仍 RUNNING
```

### 7. 清理与本项目无关/失效的常驻单元（建议上线前处理）

证据：`crontab -l`（root）有 3 个宝塔脚本，其中 `ccaaa7d2...`、`3ab48c27...` 文件不存在，日志反复 `/bin/sh: ... 没有那个文件`；`systemctl --failed` → `laravel13idc-preview-catalog-dispatch.service`（路径 `/www/wwwroot/Laravel13idc` 不存在）；`zjmf-queue-default.service` 指向不存在的 `/www/wwwroot/sakuraidc.cc`（`200/CHDIR` 循环重启）；`supervisor.service` 与宝塔自起 supervisord（pid 1559，`/www/server/panel/pyenv/bin/supervisord`）冲突而反复 `status=2` 重启；`supervisorctl status` 中 `zjmf-queue-default`（pid 1384463，cwd `/www/wwwroot/zjmf-manger-decoded-fb`，旧 TP5 队列）仍在跑。

动作：`supervisorctl stop zjmf-queue-default`；`systemctl disable --now zjmf-queue-default.service laravel13idc-preview-worker.service laravel13idc-preview-catalog-worker.service laravel13idc-preview-catalog-dispatch.timer`；确认无人依赖后删除两条失效 root cron；systemd 的 `supervisor.service` 与宝塔 supervisord 只能保留一个启动源，先确认开机启动链再 disable 其一。

### 8. 日志轮转、清理存量日志、隔离测试日志

证据：`stat -c '%s' storage/logs/laravel.log` → 278,445,161（265M，且 01:42→02:13 增长约 13MB）；`grep -rni 'laravel' /etc/logrotate.d/` 无结果；`.env` 无 `LOG_*`；`config/logging.php` 项目未覆盖，走框架默认 `stack → single`、`level=debug`（vendor 默认）。日志 35,495 条中 `testing.*` 26,171 条（74%），`production.*` 9,042 条，`local.*` 282 条；`laravel.log` 为 www:www 775，www 可写（已用 `sudo -u www test -w` 验证）。`df -h /` → 98G 用 76G（83%，17G 可用）。

```bash
# 轮转配置（新增，不改应用代码）
cat >/etc/logrotate.d/zjmf-laravel13 <<'EOF'
/www/wwwroot/mf/zjmf-laravel13/storage/logs/laravel.log /www/wwwroot/mf/zjmf-laravel13/storage/logs/cron.log {
    daily
    rotate 14
    compress
    delaycompress
    missingok
    notifempty
    copytruncate
    su www www
}
EOF
logrotate -d /etc/logrotate.d/zjmf-laravel13
# 存量归档（确认无进程正在写入或接受短暂窗口后，原地截断保留属主与 inode）
sudo -u www truncate -s 0 storage/logs/laravel.log
```

测试隔离建议（开发侧改动，非本次审计执行）：`phpunit.xml` 增加 `<env name="LOG_CHANNEL" value="stderr"/>`（或 `null`），避免测试继续污染生产日志。

### 9. 建立可用的备份与恢复演练

证据：`shd_configuration` → `daily_email_backup_status=0`、`daily_ftp_backup_status=0`（自动备份关闭）；`downloads/database/` 仅 `backup_20261205174147_...zip`（12-05，1.8MB）；最近完整 SQL 是升级脚本产物 `storage/app/private/database-upgrades/database-refactor-20261217031645-.../database.sql`（61MB，12-17 03:16），`storage/backups/admin-releases` 416M、`database-upgrades` 606M、`output/` 1.2G（未跟踪且未被 `.gitignore` 忽略）。

动作：启用后台每日邮件/FTP 备份或增加以 www 身份运行的 mysqldump 定时任务；上线前做一次“备份→隔离库恢复”演练（流程见 `docs/database-upgrade-script.md:51-73`，恢复命令 `scripts/upgrade-database.php --restore=<manifest> --writers-paused`）；演练通过前不得把现有备份视为可恢复。

### 10. 监控与告警（最小可用）

证据：`curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1/up` → 200，正文 `Application up`；`php artisan route:list --json` 含 `GET|HEAD up → Illuminate\Foundation\Http\HealthCheck`（`bootstrap/app.php:30`）；`bootstrap/app.php:83-103` 在 production 给日志加 `trace_id`、500 响应加 `X-Trace-Id`，日志实测含 `{"trace_id":"..."}`；`grep -Ei 'sentry|prometheus|rollbar|datadog' composer.json composer.lock` 无生产集成（仅 Laravel 建议项）。无外部探活、无告警通道。
动作：外部监控定时探活 `https://<域名>/up`（期望 200 且含 `Application up`）；对 nginx 5xx、`storage/logs/laravel.log` 中 `production.ERROR` 增长率配置告警；保留 trace_id 作为排查关联键。

### 11. 上线窗口内的会话存储决策（需负责人拍板）

证据：`config/session.php:4` 默认 `database`，`.env:20` 为 `file`；`docs/deployment.md` 要求 `SESSION_DRIVER=database`；`shd_sessions` 表存在但 0 行；`storage/framework/sessions` 已有 165 个文件（最近更新 02:14）。`CACHE_STORE=redis` 实测 `redis-cli PING` → PONG、`dbsize=109`、Laravel 缓存正常。
建议：单机可继续 file，但多节点/灰度时必须改 `SESSION_DRIVER=database`（切换会使现有登录会话失效，应在上线窗口统一执行）。

### 12. 机器人通知（非核心，需明确是否上线范围）

证据：`/var/log/supervisor/zjmf-laravel13-bot-poll.log` 20,996 行全部为轮询失败（20,994 条 `status 0`、2 条 `status 502`），仍在持续写（02:05）；`bot_deliveries` 80 行，最近 3 条均 `telegram failed`；`getent hosts api.telegram.org` → `198.18.0.22`，`curl https://api.telegram.org/` → `SSL unexpected eof`（出网受限）。若上线包含 Telegram 通知，需先解决出网/代理；否则关闭渠道并停掉 `zjmf-laravel13-bot-poll`、`zjmf-laravel13-bot-notifications`，避免持续刷日志。

## 三、风险清单

| # | 风险 | 后果 | 缓解 | 证据 |
|---|---|---|---|---|
| R1 | `APP_DEBUG=true` | 异常页/JSON 暴露文件路径、堆栈；首页注入性能调试脚本；日志级别 debug 放大写入量 | 按 §二.1 关闭并清配置缓存 | `curl .../admin/no-such-route-xyz` 返回 `file`/`trace`；首页 `console.info("[ZJMF] 页面性能"`；`.env:4` |
| R2 | 日志无轮转、存量 265M，磁盘 83% | 写满磁盘导致会话/上传/数据库失败；日志难检索 | §二.8 logrotate + `LOG_CHANNEL=daily` + 清理测试日志 | `stat -c %s laravel.log`=278,445,161；`/etc/logrotate.d` 无 laravel；`df -h /` 83% |
| R3 | 测试写生产日志与模板缓存（root 身份） | 日志 74% 为 testing 噪音；root 所有 views 使 www 无法覆盖同名缓存，存在 `Permission denied` 风险；测试仍持续产生 | §二.5、§二.8；`phpunit.xml` 隔离 LOG_CHANNEL；禁止 root 跑 artisan/phpunit | 日志 by_env：testing 26,171 / production 9,042；`views` root 172（`/tmp/zjmf-*` 源） |
| R4 | `.env` 755 且含密钥；`DB_PASSWORD 弱口令` 等弱配置 | 任意本机用户读取 APP_KEY、JWT/AES 密钥、DB 凭证 | `chmod 600 .env`；更换 DB 口令并同步 `.env` | `stat .env`=755；`cut -d= -f1 .env` 含 `APP_KEY`/`ZJMF_JWT_KEY`/`ZJMF_AES_KEY`/`DB_PASSWORD` |
| R5 | 自签 `CN=localhost` 证书 + TLSv1.1/3DES | 浏览器不可信、中间人风险、合规不通过；回调/Passkey/HTTPS 链接全部受影响（`app/Services/Security/Passkeys.php:163-167` 要求 HTTPS 或 localhost） | §二.2 换证书并收紧协议 | `openssl x509` 输出；vhost:21-22 |
| R6 | 邮件仍为占位配置 | 登录/找回密码等通知全部失败并堆积 failed_jobs（当前 21 条，全部 mail） | §二.3 | failed_jobs 21 条；`email_username=company@email.com` |
| R7 | 37 条依赖漏洞（1 critical、13 high） | 反序列化/序列化 DoS、UriSigner 绕过、multipart 任意文件、代理头滥用、邮件头 DoS、TCPDF SSRF 等 | §二.4；tcpdf 单独评估；修复后 `composer audit` 归零/记录残余 | `composer audit --format=json` |
| R8 | Worker 未加载最新代码 | 11 个提交（网关退役、导航修正、写接口缺省字段修复等）在常驻 Worker 中未生效，队列任务行为与 Web 不一致 | §二.6 `queue:restart` | ps 启动时间 vs `git log --since` |
| R9 | 后台 release 快照 root:700、`public/admin/hugerte` 不可写 | www 身份执行 `deploy:rollback` 会因无法读取快照失败；下一次以 www 发布会在 root 目录失败，回滚窗口被削弱 | §二.5 chown；发布统一用 www 并执行 `deploy:verify` | `sudo -u www test -r` NOT-readable；`test -w hugerte` NOT-writable |
| R10 | 无 opcache、config/routes 未缓存 | 每请求重编译；1599 条路由下延迟与 CPU 偏高 | 安装启用 opcache；`config:cache`（§二.1 已含）；视需要 `route:cache` | `php -m` 无 opcache；`php.ini:953` 注释；`php artisan about` Config/Routes NOT CACHED |
| R11 | 自动化备份关闭、无恢复演练 | 误操作/升级故障时无可靠恢复点；`database-upgrades` 最近产物为 12-17 03:16 | §二.9 启用备份 + 隔离恢复演练 | `daily_*_backup_status=0`；`downloads/database` 仅 12-05 zip |
| R12 | 遗留/失效常驻与 cron | 3 个常驻单元 + 2 条 cron + systemd supervisor 冲突循环重启，占 CPU/日志，干扰故障判断 | §二.7 清理 | `systemctl --failed`、root crontab、`/www/server/cron/*.log` |
| R13 | 无外部探活/告警；`/up` 内容含调试脚本 | 故障无感知；健康页在 debug 下泄露调试信息 | §二.10；debug 关闭后自动消失 | `/up` 200 且含 `[ZJMF] 页面性能`；无监控依赖 |
| R14 | 未跟踪的 `output/`（1.2G）、`downloads/`、`.agent-teams/` 未被 `.gitignore` 覆盖 | 发布时误提交/误打包，磁盘压力 | 加入 `.gitignore` 或清理 | `git status` 显示 `?? output/ downloads/ .agent-teams/`；`du -sh output`=1.2G |
| R15 | Telegram 出网被阻断 | 机器人通知全部失败（20,996 条失败），队列反复 RELEASED | 解决出网或停用两个机器人进程/渠道 | poll 日志；`curl api.telegram.org` SSL eof；`bot_deliveries` failed |
| R16 | 队列表双轨（`shd_jobs` 旧表 + `shd_laravel_jobs` 新表）与旧 ThinkPHP Worker 同机运行 | 若旧 Worker 被误指向新库会消费不兼容 payload；当前 `shd_jobs` 0 行，风险未触发 | §二.7 停旧 Worker；保持 `DB_QUEUE_TABLE=laravel_jobs`；核对 `QUEUE_*` 缓存 | `config/queue.php:10` 默认 `laravel_jobs`；DB `shd_jobs=0, shd_laravel_jobs=0`；旧 worker 进程 |

## 四、已验证的项（通过）

1. Git 状态：`git status --porcelain` → 仅 `?? .agent-teams/ ?? downloads/ ?? output/`；`git rev-list --left-right --count origin/master...HEAD` → `0 0`；`git ls-remote origin refs/heads/master` = `53e4f148...`；`git reflog` 显示 12-18 01:38 推送。任务书的“领先 10 个提交”已不成立。
2. 运行时版本与扩展：`php -v` → PHP 8.4.21；`php artisan --version` → Laravel 13.46.0；`composer check-platform-reqs` 全 success（php 8.4.21、pdo_mysql/redis/gd/mbstring/bcmath/curl/openssl/zip/intl/sodium 均加载）。
3. 数据库：`php artisan migrate:status` → 45 Ran / 0 Pending，最新 `2026_12_18_000001_retire_removed_gateways`；`shd_laravel_jobs`（0 行）、`shd_failed_jobs`（21 行）表存在；`shd_laravel_jobs` 与 `shd_jobs` 均 0 行 → 无待处理队列积压。
4. Redis/缓存：`redis-cli PING` → PONG；`info memory` used 3.48M / maxmemory 512M / noeviction；Laravel `CACHE_STORE=redis` 生效（`php artisan about` Cache redis）；会话文件可写，`zjmf_session` Cookie 正常下发（`curl -I http://127.0.0.1/` 返回 Set-Cookie）。
5. 队列常驻：`supervisorctl status` → `zjmf-laravel13-queue RUNNING`、`zjmf-laravel13-bot-notifications RUNNING`、`zjmf-laravel13-bot-poll RUNNING`、`zjmf-queue-default RUNNING`；`zjmf-queue-default.service` 监控项 `runtime-processes` JSON → `queue/bot_queue/bot_poll` 各 1 个 supervised。队列命令与 `config/queue.php:12` `retry_after=120` 匹配（`--timeout=90`）。
6. 定时任务：`php artisan schedule:list` → `* * * * * php artisan zjmf:cron`（`routes/console.php:5`）；实际由 root crontab 的宝塔脚本 `/www/server/cron/d3effa8a... ` 以 `/usr/sbin/runuser -u www -- ... artisan zjmf:cron --no-interaction` 每 15 分钟执行；日志 01:30/01:45/02:00 有 `自动任务开始/结束`，当日 `cron_daily_step_state` 14 个步骤全部 `succeeded`；`cron_last_run_time=02:00:04`。`crontab -u www -l` → no crontab（未额外挂 Laravel scheduler，按 `docs/deployment.md:121-131` 属二选一）。
7. 后台前端产物同步：`node tests/E2E/admin-shipped.cjs`（node v24.16.0，需 `GIT_CONFIG_VALUE_0=/www/wwwroot/mf/zjmf-laravel13` 绕过 safe.directory）→ `shipped admin: 629 built / 629 shipped, 0 missing, 0 stale, 0 different`，`entry_built == entry_live == fc041c3d...`；`node resources/admin/tools/publish.cjs verify --url http://127.0.0.1/admin/ --web-user www` → `assets: 629, referencedStaticFiles: 52, protectedFiles: 366`；`sha256sum public/admin/index.html` 与 `admin-build.json.entrySha256` 一致；HTTP 抽查 `js/About~...js` SHA256 与清单一致。
8. 发布/回滚机制存在：`resources/admin/tools/publish.cjs` 提供 `publish/verify/prune/rollback`（`verify` 359 行、`rollback` 358 行：先装回 previous 资源、验证 www 可读与 HTTP 指纹、再原子切 `index.html`）；最新快照 `navigation-20261217-005324`（after `fc041c3d...`, before `0e8cbd85...`）与上一步一致；文档见 `resources/admin/README.md:64-94`。
9. 回滚/恢复文档：`docs/deployment.md:164-172`（代码发布+迁移+`queue:restart`）、`docs/database-upgrade-script.md:51-73`（备份 0700/0600、`--restore=<manifest> --writers-paused`、恢复后需人工解除维护）、`docs/deployment.md:218,272`（`queue:restart`）。最近一次发布记录 `storage/app/private/deployments/driver-policy-20261217-022854/deployment-result.json`：`phase=restored`、`commit=772440f...`、`workers` 4 个、`cron_lock_released=true`、`maintenance_restored=true`、`database_result.status=completed`、`previous-code.tar` 127MB 留存。
10. 健康端点：`curl -i http://127.0.0.1/up` → `HTTP/1.1 200`，正文 `Application up`；`/admin/`、`/login` → 200；未知路径 → 自定义 404 页；Nginx 根 `root /www/wwwroot/mf/zjmf-laravel13/public`（vhost:10）与 `try_files ... /index.php` 已生效（rewrite 文件）。
11. 日志与 trace_id 能力：`bootstrap/app.php:83-103` 为 production 错误上下文注入 `trace_id`、500 响应体/响应头带 trace；`grep -a '^\[2026-12-18' storage/logs/laravel.log | grep production` 可见带 `{"trace_id":"..."}` 的 production.ERROR 记录（如 00:05:46 mail、01:42:46 `请登陆后再试`）。
12. 目录基础权限：`storage`、`storage/logs`、`storage/framework/{cache,sessions,views}`、`bootstrap/cache` 均 `drwxrwxr-x www:www`；`bootstrap/cache` 无 root 文件；`public/upload` 可写（`sudo -u www test -w`）；`storage/logs/laravel.log` www 可写。

## 五、未验证（不得视为通过）

- **release 回滚实跑**：未执行 `deploy:rollback`/`deploy:prune`；仅静态阅读实现与核对快照存在；且当前最新快照 root:700，www 路径回滚预期失败（未实跑确认）。
- **数据库恢复演练**：未执行 `scripts/upgrade-database.php --restore`，未验证 12-17 备份可导入；`--check` 未运行（避免触发升级预检的维护/写入路径，保守起见只读）。
- **`/up` 的 500 响应与 `X-Trace-Id` 头**：未人为制造生产 500；仅验证日志 trace_id 与代码路径。
- **备份邮件/FTP**：状态为关闭，未验证收件/上传；未验证 `downloads/database` 的 12-05 zip 可用。
- **告警链路**：系统无监控接入，未验证任何告警送达。
- **Worker 重启后**：未执行 `queue:restart`（按只读约束），未验证新代码加载与内存/超时表现。
- **正式域名/TLS 替换后**：未验证 `/openapi/`、`/404.html`、Passkey、OAuth 回调在真实域名的可用性（`scripts/check-deployment.sh` 需替换后执行）。
- **多节点会话/缓存**：仅单机；`SESSION_DRIVER=file` 在 LB 多节点场景的一致性未验证。
- **负载与容量**：未做并发/压测；磁盘 83%、内存 7.9G 中 3.9G 已用为观测值，非容量结论。

---

**审计记录留档**：只读探针脚本位于 `/tmp/ops_audit_probe*.php`、`/tmp/ops_views_check*.py`，未进入仓库；除本报告 `docs/release-audit-ops-20261218.md` 外未新增/修改任何仓库文件（另审计期间团队其他成员的 phpunit 测试仍在后台运行，会继续写入 `storage/logs/laravel.log` 与 root 所有的 `storage/framework/views` 缓存，见 §二.5、§二.8）。
