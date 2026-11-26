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

- **系统定时任务**（每分钟调度）：
  ```cron
  * * * * * cd /www/wwwroot/mf/zjmf-laravel13 && php artisan schedule:run >> /dev/null 2>&1
  ```
  也可手动触发：`php artisan zjmf:cron`

- **队列 Worker**（建议使用 Supervisor 常驻运行）：
  ```bash
  # 默认与通知队列（发票后处理、邮件、短信等）
  php artisan queue:work --sleep=3 --tries=3

  # 主机自动开通队列（单次处理）
  php artisan zjmf:create
  ```
