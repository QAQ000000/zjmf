# ZJMF · Laravel 13

## 开发边界

- 只读任务只查证和报告。修改围绕本次目标，优先复用现有实现和成熟依赖，按职责拆分，每个代码文件不超过 600 行。UI 只保留操作必需的文案。
- 身份只取可信请求属性，不能从请求参数认定用户。后台与 OpenAPI 路由先于前台兜底注册。
- 保留空字符串以兼容 `NOT NULL DEFAULT ''`。旧式 Cookie 读写用 `think_cookie()`，保留 `app/Compat/Legacy/{common,admin}/lang/zh-cn*.php` 和 `public/language/chinese.php`。
- 区分本地驱动管理与远端供应商协议。保留插件加载时的 ionCube 检查，`public/plugins/` 第三方 SDK 仅为已核实的 PHP 8.4 兼容问题修改。
- 新增机器人平台前按[渠道扩展标准](docs/bot-channel-extension-standard.md)填写能力说明，用 Driver 适配现有通知流程，并按矩阵提交验收证据。

## 验证与交付

- 按 [README](README.md#开发与验证) 选择隔离验证，用 `"$APP_PHP"` 执行项目 PHP，保持 `storage/` 和 `bootstrap/cache/` 对 `www:www` 可写。业务 Cron、迁移和队列重放仅在对应任务中执行。
- 可重建的测试副本和构建产物放在本次任务专用的临时目录，验证结束后清理。装有 `agent-scratch` 时优先用 `agent-scratch run` 和 `$AGENT_SCRATCH`，跨命令用 `agent-scratch new` 创建、`agent-scratch done "$dir"` 回收。未提交的唯一改动、备份和交付物保存在清理范围外。
- 选择回归范围时用 `$zjmf-select-regression-tests`，核查资金与履约一致性时用 `$zjmf-review-billing-fulfillment`。区分实际验证结果与未测项。
- 修改验证通过后，按可独立回滚的业务目标自动本地提交，合并同一目标的实现、测试、文档和必要产物。排除无关改动、部署配置、密钥和调试文件。仅在用户明确要求时推送。
