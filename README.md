# ZJMF Laravel 13

ZJMF 是基于 **Laravel 13** 的云主机销售与账务管理系统，提供后台管理、客户自助中心和 OpenAPI。项目源自智简魔方（ZJMF v3.5.8），保留了核心业务数据和业务驱动的兼容层。

## 主要功能

- 商品订购、账单支付、实例开通与续费、工单管理。
- 公开商品目录按分组和商品配置发布，提供 HTML、Markdown、JSON-LD、sitemap 和 `llms.txt`。 [商品目录说明](docs/catalog-seo-geo-acceptance.md)
- 支持邮件、短信和 Telegram 通知，客户和管理员可绑定机器人。 [通知渠道说明](docs/bot-notification-channels.md)
- 客户与管理员可选用邮箱验证码和 Passkey 登录。正式站点使用 Passkey 需配置 HTTPS 域名。 [登录配置说明](docs/alternative-logins.md)

## 安装与升级

Composer 锁定 Laravel 13.46.0，PHP 最低版本为 8.4.1。已验证 PHP 8.4.21，隔离数据库验收使用 MySQL 5.7.44。

- 空库安装使用 `zjmf:install`，按部署指南配置依赖、`.env`、Nginx、定时任务与队列。 [部署指南](docs/deployment.md)
- 已部署实例按发布要求应用 Laravel 迁移。需要升级历史业务库结构时，先预检、备份并停写。 [原库升级指南](docs/database-upgrade-script.md)
- 独立测试实例安装完成后，可运行 `zjmf:seed-demo` 导入测试数据。 [可选测试数据](docs/demo-test-data.md)

## 开发与验证

在隔离检出中安装 Composer 开发依赖，再执行以下命令。将 `APP_PHP` 指向项目配置的 PHP CLI。验证已安装页面时可用 `touch data/install.lock` 准备安装状态。空库安装回归使用独立目录。

```bash
export APP_PHP=/www/server/php/84/bin/php

# 同时检查源码回归和文件行数，需已安装 resources/admin 的开发依赖，不启动 Laravel
bash scripts/check-source.sh
```

只查一项时可单独运行对应命令。

- `"$APP_PHP" scripts/check-app-file-size.php` 检查 `app/` 的 PHP、后台源码和 Blade 模板行数。
- `node scripts/check-source-regressions.cjs` 检查 BCMath 默认精度写入、缺少显式精度的调用及后台新增的 `regeneratorRuntime` 引用。

清理已有违规项后，只给对应的单项命令追加 `--update-baseline` 收紧基线，复查差异并重新运行普通检查。

默认 PHPUnit 配置使用 SQLite。验证指定用例时在命令末尾加测试文件路径。

```bash
"$APP_PHP" -d disable_functions= -d opcache.enable_cli=0 -d opcache.jit=0 \
  -d memory_limit=1G vendor/bin/phpunit
```

需要 [MySQL 5.7 隔离回归](docs/database-refactor-mysql57.md#隔离测试)时先确认测试连接，已有测试容器可复用。

```bash
docker compose -p zjmf-tests -f tests/docker/mysql57.compose.yml up -d --wait
bash scripts/test-mysql57.sh tests/Feature/PublicCatalogPagesTest.php
```

真实浏览器验收使用 Playwright、PHP 和隔离 MySQL。 [账单端到端验收](docs/admin-billing-fullstack-acceptance.md)

查询路由可运行 `"$APP_PHP" artisan route:list --except-vendor`。 [开发与维护约束](AGENTS.md)

## 源码与兼容范围

- `app/Http/Controllers/`、`app/Services/`、`app/Models/` 和 `routes/` 存放接口、业务逻辑、数据模型与路由。
- `app/Compat/` 和 `app/Support/` 提供 ThinkPHP 5.1 / ThinkCMF 5.1 兼容层。
- `resources/views/themes/` 存放 Blade 主题模板，`public/themes/` 提供对应的静态资源和语言包。
- `resources/admin/src/` 存放后台源码，`public/admin/` 存放后台发布产物，`public/plugins/` 存放业务驱动及模块。

## 维护入口

- [前台主题与脚本](docs/blade-frontend.md) · [后台开发与发布](resources/admin/README.md)
- [接口与扩展](docs/api/README.md) · [登录与鉴权](docs/authentication-policy.md) · [机器人渠道扩展](docs/bot-channel-extension-standard.md)
- [后台开发技能](.agents/skills/zjmf-admin-development/SKILL.md) · [主题开发技能](.agents/skills/zjmf-theme-development/SKILL.md)
- [选择回归测试](.agents/skills/zjmf-select-regression-tests/SKILL.md) · [审查账务履约](.agents/skills/zjmf-review-billing-fulfillment/SKILL.md)

日期标注的排查和验收报告描述当时的版本。判断当前行为时，核对对应实现与测试断言。
