# 第 9 轮接口验收问题修复

## 基线与范围

基于 `master@6a65db8`，修复第 9 轮报告经源码及运行日志核实的续费、取消、认证、升级、资金与工单接口缺陷，以及同次日志发现的后台短信/客户日志视图和 NOKVM 定时流量解析异常。修复现有 `/v1`、`/openapi` 两前缀的同源方法，不增删路由；隐藏遗留未实现路由保持原状。

未修改本机 `.env`、Vue、`public/admin` 构建产物、鉴权身份来源及金额计算公式。继续保留空字符串中间件策略、主机/账单客户归属和子账户权限约束。

## 修复与业务契约

| 链路 | 修复 |
| --- | --- |
| 单次/批量续费 | 必填周期、主机集、自动续费标志及类型前置校验；批量逐主机归属与周期检查；无网关安全空态 |
| 续费核心 | 主机判空后再读字段；固定月/季/年周期不读取无意义的 `pay_monthly_cycle`；小时/天时长必须为有效正整数，拒绝损坏 JSON 和无效配置；不拿试用周期代替付费周期 |
| 零金额与批量回滚 | 未生成账单时保留 `invoiceid=0` 和 `payment` 返回字段；测试验证单次请求仅推进一个周期/履约一次，不声明跨请求幂等；批量后续配置无效时回滚先前账单操作 |
| 取消与认证 | 缺类型/原因返回业务拒绝；个人/企业认证严格校验 `card_type`，拒绝数组和布尔等非约定输入，保留人工认证正常提交 |
| 升级 | 业务拒绝使用明确业务异常，checkout 不再误报 500；已有捕获入口保留 HTTP 200 + JSON status 400，未捕获入口使用既有 CustomException 处理器 HTTP 400；缺参数、缺失/过期报价缓存返回明确提示 |
| 内部异常 | 升级接口保留可公开业务消息；意外 PHP/SQL 异常服务端 report 留痕，响应只含通用错误；不再回传原始异常串 |
| 资金 | 查询补齐 `amount_out`，不使用默认 0 掩盖退款方向；不存在/非本客户账单状态返回业务 JSON，成功支付原状态保持 |
| 工单 | 无自定义字段的部门返回空数组；创建时字段别名统一并在任何插入前拒绝非标量字段值，防止半成品工单；服务关联按当前客户过滤 |
| 后台视图 | 客户日志读取真实嵌套返回；短信使用正确 `sms_operator` 字段；上游业务拒绝不被伪装成正常空列表、不再继续更新状态 |
| NOKVM | 仅在流量响应和计数有效时更新；缺少流量上限时保留原限额且不自动暂停/解封；保留文件原 CRLF，修改限定在已实证 PHP 8.4 缺陷 |
| 生产错误页 | `production` 环境即使误开 `APP_DEBUG=true`，未处理 500 的 HTML/JSON 也只返回通用错误并附追踪标识；非生产调试保持可用，本机环境文件未修改 |

## 本机缺表收尾

只读核查确认 `link_cause`、`link_knowledge`、`link_keywords` 不存在，且已有 `2026_12_03_000003_align_admin_business_schema` 未登记。没有重复新增迁移。

先在独立 MySQL 5.7 严格模式实例通过该迁移的执行、回滚/重放及真实路由测试，再将本机商品/页面权限结构及权限记录备份至 `/var/backups/zjmf-round9-6a65db8/pre-repair-schema.json`，只执行指定现有迁移。收尾三表存在且均为 0 条；`products` 37 条、`role_page` 0 条、`authpage_access` 0 条均保持，权限记录比对一致，`products.resource_pid` 存在。

备份位于仓库外、权限 0600，不进入提交；隔离测试数据与实例结束后清理。

## 回归验证

- `RoundNineRenewalDefaultsTest`：43 tests / 1,465 assertions。
- `RoundNineUpgradeCertificationTest`：172 tests / 3,593 assertions。
- `RoundNineReadViewModuleTest`：28 tests / 1,105 assertions。
- `ProductionErrorResponseTest` 扩展为 production debug 开/关两种情形，并验证非生产仍可调试。

覆盖真实 Laravel 路由与认证中间件、SQLite in-memory 查询、退款金额/客户归属、合法月付续费、正常人工认证、报价缺失/过期、工单正向创建与无部分写入、异常脱敏与服务端留痕。NOKVM 使用生产函数内容与隔离数据库更新，出站流量响应受控；不声明第三方平台、真实付费或浏览器独立验收。

## 独立运行态复测

在本批独立 MySQL schema、隔离认证缓存和临时 storage 下启动 PHP HTTP 服务，经真实 loopback TCP 请求复测 `/v1` 与 `/openapi` 共 **28 次，28 次通过**：22 次预期业务拒绝、6 次正常数据/续费响应；HTTP 500 为 0。缺参续费/取消/企业认证、无效账单、升级参数缺失与不可升级 checkout 均无 PHP 内部错误串；checkout 明确返回 HTTP 400，其余遵循原 HTTP 200 + 业务 status 契约。正常月付返回真实隔离账单 ID，资金退款显示 `-5.00元`，无自定义字段部门返回 `custom_fields: []`。

独立空业务库运行真实 `artisan zjmf:cron` exit 0，半小时 UsageUpdate（“模块定时任务结束”）、模块五分钟、流量及同步等 8 个子步骤均执行结束；没有对业务库执行 Cron，不将空库检查声称为实际供应商/模块远端验收。

## 最终全量结果

首轮全量为 4,113 passed / 1 failed（安装用例要求整个 MySQL 实例为空，同实例的 HTTP/Cron 隔离库影响了这一前置断言）。清理临时库并确认只剩系统数据库后，使用完全相同的源码串行重跑全量；最终统计见下表。

以 `www`、PHP **8.4.21**、`-d opcache.enable_cli=0 -d opcache.jit=0 -d memory_limit=512M` 运行；临时 `PHPRC` 同时约束 PHPUnit 子进程，全部 MySQL / Redis guard 启用。MySQL **5.7.43**，全局 `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES`，独立 socket、不监听 TCP。

| 核验 | 最终实测 |
| --- | --- |
| `artisan test` | **4,114 passed / 96,237 assertions**；0 failures / errors / skipped；**759.78 秒** |
| JUnit / 输出 | 非空 system-err 为 0，PHP Warning / Deprecated / Fatal 为 0 |
| `route:list --except-vendor --json` | **1,670 条**，exit 0 |
| `view:cache` | `Blade templates cached successfully`，exit 0 |
| 隔离 HTTP | **28 / 28 通过**，0 HTTP 500 |
| 隔离 `zjmf:cron` | exit 0，UsageUpdate 等半小时子步骤全部结束 |
| PHP 语法 / 差异 | **19 个 PHP 文件通过**；差异检查按原 CRLF 规则通过 |
| 源码核对 | 全量起止源码/测试 SHA256 无差异 |
| 本机 `.env` | SHA256 与 mtime 均未改变 |
| 目录属主与访问 | 最终视图缓存重建后 `storage` 6,001 项、`bootstrap/cache` 3 项、`public/admin` 995 项，非 www:www 为 0；服务用户访问检查通过 |

本轮相较基线增加 **245 项测试 / 6,179 次断言**。隔离库结束时仅剩系统数据库；关闭本批 HTTP 服务、MySQL 及其 socket，清理本批临时 token、缓存、日志、配置与数据目录。保留历史未跟踪 `output/`、输入报告与仓库外的迁移前备份。本轮创建本地提交，不推送。
