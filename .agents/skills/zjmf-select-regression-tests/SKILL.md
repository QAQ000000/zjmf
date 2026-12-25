---
name: zjmf-select-regression-tests
description: 为 ZJMF 改动选择回归测试，准备隔离验证环境，排查本地或 CI 测试失败并判断覆盖范围。单纯查代码位置或改文案无需启动整套测试。
---

# 选择能证明行为的最小回归范围

从用户要验证的结果和本次差异出发。查调用方、测试断言及跳过条件，尤其注意同名方法的不同入口。只读或只要计划时列出建议，不运行应用或写入基线。

从仓库根目录按 [README](../../../README.md#开发与验证) 准备 `APP_PHP` 和对应环境。根据改动选择下列分支，避免依次全跑。

| 要证明的行为 | 选择与判断 |
| --- | --- |
| 行数、金额计算写法、后台脚本兼容 | 多项一起查用 `bash scripts/check-source.sh`。只查行数时用 README 中的单项命令，无需后台依赖。检查脚本仅覆盖指定目录，新增文件还要核对是否在扫描范围内。 |
| 业务分支、路由匹配 | 从 `tests/Feature/` 选能断言目标结果的文件，附到 README 的 PHPUnit 命令。路由列表只能证明注册，鉴权要验证请求结果。 |
| 行锁、并发、安装升级 | 确认 `ZJMF_TEST_MYSQL_*` 指向隔离实例，按[隔离测试](../../../docs/database-refactor-mysql57.md#隔离测试)运行 `bash scripts/test-mysql57.sh` 加测试文件。核对参与者和连接数，例如 `CheckoutOrderMysqlConcurrencyTest` 的跨用户竞争不能证明同一购物车重试安全。 |
| 后台源码或候选构建 | 按[后台指南](../../../resources/admin/README.md)选择 Node 测试、隔离构建或浏览器验收。构建成功不代表已发布。 |
| Blade 模板和交互 | 按[前台入口](../../../docs/blade-frontend.md)选主题契约、实际脚本或浏览器用例。先看渲染差异，避免通过更新摘要掩盖意外变化。 |
| 跨前后端的业务流程 | 先读 `scripts/test-{billing,bots,catalog}-fullstack.cjs` 中对应脚本的阶段、数据准备及清理范围。只有需要完整链路时才在隔离环境运行。 |

## 隔离运行与失败归因

确认隔离副本包含待测差异及所需的未跟踪文件，`git archive HEAD` 仅包含已提交内容。使用副本自己的依赖和可写缓存目录，核对 `vendor/autoload.php`、所需安装锁及 CLI 版本。不要复制站点 `.env`、配置缓存、实际密钥或队列数据。检查继承的连接和外部服务配置，`sync` 队列会立即执行任务，涉及真实外发时使用测试替身。

精选套件优先运行 [test-regression.sh](../../../scripts/test-regression.sh)。单独运行 SQLite 文件时可在干净的隔离副本根目录用以下 Bash 子进程，替换末尾测试路径。MySQL 测试另走上表的专用入口，核实独立实例并排除 `DB_URL`、`DB_SOCKET` 覆盖。

```bash
(
  set -euo pipefail
  source scripts/php-cli.sh
  export APP_ENV=testing APP_DEBUG=false CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync
  export ZJMF_TEST_MYSQL=0 DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' DB_PREFIX=''
  APP_KEY="base64:$("$APP_PHP" -r 'echo base64_encode(random_bytes(32));')"
  export APP_KEY
  "$APP_PHP" -d disable_functions= -d opcache.enable_cli=0 -d opcache.jit=0 -d memory_limit=1G \
    vendor/bin/phpunit --do-not-cache-result --fail-on-empty-test-suite --fail-on-skipped \
    tests/Feature/ContractSigningCompatibilityTest.php
)
```

成批失败先看第一个共同异常。缺 `APP_KEY`、扩展、安装锁或路径错误时修正隔离环境并重跑同一组。若断言仍失败，在同一环境比较基线和候选的实际结果，再判断是实现回归、既有失败或预期变化。CI 与本地不一致时先核对提交、[工作流](../../../.github/workflows/quality.yml)、运行版本、数据库驱动和实际入选用例。

汇报执行的用例、关键断言、跳过或失败原因。过滤后零用例、缺少数据库导致的跳过、仅运行 SQLite，均不能证明 MySQL 并发正确。缺少环境时继续可独立完成的检查。
