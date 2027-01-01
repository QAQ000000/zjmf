# 部署与运维指南

## 1. 运行环境要求

- **PHP**：使用 PHP 8.4 系列，锁文件最低要求 `8.4.1`，已验证 `8.4.21`。需开启 `pdo_mysql`、`redis`、`gd`、`mbstring`、`bcmath`、`curl`、`openssl`、`zip` 扩展。
- **数据库**使用默认表前缀 `DB_PREFIX=shd_`。隔离空库安装已验证 MySQL `5.7.44`、`8.0.35` 和 `8.4.13`。已有业务库升级的验收范围为 MySQL `5.7.44`。MySQL 8 的已有库升级与 MariaDB 的安装和升级需在目标版本的隔离库验证。见 [MariaDB 说明](fresh-install-configuration-baseline-fix.md#mariadb-说明)。
- **缓存**：Redis（`CACHE_STORE=redis`）
- **Composer**：安装 `composer.json` 依赖（`composer install --no-dev --optimize-autoloader`）

## 2. 环境变量配置（`.env`）

除标准 Laravel 数据库与 Redis 配置外，需重点确认以下兼容变量：

```dotenv
APP_URL=http://your-domain
APP_TIMEZONE=Asia/Shanghai
ADMIN_PATH=admin

DB_PREFIX=shd_

# 兼容期保持 php 序列化，避免旧版会话结构异常
SESSION_DRIVER=database
SESSION_SERIALIZATION=php

CACHE_STORE=redis
QUEUE_CONNECTION=database

# ZJMF 历史数据加密密钥（需与原 3.5.8 库内数据一致）
ZJMF_AUTHCODE=b9Ohn81DYxUy4qPluy
ZJMF_AES_KEY=idcsmart.finance
ZJMF_AES_IV=9311019310287172
ZJMF_JWT_KEY=replace-with-a-deployment-specific-secret
```

全新部署在首次打开站点前生成 Laravel `APP_KEY`。已有部署保留当前密钥，供现有会话 Cookie 和加密数据继续使用。

```bash
cd /www/wwwroot/mf/zjmf-laravel13
/www/server/php/84/bin/php artisan key:generate --force
```

JWT 签发、验签和 OAuth 密码指纹共用 `ClientJwt` 选钥：保留自定义 `ZJMF_JWT_KEY`；未设置或仍为旧模板公开默认值时，改用现有 `APP_KEY`。即使旧配置缓存仍包含公开默认值，运行时也会退役它。缺少有效站点密钥时拒绝令牌操作，不再回退遗留 `jwtkey` 或全零补位值。不要为此次 JWT 修复重新生成 `APP_KEY`。

从旧公开默认值切换后，旧客户端 JWT 与 OAuth AccessToken/浏览器授权失效，需要重新登录或重新授权；有效自定义密钥的签名字节保持原样。部署时各节点统一切换代码，以 Web 用户重新生成配置缓存并重启常驻 Worker；保留现有 Redis 会话、令牌登记、业务锁与队列，不执行 `cache:clear` 或 Redis flush。选钥仅在令牌操作时检查，不阻止无 `.env` 的 Composer 安装。验收与回退边界见 [JWT 公开默认密钥退役](jwt-public-key-retirement.md)。

后台“清除缓存”只清理可重建的站点选项、商品数据、菜单和插件发现缓存。同一 Redis 连接上的会话、客户端令牌、业务锁和队列任务都会保留。应用升级可沿用现有 Redis 连接和缓存前缀。

启用后台资源池前，在 `.env` 设置 `ZJMF_RESOURCE_POOL_URL` 为供应商正式 HTTPS 地址，再保存资源池账号并执行连接测试。旧账号也需重新保存，使数据库端点与当前配置一致。


### 2.1 生产环境的错误信息与日志

生产站点保持 `APP_DEBUG=false`，并在 PHP-FPM 的 `php.ini` 中设置 `display_errors=Off`。`APP_DEBUG` 打开时，除 500 外的异常（404/405/419 等）会输出堆栈、源码路径和请求头；`display_errors=On` 会单独泄露绝对路径。`.env`、备份与日志文件应仅 Web 用户可读（`chmod 600`）；日志使用 `LOG_CHANNEL=daily` 与 `LOG_DAILY_DAYS`，避免单个日志文件无限增长。

站点 Nginx 配置应在 `include enable-php-XX.conf;` 之前拒绝直接访问插件目录下的 PHP 文件（插件库只经 Laravel 路由加载）：

```nginx
location ~* ^/plugins/.*\.php$ {
    deny all;
}
```

## 3. Nginx 配置

Laravel 响应默认只允许同源页面嵌入 iframe，并设置 `nosniff` 和 `strict-origin-when-cross-origin`。使用第三方门户或不同子域嵌入时请先验证兼容性。Nginx 直接返回的静态文件和错误页需要单独配置响应头。

站点根目录必须指向 `public/`，并配置 Laravel 伪静态规则（否则 `/login`、`/admin/*`、`/openapi/*` 会返回 Nginx 404）：

```nginx
root /www/wwwroot/mf/zjmf-laravel13/public;
index index.php index.html;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

若站点配置了 `error_page 404 /404.html;`，在同一个 `server` 块加入以下精确匹配。Laravel 提供错误页正文，直接访问 `/404.html` 与请求不存在的路径均应返回 404。

```nginx
location = /404.html {
    fastcgi_intercept_errors off;
    fastcgi_pass unix:/tmp/php-cgi-84.sock;
    include fastcgi.conf;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
}
```

每次部署后在公开访问地址执行站点检查。脚本校验 `/404.html` 的 GET、HEAD 和未知路径的 GET，状态码或错误页正文异常时返回非零。

```sh
bash scripts/check-deployment.sh https://your-domain
```

已启用 gzip 的站点可在现有 `gzip_types` 列表追加 `text/markdown`，压缩商品目录的 `.md` 响应。若在站点的 `server` 块覆盖全局设置，需保留现有类型。重新加载 Nginx 后，以带 `Accept-Encoding: gzip` 的 GET 请求检查 `/catalog/index.md` 的 `Content-Encoding: gzip`。

为 `/openapi/` 指定 Laravel 入口并关闭 `fastcgi_intercept_errors`，让应用返回的 4xx 和 JSON 正文到达调用方。这个配置适用于启用了 `fastcgi_intercept_errors on` 和 `error_page 404 /404.html` 的站点。

```nginx
location ^~ /openapi/ {
    fastcgi_intercept_errors off;
    fastcgi_pass  unix:/tmp/php-cgi-84.sock;
    include fastcgi.conf;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_param SCRIPT_NAME     /index.php;
}
```

`fastcgi_pass` 的 socket 路径需与所用 PHP 版本的 `enable-php-XX.conf` 保持一致。修改前备份该站点配置，执行 `nginx -t` 成功后用 `nginx -s reload` 平滑加载。以下只读请求无需登录。`/openapi/login` 应返回 HTTP 200，未知路径应返回 HTTP 404，两者的 `Content-Type` 均应为 `application/json`。

```sh
curl -sS -D - -o /dev/null -H 'Accept: application/json' 'http://127.0.0.1/openapi/login'
curl -sS -D - -o /dev/null -H 'Accept: application/json' 'http://127.0.0.1/openapi/audit/no/such/deep/path'
```

登录后可用有效 Bearer 令牌核对工单、主机等资源的访问权限及业务 JSON，避免把令牌写入文档或终端日志。供应商接口与本站路由的区别见[驱动调用边界](api/README.md#驱动调用边界)。

使用非默认后台入口时，在 PHP-FPM 和 CLI 使用相同的 `ADMIN_PATH`，例如 `ADMIN_PATH=backoffice`。发布工具仍以 `public/admin/` 为产物目录。可在 `public/backoffice` 尚未被占用时执行 `ln -s admin public/backoffice`，也可在 Web 服务器将该 URI 映射到同一目录，并将不存在的文件交由 Laravel 处理。浏览器从 `/backoffice/` 进入，尾部斜杠用于解析相对的 `config.js`、语言包、插件主题、TinyMCE 和 API 请求。修改后更新现有路由与配置缓存。`config.js` 默认沿用当前同源路径，自定义注入继续使用同源地址。

## 4. 目录权限

检查 PHP-FPM、Worker 和调度进程的实际用户。确认站点用户可写 `storage/framework/`、`storage/logs/`、`bootstrap/cache/` 及业务需要的上传、下载和数据目录。以站点用户执行 Artisan。若日志或编译模板被 root 创建，先查明执行入口，修正该入口与受影响的文件属主。

不要递归放宽整个 `storage/` 的权限。使用文件密钥时保留 [`storage/zjmf-credentials.key`](server-credentials.md) 的 `0600` 权限和正确属主，单独验证可恢复的密钥备份。限制配置缓存和备份的读取权限。

### 增量发布

1. 从目标功能列出实际依赖。沿路由、控制器、服务、队列消息及消费者检查 `app/`、`routes/`、迁移和依赖版本。页面还要核对 `resources/views/`、`public/plugins/`、`public/themes/` 及[后台生成资源](../resources/admin/README.md)。只发布本次范围内需要的文件。
2. 逐文件比较线上哈希、来源提交和待发布内容。已有局部补丁时，先在隔离副本还原目标站点的代码组合，验证接口字段和加载顺序。例如后台建单读取 `creation_tasks` 前要确认写入服务实际返回该字段。无法独立切换时安排配套发布或暂缓，避免带入未授权的业务改动。
3. 在 Web 根目录外保存旧文件、路径、权限、属主、新增项和校验清单，验证可读并准备回退。保留站点环境、安装锁、密钥及用户数据。写入前再次核对旧哈希。先放置向后兼容的依赖，再切换调用方，例如先放共享视图再换插件模板。同一文件系统内原子替换单个文件，多文件不兼容时统一切换。
4. 用站点 PHP 和实际用户验证加载与渲染，按需更新缓存及[队列进程](#7-队列进程)。核对线上哈希、属主、源站与 CDN 的同一请求、业务响应和新增日志。出现回归时停止扩大发布，按逆序还原旧文件和本次新增项，复测原入口。数据库变更及外部动作需单独核对。
5. 发布记录保留来源提交或补丁、实际文件清单与哈希、备份位置、验证结果及未发布依赖。区分已修复、已验证、已推送和已上线，不能用仓库提交号代替局部上线清单。

## 5. 定时任务

- **系统定时任务**（每分钟调度，写入 `www` 用户的 crontab）：
  ```cron
  * * * * * cd /www/wwwroot/mf/zjmf-laravel13 && /www/server/php/84/bin/php artisan schedule:run >> storage/logs/cron.log 2>&1
  ```
  `routes/console.php` 已注册 `zjmf:cron` 并配置防重叠执行。

- **宝塔直接执行业务任务**：也可使用后台自动任务页给出的 `artisan zjmf:cron` 命令，周期设为**每 15 分钟**并开启宝塔的禁止重复执行。与上述 scheduler 方式选用一种。宝塔以 root 启动 Shell 时，应切换到 `www`：
  ```bash
  # 清理宝塔为当前任务生成的 .pl 状态标记，即使 PHP 失败也执行。
  trap 'rm -f -- "$0.pl"' EXIT
  /usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:cron --no-interaction
  task_status=$?
  if [ "$task_status" -ne 0 ]; then
      echo "ZJMF cron failed (exit $task_status)" >&2
  fi
  exit "$task_status"
  ```
  PHP 路径应使用站点对应的 PHP 8.4 CLI。迁移后根目录没有 `think` 文件，旧的 `php .../think cron` 和 `think queue:work --daemon` 命令均需替换。宝塔任务尾部的 `Successful` 可能无条件输出，需保留 PHP 的退出码并核对任务日志。

  全站计划任务仅通过 CLI 执行；`/admin/cron/exec` HTTP 入口已移除，超级管理员也不可通过网页请求触发。后台仅保留自动任务配置。升级时如启用路由缓存，须清理或重新生成。

  自动任务包含不同执行频率，应按上述周期调度。每日任务在本地日期达到 `cron_day_start_time` 后的首次调用中启动，错过整点可在同一天补跑。每日和半小时任务在开始时记录本次执行，单个步骤抛出异常后其余步骤继续，命令会输出失败步骤并返回非零退出码。

  默认应用时区为 `Asia/Shanghai`，可用 `APP_TIMEZONE` 覆盖。调整时区后，常驻 Worker 需重启才能读取新配置。同一部署的调度进程应使用相同的 Laravel 缓存和前缀，供 `zjmf:cron` 获取互斥锁。

  每日任务记录站点当天各步骤的结果。进程中断后，常规调度在同一天续跑尚未开始的步骤。失败和中断时正在执行的步骤保留原状态。核对日志并确认外部操作结果后，可用站点 PHP 以 `www` 执行 `artisan zjmf:cron --retry-daily-step=invoice`，其中 `invoice` 替换为日志中 `daily:` 后的步骤名。命令使用同一互斥锁，仅执行当天明确记录为失败的指定步骤。已成功、执行中断仍标为运行中的步骤和往日记录均不可通过该参数重试。

  后台启用邮件或 FTP 备份后，Cron 从每日起始时间起为当前连接生成 MySQL ZIP 归档，默认保存在 `downloads/database/`。FTP 的加密选项使用 FTPS，并独立读取被动模式设置。失败的目的地在 5 分钟后可随下一轮 Cron 重试，同一天已记录成功的目的地跳过，优先重用现存归档。`database-backup` 失败会使命令返回非零。归档含 `DROP TABLE`，恢复演练应将解压得到的 SQL 导入隔离数据库，并核对数据、表前缀和外键。

  日志保留天数读取后台的 `deletelogtime`，未配置有效天数时为 15 天。任务只清理 `storage/logs/laravel-YYYY-MM-DD.log` 中日期和最后写入时间都超过保留期限的文件。Laravel 可配置 `LOG_CHANNEL=daily` 和 `LOG_DAILY_DAYS` 输出并保留按日轮换的日志。`storage/logs/laravel.log` 和 crontab 重定向写入的 `storage/logs/cron.log` 可由系统 logrotate 单独轮换。

## 6. 数据库安装与升级

**服务器登录密码升级**涉及独立密钥、字段扩容和存量转换。首次上线请先阅读[服务器登录密码升级与恢复](server-credentials.md)，在停写期间完成迁移和复查。全新安装也需持久化并单独备份站点密钥，多节点需预先配置统一的 `ZJMF_CREDENTIAL_KEY`。

### 全新空库安装

使用 `zjmf:install` 导入基线、执行 Laravel 迁移、创建超管和站点配置、补齐默认导航并生成 `data/install.lock`。旧 ThinkPHP Web 安装程序（`/install.html`、`api/install/*`）、静态升级脚本（`public/upgrade/`）和在线覆盖升级入口已退役。保留默认完整安装流程，避免使用 `--skip-migrate`。运行以下命令后按提示输入超管密码。

```bash
/usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:install --admin=admin --site-name='Your Company' --domain='https://your-domain'
```

安装基线的七张 InnoDB 宽表显式使用 `ROW_FORMAT=DYNAMIC`。MySQL 8 的空库验收开启 `innodb_strict_mode`，使用 16 KiB InnoDB 页及项目默认的连接 SQL 模式 `NO_ENGINE_SUBSTITUTION`。请通过安装命令导入。直接用 MySQL 8 客户端以默认 SQL 模式导入时，历史权限数据会触发 `Data too long for column 'title'`。

如果当前表前缀下已有表，但缺少 `configuration` 或 `user`，安装命令会拒绝导入。请先恢复缺失表，或改用空库。即使指定 `--force` 也会执行这个检查。独立测试实例安装后可运行 `zjmf:seed-demo` 生成[可选测试数据](demo-test-data.md)，正式安装与升级不会加载这些数据。

`zjmf:install` 不会写入 `database_upgrade_history` 的完成记录，所以全新安装后 `php scripts/upgrade-database.php --check` 显示 `completed: false` 属于预期，并不表示缺少结构：Laravel 安装迁移与业务库专项升级调用相同的实现，全新安装无需再执行 `--apply`。专项升级只面向已有业务库；全新库日后通过 `/update` 覆盖更新时，更新器会先备份再执行一次可重入的专项升级并记下完成记录。

### 已有业务库升级

部署前备份数据库，在隔离副本核对目标连接及待执行的升级。历史初始化 SQL 位于 `database/legacy/mysql-schema.sql`，包含 `DROP TABLE`，仅用于新建空库或隔离恢复。该文件应留在 `database/legacy/`，因为 Laravel 在没有迁移记录时会自动导入 `database/schema/` 下与连接名称对应的文件，即使指定了 `migrate --path`。

`/update` 是**源码覆盖后的数据库更新器**，不是代码上传或发布器。它要求超级管理员会话与 Laravel CSRF；未登录访问返回 HTTP 401，非超级管理员返回 403。预检确认 PHP 8.4.1+、已安装的 Laravel 与 `composer.lock` 一致、`mysql`/`mysqldump` 客户端可执行（MySQL 与 MariaDB 客户端均可；MariaDB 的 `mysqldump` 不接受 MySQL 专有的 `--set-gtid-purged`，更新器按客户端版本自动省略）、私有备份目录可用，并检查业务库升级条件。POST 前还必须实际暂停并排空队列 worker、Cron、MySQL 事件、独立集成程序和其他数据库写入者，再勾选确认。维护模式不能停止已经运行的写入进程。

构建源码覆盖包时，在完成全部代码、依赖锁文件和迁移后，以发布用 PHP 生成专用标记；发布 ID 只允许字母、数字、点、下划线和短横线：

```bash
/www/server/php/84/bin/php scripts/write-overlay-manifest.php overlay-2027-01-01-2
```

将生成的 `update/manifest.json` 随源码包覆盖到项目根目录。从 Git 打包源码时请使用 `git -c core.autocrlf=false -c core.eol=lf archive`：在启用了 `core.autocrlf=true` 的 Windows 机器上直接 `git archive` 会把全部文本文件写成 CRLF，Linux 下 `bash scripts/*.sh`、`./artisan` 会直接失败（`fingerprint()` 会归一化行尾，所以这种包能通过预检却跑不起来）。清单中的 `build_sha256` 绑定站点运行时实际加载的全部源码——`app/`、`bootstrap/`（不含 `bootstrap/cache/`：Composer 与 Artisan 在各服务器上生成的 `packages.php`、`services.php` 及配置、路由缓存不参与校验）、`config/`、`database/migrations/` 与 `database/seeders/`、`lang/`、`public/plugins/`（不含其中的 `vendor`、`node_modules`）、`public/language/`、`resources/views/`、`resources/legacy_config/`、`resources/legacy_captcha/`、`routes/`，以及 `artisan`、`composer.json`、`composer.lock` 和 `public/index.php` 等入口文件——用来拒绝旧清单、不完整覆盖或被改动过的支付插件与模板；清单不包含命令或脚本。解压覆盖不会删除旧版本已移除的文件，残留文件同样使校验失败（页面只提示“不匹配”），覆盖后可对照解压出的包目录用 `diff -rq --strip-trailing-cr -x vendor -x node_modules 包目录/目录 站点目录/目录` 逐个目录找出并删除残留。覆盖代码、执行 `composer install --no-dev --optimize-autoloader` 并确认站点 PHP/FPM 使用目标 PHP 后，才访问 `/update`。更新页依次创建业务库私有备份、运行现有业务库专项升级并核验，然后执行 `migrate --force`。成功后仅删除项目根目录下只含 `manifest.json` 的 `update/` 空目录，不递归删除其他文件；PHP 运行用户对项目根目录没有写权限时，数据库和迁移照常完成，页面会提示由项目属主执行 `rm -rf update`，之后重新打开更新页点击“继续更新”清除进度记录即可，不需要为此放开项目目录权限。预先处于维护模式的站点不会被更新器自动开放。

更新器在 `storage/framework/overlay-update-state.json` 以 0600 权限保存发布、数据库目标、阶段及私有备份清单路径；它先取本机文件锁，再持有覆盖整个更新周期的 MySQL 命名锁，以串行化共享同一数据库的多节点更新。业务库阶段成功后会先持久化阶段和备份路径，再进入迁移；进入清理阶段后重试只清理目录和完成维护收尾，不会重跑数据库步骤。若浏览器、PHP-FPM 或代理超时，先等待原请求退出并确认互斥锁已释放；然后以 Web 用户和同一套源码在命令行检查或继续同一进度：

```bash
/usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:overlay-update
/usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:overlay-update --writers-paused
```

第一条只预检/报告进度；第二条会继续更新，因此仅在重新确认所有数据库写入者仍已暂停后使用。若 `update/` 有清单之外的文件，更新器拒绝递归删除；先人工核对这些文件，再移走确认无用的额外文件并重试。失败处理按阶段区分：业务库阶段在**写入任何数据之前**失败（预检、备份，例如 `mysqldump` 不可用）时，更新器自动解除自己启用的维护模式并清除进度，站点恢复访问，页面和命令行直接给出失败阶段与根因（如 `mysqldump` 的原始报错），修复后重新执行即可；业务库阶段在**已经写入部分数据之后**失败，或迁移阶段失败时，保持维护模式与停写，进度记录保留，页面显示失败阶段、备份清单路径和根因，修复后重新执行会从该阶段续做，或按备份清单恢复。其他意外错误的根因摘要同样写入带追踪号的应用日志。不要直接删除私有进度文件。更新页不下载、解压或执行包内任意脚本，也不替代代码/数据库预备份；旧在线覆盖/解压 API 仍保持禁用。

本次发布要求执行专项升级时，按[原业务库升级流程](database-upgrade-script.md)运行 `scripts/upgrade-database.php --check` 并核对升级范围，再暂停写入者并应用专项升级。该脚本直接升级业务结构，使用独立升级记录。

以 Web 用户应用待执行的 Laravel 迁移。如果本次发布同时要求两种升级，按照对应发布说明安排执行顺序，并先在隔离副本验证。生产库禁用 `migrate:fresh`、`migrate:refresh` 和指向历史初始化 SQL 的 `--schema-path`。

```bash
/usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan migrate --force
```

`data/install.lock` 保存在部署目录。首次拉取移除跟踪的提交时，Git 会移除原先没有本地改动的锁文件。已有库通过当前表前缀下的 `option` 或 `options` 表继续识别为已安装。需要保留 CLI 防重装保护时，可由 Web 服务用户重新创建该锁文件。

### 隔离验收

在隔离副本根目录运行。数据库测试使用随机 MySQL 测试库，在临时目录验证安装锁与升级备份。正式部署以目标数据库版本的隔离演练为准。

全新安装、数据库会话登录和业务库升级使用 [Docker MySQL 5.7 测试容器](database-refactor-mysql57.md#隔离测试)：

```bash
APP_PHP=/www/server/php/84/bin/php
runuser -u www -- env APP_PHP="$APP_PHP" \
  bash scripts/test-mysql57.sh --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky \
  tests/Feature/FreshMysqlInstallationTest.php \
  tests/Feature/InstallAndUpgradePolicyTest.php \
  tests/Feature/BusinessDatabaseUpgradeTest.php \
  tests/Feature/UpgradeSnapshotTest.php
```

仅复核既有 SQLite 专用夹具时，注意 `UpgradeVersionReadCompatibilityTest` 绑定内存库。其结果不覆盖 MySQL 基线导入、原生备份或恢复。

- **安装和升级检查**
  - 仓库自带 QRuser 用户中心和 qrccart 购物车。旧数据库中的主题配置为空或指向已移除的内置主题时，运行时会选用这两套主题。示例子主题 `child-theme-example` 继承 QRuser，部署时需与父主题目录一并发布。
  - 从仍在管理员登录时执行历史修正的版本升级时，备份现有数据库。发布代码并运行 `php artisan migrate --force` 后，用 Web 服务用户执行一次下列命令，再重启队列。该命令按历史标记补齐数据库修正，可以重跑。启用旧版短信模板的部署可能通过现有短信插件同步验证码模板。

    ```bash
    /usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:apply-legacy-login-updates
    ```

  - 后台 `/common` 只读取初始化数据。需要补齐旧版邮件和短信通知模板时，以 Web 用户运行 `php artisan zjmf:refresh-notification-templates`。该命令可重复执行，已配置的短信插件可能提交新模板审核。升级后先执行 `000010_link_certification_attempts_to_invoices`，再开放 OpenAPI 实名提交，以原子登记认证记录和对应账单。
  - 完成迁移和维护命令后，按[队列进程](#7-队列进程)核对重启范围及新进程接管情况。
  - 收款回调启用前执行 `000011_add_gateway_receipt_currency_to_accounts`。新流水保留网关原币、实收及入账汇率。账务金额继续使用客户币种。固定人民币结算的内置网关按后台配置汇率生成付款金额，首次收到回执也按当时的配置汇率核账。变更汇率前核对在途付款。
  - 默认数据库会话表由迁移 `000008_create_sessions_table` 创建。默认前缀下实际表名为 `shd_sessions`，已有同名表及其数据会保留。启用独立的 `SESSION_CONNECTION` 或自定义 `SESSION_TABLE` 时，需在对应连接确认会话表已就位。
  - 同一次发布切换 PHP 代码和后台前端入口。后台会话写请求、客户端网页登录和表单提交使用同源 URL 与 Laravel CSRF 令牌。后台 `config.js` 如设置 `window.global`，应指向同源 API；TLS 由反向代理终止时，将直接代理的 IP 或 CIDR 填入 `ZJMF_TRUSTED_PROXIES`（逗号分隔），由代理覆盖 `X-Forwarded-Proto`、`X-Forwarded-Host`、`X-Forwarded-Port` 和 `X-Forwarded-For`。更新后重建已有的配置缓存。将 `/browser-csrf.js` 作为普通静态资源提供给旧主题与插件页面。
  - 调用后台接口的集成需改用对应的 POST 或 DELETE，并随请求提交会话令牌。OpenAPI 通过 `Authorization` 认证。旧上游对接仍可在原登录入口获取凭据，并用显式 JWT 请求客户端接口。自定义网关如果使用第三方 POST 回调，应核查签名与业务回执，再按完整回调路径配置 CSRF 豁免。
  - 分销佣金升级需要先执行增量迁移，再开放后台退款和分销入口。新确认的账单会记录入账时的推广员。原有已确认账单没有该记录，首次处理退款时沿用付款客户当前的推荐关系。新版不会回算已经确认的历史佣金。
  - 迁移 `000012_add_combined_into_to_invoices` 为新的合并单锁定子单。上线前核对历史待付合并单和已收流水。新支付会复核子单当前净欠款，金额不符的旧合并单须先对账，再通过取消及重建方式更新。续费子单被合并期间，到期销毁延后，正常到期暂停仍可执行。合并单完成支付或解除后，定时任务按最新账单状态处理。
  - 实例上游绑定迁移按执行时的商品配置为已有主机回填快照。请在恢复商品换绑、开通和续费队列前执行迁移。若商品在迁移前已换绑，需先核对老实例的实际供应商与当前配置。
  - `000013_add_upstream_event_key_to_ticket_replies` 为工单回推添加事件键。升级后上游重试应复用原回复的 `rid`。旧调用方未提供稳定回复 ID 时，用签名中的 `rand_str` 识别重送，需保留同一次回推的随机串和签名。
  - `000006_track_dcim_add_on_delivery` 将旧版已付款增值记录标为 `delivered`，以免升级后重放可能已经完成的交付。旧记录的 `upstream_invoice_id = 0` 可能来自本地交付，也可能代表旧版未保存上游回执。需要核对时，从缺少驱动及上游回执的已付款记录入手，按账单、主机绑定和实例流量或重装次数对照历史日志及供应商账单。确认实际交付前，避免批量将状态重置为 `pending` 或补写推测的回执 ID。以下只读查询使用默认表前缀，自定义前缀需替换。

    ```sql
    SELECT r.id, r.type, r.hostid, r.invoiceid, r.pay_time, i.status AS invoice_status
    FROM shd_dcim_buy_record AS r
    LEFT JOIN shd_invoices AS i ON i.id = r.invoiceid
    WHERE r.status = 1 AND r.delivery_status = 'delivered'
      AND r.delivery_driver = '' AND r.upstream_invoice_id = 0;
    ```

- **旧库单引号默认值修复**由 `zjmf:repair-legacy-fields` 执行。需要修复时，先在使用相同表前缀的 MySQL 数据库副本执行并核对结果。命令只处理当前连接、应用表前缀和默认值恰为一个单引号的列，保留列类型、空值属性、排序规则与注释。日志表仅修复列默认值，其余匹配列同时清理值恰为一个单引号的数据。管理员登录不再运行此维护操作。

  ```bash
  /usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan zjmf:repair-legacy-fields
  ```

## 7. 队列进程

- **Laravel 专用队列表与失败任务表**：迁移 `000001` 和 `000002` 随全量迁移执行，使用连接的 `DB_PREFIX`，默认实际表名为 `shd_failed_jobs`、`shd_laravel_jobs`。

  数据库队列默认使用 `DB_QUEUE_TABLE=laravel_jobs`；若 `.env` 显式配置 `DB_QUEUE_TABLE=jobs`，仍会覆盖新默认值，必须在启动 Laravel Worker 前改为独立表。旧 ThinkPHP 的 `shd_jobs` 表归旧系统使用，其 payload 和 `reserved` 语义与 Laravel 不兼容，两个系统不能共用消费表，也不要直接搬运旧表 payload。若配置 `DB_QUEUE_CONNECTION` 指向其他连接，需核对队列表迁移执行的目标连接。`QUEUE_FAILED_DRIVER=database-uuids` 使用失败任务表记录达到重试上限的异常。回滚两个迁移会删除 Laravel 待处理任务和失败记录，回滚前需备份。

- **队列 Worker**　旧兼容任务默认投递到 `default`；现代任务通过 `ZjmfServiceProvider` 分流到 `billing`、`provision`、`mail`、`sms`，营销任务使用 `SendActivationMarketing`。只监听 `default` 会遗漏其他队列。
  ```bash
  /usr/sbin/runuser -u www -- /www/server/php/84/bin/php /www/wwwroot/mf/zjmf-laravel13/artisan queue:work --queue=default,billing,provision,mail,sms,SendActivationMarketing --sleep=3 --tries=3 --timeout=90 --memory=256
  ```
  此命令读取 `.env` 的 `QUEUE_CONNECTION`，可用于 `database` 或 `redis` 连接。Laravel 需要自己的 Worker 和独立队列表；继续运行的旧 ThinkPHP Worker 只能监听旧表，不可替代此进程。切换数据库队列表配置后，应重建已有配置缓存并重启本项目旧的 Laravel Worker，避免进程继续使用 `shd_jobs`；核对待处理记录由各自系统消费。Supervisor 中直接使用 PHP 命令，并指定 `user=www` 与项目目录：

  ```ini
  [program:zjmf-laravel13-queue]
  directory=/www/wwwroot/mf/zjmf-laravel13
  command=/www/server/php/84/bin/php artisan queue:work --queue=default,billing,provision,mail,sms,SendActivationMarketing --sleep=3 --tries=3 --timeout=90 --memory=256
  user=www
  autostart=true
  autorestart=true
  stopasgroup=true
  killasgroup=true
  stopwaitsecs=150
  ```
  `config/queue.php` 中 database、redis 的 `retry_after` 均为 120 秒，因此 Worker 使用 `--timeout=90`，确保超时小于任务重新可见时间，降低重复消费风险。若上游开通请求确实需要更长时间，应同时增大 `retry_after` 和 Worker 超时，始终保持 `timeout < retry_after`；Supervisor 的 `stopwaitsecs` 也应大于单个任务最长运行时间。

  启用 Telegram 通知时，单独配置 `bots` 队列 Worker。采用轮询时还需运行 `zjmf:bots:poll telegram`。见 [机器人通知进程配置](bot-notification-channels.md)。

  后台「系统相关 → 缓存与运行状态」显示本节点检测到的队列 Worker、机器人队列和轮询进程。现有 `zjmf:cron` 从 Linux `/proc` 采集运行数与可识别的 Supervisor 归属，超过 30 分钟未采集会标记为过期。需要立即采集时，可用站点 PHP 以 `www` 执行 `artisan zjmf:runtime-processes`。

  `zjmf:create` 目前仅单次消费历史 `autoCreate` 队列，不能替代 `provision` 或其他队列的常驻 Worker。可使用 `artisan queue:failed` 查看失败任务；确认失败原因并修复后，再针对指定任务执行 `artisan queue:retry <uuid>`。

  **核对守护方式与平滑接管**

  - 先按项目路径、用户和监听队列定位进程。用 `systemctl status <PID>` 或进程的 cgroup 查所属 systemd 单元，再用 `systemctl show <单元> -p MainPID -p User -p Restart -p ExecStart` 核对。Supervisor 查看 `supervisorctl status` 及对应配置。宝塔同时检查守护配置与计划任务，避免同一组进程被重复托管。启动暂停的服务前先核对积压任务及外发影响。
  - 只有常驻进程需要加载新代码时才安排重启。确认缓存驱动、前缀和作用范围后，可在项目目录以站点用户执行 `"$APP_PHP" artisan queue:restart`。同一缓存命名空间下的其他 Worker 也可能收到该信号。只更新主队列时，确认目标 PHP Worker 已监听退出信号、守护配置可在正常退出后重新拉起，再定向通知其平滑退出。不要清空 Redis 或为验收重放任务。
  - 等待在途任务结束，核对新 PID、工作目录、用户、监听队列和日志，分别检查主队列、机器人队列与轮询。未接管时先查退出原因和守护日志，避免额外启动第二套进程。

  启用异步已付履约时，迁移 `000009_create_paid_invoice_dispatches_table` 会建立持久派发记录。网关入账、余额支付和后台人工入账在支付事务内登记派发，提交后请求中断时记录仍可补投。`zjmf:cron` 会补投已到重试时间的记录。队列恢复后也可执行 `php artisan zjmf:dispatch-paid-invoices`，或用 `php artisan zjmf:dispatch-paid-invoices 123` 指定本地账单 ID。派发失败的记录在 60 秒后具备补投资格，实际时间取决于 Cron 周期或手动执行时间。Worker 执行异常达到三次后由 `queue:failed` 与 `queue:retry <uuid>` 管理。

  若已入队任务疑似丢失，先用 `"$APP_PHP" artisan zjmf:dispatch-paid-invoices 123 --diagnose` 查看账单 123 的派发记录。核实队列、运行中的 Worker、失败任务和远端账单或实例，确认原任务丢失且没有执行动作后，才可用 `"$APP_PHP" artisan zjmf:dispatch-paid-invoices 123 --retry-lost=456` 补投派发 456。仅接受超时仍为 queued、仍匹配原支付且无履约步骤记录的派发。补投会使迟到的原任务失效。已有履约记录、支付结果未知或仅上游余额不足时，先核对原操作，不能据排队时长重新采购。

  同一条 `--diagnose` 命令也会列出超过 5 分钟仍为 `running` 或 `unknown` 的履约步骤。先核对账单、队列、原任务和供应商记录。`balance_renewal` 的 Item 列是主机 ID。上游余额不足时保留本地新期限，补足后优先在后台重试原任务。已扣款且回执丢失时只核对原账单，结果未明时不要另下新单。

  原任务已中断且无法从后台恢复时，可用 `"$APP_PHP" artisan zjmf:dispatch-paid-invoices 123 --resume=456` 重新派发有独立业务记录的续费、升级或 DCIM 增值服务。沿用原操作记录，旧队列令牌失效。命令成功仅表示已交付给派发流程，需复查履约和远端结果。开通、通知等结果未知时不得据超时重放。

  对没有上游账单跟踪的本地模块余额续费，必须先查驱动日志和实际到期日。确认模块已续期，在上面的 `--resume` 命令附加 `--local-renewal=applied`，仅补完后续步骤。确认未执行才可附加 `--local-renewal=not-applied` 允许再次调用驱动。结果不明时保留待核查状态。

  后台退款和账单余额退回与同一账单的已付履约互斥。履约仍在执行时，后台接口返回业务状态 `409`，可稍后重试。异步 worker 遇到该锁争用时会把派发交回待投递状态，15 秒后具备补投资格。
