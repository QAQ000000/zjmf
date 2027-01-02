# ZJMF 项目精简执行报告

2027-01-02（UTC） · [执行依据](project-simplification-review-20270102.md#执行排期) · 起点 `dfb750fd` · 实现与回归截止 `5ca37a68`

## 结论

- **阶段 1、2 已实施。** 7 个业务提交覆盖 6 项改动。`app/` 的 22 个文件增加 178 行、删除 795 行，净减 **617 行**。最显著的运行时变化是购物车有 100 条联动条件时，单次请求在联动表上的查询从 **101 次降到 2 次**。
- **MySQL 分组通过。** PHP 8.4.21、MySQL 5.7.44 隔离环境，62 个测试类，**1,153 个测试、42,747 个断言**。依赖 SQLite 的样本按要求排除，未运行 SQLite 分组。
- **阶段 3 不建议切换邮件通道。** 真实队列和本机 HTTP 回环都能完成正常发送。故障时可能漏发或重发，且成功日志数可能小于模拟服务商实际接收数。线上开关、普通邮件任务与付款履约均未修改。
- **阶段 4 优先排配置报价批量读取。** 隔离原型在 100 项时将报价查询从 609 次减至 312 次。后台 Vite 仍需解决发布兼容，查询桥替换没有减少查询。这三项均未迁入业务代码。

## 阶段 0 · 先建立可比较的基线

原评估基线 `35a6a40c` 到实施起点 `dfb750fd` 只有文档变更。原清单 15 个重点类中，先排除明确依赖 SQLite 的 `AdminHostClientPaginationTest`、`GatewayDirectoryCompatibilityTest`、`UpgradeQuoteCompatibilityTest`。其余 12 类在 MySQL 上执行。**排除发生在选择测试时**，与下表的运行时跳过分开统计。

| 版本与范围 | 执行 | 通过 | 失败 | 跳过 | 断言 |
| --- | ---: | ---: | ---: | ---: | ---: |
| `dfb750fd` 原业务与原测试，12 类 | 304 | 302 | 2 | 0 | 15,074 |
| 同一业务代码，仅应用 `b550b2eb` 时的两处测试修正 | 304 | 304 | 0 | 0 | 15,089 |
| 改后重点集，原 12 类加后台视图及购物车合约 | 345 | 345 | 0 | 0 | 17,256 |
| 改后 [MySQL 回归分组](../scripts/test-regression.sh) | 1,153 | 1,153 | 0 | 0 | 42,747 |

两项基线失败都来自测试沿用了此前的业务规则。先在原业务代码上修订断言，再开始精简。

| 本地提交 | 校正内容 |
| --- | --- |
| `233fbf72` | [信用额明细](../tests/Feature/CreditStatementQueryBudgetTest.php)按账单权限判断。只有 `profile` 返回 403，具有 `invoices` 的联系人可读授权客户的数据，其他客户的明细仍不可见。 |
| `b550b2eb` | [邮件收件人](../tests/Feature/EmailLegacyTemplateRenderingTest.php)区分主机和信用额单据。增加同号不同客户、普通账单与信用额类型、主机和订单账单不匹配的对照。 |

## 阶段 1、2 · 已在本地提交的改动

每行是一个可单独定位的提交。用例组会重叠，表中的测试数不能相加。回退 A3 时先撤销展示回调，再撤销轻量读取。

| 顺序 | 提交 | 实施范围 | `app/` 净减行数 | 对应回归通过数 |
| --- | --- | --- | ---: | ---: |
| 1 · A1 | `a25fd04b` | [产品控制器](../app/Http/Controllers/OpenApi/ProductController.php)的五个续费方法转调现有 [HostRenewal](../app/Services/Renewals/OpenApi/HostRenewal.php)，保留原路由、参数、权限与响应 | 126 | 138 |
| 1 · A4 | `819a4afb` | 8 个后台控制器保留公开 `display()`，共用 [displayPage](../app/Http/Controllers/Admin/ViewAdminBaseController.php)，仅客户页附加 `REDIRECT_URL` | 81 | 70 |
| 1 · A3 | `ad3058ee` | 两个信用额查询服务的网关列表调用位置从 15 处减到 7 处。[关联流水](../app/Services/Billing/Home/CreditStatementDetails.php)复用同一份标题，独立调用仍能读取轻量列表 | 8 | 17 |
| 2 · A2 | `a42891be` | 购物车四个分支和升降级候选页共用 [configurationLinks](../app/Services/ProductOptions/Catalogue/ConfigurationCatalogue.php)。选项范围、主机归属、固定配置和树形回调仍由各入口负责 | 22 | 43 |
| 2 · A3 | `9dfc2c7e` | [CreditInvoiceDisplay](../app/Services/Billing/Core/CreditInvoiceDisplay.php)统一付款方式、付款时间、小计、类型四项回调，保留执行顺序和未知类型差异 | 240 | 19 |
| 2 · B1 | `4e22a78c` | [优惠码编辑](../app/Services/Admin/Promotions/PromotionCodeWriter.php)按日志顺序处理七个开关，去掉重复赋值。`update()` 方法基线上限从 271 行收紧到 216 行 | 55 | 15 |
| 2 · A5 | `4e4ee136` | [购物车](../app/Services/Logic/Cart.php)与 [OpenAPI](../app/Http/Controllers/OpenApi/CartController.php)复用 17 个付费周期的既有顺序和 `price_type` 安装费字段 | 85 | 227 |

### 对照中最容易遗漏的行为

**续费。** 使用相同初始数据独立执行产品和主机路由。两轮各 58 个测试，记录 131 次 HTTP 调用，其中 120 次属于上述十条续费路由，含 45 次 GET、63 次 POST、12 次 PUT。逐项比较响应原文，写入时再核对主机日期、账单、明细、续费周期、余额及适用的流水和派发任务，记录完全一致。[回归样本](../tests/Feature/RoundNineRenewalDefaultsTest.php)覆盖单台取主机网关、批量取客户网关、未配置网关、批量重复 ID、零元履约一次、旧收款抵足新账单只派发一次。单台的 `invoiceid` 与批量的 `invoice_id` 保持原样。

**后台视图。** [测试](../tests/Feature/AdminViewDisplayTest.php)只替换最终 `view()`，实际经过八个控制器的 `display()`。覆盖数组、两种 JSON 响应、标量、非法 JSON、空输入及缺少重写路径。客户页缺路径时仍附加空字符串。测试隔离到独立进程，避免视图常量影响其他类。

**购物车联动。** 在 InnoDB、MyISAM 上分别请求 `/cart/set_config`、`/cart/edit_to_shop_page`、`/openapi/goodsconfig`、`/openapi/cart/goods/0` 和 `/openapi/cart/products/0`。固定随机种子并检查生成字段格式，保留隐藏条件、缺子项、混合子类型、乱序和 JSON `null`。两版各 40 份完整 JSON 重新编码后逐字节相同。[常驻用例](../tests/Feature/HomeCartUpstreamContractTest.php)同时核对结果顺序及查询数。

| 联动条件数 | 0 | 1 | 20 | 100 |
| --- | ---: | ---: | ---: | ---: |
| 原 `product_config_options_links` 查询 | 1 | 2 | 21 | 101 |
| 批量读取后 | 1 | 2 | 2 | 2 |

**信用额账单。** [前台 4 个入口](../app/Services/Billing/Home/CreditStatements.php)和[后台 3 个入口](../app/Services/Clients/Admin/CreditInvoiceQueries.php)分别在原版、轻量读取版、回调复用版采集响应数据，三轮内容一致。两条同名网关夹具下，图标目录解析从 34 次降至 0 次。该数字计量路径解析，不能换算为 SQL 或磁盘读取次数。核对了同名首项、信用额优先、全余额与部分余额、未知网关明细 `null` 和详情头空串、币种前后缀、已付金额排序、退款及预付。

**优惠码与周期。** [优惠码用例](../tests/Feature/AdminSaveMissingFieldCompatibilityTest.php)核对日志全文、未变化的值、两组商品独立校验。开关缺键或 `null` 不更新，空串和字符串 `0` 关闭。非严格 MySQL 夹具下，省略金额保留原值，显式 `null` 写成 `0.00`。[周期用例](../tests/Feature/OpenApiProductCatalogDefaultsTest.php)独立列出 17 组字段，核对键序、数字字符串、零价、负周期价过滤、负安装费、多行价格覆盖及旧方法的宽松比较。免费周期仍单独处理。

## 阶段 3 · 普通客户订单邮件隔离试点

**结论为暂缓切换。** 42 个场景、3,038 个断言确认了下表中的行为，包括故障。两种入口的 21 组结果逐项相同。正常发送和事务回滚符合预期，故障下的“不漏发、不重复”条件未达到。

从前台 `settle` 和 OpenAPI `cartCheckout` 控制器进入，使用可信请求属性、独立 MySQL 数据库、真实模板渲染及邮件日志。分别走数据库 `mail` 队列和仅监听本机的 HTTP 回环，外发端只记录虚构地址、主题和正文。队列逐条消费，默认最多尝试 2 次。模板包含商品名、主机名、订单号、账单号和金额。短信关闭，未调用真实邮件服务、主机模块或站点队列。

单台收费主机应有默认管理员、指定接收管理员、客户各一封，停收管理员不收件。下表的接收数指模拟服务商记录，不代表邮件实际投递到邮箱。

| 场景 | 观测 | 判断 |
| --- | --- | --- |
| 正常、双主机、混合免费周期 | 两条路径分别接收 3、6、3 封。免费主机不增加消息。单台 HTTP 有 6 次回环请求，双台有 12 次 | 消息按主机、账单、收件人和模板逐条核对。不能把整单合并成一封 |
| 外层事务回滚 | 订单、账单、主机均未保留，入队、回环、发送和日志均为 0 | 提交后通知边界有效 |
| 客户任务入队失败 | 下单成功，账单未付。两位管理员收到，客户未收到，`failed_jobs` 为 0 | 只查失败任务会漏掉尚未入队的消息 |
| 服务商明确拒收客户邮件 | 两条路径均尝试 3 次、接收 2 封，日志为两次成功、一次失败。队列未自动重试 | 普通任务忽略 `deliver()` 的布尔结果 |
| 服务商已接收，每次确认均超时 | 队列接收 4 封，客户收到两次，只有两条管理员成功日志，最终一条失败任务。HTTP 接收 3 封，也只有两条管理员日志 | 失败任务或缺日志都不能证明未发送 |
| 首次确认超时、第二次成功 | 队列接收 **4 封**，有 3 条成功日志、0 条失败任务 | 仅核对成功日志总数会漏掉重发 |
| 指定管理员收信后确认超时 | HTTP 收到两封管理员邮件后中断，未尝试客户邮件。队列仍发给客户，指定管理员收到两次 | 管理员故障可影响客户通知，两条路径的失败范围不同 |
| 重复派发同一客户任务 | 接收 4 封，4 条成功日志 | 消费端没有消除该重复任务 |
| 切回与在途切换 | 已入队后切回 HTTP，只消费原队列，3 封各一次。HTTP 发出第一封后启用队列，另两封由回调入队，3 封各一次 | 回调会再次读取开关，切换时要同时盘点两条路径 |
| 有证据的补发 | 模拟端明确拒收后，仅重新入队该客户消息，最终接收 3 封，日志为成功、成功、失败、成功。另一次把尝试次数限为 1，超时后核对模拟端已接收就不再补发 | 仅验证人工核对流程，应用没有新增自动补偿 |

[下单完成](../app/Services/Cart/CheckoutCompletion.php)在事务提交后通知，遇异常记录并继续。[普通邮件任务](../app/Jobs/SendMailJob.php)没有按布尔返回值判定是否重试。[HTTP 回调](../app/Http/Controllers/Admin/PublicController.php)处理完当前消息才继续下一封，[发送入口](../app/Services/Logic/Email.php)会再读队列开关。首轮双主机回环受本机并发进程数限制，增加至 16 个工作进程后 12 次请求完成。这里没有测生产吞吐量。

**下一步建议。** 先记录每封应发通知及对应的供应商回执，区分未入队、明确拒收、已确认和结果未知。只补发确认未送达的消息，结果未知先核对回执。切回时先固定在途任务的处理方，避免 HTTP 和队列同时重发同一条。管理员邮件共用开关，需要一起验收。不要以增加重试次数代替上述核对。

## 阶段 4 · 三项独立评估

### 1. 配置升降级值得优先做只读批量查询

以 [upgradeConfigCommon](../app/Services/Upgrades/ConfigurationUpgrade.php) 的实际报价为测量点，先预热，再开启查询记录。每个普通单选项均有旧选择，旧价 2.00、新价 5.00，按一次性周期计算。下表包含整个报价调用的查询，和 A2 的单表口径不同。

| 选项数 | 原定义逐项查询 | 原旧选择逐项查询 | 原旧子项名逐项查询 | 原总查询 | 原型总查询 | 两版报价 |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 1 | 1 | 1 | 1 | 15 | 15 | 3.00 |
| 20 | 20 | 20 | 20 | 129 | 72 | 60.00 |
| 100 | 100 | 100 | 100 | 609 | 312 | 300.00 |

隔离原型将上述三类查询各合为一次，保留按过滤后顺序计算，并复用 [ProductOptionPricing](../app/Services/Upgrades/ProductOptionPricing.php) 的联价逻辑。相同主机、相同配置存在重复旧选择时沿用原单条读取。原实现与原型各跑 24 例、1,050 个断言，44 份报价、缓存、订单结果和写入摘要逐字节相同。选项存在性、旧价格和新子项联价仍随数量增长。实施时需先确定重复记录的取值规则，补充并发改价、不同供应商和大批量内存占用的对照。

- **计价与写入。** 隐藏目标子项、负价、缺价返回 400。验证了免费、布尔、阶梯数量、旧优惠、缺少或重复旧选择及其他主机的选择。用固定时钟和 30 天周期对照剩余 0、15、30 天，差价为 0.00、1.50、3.00。正差价返回 200、`invoiceid` 和 `orderid`。零差价与降价返回 1001、仅返回 `orderid`，夹具中仍有一张账单。模块回调替身仅执行一次，能区分完成和待确认。降价 1.00 时余额从 10.00 增至 11.00。[独立写单回滚测试](../tests/Feature/UpgradeOrderWriterTransactionTest.php)另有 9 例、228 个断言通过。
- **未配置可用网关。** 在原基线和改后版本上各测 4 例，零元、降价和加价结算都因 `payment` 为空返回 400。未新增订单、账单或升级记录，余额不变，未触发模块回调。上面的成功结算使用了可用网关夹具。空网关的提示与处理方式留待专项确认。
- **路由差异。** [主机与产品两个 PUT](../routes/openapi.php) 均接受 `pormo_code`。缓存未给币种时，两端都回退到客户 CNY，应用固定优惠后从 3.00 降到 2.00。币种有效时，两端 DELETE 都取消优惠，成功提示不同。币种缺失或无效时，[产品 DELETE](../app/Services/Products/OpenApiProductUpgrade.php) 回退到客户币种并返回 200，[主机 DELETE](../app/Services/Upgrades/OpenApi/HostUpgrade.php) 返回 400“周期错误”，此时 `host.promoid` 和报价缓存中的优惠码**已清除**。建议另行决策失败时是否保留优惠，不随读取优化改绑路由。

### 2. Vite 单页可运行，先解决发布兼容

用 Node 24.16.0 构建现有后台，得到 1,563 个模块、217 条路由。[现有发布测试](../resources/admin/tests/publish.test.cjs)通过，覆盖错误指纹、资源先行、入口切换、清理和回滚。另在临时目录用 Vite 6.4.1 替换 [404 页](../resources/admin/src/views/404.vue) 的模块编号依赖，沿用 Vue 2.6.11、Vue Router、Element 按钮、原模板、作用域样式、语言包和全局 CSS。前一页使用占位路由。

- Chromium 对照简体中文、繁体中文、英文，以及 1440×900、1024×768 两档窗口。核对懒加载 JS/CSS、图片内容、作用域、文案、布局、来源路径及点击返回。补齐旧 [App.vue](../resources/admin/src/App.vue) 设置的 `lang="zh-CN"` 后，6 组截图逐像素一致。全局 CSS 仍是外部静态依赖，浏览器可加载，Vite 未接管它们的构建与指纹。
- [当前构建器](../resources/admin/tools/build.cjs)拒绝带顶层 `import` 的普通页面模块。[发布器](../resources/admin/tools/publish.cjs)在缺少 `admin-build.json` 时拒绝 Vite 产物，目标入口未变。另用独立脚本模拟两版资源并存，损坏分包在入口切换前被拦截，切换与回滚后旧页面均能继续懒加载。
- **建议暂缓扩大。** 先定义如何校验入口、动态分包及外部资源，兼容原有清单、旧页面保留和回滚流程。单页实验没有验证完整后台、真实登录、权限或所有路由，未改变项目依赖和发布流程。

### 3. 查询桥暂不单独迁移

用 A2 的只读 `configurationLinks()` 对照原生 Laravel `DB::table()`、`map()`、`groupBy()`。InnoDB 与 MyISAM、无前缀与 `tenant_` 两种表名、每种 7 组输入，共 28 组。比较了空集、重复及字符串 ID、缺子项、混合子类型、乱序、非法 JSON、JSON `null` 和探针允许的 SQL `NULL`。4 个测试、2,632 个断言通过。

SQL、绑定、顺序及最终数组一致。无匹配时都查 1 次，有条件时都查 2 次。[查询桥](../app/Support/ThinkQuery/Results.php)返回 `ThinkCollection` 和数组行，原生返回 Laravel 集合和 `stdClass` 行，需要显式转换。[属性回调](../app/Support/ThinkQueryBuilder.php)按注册顺序写回，同一行的后续回调可以读取前一个回调的新值。原生版本仍需保留这些语义。建议新查询按模块采用原生写法，已有代码等业务调整时再评估。

## 验证范围与复核方法

`5ca37a68` 将这次涉及且原先未进 CI 的 6 个测试类加入 MySQL 名单，共 88 例。`HomeCartUpstreamContractTest` 已在名单中。没有调整 SQLite 名单、工作流超时、线上配置或项目依赖。

| 检查 | 结果与限制 |
| --- | --- |
| 源码体积、Pint、语法 | 源码门禁通过，共 2,253 个文件，无文件超出 600 行。新增 PHP 文件通过 Pint。本轮 29 个 PHP 文件通过语法检查，MySQL 分组脚本通过 `bash -n` |
| PHPStan 2.3.7 | 默认范围无错误。另对变更涉及的 `app/` 文件做基线比较，按文件和诊断文本计数，从 138 条降至 126 条，没有新增诊断。存量问题包括旧类型注解和动态类解析，未扩大修复范围 |
| 测试环境差异 | 常规临时目录下，[快照权限用例](../tests/Feature/CronCandidateSnapshotTest.php#L307-L323)只识别 `/tmp/php` 前缀，基线和候选均报找不到流。换用匹配前缀的任务专属目录后两项快照测试及整个 MySQL 分组通过，未改快照实现或断言 |
| 运行成本 | 本机磁盘版 MySQL 跑完整分组用时 31 分 37 秒，出现上述路径失败。数据目录在临时内存文件系统的独立 MySQL 最终用时 8 分 18 秒。[远程工作流](../.github/workflows/quality.yml)整项超时 30 分钟，本次未触发远程 CI，不能从本机时间判断远端是否超时 |
| 额外夹具 | A5 扩展组首次有 5 例缺少系统图标，仅在测试副本补齐 `3.svg`、`9.svg` 后 227 例通过。最终 MySQL 分组在不带这两份本地图标的副本上完成 |

**复核已提交的改动。** 按 [README 的隔离验证步骤](../README.md#开发与验证)准备干净检出、依赖、安装锁、`APP_PHP` 和专用 MySQL 5.7。以下命令假定数据库变量已经指向隔离实例，临时目录由本次验证单独管理且路径以 `/tmp/php` 开头。阶段 0 的 12 类即下列重点集去掉最后两类。

```bash
bash scripts/check-source.sh
bash scripts/check-style.sh dfb750fd
bash scripts/test-regression.sh mysql

cases=(RoundNineRenewalDefaults OpenApiBatchRenewPreview ContactPrivilegeAndHostPermission
       AdminViewNullCollection AdminClientViewDefaults CreditStatementQueryBudget
       CartDelegationOverrides SeniorConfigurationBatchQuery AdminSaveMissingFieldCompatibility
       OpenApiProductCatalogDefaults EmailLegacyTemplateRendering RoundNineUpgradeCertification
       AdminViewDisplay HomeCartUpstreamContract)
files=()
for name in "${cases[@]}"
do
    files+=("tests/Feature/${name}Test.php")
done
bash scripts/test-mysql57.sh --fail-on-empty-test-suite --fail-on-skipped "${files[@]}"
bash scripts/test-mysql57.sh --fail-on-empty-test-suite --fail-on-skipped tests/Feature/UpgradeOrderWriterTransactionTest.php
```

**验证边界。** 依赖 SQLite 的其他样本如 `UpgradeConfigurationCheckoutTest`、`UpgradeUseCaseBoundaryTest`、`OrderBillingCycleImageCompatibilityTest` 也未运行。阶段 3、4 的附加探针、Vite 依赖及浏览器截图仅用于本轮隔离实验，未加入仓库或上述回归命令。未对业务库执行迁移、定时任务或队列重放，未对接真实支付、邮件和上游服务，未推送或部署。
