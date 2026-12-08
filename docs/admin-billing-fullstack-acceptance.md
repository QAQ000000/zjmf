# 后台账单真实全栈验收（第一阶段）

第一阶段验收真实编译的后台、PHP 8.4 / Laravel 和 Docker MySQL 5.7，不使用 SQLite，不注入登录 token、菜单、账单 JSON 或控制器替身。它验证一条账单闭环，不代表全项目已经验收。

## 运行

已有项目依赖和 Playwright Chromium 安装后，启动或复用隔离 MySQL：

```bash
docker compose -p zjmf-tests -f tests/docker/mysql57.compose.yml up -d --wait
APP_PHP=/www/server/php/84/bin/php node scripts/test-billing-fullstack.cjs
```

服务使用 `127.0.0.1:15357`，测试账号只授权 `zjmf_test_*`。凭据可通过 `ZJMF_TEST_MYSQL_USER/PASSWORD` 指定；浏览器闭环固定本机测试端口，且检查服务版本必须为 5.7。无需业务库连接配置。入口为自身 CLI 创建临时 INI，关闭 CLI JIT；额外 INI 可通过 `PHP_INI_SCAN_DIR` 传入。

总入口顺序执行编译、`npm test`、四个账单 MySQL 回归套件、监听器故障注入验证、真实账单浏览器闭环。每项写独立日志，`ledger.json` 和终端区分 Pass / Fail / Skip / Not Run；必要阶段失败或跳过即非零退出，后续阶段保持 Not Run。Node 和 PHPUnit 报告必须存在且不能包含跳过。结果默认保存到 `output/playwright/billing-acceptance-<时间戳>/`；`--output` 必须指向空目录。

单独调试闭环：

```bash
APP_PHP=/www/server/php/84/bin/php node tests/E2E/billing-browser.cjs \
  --candidate /绝对路径/已编译后台 \
  --output output/playwright/billing-debug-new
```

省略 candidate 会重新编译源码。总入口始终重新编译，不把当前 public/admin 当作源码构建通过的证据。

## 数据和操作边界

CLI 创建随机库、独立应用目录和空 .env，使用项目基线 schema、真实默认 `zjmf:install` 一次执行完整安装与全部迁移；不预先进入维护模式、不额外规范化配置，也不使用 `--skip-migrate` 绕过安装缺陷。初始化只发生在随机空测试库，管理员密码随机生成且不写入报告。没有新增测试 HTTP 路由，没有执行业务库升级或 Cron。

浏览器从未登录状态开始，只有中文展示偏好；真实提交 `/admin/login`，由服务端建立会话、token 和权限。登录验证码与二次验证仅在测试库关闭，本地验证码驱动仍安装以提供真实元数据。登录通知外部传输在测试服务进程内记录而不发送，其他意外外部 HTTP 调用被拒绝；未启用邮件发送，不调用支付网关 SDK。生产鉴权与中间件完整运行，环境使用 `e2e`，避免 testing 环境自动跳过 CSRF。

UI 操作链路：

1. 客户账单页点击添加账单，真实写出空 type、零元、无明细的账单。
2. 客户账单列表和全局账单列表都能显示该记录，再进入详情。
3. 零待付时输入 12.34、失焦并确认，保留输入、显示拒绝原因、没有入账 POST。
4. 输入一条 20.00 元项目，点击保存更改，实际请求 `/admin/invoice/edit_item`。`add_pay_invoice` 是应用余额接口，不是项目编辑接口。
5. 入账 12.34，再入账 7.66 结清，每次通过真实 DOM 填写、失焦和点击。
6. CLI 查询数据库，核对空账单、部分支付、结清三份快照，含币种、项目、两笔流水、付款引用、客户余额、零余额流水、四条操作日志、支付状态和履约派发。

履约验收止于数据库派发记录 queued 和 billing 队列的一条 InvoicePaidJob，未启动 worker，不声称完成开通、通知或供应商履约。结束后停止自有 PHP 进程、验证数据库所有权并删除随机库和应用目录，保留清理凭证与日志。

## 失败门禁

共享监听器检查所有页面的 pageerror、console.error、非取消网络失败、HTTP 4xx/5xx 和 HTTP 200 JSON 中的业务拒绝码。故意触发的业务拒绝必须按方法、路径、状态、次数精确声明；没有发生的预期拒绝也算失败。本闭环零应付校验在前端发生，不需要放宽任何服务端拒绝。

PHP 日志中的错误、警告、弃用以及原生 PHP 错误使闭环失败。浏览器记录步骤间主线程 longtask，单次超过 1000ms 失败；这是小数据闭环的阻塞烟测，不是万级主机或性能容量验收。

监听器自身通过真实浏览器故意产生 JS 异常、console.error、HTTP 500、HTTP 200 + status 400，证明会拒绝这些错误，并检查精确负向白名单的消耗情况。

## 此次闭环发现并修复

- 账单摘要的 `bcsub($amount, $paid)` 未指定两位精度，20.00 入账 12.34 后接口返回 7 而非 7.66，导致页面拒绝结清。现显式指定两位精度；MySQL 回归还验证余额、退款场景的剩余金额。
- 账单详情的初始化异步读取在切换页面时可能留下未处理的 Axios 取消拒绝。仅在该页初始化生命周期接住取消，其他读取失败仍显示错误；全局监听器不忽略未处理 Promise 异常。
- `checkout-retry-browser.cjs` 需要显式隔离目录参数，却被 build.test.cjs 当成无参断言扫描。现移至 tests/E2E 保留原覆盖及入口。旧脚本仍依赖 SQLite 和部分控制器替身，第一阶段账本明确为 Not Run，不计入真实 MySQL 全栈通过数。

全项目 PHP 套件、前台购物车真实全栈、第三方验证码/支付/供应商、worker 履约和规模性能压测均未在这一入口执行。后续阶段应逐条扩展，不把未执行部分算作已通过。

## 本次实跑结果

2026-12-06，总入口连续执行全部五个必要阶段并退出 0：前端 146 项通过，MySQL 54 项通过 / 1648 条断言，监听器故障注入 1 项通过，真实浏览器账单闭环通过，必要测试零跳过。阶段账本为 Pass 5 / Fail 0 / Skip 0 / Not Run 2，后两项是旧购物车脚本和全项目 PHP 套件。

浏览器结束时账单 Paid、实收 20.00、未付 0.00、两笔付款流水、四条操作日志、一条 queued 派发和一条未消费 billing 任务；零意外浏览器错误。随机测试库删除凭证存在。PHP/JS 语法与 app 文件长度检查通过，812 个 app PHP 文件，现有超长文件没有增长。

本机证据位于 `output/playwright/billing-acceptance-20261206-final/`（不提交生成产物）。仅验证临时构建，没有发布 public/admin，也没有推送远程。

第二阶段复用同一入口，追加 `--phase 2` 执行订单组合入账与万级主机选择器；覆盖范围与最新实跑结果见[第二阶段验收说明](phase2-orders-hosts-acceptance.md)。

第三阶段已提供真实前台购物车与受控 Worker 验收，入口追加 `--phase 3`；旧 SQLite 购物车 runner 与替身路由夹具已删除。第一阶段记录中的 Not Run 为当时历史状态，当前替代范围见[第三阶段说明](phase3-checkout-lifecycle-acceptance.md)。
