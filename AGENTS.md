# AGENTS.md

## Project Overview

This repository is the Laravel 13 migration of **ZJMF (智简魔方) v3.5.8**, originally built on ThinkPHP 5.1 / ThinkCMF 5.1, now running on **Laravel 13.46.0** and **PHP 8.4.21** with MySQL (`shd_` table prefix) and Redis.

## Architecture & Compatibility Layers

- **Controllers & Services**: Migrated under `app/Http/Controllers/{Admin,Home,OpenApi,Api}/` and `app/Services/Logic/`.
- **Models**: Core Eloquent-compatible models live in `app/Models/`; legacy ThinkPHP models, validators, commands, and jobs live in `app/Compat/Legacy/` (mapped to `app\` in `composer.json`) and are aliased in `app/Providers/ZjmfServiceProvider.php`.
- **ThinkPHP 5.1 Shims (`app/Compat/Think/`)**:
  - `Request.php`: Wraps Laravel `Request`, supports `/a`, `/d`, `/f`, `/b`, `/s` type-cast modifiers, and reads trusted auth attributes (`uid`, `contactid`, `uname`, `is_api`, `admin_id`) strictly from `$request->attributes` / request properties (never from user input).
  - `Controller.php`: Base controller compatibility (`assign`, `fetch`, `validate`, `redirect` via `HttpResponseException`). Note `App\Http\Controllers\Controller::error()` throws `HttpResponseException` to preserve ThinkPHP's abort-on-error semantics.
  - `Model.php` & `app/Support/ThinkQueryBuilder.php`: Emulates ThinkPHP 5.1 query builder (`alias`, `field`, `where` closures, `leftJoin` with `__TABLE__`, `orderField`, `orderRaw`, `page`/`limit` order-independent pagination, `update(['id' => ...])` PK auto-targeting, `cursor()` yielding arrays, `Model::get()`, `Model::save($data, $where)`).
  - `Validate.php`: Translates ThinkPHP rules (`require`, `number`, `integer`, `length:m,n`, `scene<Name>()`, `only()`, `remove()`, `{%LANG_KEY}`) to Laravel `Validator`.
  - **Views**: Laravel Blade renders site themes, admin SSR, noVNC, and business-driver/module templates. See [the Blade migration summary](docs/theme/native-blade-final.md).
  - `Queue.php`, `queue/Job.php`, `App\Jobs\LegacyThinkJob`: Adapts legacy `fire(\think\queue\Job $job, $data)` jobs for Laravel's queue worker.
  - `console/{Command,Input,Output}.php`: Backs `artisan zjmf:cron` (`app\admin\command\Cron`) and `artisan zjmf:create`.
- **Helpers & Config**:
  - `app/Support/helpers.php`, `cmf_helpers.php`, `legacy_common.php`, `legacy_zjmf.php`, `legacy_admin_common.php`, `legacy_home_common.php`.
  - `resources/legacy_config/*.php` loaded by `ZjmfServiceProvider::loadLegacyTopLevelConfigs()`.

## Hard Constraints (Do Not Break)

1. **Preserve Empty Strings**: `bootstrap/app.php` intentionally removes `ConvertEmptyStringsToNull` because `shd_*` tables use `NOT NULL DEFAULT ''` columns. Do not re-enable it.
2. **Auth Middleware Boundaries**: `bootstrap/app.php` registers `routes/admin.php` (`admin.check`) and `routes/openapi.php` (`user.check` / `zjmf.check`) *before* `routes/home.php` (`user.check` / `zjmf.check`) so catch-all `{html}` routes cannot shadow API/admin routes. Never trust `uid` from GET/POST input for authentication.
3. **Legacy Cookie Helper**: Laravel's `cookie()` returns a Symfony `Cookie` object. Legacy code expecting ThinkPHP cookie read/write semantics must use `think_cookie()` (defined in `app/Support/cmf_helpers.php`).
4. **Language Dictionaries**: `lang()` and `\think\facade\Lang::get()` load `app/Compat/Legacy/{common,admin}/lang/zh-cn*.php` and `public/language/chinese.php`. Keep these paths intact.
5. **PHP 8.4 & Plugin Compatibility**:
   - `app/Providers/ZjmfServiceProvider.php` skips `require_once` on PHP 7.2 ionCube-encoded files under `public/plugins/` so `class_exists()` returns `false` instead of triggering a PHP 8.4 fatal error. The four legacy addons that needed this are already removed; the guard stays for any file placed later.
   - When running PHP CLI commands as `root` in local/server environments, ensure `storage/` and `bootstrap/cache/` remain writable by the web server user (`www:www`).
6. **Legacy Code Integrity**: Avoid modifying `public/plugins/` vendor SDKs unless fixing a verified PHP 8.4 compatibility issue. Keep refactors minimal and scoped to the reported bug or compatibility layer.
7. **UI 文案保持精简**：编写或修改 UI 时，不添加多余的说明、描述或引导文案；仅保留操作必需的文字，并保持简洁。
8. **单文件行数上限**：每个代码文件不得超过 600 行，按职责合理拆分。
9. **代码保持简洁**：优先编写简洁、清晰、易维护的代码，避免不必要的抽象和重复。
10. **优先复用成熟方案**：编写代码前先检查项目已有能力和成熟依赖；当满足需求且接入成本低于从头实现时，优先复用，避免重复造轮子。

## Git Commit Workflow

- 按可独立验证、回滚的业务目标组织提交。同一目标的实现、迁移、测试、文档和必要构建产物尽量一次提交，避免按文件、技术层或修补步骤拆成零散提交。互不依赖的业务变更分开提交，提交标题应准确概括范围。
- 每轮修改完成并通过相应验证后，自动创建本地 Git 提交，无需用户再次要求或确认。
- 只提交本轮任务相关改动，排除其他任务的改动、部署配置、密钥及调试产物。
- 推送到远程仓库需用户明确要求。

## Verification

- Run test suite: `php artisan test`
- Check routes: `php artisan route:list --except-vendor`
- Run scheduled cron logic: `php artisan zjmf:cron`
- Check source regressions: `node scripts/check-source-regressions.cjs`. This checks that new BCMath calls pass an explicit scale, blocks writes to the default scale, and blocks additional `regeneratorRuntime` references in admin sources. After removing legacy uses, run with `--update-baseline` to remove their allowances.

## Retired interfaces

- Local mini-program `/v1` API alias, addons extensions and plugin event hooks are retired; do not restore their loaders, registry, UI or dispatch helpers.
- Application store and developer marketplace pages, token exchange, downloads and online driver updates are retired. Preserve local driver installation/configuration/toggle/uninstallation, resource-pool integration, theme selection and core system upgrades.
- Preserve OpenAPI, payment/SMS/mail/captcha/OAuth/certification drivers and servers modules. Their shared `pl_*` management, direct driver calls and module lifecycle methods remain in use. Remote supplier URLs containing `/v1` or `/modules/addons/` are separate protocols and must remain.

## Robot channel extensions

- 新增机器人通知平台前，阅读 [渠道扩展标准](docs/bot-channel-extension-standard.md)，填写其中的渠道说明模板，并按验收矩阵提交证据。
- 平台 Driver 负责协议适配；复用现有绑定、通知事件、模板、偏好、受众与队列，禁止在业务入口复制平台分支。
- 当前 v1 仍有 Telegram 的身份、事件游标、Webhook 与消息长度约束；不兼容的平台须在实际接入时明确扩展对应契约，不得伪造兼容字段。
