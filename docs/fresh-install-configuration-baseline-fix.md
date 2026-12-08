# 全新安装配置键重复修复

## 根因与修改

`database/legacy/mysql-schema.sql` 汇集历史 DDL 与数据补丁。`login_error_max_num`、`allow_resource_api_realname`、`allow_resource_api_phone` 各插入两次，值均为 0；默认 `zjmf:install` 导入后执行配置唯一键迁移时，被 `validateConfiguration()` 拒绝。

本轮删除后段三个重复 INSERT，保留前段完整的默认值及时间字段，保持 SQL 原有 CRLF 和其余字节内容。没有修改配置规范化迁移或自动调用去重命令。现有业务库出现重复、超长或排序规则等价键，仍须按原维护流程预检和明确处理，不会被安装程序静默覆盖。

原 E2E 初始化采用 `--skip-migrate`、维护模式、规范化、再迁移，绕过了用户实际使用的默认安装流程。现改为直接执行真实 `zjmf:install`，以后基线与迁移不兼容将直接导致全栈验收失败。

## 验证方式

新增 `FreshMysqlInstallationTest`，使用 Docker MySQL 5.7 随机空库，分别验证 `shd_` 和 `tenant_`：

- 不传 `--skip-migrate`，不手工 down/normalize/up，一次完成基线导入、所有迁移、超管、站点配置与 install.lock。
- 全部配置键无重复，报告的三键各一行且值为 0；配置唯一索引存在，无规范化归档表。
- 所有迁移文件均已登记；重跑 migrate 不改变配置数据；再次安装被锁拒绝，不覆盖原管理员密码。
- `ConfigurationNormalizationTest` 继续验证旧库重复配置拒绝、维护要求、原生效值保留、归档及排序规则等价键处理。
- 修复前以同一真实安装测试复现 `Resolve oversized keys and run zjmf:normalize-configuration --apply…`。

全栈复核使用现有账单 Playwright 流程，通过默认安装创建隔离应用，真实登录并执行创建账单、明细编辑、部分入账与结清，最终核对数据库。

本轮 MySQL 回归 7 项、101 条断言通过，警告、弃用、跳过和 risky 均作为失败；真实账单闭环通过。PHP 语法、文件大小检查通过。

本轮证据：`output/fresh-install-baseline-20261208/`、`output/playwright/fresh-install-billing-20261208/`。未修改业务库，也未执行站点重装。全项目测试未全跑。

## MariaDB 说明

重复配置键是基线数据问题，独立于 `innodb_strict_mode`。用户另报告 MariaDB 导入历史 `ROW_FORMAT=COMPACT` 宽表会报 `Row size too large`，这是另一项环境兼容问题，本轮未在 MariaDB 复测或调整行格式。

不要把“关闭 innodb_strict_mode”当成本次重复键修复，也不要声称所有 MySQL 5.7 默认都关闭该模式，实际值取决于实例配置。部署前在目标版本隔离库验证基线，按实际行大小与行格式选择兼容策略；本轮没有全局放宽数据库模式。
