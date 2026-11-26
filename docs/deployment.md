# 部署与运维指南

## 1. 运行环境要求

- **PHP**：8.4.x（当前验证版本 `8.4.21`），需开启 `pdo_mysql`、`redis`、`gd`、`mbstring`、`bcmath`、`curl`、`openssl`、`zip` 扩展
- **数据库**：MySQL / MariaDB（表前缀 `DB_PREFIX=shd_`）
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

# ZJMF 历史加密与鉴权密钥（需与原 3.5.8 库内数据一致）
ZJMF_AUTHCODE=b9Ohn81DYxUy4qPluy
ZJMF_JWT_KEY=op8FhjzGHRUaPsOXLdu24CmD90EJ3l
ZJMF_AES_KEY=idcsmart.finance
ZJMF_AES_IV=9311019310287172
```

## 3. Nginx 配置

站点根目录必须指向 `public/`，并配置 Laravel 伪静态规则（否则 `/login`、`/admin/*`、`/openapi/*` 会返回 Nginx 404）：

```nginx
root /www/wwwroot/mf/zjmf-laravel13/public;
index index.php index.html;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

## 4. 目录权限

PHP-FPM / Web 服务用户（如 `www:www`）必须对以下目录拥有读写权限：

```bash
chown -R www:www storage bootstrap/cache uploads downloads
chmod -R 775 storage bootstrap/cache
```

> 注意：若以 `root` 在命令行执行过 `php artisan` 或临时 PHP 脚本，可能生成属主为 `root` 的日志（`storage/logs/laravel.log`）或模板缓存（`storage/framework/views/tp_*.php`），需重新执行上述 `chown` 命令，避免 Web 请求出现 `Permission denied`。

## 5. 定时任务与队列进程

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

  不能只安排每天执行一次：旧业务包含每小时、每半小时的工作，每日工作还要求在 `cron_day_start_time` 对应整点后的 15 分钟内进入；该小时按应用时区计算。

  默认应用时区与旧版一致为 `Asia/Shanghai`，可用 `APP_TIMEZONE` 覆盖；避免任务日志和每日执行窗口相差八小时。调整时区后，常驻 Worker 需重启才能读取新配置。

- **队列 Worker**（建议使用 Supervisor 常驻运行）：
  ```bash
  # 默认与通知队列（发票后处理、邮件、短信等）
  php artisan queue:work --sleep=3 --tries=3

  # 主机自动开通队列（单次处理）
  php artisan zjmf:create

  # 营销通知队列（保持旧版队列名，Laravel Worker 默认常驻）
  php artisan queue:work --queue=SendActivationMarketing --memory=128 --tries=0
  ```
