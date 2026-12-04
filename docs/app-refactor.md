# app 职责拆分与文件长度约束

## 目标与执行方式

以 600 个物理行为单个 app PHP 文件的上限，包含注释和空白，日常新文件尽量保持在 200–450 行。旧文件逐模块拆分；新文件不得超限，旧超限文件不得增长，缩短后及时收紧基线，达标后退出基线。

按职责提取业务用例、查询、计算、写入和页面数据，继续复用项目已有服务及 Laravel 的验证、HTTP、存储、事务、队列等能力。原控制器、全局函数和旧类别名先保留兼容入口；路由、权限、响应、Cookie、空字符串和插件协议保持原语义。结构迁移与底层依赖替换分开提交和验证。

2026-12-05 初始盘点基线为 `abc302d`：app 下 511 个 PHP 文件，150,129 行；76 个文件超过 600 行，其中控制器 55 个、服务 15 个、Support 3 个、Compat 2 个、模型 1 个。

## 第一批：全局 helpers 与长度检查

本批完成 `legacy_common.php`、`cmf_helpers.php` 的结构拆分，保留两个旧文件为固定加载入口。app 文件数变为 551，超限文件从 76 降为 74；新增 40 个职责文件全部不超过 600 行，最长 357 行。

| 入口 | 原行数 | 拆分后行数 | 实现位置 |
| --- | ---: | ---: | --- |
| `app/Support/legacy_common.php` | 6,034 | 77 | `app/Support/LegacyFunctions/Common/`，36 个职责文件 |
| `app/Support/cmf_helpers.php` | 773 | 7 | `app/Support/LegacyFunctions/Cmf/`，4 个职责文件 |

Common 分组涵盖认证、二次验证、加密、语言、配置、HTTP、异步请求、文件、货币、计费周期、日志、营销、推广、商品、主机、DCIM、插件、导航和升级等。CMF 分为 Identity、Configuration、Presentation、Framework。保留已有成熟依赖和项目服务的委托，本批不调整底层实现。

### 加载与兼容约定

Composer 仍只通过 `app/Support/helpers.php` 加载全局入口，原 CMF/Common/Admin/Home 顺序保留。

`legacy_common.php` 的原 321 个具名函数中，319 个为普通声明，`now()`、`json()` 为条件声明。普通函数在原 PHP 文件头部扩展代码执行前已可调用；拆分后先加载只有函数声明的职责文件，再在原入口执行 `legacy_zjmf.php` 和可选 `app/res/common.php`，最后执行原来的两个条件定义。扩展中调用 helper 和预定义可选函数的行为均保留。

常量及其 `__DIR__` 路径计算仍在旧 Common 入口，职责文件不添加顶层数据库访问或业务执行。不用 glob 决定加载顺序。原函数名、签名、默认值、引用参数、函数体及附属注释保持一致；CMF 的 58 个 `function_exists` 块保持一致，并在各文件保留对应 `use` 引用。

`controller()` 仍直接定义为全局函数，没有新增转发调用层，保留调用栈模块判断；语言静态字典、旧 Cookie 同步与加密格式保持原实现。

### 文件长度检查

```bash
APP_PHP=/www/server/php/84/bin/php
"$APP_PHP" scripts/check-app-file-size.php
```

检查脚本不启动 Laravel。`scripts/app-file-size-baseline.json` 记录尚未拆完的超限文件及当前行数上限，`source_commit` 记录初始盘点来源。

完成一批缩减后更新基线：

```bash
"$APP_PHP" scripts/check-app-file-size.php --update-baseline
```

更新只能降低或移除现有豁免。遇到新超限文件或旧文件增长时失败，且不部分更新其他条目。达标退出后再超过 600 行会按新增超限处理。

`tests/Feature/AppFileSizeTest.php` 已把检查接入日常 `artisan test`，并覆盖 600/601、LF/CRLF、末尾换行、增长拒绝、基线收紧退出和失败不部分更新。

### 验证

静态验证对全部迁移函数作了源码和解析结果比对：Common 的 319 个普通函数及附属注释逐字节一致，原顶层执行语句一致；CMF 的 58 个条件块逐字节一致，解析类名后的语法树一致。

`LegacyHelperBootstrapCompatibilityTest` 用独立 PHP 进程和临时目录验证默认加载、扩展在加载时调用 helper、预定义可选函数以及重复 require_once。该测试不访问业务数据库或外部服务。

本批验证使用 PHP 8.4、www 用户、SQLite 内存库及 array cache/session/mail：

- 完整套件运行 779.81 秒，4,394 项通过、39 项跳过；唯一失败是前次 `ea64a24` 的确认弹窗更新后未同步的主题脚本快照，与本批 helper 迁移无关。
- 根据前次提交和当前脚本内容核对，只校正 modal.js 缓存版本、deleteConfirm 脚本对应的 6 处快照哈希，保持严格页面比对；另行提交为 `3795dd2`。
- 修正后 QRuser/购物车页面、helper 加载和文件长度相关测试共 43 项、1,776 个断言全部通过，确认弹窗前端检查 23/23 通过。完整套件之后未调整业务源码，未重复运行其余已通过用例。
- PHP 语法、函数迁移比对、文件长度检查和差异空白检查通过；路由清单成功生成 1,670 条，标准错误输出为空。

跳过的条件测试未算作通过；MySQL 并发仍需独立测试库。未执行真实支付、开通、发信或生产 Cron。

## 后续批次

1. 提取邮件变量上下文和共享渲染，拆配置、只读查询及页面数据。
2. 拆客户、商品、工单和附件职责，继续复用已有 FormRequest 与服务。
3. 整合 Home/OpenAPI 购物车与订单编排，保留两端输入、通知和展示差异。
4. 按完整资金用例拆账单、续费和升降级，保留事务、锁顺序、舍入及履约进度。
5. 按动作和任务拆 DCIM、Cloud、Provision、Cron；HTTP 传输替换独立验证。
6. 拆查询兼容层的条件翻译、分页和结果转换，整理接口及钩子文档，逐步清空剩余基线。

每批运行对应既有行为测试及必要边界回归；跨模块和最终收口运行完整测试与路由检查。MySQL 并发使用独立测试库，SQLite 不作为锁行为验收。验证不执行真实支付、开通、通知或生产 Cron。通过后创建仅包含当批改动的本地提交，推送另按用户指令执行。
