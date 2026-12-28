# ZJMF Laravel 13

ZJMF 是基于 **Laravel 13** 的云主机销售与账务管理系统，提供后台管理、客户自助中心和 OpenAPI。项目源自智简魔方（ZJMF v3.5.8），保留了核心业务数据和业务驱动的兼容层。

## 主要功能

- 商品订购、账单支付、实例开通与续费、工单管理。
- 公开商品目录按分组和商品配置发布，提供 HTML、Markdown、JSON-LD、sitemap 和 `llms.txt`。 [商品目录说明](docs/catalog-seo-geo-acceptance.md)
- 支持邮件、短信和 Telegram 通知，客户和管理员可绑定机器人。 [通知渠道说明](docs/bot-notification-channels.md)
- 客户与管理员可选用邮箱验证码和 Passkey 登录。正式站点使用 Passkey 需配置 HTTPS 域名。 [登录配置说明](docs/alternative-logins.md)

## 安装与升级

Composer 锁定 Laravel 13.46.0，PHP 最低版本为 8.4.1。已验证 PHP 8.4.21。`zjmf:install` 空库安装已验证 MySQL 5.7.44、8.0.35 和 8.4.13。存量库升级验收范围为 MySQL 5.7.44，MySQL 8 升级与 MariaDB 尚未验证。

- 空库安装使用 `zjmf:install`，按部署指南配置依赖、`.env`、Nginx、定时任务与队列。 [部署指南](docs/deployment.md)
- 已部署实例按发布要求应用 Laravel 迁移。需要升级历史业务库结构时，先预检、备份并停写。 [原库升级指南](docs/database-upgrade-script.md)
- 首次启用服务器密码加密前，按[密钥备份与存量转换指南](docs/server-credentials.md)停写并扩容字段。新站安装后也需单独备份密钥。
- 新站由管理员按需安装、配置并启用支付方式。未配置时，客户和 OpenAPI 的支付方式列表为空。
- 独立测试实例安装完成后，可运行 `zjmf:seed-demo` 导入测试数据。 [可选测试数据](docs/demo-test-data.md)

## 开发与验证

在隔离检出中使用 PHP 8.4 和 Node.js 24。脚本优先使用 `APP_PHP`，未设置时依次尝试 `/www/server/php/84/bin/php` 和 `PATH` 中的 PHP。验证已安装页面需要安装锁，空库安装测试会另建临时目录。

```bash
export APP_PHP="$(command -v php)"  # 多版本环境改为指定的 PHP 8.4 CLI 绝对路径
composer install --no-scripts
npm ci --ignore-scripts --prefix resources/admin
touch data/install.lock
bash scripts/check-source.sh
bash scripts/check-style.sh HEAD
# PHPStan 2.3.7 使用独立 CLI，CI 自动准备该工具
phpstan analyse --no-progress --memory-limit=1G
```

[GitHub Actions](.github/workflows/quality.yml) 对推送和拉取请求执行源码检查、Pint、PHPStan 和两组精选回归。PHPStan 使用 Level 5，范围见 [phpstan.neon](phpstan.neon)。`check-style.sh HEAD` 检查未提交的新增 PHP 文件，检查已提交的改动时传入变更前的提交。

只查一项时可单独运行对应命令。

- `"$APP_PHP" scripts/check-app-file-size.php` 检查 `app/` 的 PHP、后台源码和 Blade 模板，每个文件上限 600 行。`app/` 新方法上限 100 行，已有超限方法只允许缩短或保持原长度。
- `node scripts/check-source-regressions.cjs` 检查 BCMath 默认精度写入、缺少显式精度的调用及后台新增的 `regeneratorRuntime` 引用。

清理已有违规项后，只给对应的单项命令追加 `--update-baseline` 收紧基线，复查差异并重新运行普通检查。

数据库相关改动默认用[隔离 MySQL](docs/database-refactor-mysql57.md#隔离测试)验收。先确认 `ZJMF_TEST_MYSQL_*` 指向专用测试实例。下例的 Compose 服务使用 MySQL 5.7，已有隔离实例时可跳过启动。测试 MySQL 8.0 时通过相同变量指定对应实例，脚本名不决定服务器版本。

```bash
docker compose -p zjmf-tests -f tests/docker/mysql57.compose.yml up -d --wait
export DB_URL='' DB_SOCKET='' APP_ENV=testing
export APP_KEY="base64:$(openssl rand -base64 32)"
# 选择与改动匹配的文件，或运行下方精选套件
bash scripts/test-mysql57.sh --fail-on-empty-test-suite --fail-on-skipped tests/Feature/PluginBladeThemeTest.php
bash scripts/test-regression.sh mysql
```

只回收本次创建的临时实例。单独调用 PHPUnit 的默认驱动仍是内存 SQLite。复现现有 SQLite 门禁可运行 `bash scripts/test-regression.sh sqlite`。两组门禁按[显式名单](scripts/test-regression.sh)选取文件，空测试集或跳过用例会使检查失败。新增数据库用例优先纳入 MySQL，保留仍在使用的 SQLite 专用用例。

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
- [服务详情与主机面板](.agents/skills/zjmf-service-panel/SKILL.md) · [接口兼容与迁移](.agents/skills/zjmf-api-compatibility/SKILL.md)
- [选择回归测试](.agents/skills/zjmf-select-regression-tests/SKILL.md) · [审查账务履约](.agents/skills/zjmf-review-billing-fulfillment/SKILL.md)
- [站点部署与运维](.agents/skills/zjmf-production-operations/SKILL.md) · [上游驱动对接与排障](.agents/skills/zjmf-upstream-integration/SKILL.md) · [安全报告复核](.agents/skills/zjmf-security-triage/SKILL.md)

涉及框架、依赖或 Agent 工具的版本差异时，优先查项目锁定版本与对应官方文档。OpenAI 工具查最新官方说明，Linux.do 等社区近期方案可作为线索，采用前在项目中验证。

日期标注的排查和验收报告描述当时的版本。判断当前行为时，核对对应实现与测试断言。
