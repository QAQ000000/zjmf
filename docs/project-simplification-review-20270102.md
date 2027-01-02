# ZJMF 项目精简评估（修订版）

2027-01-02 · 分析基线 `master@35a6a40cf929c51631d9c1e7250a2898072c8d80` · 独立静态审查与交叉复核

本页保留原评估基线与排期。实施提交、MySQL 验证结果和试点结论见[阶段 0–4 执行报告](project-simplification-execution-20270102.md)。

## 执行排期

**后续精简工作以本修订版为执行依据。** 之前的报告仅供了解架构背景和长期方向。按下表从阶段 0 开始，未列入排期的条目保留供后续评估。

| 阶段 | 执行范围 | 验收或评估依据 |
| --- | --- | --- |
| 0 | 在隔离环境运行[改前测试样本](#实施与验证清单)，先覆盖阶段 1 的 A1、A4 和 A3 首步 | 记录代码版本、数据库驱动、实际执行数、跳过数和失败原因，保留响应、写入及任务结果供改后对照 |
| 1 | A1 续费委托 → A4 后台视图 → A3 网关轻量读取，分别提交 | 续费两端各自保持原响应与写入结果，客户页保留 `REDIRECT_URL`，读取网关标题时不处理图标。本阶段保留 A3 的展示回调 |
| 2 | A2 购物车联动批量查询 → A3 信用额账单展示回调复用 → B1 优惠码开关 → A5 周期映射 | A2 对照完整响应、子项顺序和联动表查询数，A3 比对七个入口的字段和类型，B1 比较日志全文，A5 比较 17 个周期的键序和类型 |
| 3 | 仅在隔离副本试点[普通客户订单邮件](#先验证普通订单通知)，模拟外发，比较现有队列与 HTTP 自请求分支 | 按收件人和模板逐条核对，验证失败、重试和切回时无漏发或重复发送。管理员邮件作为对照，保持原行为 |
| 4 | 分别评估[配置升降级](#配置升降级与更换产品的优惠码入口)、[后台 Vite 构建](#后台构建先试一个页面)和[查询桥迁移](#查询桥及其他边界按模块处理) | 核对报价与接口差异、资源发布与回滚、旧查询结果兼容性。分别给出是否值得实施的结论，实际迁移另行排期 |

**范围限制**　阶段 3 不切换线上发送方式，不调整[付款履约与开通](#付款派发和开通分别判断完成)。B4 下单写入和 B6 上游重绑仍需先补事务回滚样本。E1、E2 要先核实外部调用方，E3 要先对比有无路由缓存时的行为。

## 首批改动概览

**从 A1 开始改代码。** 产品与主机的续费入口权限成对一致，五个方法有 152 行相同代码。阶段 0 记录两端的响应和写入结果，阶段 1 再让产品控制器转发到已有的主机续费服务。

本版保留原编号。A–D 共 **25 项具体改法**，E1–E5 是 **5 项待核实对象**。结构调整单独讨论，未计入这 30 项。下表按编号查阅，执行顺序以[排期表](#执行排期)为准。回归清单从 12 个测试类补至 15 个，包含[旧邮件替换规则](#旧邮件模板保留逐次替换)的兼容性用例。

| 编号 | 目标 | 预期收益及计量范围 | 改动量 | 主要风险 |
| --- | --- | --- | --- | --- |
| A1 | OpenAPI 续费 | 10 个入口共用 5 个方法，静态估算净减约 130 行 | 小 | 委托改动简单，出错会影响账单和续期 |
| A2 | 购物车配置联动 | 4 处循环共用批量读取，100 条条件时单次进入该段的联动表查询预计从 101 次降至 2 次 | 中 | 字段、隐藏项和顺序变化 |
| A3 | 信用额账单 | 阶段 1 将网关列表调用位置从 15 处减至 7 处，避免无用图标读取与编码。阶段 2 合并 7 份展示逻辑 | 小到中 | 未知网关、空值及金额显示变化 |
| A4 | 后台旧视图 | 7 份相同的 `display()` 和 1 个变体共用解包逻辑 | 小 | 标量处理、客户页额外字段变化 |
| A5 | 计费周期 | 两套各 17 项手写对应关系改用现有 `price_type` | 小 | 价格类型和返回顺序变化 |

[A 首批候选](#首批候选) · [B 先固定行为](#先固定行为再动手) · [C 页面与接口](#页面与接口) · [D 工程与升级](#工程工具和数据库升级) · [E 待核实](#待核实的旧入口和兼容逻辑) · [结构调整](#结构调整的试点与限制) · [保留项](#应保留的复杂性) · [验证清单](#实施与验证清单) · [重复方法索引](#重复方法索引) · [复核口径](#复核口径与限制)

## 判断依据

五名专项审查员分别检查交易与履约、路由与兼容层、前端与主题、上游与设备、工程工具与数据库升级。主审独立统计源码和提交历史，复核重复片段、入口及测试断言。另由一名复核员独立检查首批建议及重点业务样本。修订时按源码、测试断言和构建脚本核对了另一份专题方案及后续更正中影响实施决策的部分。项目行为以 `35a6a40c` 为准，不含 PR #17 的变更。改动量按涉及的职责和验证范围估计，风险按出错后可能影响的业务评估。

| 查看范围 | 结果 | 对顺序的影响 |
| --- | --- | --- |
| [项目体积检查](../scripts/check-app-file-size.php#L19-L30) | 1,137 个应用 PHP 文件、757 个后台源文件和 358 个 Blade 文件，共 2,252 个，均未超过 600 行 | 拆文件的优先级低于减少同一规则的维护位置 |
| PHP 方法 | 6,782 个有语句的方法中，108 个超过 100 行。服务层 80 个，控制器 25 个，请求类、兼容层、模型各 1 个 | 现有长方法受基线约束。按业务边界拆分，禁止仅为过门禁而转移行数 |
| 完整方法体重复 | 保留至少 80 个有效词法单元后，找到 14 组完全相同的方法体，涉及 37 个方法 | 这是保守计数。片段重复、变量改名和短方法另行比对 |
| 最近 150 个非合并提交 | `PaidInvoiceFulfillment.php` 被改过 11 次，`InvoiceRefunds.php` 8 次，`CheckoutOrderWriter.php` 7 次，`AdminOrderCreation.php` 6 次 | 频繁修改的交易链优先固定行为。付款派发和退款边界不宜整体重写 |

最长的 [配置升降级方法](../app/Services/Upgrades/ConfigurationUpgrade.php#L28-L383) 有 356 行，其文件在上述窗口中没有变更。按文末语法节点口径，分支标记最多的 [优惠码更新方法](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L110-L380) 有 271 行、88 个分支标记，其中连续 70 行只处理七个开关。前者适合下一次调整报价时分步做，后者用一张小表就能减掉大部分重复判断。

## 首批候选

### A1　让产品续费直接调用已有的主机续费服务

[产品控制器](../app/Http/Controllers/OpenApi/ProductController.php#L304-L455) 与 [HostRenewal](../app/Services/Renewals/OpenApi/HostRenewal.php#L13-L168) 的五个方法去掉空行后，152 行逐行相同。[主机控制器](../app/Http/Controllers/OpenApi/HostController.php#L170-L192) 已经用 23 行完成同样的五个委托。以后调整续费校验、默认网关和响应字段，只需改服务一处。

**最小改法**　保留 [两组路由](../routes/openapi.php#L60-L106) 和控制器公开签名。先改 `renewPage`、`renewBatchPage`，再改 `renew`、`renewAuto`、`renewBatch`，将产品控制器的 `OpenApiBatchRenewalPreview` 导入换成 `App\Services\Renewals\OpenApi\HostRenewal`。无需增加接口、基类或新的续费服务。单个方法可直接照现有写法实现。

```php
public function renew()
{
    return (new HostRenewal($this->request))->renew();
}
```

**入口权限**　产品和主机的两组路由权限成对一致。单台预览要求 `products`，自动续费要求 `manageproducts`，单台及批量提交都要求 `orders`。两个批量预览入口都在这三组之外，保留 [服务内的可见性检查](../app/Services/Logic/OpenApiBatchRenewalPreview.php#L11-L21)。

**支付与返回值**　单台取主机网关，批量取客户默认网关，未配置时各自回落到首个可用网关或空串。[单台零元](../app/Services/Renewals/SingleRenewal.php#L104-L136) 直接续期，接口返回 `200` 和 `invoiceid=0`。换单时若旧款抵足新单，内部 `1001` 被单台接口转为 `200`，保留新账单号。[批量](../app/Services/Renewals/BatchRenewal.php#L176-L187) 沿用 `invoice_id` 和原状态码，抵足和零元均返回 `1001`，零元时账单号为 `0`。

**验收**　[RoundNineRenewalDefaultsTest](../tests/Feature/RoundNineRenewalDefaultsTest.php#L65-L106) 和 [OpenApiBatchRenewPreviewTest](../tests/Feature/OpenApiBatchRenewPreviewTest.php#L109-L189) 已有双入口样例。复用 [联系人用例](../tests/Feature/ContactPrivilegeAndHostPermissionTest.php#L252-L309) 与 [单台零元只履约一次](../tests/Feature/RoundNineRenewalDefaultsTest.php#L226-L248) 的断言。补两种网关均有值且不同、批量重复 ID、批量零元及换单抵足。写入口在相同初始数据的两个隔离样本中分别调用，比较响应及账单、主机、任务的变化，避免把第二次请求当作等价对照。

### A2　购物车四处联动查询共用一次批量读取

[前台配置与编辑](../app/Services/Cart/Home/ProductConfiguration.php#L80-L91)（另见 [第二处](../app/Services/Cart/Home/ProductConfiguration.php#L248-L259)）和 [OpenAPI 配置](../app/Services/Cart/OpenApi/Configuration.php#L115-L126)、[编辑页](../app/Services/Cart/OpenApi/Configuration.php#L179-L190) 都先查条件，再逐个查询子行。只计 `product_config_options_links`，一次进入该段时，条件数为 `C`，旧实现查询 `1 + C` 次。下表按单个分支推算，仅计这张表，四处调用位置不相加。

| 条件数 | 0 | 1 | 20 | 100 |
| --- | ---: | ---: | ---: | ---: |
| 现有循环 | 1 | 2 | 21 | 101 |
| 批量方案 | 1 | 2 | 2 | 2 |

**最小改法**　从 [升降级候选配置](../app/Services/Logic/UpgradeConfigCandidates.php#L149-L168) 复用“取条件 → 按 `relation_id` 一次取子行 → 按条件 ID 分组填回”的部分。可在 [现有配置目录服务](../app/Services/ProductOptions/Catalogue/ConfigurationCatalogue.php) 提供只读方法，由 `ConfigOptions` 转发。先让调用方传入原有 `$cids`，不能改用已经滤掉隐藏项的 `$alloption`。保留升降级专属的主机归属与固定选项处理。空条件直接返回空列表。

**必须保留**　前台是顶层 `links`，OpenAPI 是 `data.links`。保留所有子行、原字段、`sub_id` 解码、无子项的 `result: []`、树处理回调和原有顺序。[SeniorConf](../app/Models/SeniorConf.php#L15-L35) 会过滤及裁列，不能直接替换。原查询没有显式指定子行顺序，批量查询需用同一数据集核对实际返回顺序。

**验收**　按 [SeniorConfigurationBatchQueryTest](../tests/Feature/SeniorConfigurationBatchQueryTest.php#L283-L315) 的写法，在 [前台两条路由](../routes/home.php#L436-L443) 与 [OpenAPI 配置及两条编辑别名](../routes/openapi.php#L19-L32) 对比完整 JSON 和该表查询数。[商品周期读取](../app/Services/Logic/Cart.php#L39-L48) 会生成主机名和密码，测试需固定生成结果，或先断言格式再仅对这两个值做归一化。补空集、混合子类型、隐藏项、无子项、`null` 及乱序数据。结合 [CartDelegationOverridesTest](../tests/Feature/CartDelegationOverridesTest.php#L102-L132) 核对可覆写回调。表中数字为局部静态推算，未测页面耗时。

### A3　信用额账单只共享展示逻辑，先去掉无用的网关读取

[前台 CreditStatements](../app/Services/Billing/Home/CreditStatements.php#L62-L105) 的第 63、140、215、297 行与 [后台 CreditInvoiceQueries](../app/Services/Clients/Admin/CreditInvoiceQueries.php#L27-L82) 的第 28、105、197 行各有一段相同的 39 行回调，处理支付方式、支付时间及带币种的金额。当前改一个显示规则要同步七处。

1. **阶段 1**　删除两文件中只赋值、未读取的七个 `$gateway`。前台[详情头和子表](../app/Services/Billing/Home/CreditStatements.php#L197-L215) 共用一份列表。只读标题时用 [gateway_list1()](../app/Support/LegacyFunctions/Common/Gateways.php#L19-L30)，它沿用相同排序和筛选，并跳过[图标读取与编码](../app/Services/Logic/GatewayDirectory.php#L16-L54)。调用位置由 15 处减到 7 处。`SiteDataCache` 已缓存数据库行，主要节省的是图标文件检查、读取和 Base64 编码，不能按减少 8 条 SQL 计算。此步单独提交。
2. **阶段 2**　用 [withAttr(array)](../app/Support/ThinkQueryBuilder.php#L362-L385) 注册一份有序的 `payment`、`paid_time`、`subtotal` 回调表，标题取首个匹配网关。只有 `Paid` 才按“信用额 → 全余额 → 部分余额加网关 → 网关标题”判断，其他状态直接查标题。明细未知网关保持 `null`，详情头的 `payment_zh` 保持空串。未付、已取消的付款时间仍为空串。

**两个阶段都要保留**　各端的客户范围、筛选、分页、`paid_amount` 排序、类型兜底及退款显示。`withAttr` 逐项写回，不能先改写 `subtotal` 再参与数值比较。

**验收**　[CreditStatementQueryBudgetTest](../tests/Feature/CreditStatementQueryBudgetTest.php#L60-L156) 对照归属、分页和查询数，[AdminHostClientPaginationTest](../tests/Feature/AdminHostClientPaginationTest.php#L127-L170) 对照后台排序，[网关目录测试](../tests/Feature/GatewayDirectoryCompatibilityTest.php#L120-L157) 核对轻量列表不读取图标。补同名网关、未知网关、币种前后缀、部分余额和详情头空值，逐项比对七个入口的字段及类型。

### A4　后台旧视图共用 `display()`，保留客户页的一处特例

[业务](../app/Http/Controllers/Admin/ViewBusinessController.php#L7-L22)、商品、资源、系统、统计、财务、工单七个 `View*Controller` 有相同的 16 行 `display()`。[客户视图](../app/Http/Controllers/Admin/ViewClientsController.php#L7-L23) 额外写入 `REDIRECT_URL`。八个类共有 78 个 `$this->display()` 调用位置。

**最小改法**　在 [ViewAdminBaseController](../app/Http/Controllers/Admin/ViewAdminBaseController.php#L40-L47) 新增一个受保护方法，集中响应解包和模板选择。保留八个原有 `display()` 签名作为转发入口。各页仍按 `REDIRECT_URL` 推导模板，仅客户类要把解析出的路径段额外写入模板数据的同名字段。这样子类仍可覆写 `display()`，其他子类也不会多出公开方法。

**验收**　现有 [unwrap()](../app/Http/Controllers/Admin/ViewAdminBaseController.php#L123-L132) 对响应中的标量会做数组强转，旧 `display()` 会返回空数据数组。覆盖数组、JSON 对象、JSON 标量、非法 JSON、缺少 `REDIRECT_URL` 的请求。客户页缺路径时仍传空键值，最终模板由 `view()` 推导。[后台视图测试](../tests/Feature/AdminViewNullCollectionTest.php#L256-L274) 与 [客户页测试](../tests/Feature/AdminClientViewDefaultsTest.php#L31-L36) 覆写了 `display()`，需补一组只覆写 `view()` 的测试，实际穿过公共逻辑。

### A5　17 个周期和安装费字段只维护一份配置

[OpenAPI 的 subPricing](../app/Http/Controllers/OpenApi/CartController.php#L19-L93) 写了 17 个判断，[购物车的 changeCycleToupfee](../app/Services/Logic/Cart.php#L122-L160) 又判断 17 次。静态提取后的键值与 [price_type](../resources/legacy_config/zjmf_app.php#L10) 的 17 对映射完全一致。升降级已在 [报价查询](../app/Services/Upgrades/ConfigurationUpgrade.php#L92-L100) 里读取同一配置。

**最小改法**　字符串周期可直接取 `config('price_type')[$cycle][1] ?? $cycle`。旧公开方法未限制类型且用宽松比较，非字符串先保留原比较行为，直接用数组作下标会报错。OpenAPI 复用 [购物车现有周期序列](../app/Services/Logic/Cart.php#L106-L109)，去掉末尾的 `free`，安装费字段取配置第二列。配置从 `onetime` 开始，现有接口从小时、天、月到十年，最后是试用和一次性。直接遍历配置会改变顺序。[ProductBasePrice::setupFee](../app/Services/Pricing/ProductBasePrice.php#L35-L38) 会把负安装费归零，不宜替换原字段投影。

**验收**　保留负周期价过滤、允许的周期集合、原始数字字符串、未知周期原样返回、[首条价格记录及公开回调](../app/Services/Cart/OpenApi/Configuration.php#L67-L72)。用独立写定的 17 组期望值检查键序和类型，加入零价、负安装费、多条价格和未知值。现有 [商品配置测试](../tests/Feature/OpenApiProductCatalogDefaultsTest.php#L117-L131)、[回调测试](../tests/Feature/CartDelegationOverridesTest.php#L134-L158) 和 [升降级报价测试](../tests/Feature/UpgradeQuoteCompatibilityTest.php#L282-L310) 可作为起点。

## 先固定行为再动手

这些改动会触及状态、账务、对外操作或历史格式。建议每项单独保留一组改前样本，业务规则有变化的部分另行决策。

### B1　优惠码编辑的七个开关改用有序字段表｜小改动，中风险

[PromotionCodeWriter::update](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L231-L300) 连续七次执行相同判断。用当前顺序列出 `lifelong`、`one_time`、`only_new_client`、`only_old_client`、`once_per_client`、`upgrades`、`is_discount` 及对应原文标签，保留一个局部循环。新增开关只需增加一项，审计描述继续按固定顺序生成。

```php
foreach ($labels as $field => $label) {
    if (! isset($params[$field])) {
        continue;
    }
    $data[$field] = ! empty($params[$field]) ? 1 : 0;
    if ($data[$field] != $code_info[$field]) {
        $dec .= $label.($data[$field] ? '由“关闭”改为“开启”，' : '由“开启”改为“关闭”，');
    }
}
```

这是等价改写示意。缺键或 `null` 不更新，空串和字符串 `0` 关掉开关，旧值宽松比较。创建与编辑可复用校验规则，但缺省值不同。[升级优惠和适用范围](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L313-L368) 继续单独处理。沿用 [缺字段用例](../tests/Feature/AdminSaveMissingFieldCompatibilityTest.php#L42-L61) 和 [适用范围用例](../tests/Feature/RenewalPromotionTest.php#L176-L195)，补七项同时变更、相同开关值不追加变更描述及日志全文比对。

**可去重的赋值与必须分开的校验**　[第 150、163 行](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L144-L166) 分别校验适用商品 `appliesto` 和前置商品 `requires`。两组 ID 可不同，可以共享校验方法，但两组结果必须分别保留。`value` 的[第一次赋值](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L175-L180) 使用 `array_key_exists`，区分缺键与显式 `null`。[第二次赋值](../app/Services/Admin/Promotions/PromotionCodeWriter.php#L301-L311) 使用 `isset`，可在补齐两种输入的断言后移除后一次赋值。

**审计日志**　`getDirty()` 至多用于辅助识别变化字段，原有宽松比较、中文措辞和顺序仍由字段表决定。给 `type`、`recurring`、`recurfor` 新增审计内容会改变日志全文，需单独确定需求。

### B2　API 用量统计只查一次，三端各自计算趋势｜中改动，中风险

[客户页](../app/Services/Clients/Home/ApiResourceHistory.php#L27-L44)、[后台](../app/Http/Controllers/Admin/ZjmfFinanceApiController.php#L87-L110)、[购物车](../app/Services/Cart/Home/AccountPurchasingQueries.php#L167-L209) 都做三次比较计数，再循环七次读取图表。参考 [现有条件聚合](../app/Services/Logic/AdminClientService.php#L60-L66)，只共享接收已授权客户 ID 和时间窗口的统计查询。限定总时间范围，使用带参数的 `COUNT(CASE WHEN … THEN 1 END)`，再按原顺序返回十个计数。单次成功路径的这部分预计由 10 条 SQL 减到 1 条。先用代表性数据比较执行计划和耗时，聚合仍需扫描命中的日志。

不能只取七日分组后直接复算。比较窗口的上界是当天零点加 86,400 秒，[时间查询](../app/Support/ThinkQuery/TimeConditions.php#L13-L20) 包含上界，图表截止到次日零点前一秒。今天、昨天、前天分别为 `1、0、2` 时，按当前表达式前台 `up=1`、后台 `up=0`。购物车直接调用除法，零分母预期需另外确定。各端的客户范围、`stream_info` 过滤及响应继续独立。用 [后台测试](../tests/Feature/AdminOptionalPageDefaultsTest.php#L116-L168) 和 [客户页测试](../tests/Feature/HomeAcceptanceDefaultsRegressionTest.php#L444-L471) 扩充零点、无数据和跨客户样本。

### B3　拆解配置升降级的读取，保留报价与履约顺序｜中到大改动，高风险

[主循环](../app/Services/Upgrades/ConfigurationUpgrade.php#L104-L131) 每个选项分别取定义、旧选择，部分还要取旧子项名称和价格。先合并两个完全相同的 `withUpgradeOptionPricing()`，复用 [ProductOptionPricing](../app/Services/Upgrades/ProductOptionPricing.php#L11-L19) 中免费周期直接返回、收费周期按币种关联的逻辑。再参照 [hostConfigSelections](../app/Services/Upgrades/ConfigurationSelections.php#L74-L80)，分批读出定义、旧选择和子项名，按 ID 索引后按输入顺序计算。

已有 [报价、写单和零元执行分界](../app/Services/Upgrades/ConfigurationUpgrade.php#L337-L382)。保留隐藏项、缺价、负价、数量阶梯、剩余期限、币种及 [可覆写回调](../app/Services/Upgrades/UpgradeContext.php#L7-L25)。先比较 1、20、100 个选项时定义和旧选择查询数，再逐项对照报价、优惠、降级抵扣和零元执行次数。现有 [结算测试](../tests/Feature/UpgradeConfigurationCheckoutTest.php#L281-L389) 和 [履约边界测试](../tests/Feature/UpgradeUseCaseBoundaryTest.php#L45-L84) 要同时保留。

#### 配置升降级与更换产品的优惠码入口

[OpenAPI 路由](../routes/openapi.php#L82-L103) 将下列动作放在 `orders` 权限组中。第 98、99 行的控制器差异出现在主机的 `upgradeconfig/promo`。第 101、102 行的 `upgrade/promo` 都走 `HostController`。表中路径省略 `/openapi/` 前缀，提示取自[报价失效测试](../tests/Feature/RoundNineUpgradeCertificationTest.php#L229-L272)。

| 路径 | 动作 | 控制器 | 缺失或过期报价的业务 `400` 提示 |
| --- | --- | --- | --- |
| `hosts/{id}/actions/upgrade/promo` | PUT 和 DELETE | `HostController` | `Please select a new product` |
| `hosts/{id}/actions/upgradeconfig/promo` | PUT | [ProductController 对应服务](../app/Services/Products/OpenApiProductUpgrade.php#L96-L136) | `Please select a configuration item` |
| `hosts/{id}/actions/upgradeconfig/promo` | DELETE | [HostController 对应服务](../app/Services/Upgrades/OpenApi/HostUpgrade.php#L111-L141) | `Please reselect the configuration` |
| `products/{id}/actions/upgradeconfig/promo` | PUT 和 DELETE | [ProductController 对应服务](../app/Services/Products/OpenApiProductUpgrade.php#L96-L169) | `Please select a configuration item` |

- **先共用计算，保留入口。** 上述测试还覆盖标量、缺字段和字段类型错误，要求缓存和主机优惠码不变且不新增账单。把主机配置 PUT 直接改绑到 [HostUpgrade](../app/Services/Upgrades/OpenApi/HostUpgrade.php#L71-L109) 会改变失败提示、成功文案和[币种回退](../app/Services/Logic/Currencies.php#L101-L108)。仅凭控制器不同无法认定路由有误。
- **区分未传、应用与明确移除。** 配置接口沿用历史拼写 [`pormo_code`](../tests/Feature/RoundNineUpgradeCertificationTest.php#L274-L283)，更换产品使用 `promo_code`。对有效配置报价执行 DELETE 会清除 `host.promoid` 并更新报价缓存。预览与结算可共享只读输入，缓存写入、优惠移除和订单提交仍由各动作控制。
- **分别核对订单与账单。** [零元或降价结算](../app/Services/Upgrades/ConfigurationUpgrade.php#L358-L382) 可返回 `1001` 和 `orderid`，还需区分模块完成与待确认。正金额成功分支返回 `200`、`invoiceid` 和 `orderid`。不要强制每次结算都产生账单号。
- **旧方法先查调用方。** `upgradeConfig1()` 与 `upgradeConfigCheckout1()` 在 `app/` 和 `routes/` 中仅找到服务定义与[控制器转发](../app/Http/Controllers/OpenApi/ProductController.php#L456-L475)。删改前先查外部扩展和动态调用。

### B4　前后台下单共享主机子表写入｜中改动，高风险

[前台写入](../app/Services/Cart/CheckoutOrderWriter.php#L230-L264) 和 [后台写入](../app/Services/Orders/AdminOrderWriter.php#L172-L196) 都通过 `&$invoiceItems` 删除一次性行，依赖上次循环改变下次输入。两个方法的 `hostId` 和 `invoiceId` 参数顺序还相反。更简单的表达是每次传不可变的原始行、具名 ID 和 `firstUnit: $unit === 0`，写入器只为带有一次性项的商品行写一次该项。首台先插一次性项，再批量写普通项。每台独立写配置和自定义字段。一次性优惠归属仍由 [前台计价](../app/Services/Cart/CheckoutLinePricing.php#L97-L115) 和 [后台计价](../app/Services/Orders/AdminOrderCreation.php#L178-L196) 在整单范围内决定。

可先独立统一 [前台](../app/Services/Cart/CheckoutOrderWriter.php#L283-L295) 与 [后台](../app/Services/Orders/AdminOrderWriter.php#L198-L210) 的账单跳转，输入只收主机 ID 列表。空列表跳过，单台进详情，多台取首台商品导航。随后再共享三张子表的写入。保留各自事务、库存锁、购物车快照、资源池价格、后台 `Pending` 和 `isAdmin`、开通与付款派发顺序。

**验收样本**　同单两个符合条件的商品，每种各两台，使用一张一次性优惠码。只有第一个获得优惠的商品行的第一台享受优惠，全单应有一条优惠明细、一次核销，四台配置归属正确。另测零元与有价混单、插入失败整单回滚。参考 [前台多台用例](../tests/Feature/CartPriceCalculationCases.php#L300-L324)、[后台优惠用例](../tests/Feature/AdminOrderOptionalOsCompatibilityTest.php#L485-L520)、[后台 MySQL 履约](../tests/Feature/AdminOrderDeliveryMysqlTest.php#L116-L196)。

### B5　工单创建共享组装与自动回复，保留各端输入｜中改动，中风险

[前台建单](../app/Services/Tickets/Home/TicketMutations.php#L111-L138) 与 [OpenAPI 建单](../app/Http/Controllers/OpenApi/TicketController.php#L126-L153) 有 28 行完全相同。[前台自动回复](../app/Services/Tickets/Home/TicketMutations.php#L185-L208) 与 [OpenAPI 自动回复](../app/Http/Controllers/OpenApi/TicketController.php#L200-L223) 的 24 行只有部门 ID 来源不同。

先共用已校验字段的组装和插入，再把已解析的部门 ID 传给自动回复逻辑。保留访客、登录客户和 API 的入口差异、附件校验、工单分配、自定义字段、通知顺序和返回结构。迁移时注意 [测试夹具](../tests/Fixtures/home-openapi-ticket-effects.php) 按命名空间替代部分函数。结合 [附件测试](../tests/Feature/TicketAttachmentWorkflowTest.php) 与 [机器人通知测试](../tests/Feature/BotTicketNotificationParityTest.php)，补两端同一输入、不同部门、关闭自动回复、通知失败及消息恰好一次的断言。

### B6　商品导入直接用本次写入的 ID 映射｜中改动，高风险

[普通上游导入](../app/Services/Logic/Product.php#L343-L380) 已把新插入的本地子项 ID 和配置 ID 存入 `$importedSubs`。[资源池导入](../app/Services/Logic/UpstreamProductSync.php#L471-L526) 已经拿到相同 ID，却在第 497、510 行为每个联动引用按上游 ID 反查最新行。正常有效输入下，本次映射能省去每个引用的一条查询，也能明确映射只属于当前商品。

**分步处理**　先记录映射，明确缺失、重复和跨配置引用的处置，再复用 [mappedRule()](../app/Services/Logic/UpstreamProductConfiguration.php#L9-L27)。该方法会拒绝不一致的映射，异常语义须单独评审。随后将结果按 `relation_id` 分组，把主机旧选择按上游选项和子项两个 ID 分组，避免每插入一个子项就扫描所有待重绑记录。

**保留差异**　普通路径判断 `$host_links`，资源路径判断 `$host_links[0]`。命中第 0 项且剩余其他项时，两者清理范围不同。先决定剩余行应如何处理，不随精简改变删除范围。分别保留远端取数、共享组、币种、价格、库存与事务边界。

资源池的事务由 [商品编辑入口](../app/Services/Logic/AdminProductEditor.php#L298-L326) 持有。回滚用例需从该入口进入，覆盖预取完成后写入失败。[现有编辑样本](../tests/Feature/AdminProductUpstreamEditTest.php#L114-L159) 和 [规则映射测试](../tests/Feature/CustomOptionMarginsTest.php#L129-L136) 之外，需加两个商品共用上游 ID、乱序多结果、部分重绑和查询计数。

### B7　物理机开关机只维护一条执行流程｜小改动，中风险

[物理机电源控制](../app/Services/Dcim/Physical/Power.php#L11-L211) 的 `on`、`off`、`reboot` 各 67 行。替换固定动作名、IPMI 命令、裸金属路径和中文动词后，三段逐行相同。参考 [云主机已有结构](../app/Services/DcimCloud/PowerControl.php#L10-L30)，保留三个公开方法，传入固定动作并调用一个私有方法。

| 入口 | 租用服务器命令 | 裸金属路径末段 |
| --- | --- | --- |
| `on` | `ipmiOn` | `boot` |
| `off` | `ipmiOff` | `shutdown` |
| `reboot` | `ipmiReboot` | `reboot` |

继续分别处理 WHMCS 主机号、ZJMF 转发、租用、裸金属四条路径，BMC 和强制关机、重启保持独立。直接调用默认记录日志，[统一调度器](../app/Services/Logic/HostDriverDispatcher.php#L227-L239) 传 `false`。沿用 [主机换绑测试](../tests/Feature/ClientHostDetailsWorkflowTest.php#L473-L530)，用模拟传输核对动作、目标实例、成功失败的文案与日志次数，缺少实例 ID 时不发请求。

### B8　备份与快照在各自驱动内复用｜中改动，高风险

[物理备份](../app/Services/Dcim/Physical/Backups.php#L11-L176) 与 [物理快照](../app/Services/Dcim/Physical/Snapshots.php#L11-L176)、[云备份](../app/Services/DcimCloud/Backups.php#L10-L157) 与 [云快照](../app/Services/DcimCloud/Snapshots.php#L36-L183) 的写操作共覆盖 628 行。归一化 `Backup/Snap`、`backup/snap`、备份/快照、还原/恢复后，物理机每组 166 行有 165 行相同，云主机每组 148 行全部相同。628 行是比对范围，不能全部删除。

先在单个驱动内共用创建，再分别处理删除、恢复。公开入口传固定资源类型。物理机本地删除和恢复要先查所属列表，保留两条 ID 错误文案差异。云主机要保留 `snap_num`、`backup_num`、恢复路径中的 `hostid` 和成功字段。代理转发保持原状。[已有云端用例](../tests/Feature/DcimCloudActionDelegationTest.php#L24-L54) 检查列表，[浏览器脚本](../tests/E2E/service-detail-modules-browser.cjs#L161-L191) 拦截请求。两个驱动 × 两种资源 × 三个动作共 12 种写入组合，应先用模拟传输覆盖，另测归属不符、配额不足和远端失败。

### B9　定时任务按结果组装一次任务记录｜小到中改动，中风险

[到期](../app/Services/Cron/HostExpiry.php#L40-L67)、[限制及取消](../app/Services/Cron/HostRestrictions.php#L31-L53)（另见第 91、159 行）和 [流量](../app/Services/Cron/CloudTraffic.php#L84-L128) 的六段结果处理，按成功与否、上游或本地展开了 24 个 `saveMap()` 位置。参考 [信用额停机](../app/Services/Cron/CreditEnforcement.php#L46-L57)，每段先算成功标志、说明和来源码 `400/100`，再写一次。调用位置可减到 6 个，实际每次匹配的写入次数不变。

上述 24 处只计普通成功和失败分支。[`202` 待确认](../app/Services/Cron/HostRestrictions.php#L31-L58) 单独写一条任务记录，随后 `continue` 跳过本次取消状态更新。保留这条分支、锁内复核、动作码及成功回写和审计顺序。[合同停机](../app/Services/Cron/HostRestrictions.php#L154-L169) 实际传 `contract`，任务参数写 `due`，应另行核对重试约定。结合 [客户快照](../tests/Feature/HostRestrictionsClientSnapshotTest.php#L134-L165) 和 [到期用例](../tests/Feature/CronHostExpiryTest.php#L92-L166)，补流量暂停、恢复及取消的成功失败与来源组合。只在模拟依赖下验证单个步骤。

## 页面与接口

以下各项适合在维护对应页面或接口时顺带处理。

### C1　客户区和购物车脚本复用版本号生成｜小，低风险

[客户通用脚本](../resources/views/themes/clientarea/QRuser/partials/page-script.blade.php#L4-L12)、[服务列表](../resources/views/themes/clientarea/QRuser/partials/service-list-scripts.blade.php#L31-L37)、[服务详情](../resources/views/themes/clientarea/QRuser/partials/servicedetail/script.blade.php#L3-L9)、[购物车](../resources/views/themes/cart/qrccart/partials/page-script.blade.php#L4-L12) 都自行找文件并取哈希前 12 位，分别有 47、2、49、6 个静态引用。照 [财务资源模板](../resources/views/themes/clientarea/QRuser/partials/finance-assets.blade.php#L3-L5) 使用 [versionedAssetUrl()](../app/Services/Theme/BladeRenderer.php#L106-L112)。缺文件时旧模板留空 `?v=`，公共方法省略后缀，需先约定缺文件行为。用 [多主题测试](../tests/Feature/BladeMultiThemeTest.php) 和 [主题继承用例](../tests/Feature/ClientSsrQueryBudgetTest.php#L417-L462) 核对路径、加载次序及 `data-*`。104 是引用数，不能据此推算少做多少次哈希。

### C2　两个订单列表复用已有的 Vue 混入｜小到中，中风险

[普通订单](../resources/admin/src/views/OrderList.vue#L412-L468) 和 [供应商订单](../resources/admin/src/views/SupplierOrderList.vue#L368-L424) 有连续 57 行相同。两页已有 [orderList 混入](../resources/admin/src/components/AdminOrderHosts.vue#L39-L85)。先移动分页、排序、详情跳转，再移 Vuex 搜索监听和离页清理，同时删掉原监听，保留请求序号保护。需要页面局部导入的订单动作继续留在组件。供应商接口、`zjmf_api_id`、高级搜索和选中金额分别保留。[现有测试](../resources/admin/tests/order-hosts.test.cjs#L25-L36) 手动绑定数据和方法，需补实际挂载后一次搜索只请求一次、旧响应不覆盖新页、离页再进入的验证。

### C3　邮件和短信后台共用插件操作｜中，中风险

[Email.vue](../resources/admin/src/views/Email.vue#L217-L285) 与 [Sms.vue](../resources/admin/src/views/Sms.vue#L148-L216) 的 69 行中有 67 行相同，差异是读取配置的函数和保存时的 `mail/sms` 标识。两页外层另有 [100 行](../resources/admin/src/views/Email.vue#L347-L446) [相同代码](../resources/admin/src/views/Sms.vue#L279-L378)，先检查哪些钩子实际执行，再决定删除或复用。

[现有构建器](../resources/admin/tools/build.cjs#L78-L95) 要求解析后的模块只有一条默认导出，直接增加顶层 `import` 会导致构建失败。优先参考[订单模块注册](../resources/admin/src/admin-extensions.json#L55-L64)与[订单列表混入](../resources/admin/src/views/OrderList.vue#L182-L207)，让页面提供读取函数，保存时沿用 `this.moduleName`。若仅为复用这 67 行就要扩展构建器，推迟到[构建试点](#后台构建先试一个页面)。[Bill.vue](../resources/admin/src/views/Bill.vue#L126-L128) 使用了私有 `@include` 指令，继续沿用会增加将来迁移时需要转换的片段。

保留 `$qs.stringify`、短信安装保护、卸载流程和组件 ID。沿用[邮件](../resources/admin/tests/email-actions.test.cjs)和[短信](../resources/admin/tests/sms-actions.test.cjs)的源文件测试，再验证候选构建中的实际操作。改动落在 `resources/admin/src`，不手改发布文件。

### C4　两个 V10 购物车共用价格和优惠券片段｜小，低风险

[云主机](../resources/views/themes/cart/qrccart/partials/v10/cloud-summary.blade.php#L90-L152) 与 [物理机](../resources/views/themes/cart/qrccart/partials/v10/dcim-summary.blade.php#L70-L132) 各 63 行中 61 行逐字相同，另两行只有属性换行差异。提取一个 `cartTheme::partials.v10` 子模板，保留各自的配置预览和提交动作，沿用 `canclePromo` 拼写。用 [QrccartBladeParityTest](../tests/Feature/QrccartBladeParityTest.php) 和两个页面的弹层交互核对多件折扣上限、输入错误、应用及移除优惠码。

### C5　合同签署弹窗只填充一次｜小，低风险

[合同脚本](../public/themes/clientarea/QRuser/assets/js/qruser-contract-actions.js#L176-L212) 第 182、250、316 行起的三段各 31 行逐字相同。先在本文件抽一个填充函数，复用双方信息、正文和附件展示。保留 `.text()` 写入当事人、文本节点处理附件说明、仅用 `content_html` 呈现格式化正文的界限。主机页的独有参数、签名、PDF 流程不动。沿用 [合同标记测试](../tests/Feature/ClientContractMarkupTest.php#L34-L45)，补连续打开有附件、无附件、再有附件三份合同的页面验证。

### C6　日志解析与产品菜单各保留一份纯转换｜小，低风险

- [前台 API 日志](../app/Services/Clients/Home/ApiResourceHistory.php#L100-L139) 和 [OpenAPI 日志](../app/Http/Controllers/OpenApi/LogController.php#L87-L126) 的 40 行解析相同。共享六类引用的文本解析。保留 `logs/count` 与 `log/total`、用户名键、端口格式及各自授权。[已有活动日志渲染器](../app/Support/ClientActivityLogDescription.php#L21-L44) 会生成 HTML，不能直接套到结构化数据。用 [页面日志用例](../tests/Feature/ClientSsrQueryBudgetTest.php#L566-L599) 补空串、多条引用、混合标签和真实 `/openapi/log/api` 路径。
- [产品](../app/Http/Controllers/OpenApi/ProductController.php#L288-L303)、[主机](../app/Services/Products/OpenApi/HostDetails.php#L279-L294)、[后台目录](../app/Services/Logic/AdminProductCatalog.php#L531-L546)、[供应商目录](../app/Services/Upstream/AdminSupplierCatalog.php#L213-L228) 的菜单筛选方法体相同。放到 [Menu](../app/Services/Logic/Menu.php#L52-L55) 现有读取旁，保留 `nav_type=2`、有商品 ID 才标记 `is_active`、逗号列表匹配及连续下标。用 [导航测试](../tests/Feature/AddonRetirementNavigationTest.php#L70) 补无 ID、多组命中与空菜单。

### C7　公告和知识库只共享分页筛选｜小，低风险

[公告](../app/Services/Theme/Clientarea/SupportPages.php#L21-L59) 与 [知识库](../app/Services/Theme/Clientarea/SupportPages.php#L73-L111) 都把搜索、分类和全量列表转成旧参数，再经 [ViewModel](../app/Compat/Legacy/home/model/ViewModel.php#L38-L92) 进入 [nList()](../app/Services/Theme/ContentViewData.php#L40-L57)。只抽取参数组装，固定搜索优先、`page/html2/html3` 映射和缺省条数。公告未知别名返回 404，知识库会回落到 `cate`。保留两端模板字段，参考 [分类查询预算](../tests/Feature/ContentCategoriesSsrQueryBudgetTest.php#L70) 和 [视图模型兼容测试](../tests/Feature/ViewModelPresentationCompatibilityTest.php)。

## 工程工具和数据库升级

### D1　全栈验收共用同一份普通后台候选｜中改动，中风险

[账单](../scripts/test-billing-fullstack.cjs#L53-L62)、[目录](../scripts/test-catalog-fullstack.cjs#L40-L45)、[机器人](../scripts/test-bots-fullstack.cjs#L35-L45) 三条流程都单独构建一次后台，还通过 [npm test](../resources/admin/package.json#L15) 进入 [构建测试](../resources/admin/tests/build.test.cjs#L228-L230) 和 [发布测试](../resources/admin/tests/publish.test.cjs#L55-L86)，各自又构建一次。按完整成功路径，每条流程可从 3 次降至 2 次。

- 每轮由入口在新的空目录中构建，只在同一轮调用链内传递候选。机器人流程相应调整先后顺序。普通构建测试核对[清单](../resources/admin/tools/build.cjs#L409-L426)、基线版本、入口与资产哈希后只读复用。现有清单无法证明产物与当前源码一致。跨轮复用还需记录并校验构建输入摘要，本方案不跨轮共享。独立运行 `npm test` 仍自行构建。这样 [前端脚本](../resources/admin/tests/build.test.cjs#L460-L467) 和 [浏览器副本](../tests/E2E/support/application.cjs#L163-L167) 验证同一份候选内容。
- 发布测试会向文件追加损坏内容以检验拒绝发布，必须保持独立产物，避免共享写入或使用硬链接。核对独立与组合运行、每轮目录隔离、损坏拒绝、回滚、清理和并行隔离。此项影响专项验收，[日常 CI](../.github/workflows/quality.yml#L28-L41) 没有调用这三条全栈脚本。

### D2　用同一份步骤表生成验收台账并执行｜小改动，低风险

[账单脚本的阶段登记](../scripts/test-billing-fullstack.cjs#L29-L41) 与 [执行列表](../scripts/test-billing-fullstack.cjs#L75-L102) 分开维护。17 个浏览器步骤的差异可写成“最低阶段、脚本名、输出目录”三列。从同一个有序列表先初始化台账，再依序执行。保留前六个特殊步骤和可选项未运行原因。用模拟命令核对第一、二、三阶段分别登记 7、10、23 个必跑步骤，故意让中间一步失败，确认后续仍标为 `Not Run`，并执行清理。

### D3　全栈 PHPUnit 用显式文件清单，复用结果核对｜小到中改动，中风险

[默认发现目录](../phpunit.xml#L10-L13) 有 525 个 `*Test.php` 文件。[账单脚本](../scripts/test-billing-fullstack.cjs#L13-L19) 按阶段选择 4、6、15 个类，[目录脚本](../scripts/test-catalog-fullstack.cjs#L18-L22) 选择 14 个类，现用类名拼接 `--filter`。可沿用 [机器人脚本](../scripts/test-bots-fullstack.cjs#L44-L65) 的显式路径和 [回归脚本](../scripts/test-regression.sh#L39-L41) 的选集方式，减少无关文件发现，并共用 JUnit 结果检查。

保持每类实际执行数大于零、缺类失败、警告及跳过失败，保留机器人两批独立日志。修改前后应比较**实际测试 ID 集合**，防止原正则还命中其他类。525 是文件数量，不能解释成每次都执行了 525 个类。

### D4　七个索引定义共享，验收仍从数据库独立读回｜小改动，中风险

[升级清单](../app/Services/Database/RefactorUpgradeSchema.php#L14-L22) 已列出三个唯一约束和四个查询索引，供预检、[建索引](../app/Services/Database/RefactorUpgradeSchema.php#L116-L127) 和回退使用。[升级验收](../app/Services/Database/DatabaseUpgradeCheck.php#L118-L143) 又手写同一批列。可只共享这七项声明，验收独立读取真实索引元数据，测试仍独立写定预期，避免漏掉清单本身的错误。

唯一键要求列和顺序精确匹配，普通查询索引允许更长的前缀匹配。[credit 索引](../app/Services/Database/RefactorUpgradeSchema.php#L95-L100) 创建三列、验收前两列，保留特殊处理。用 [等效异名索引](../tests/Feature/DatabaseLookupConstraintsTest.php#L136-L150)、[升级重放](../tests/Feature/BusinessDatabaseUpgradeTest.php#L333-L353) 和 [重复键预检](../tests/Feature/BusinessDatabaseUpgradeTest.php#L465-L482) 验证。备份、维护模式和失败恢复保持独立。

## 待核实的旧入口和兼容逻辑

| 对象 | 静态证据 | 继续处理的条件 |
| --- | --- | --- |
| E1 旧上游同步链 | [半小时任务](../app/Compat/Legacy/admin/command/Cron.php#L80-L100) 调用不带 `1` 的方法。旧链包含 [公开转发](../app/Compat/Legacy/admin/command/Cron.php#L326-L330)、[旧任务](../app/Services/Cron/SupplierCatalogue.php#L15-L153)、[模型转发](../app/Models/Product.php#L243-L246)、[旧同步](../app/Services/Logic/UpstreamProductSync.php#L14-L316)，约 451 行 | 查外置任务、插件及动态方法调用。确认没有消费者后才整链退役。旧链币种和成本处理不同，不能直接重定向。[后台同名操作](../app/Services/Products/Admin/ProductSupplierSync.php#L10-L34) 走 `syncProduct()`，须保留 |
| E2 旧账单列表 | [InvoiceLists::index](../app/Services/Billing/Home/InvoiceLists.php#L37-L289) 有 253 行。查到 [控制器转发](../app/Http/Controllers/Home/UserInvoiceController.php#L12-L16)，当前 [get_invoices](../routes/home.php#L222-L224) 和 [主题账单页](../app/Services/Theme/Clientarea/BillingPages.php#L42) 使用 `getInvoices()` | 先核对外部扩展和动态内部调用。若仍使用，再核实信用额分支提前返回字符串的预期，按普通和升级两类批取明细。暂不为它另建查询架构 |
| E3 首页及验证码路由 | [早期首页](../routes/web.php#L6) 与 [后注册首页](../routes/home.php#L120) 都指向根路径。`GET verify` 同时出现在 [第 93 行](../routes/home.php#L93) 和 [第 497 行](../routes/home.php#L497)，控制器不同 | 先按 [注册次序](../bootstrap/app.php#L28-L54) 在隔离副本对比有无路由缓存时的 GET、HEAD、命中控制器、中间件、状态及响应。特别检查验证码返回业务 `400` 时的行为，[视图处理](../app/Http/Controllers/Home/ViewClientsController.php#L503-L512) 会渲染错误模板，[登录处理](../app/Http/Controllers/Home/LoginController.php#L288-L291) 直接返回验证结果。确认早期声明无独立用途再删除。保留后台与 OpenAPI 的注册优先级 |
| E4 短信变量替换 | [营销批量入口](../app/Http/Controllers/Admin/SendMessageBatchController.php#L399-L455) 调用私有方法，与 [Sms 公开方法](../app/Services/Logic/Sms.php#L384-L517) 高度相似。前者固定 `/admin`、识别 `system_ewb_url`，后者读配置、识别 `system_web_url` | 仓库内公开方法可见 [测试调用](../tests/Feature/NotificationHostCredentialTest.php#L231-L244)，先查扩展依赖。若都要保留，共享解析，路径和旧变量名由入口决定。用 Submail、阿里云、非默认后台路径及脱敏样本对照，修正拼写单独做 |
| E5 ThinkPHP 查询适配 | [ThinkQueryBuilder](../app/Support/ThinkQueryBuilder.php#L571-L589) 有 37 处 `queryContext()` 调用，每次构造 14 个闭包。普通双参数等值 `where` 经 [applyWhere](../app/Support/ThinkQuery/Conditions.php#L55-L57) 和 [wrapCol](../app/Support/ThinkQuery/Conditions.php#L159) 会多次回到原对象 | 先测构造与生成 SQL 的实际成本。若有明显收益，只把 [wrapCol](../app/Support/ThinkQuery/QueryStructure.php#L96-L101) 和 `stripPrefix` 这类不依赖上下文的方法直接调用，保留受保护入口。禁止把绑定原对象的上下文直接共享给克隆，参照 [覆盖与浅克隆测试](../tests/Feature/ThinkQueryResponsibilityCompatibilityTest.php#L32-L102) |

E1、E2 的体量值得优先查清使用者。仓库内未找到额外显式调用，仍不足以证明线上没有外部消费者。若确认仍在用，保留可调用入口并比较输出，再决定下沉哪些共同逻辑。

## 结构调整的试点与限制

### 先验证普通订单通知

**阶段 3 仅试点非零金额订单中发给客户的“新订单通知”邮件。** [下单完成逻辑](../app/Services/Cart/CheckoutCompletion.php#L17-L65) 已在事务提交后处理通知，跳过免费周期。`shd_allow_email_send_queue` 决定邮件走 [Laravel 任务或 HTTP 自请求](../app/Services/Cart/CheckoutCompletion.php#L130-L146)。该开关同时控制管理员邮件。仅在隔离副本按消息类型对照，保持线上全局配置不变。

1. **先对照现有两条路径。** 从相同数据分别触发前台与 OpenAPI 下单，模拟外发。按主机、账单、收件对象和模板逐条比较，核对客户、管理员及指定接收人的消息。现有[下单用例](../tests/Feature/CartFulfillmentCases.php#L38-L86)在单台主机、一个指定管理员的场景期望三封邮件入队。每条应发消息只走一条路径，不能把整单压缩为一封邮件。
2. **核对失败与切回。** [SendMailJob](../app/Jobs/SendMailJob.php#L23-L65) 的普通 `handle()` 没有使用 `deliver()` 的布尔返回值。分别模拟入队失败、服务商明确拒绝、成功后确认超时和重复消费，记录哪些情形会触发重试。已确认的消息不重发，结果未知时先核对再决定是否补发。切回前先确认在途任务的归属，避免两条路径同时发送。
3. **记录试点结果。** 核对事务回滚不发送、应发消息逐条一致、失败可定位、切回无重复。扩大范围另行评估。短信另有[退订和号码格式差异](../app/Services/Cart/CheckoutCompletion.php#L67-L106)。逐个清点调用方、待处理任务和回退路径后，再决定[七个异步入口](../routes/admin.php#L101-L107)中哪些可以退役。

### 付款派发和开通分别判断完成

| 环节 | 当前实现 | 调整时保留的条件 |
| --- | --- | --- |
| 付款登记与发布 | [网关记账](../app/Http/Controllers/Home/OrderController.php#L132-L147) 在事务内登记派发，[提交后回调](../app/Http/Controllers/Home/OrderController.php#L154-L163)调用[发布逻辑](../app/Services/Billing/Core/PaidInvoicePublication.php#L19-L40) 按配置在当前进程执行或进入 `billing` 队列。[Think Queue 适配器](../app/Compat/Think/Queue.php#L9-L26) 已接入 Laravel | [派发记录](../app/Services/Logic/PaidInvoiceDispatches.php#L55-L108) 可恢复未成功入队的任务。保留 `InvoicePaidJob` 的消费令牌与过期消息处理 |
| 逐项付款履约 | [有执行记录的动作](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L410-L438) 根据开关在当前流程执行或交由 HTTP 接收端处理。HTTP 返回后立即[逐项查完成记录](../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L282-L315) | 只改成异步入队会让未消费的任务被判未完成。迁移前先定义待处理、执行中、已完成、失败和结果未知的转换及恢复方式 |
| 下单后开通 | [开通入口](../app/Services/Cart/CheckoutCompletion.php#L108-L128) 分队列与 HTTP 两条路径。[旧任务](../app/Compat/Legacy/queue/job/AutoCreate.php#L20-L32) 有订单 ID 时调用 `createForCheckout()`，[AutoCreateJob](../app/Jobs/AutoCreateJob.php#L19-L32) 直接调用 `createFinal()` | 两者不能直接互换。保留锁内的[订单、实例与执行状态复核](../app/Services/Logic/CheckoutHostCreation.php#L130-L180)，并验证[退款后拒绝迟到的开通请求](../tests/Feature/PaidInvoiceEffectRefundTest.php#L76-L115) |

**批次去重。** Laravel 13 队列文档的 *Unique Jobs* 一节明确排除了批次内的任务。[锁定版本](../composer.lock#L1264-L1265) `v13.46.0` 的 `Illuminate/Bus/Batch.php` 第 185–193 行使用批量入队。采用 `Bus::batch()` 时不能依赖 `ShouldBeUnique` 为批内任务去重。保留按账单与付款时间做的[派发去重](../app/Services/Logic/PaidInvoiceDispatches.php#L15-L42)和按派发、明细、动作保存的[逐项执行记录](../app/Services/Logic/PaidInvoiceEffects.php#L18-L59)。

### 旧邮件模板保留逐次替换

[旧渲染器](../app/Services/Notifications/Email/LegacyContentRenderer.php#L13-L39) 按原始占位符顺序循环执行 `preg_replace`。[现有测试](../tests/Feature/EmailLegacyTemplateRenderingTest.php#L103-L129) 约束三种行为，直接改成一次 `strtr` 无法保持全部结果。

- 姓名含 `{USER_COMPANY}` 时，姓名和公司占位符的先后顺序决定新插入的占位符是否继续展开。
- 替换值中的 `$1`、`\1` 按正则反向引用处理。改为纯文本替换会改变最终内容。
- 两个 `{CODE}` 展示同一个验证码，但随机函数仍执行两次。下一次取值必须落在原随机序列的第三项。

可单独删除[第 193 行的重复分支](../app/Services/Notifications/Email/LegacyContentRenderer.php#L160-L195)，保留第 160 行先匹配的 `PRODUCT_BINLLY_CYCLE` 及其周期名称转换。通知复用先从外层调度和上下文传递开始。

### 后台构建先试一个页面

阶段 4 评估 Vite 时，可选一个依赖少、可独立回退的后台页面，在隔离目录验证显式模块导入。对照现有构建检查路由加载、分包、资源路径、样式、语言和交互。将对应的模块编号模拟换成普通模块测试，仍保留页面挂载与浏览器验收。按[现有发布和回滚流程](../resources/admin/README.md#L66-L91)验证资源指纹、旧页面继续加载和失败恢复。根据对照结果评估是否扩大范围。Vue 主版本升级不在本次排期内。

### 查询桥及其他边界按模块处理

- **查询桥 E5**　阶段 4 先选一个只读模块，评估改用原生查询的成本和收益。用相同数据核对生成的 SQL、绑定、排序、空值、[数组与集合形态及属性回调](../app/Support/ThinkQueryBuilder.php#L362-L416)。已迁移模块可检查 `ThinkDbBridge` 是否重新引入，纯搬移、兼容入口单独核对。按新增行一律拦截会误报等价搬移。
- **菜单和旧表**　[菜单读取](../app/Services/Logic/MenuNavigation.php#L14-L43) 涉及多语言、功能开关、父节点可见性和排序。[菜单选择](../app/Services/Logic/MenuNavigation.php#L63-L103) 分开处理定义、启用关系和导航元数据。迁移时保留未启用的菜单模板，验证切换前后的结果。旧表即使没有静态引用，也先核对扩展、部署脚本和外部消费者，再决定是否改名或删除。
- **主机驱动和插件**　沿用 [HostDriverDispatcher](../app/Services/Logic/HostDriverDispatcher.php#L20-L73) 现有注册和能力检查。区分本地驱动管理与远端供应商协议，保留[插件加载时的 ionCube 检查](../app/Providers/ZjmfServiceProvider.php#L35-L56)。
- **登录与限流**　[后台](../app/Services/Security/AdminLoginLimiter.php#L5-L9)和[客户端](../app/Services/Security/ClientLoginLimiter.php#L5-L9)已共用 [LoginAttemptLimiter](../app/Services/Security/LoginAttemptLimiter.php#L10)，分别维护策略名和缓存前缀。保留两端的计数隔离。令牌、会话及身份校验方式的切换需另外评估兼容性。

## 应保留的复杂性

| 不宜合并的边界 | 删除后会丢失什么 | 应保留的验证 |
| --- | --- | --- |
| 付款登记、发布、逐项履约 | [锁内付款](../app/Services/Logic/InvoiceBalance.php#L57-L96) 和 [提交后发布](../app/Services/Billing/Core/PaidInvoicePublication.php#L19-L45) 之间可能中断。[派发记录](../app/Services/Logic/PaidInvoiceDispatches.php#L15-L42) 按账单与付款时间归并，[消费令牌](../app/Jobs/InvoicePaidJob.php#L44-L75) 识别过期消息，[逐项进度](../app/Services/Logic/PaidInvoiceEffects.php#L18-L54) 区分已完成、失败和远端结果未知。一个完成标志无法表达这些恢复条件 | [入队失败仍可恢复](../tests/Feature/InvoiceBalanceWorkflowTest.php#L164-L192)、[重试不重复履约](../tests/Feature/PaidInvoiceFulfillmentTest.php#L232-L312)、[退款后阻止迟到开通](../tests/Feature/PaidInvoiceEffectRefundTest.php#L76-L106) |
| 实例绑定与当前商品 | [实例快照和旧实例回退](../app/Services/Logic/HostUpstreamBinding.php#L72-L95) 保护存量主机。某些[资源池插件](../app/Services/Logic/HostUpstreamBinding.php#L136-L161) 只接受本地商品 ID。统一读取当前商品可能把旧主机操作发给新供应商 | [商品换绑后原主机仍使用原供应商](../tests/Feature/HostUpstreamDispatchTest.php#L127-L162) |
| 路由授权与服务归属 | 同一客户下的联系人可能共用客户 ID。[路由能力](../routes/openapi.php#L60-L84) 和 [服务对可信请求及主机范围的检查](../app/Services/Logic/OpenApiBatchRenewalPreview.php#L11-L48) 各自解决不同问题。共用业务实现后仍需保留两层 | [联系人与主机权限](../tests/Feature/ContactPrivilegeAndHostPermissionTest.php)、[购物车和站内信权限](../tests/Feature/OpenApiCartAndMessagePermissionsTest.php) |
| 主题作用域和邮件渲染顺序 | [BladeRenderer](../app/Services/Theme/BladeRenderer.php#L49-L98) 在 `finally` 恢复三个命名空间，避免一次渲染影响下一次。[旧邮件模板](#旧邮件模板保留逐次替换) 依赖替换顺序、反向引用和随机数消耗次数 | [主题继承](../tests/Feature/BladeMultiThemeTest.php)、[变量顺序和重复验证码](../tests/Feature/EmailLegacyTemplateRenderingTest.php#L104-L132) |

## 实施与验证清单

按可独立回滚的目标提交。A3 的轻量读取与回调复用分别在阶段 1、阶段 2 实施。先固定一组能区分新旧行为的样本，再改实现，最后删除已经没有调用者的副本。交易类改动同时比对接口结果和数据库、任务副作用。供应商调用、邮件、短信和开关机使用模拟依赖。涉及数据库时按 [开发与验证](../README.md#开发与验证) 选择专用实例。

[日常 CI](../.github/workflows/quality.yml#L39-L41) 的 PHP 回归环节按 [两组显式名单](../scripts/test-regression.sh#L9-L41) 运行。下表共 **15 个重点测试类**，均未直接列入这两组名单。其他测试仍可能覆盖部分行为。表中 12 个内存 SQLite 候选和 3 个隔离 MySQL 5.7 专用类供实施时选择，已有用例不能替代各节要求补充的场景。按[数据库验证约定](../README.md#L46-L60)，数据库改动默认用隔离 MySQL 验收。左列用于复现现有用例，不能据此判断行锁或并发行为。

| 目标 | 内存 SQLite 候选 | 隔离 MySQL 5.7 专用类或待补样本 |
| --- | --- | --- |
| A1 | [`RoundNineRenewalDefaultsTest`](../tests/Feature/RoundNineRenewalDefaultsTest.php)、[`OpenApiBatchRenewPreviewTest`](../tests/Feature/OpenApiBatchRenewPreviewTest.php)、[`ContactPrivilegeAndHostPermissionTest`](../tests/Feature/ContactPrivilegeAndHostPermissionTest.php) | 补同一初态下的单台与批量换单对照 |
| A2 | [`CartDelegationOverridesTest`](../tests/Feature/CartDelegationOverridesTest.php) | [`SeniorConfigurationBatchQueryTest`](../tests/Feature/SeniorConfigurationBatchQueryTest.php)，并补四处购物车分支 |
| A3 | [`AdminHostClientPaginationTest`](../tests/Feature/AdminHostClientPaginationTest.php)、[`GatewayDirectoryCompatibilityTest`](../tests/Feature/GatewayDirectoryCompatibilityTest.php) | [`CreditStatementQueryBudgetTest`](../tests/Feature/CreditStatementQueryBudgetTest.php) |
| A4 | [`AdminViewNullCollectionTest`](../tests/Feature/AdminViewNullCollectionTest.php)、[`AdminClientViewDefaultsTest`](../tests/Feature/AdminClientViewDefaultsTest.php) | 涉及真实列表查询时追加数据库对照 |
| A5 | [`UpgradeQuoteCompatibilityTest`](../tests/Feature/UpgradeQuoteCompatibilityTest.php)，复用 A2 的回调测试 | [`OpenApiProductCatalogDefaultsTest`](../tests/Feature/OpenApiProductCatalogDefaultsTest.php) |
| B1 优惠码编辑 | [`AdminSaveMissingFieldCompatibilityTest`](../tests/Feature/AdminSaveMissingFieldCompatibilityTest.php) | 补适用商品与前置商品不同、缺键及显式空值的对照 |
| B3 配置升降级 | [`RoundNineUpgradeCertificationTest`](../tests/Feature/RoundNineUpgradeCertificationTest.php) | 补有效报价移除、币种回退与写单失败回滚 |
| 旧邮件渲染 | [`EmailLegacyTemplateRenderingTest`](../tests/Feature/EmailLegacyTemplateRenderingTest.php) | 仅验证渲染时使用左列样本，发送试点另模拟外发 |

按驱动分组运行。先记录改前、改后的实际执行数、跳过数、失败原因和耗时，确认断言确实执行，再按稳定性和成本决定哪些类加入日常 CI。SQLite 专用断言与 MySQL 专用夹具不能混跑。

已有长方法缩短或删除后，按 [体积脚本](../scripts/check-app-file-size.php#L138-L167) 收紧对应基线并重新运行普通检查。不要通过提高基线上限、合并权限或删掉失败恢复来换取更短的代码。

## 重复方法索引

14 组相同方法体中，A1 的 `renewPage`、`renew`、`renewAuto`、`renewBatch` 占 4 组 8 个方法，A4 的 `display` 占 1 组 7 个方法，C6 的日志和菜单占 2 组 6 个方法。A1 的 `renewBatchPage` 很短，A4 的客户页另有额外字段，均未计入。下表列出其余 7 组 16 个方法，供维护相应模块时查阅，不另计入上述 30 项。

| 对照位置 | 方法数 | 合并前要区分的行为 |
| --- | ---: | --- |
| `getTree` [规则管理](../app/Http/Controllers/Admin/RuleManageController.php#L87-L102)、[中间规则](../app/Http/Controllers/Admin/RuleMiddleController.php#L103-L118)、[原因](../app/Http/Controllers/Admin/LinkCauseController.php#L228-L243)、[知识库](../app/Http/Controllers/Admin/LinkKnowledgeController.php#L264-L279) | 4 | 知识库类中未找到对该私有方法的直接调用，先核实能否移除。其余三处将找不到父级的节点提升到根部。[导航树](../app/Services/Admin/AdminNavigationTree.php#L170-L185) 额外处理自己指向自己的节点，不能直接互换 |
| `changeTwoArr` [规则管理](../app/Http/Controllers/Admin/RuleManageController.php#L65-L86)、[中间规则](../app/Http/Controllers/Admin/RuleMiddleController.php#L81-L102) | 2 | 各自使用类静态序号。共用遍历时由调用方传递计数，防止两类规则互相影响。保留父级 ID 的回填、移除 `cn_name` 和先父后子的顺序 |
| `listToTree` [角色接口](../app/Http/Controllers/Admin/RbacController.php#L283-L305)、[角色页面](../app/Http/Controllers/Admin/RbacPageController.php#L280-L302) | 2 | 可在 [PermissionTree](../app/Support/PermissionTree.php#L8-L39) 的展示分组前共用组树方法。只有匹配指定根 ID 的节点才进入顶层，孤立节点处理不同于上面的 `getTree` |
| `getHeader` [前台](../app/Http/Controllers/Home/IndexController.php#L87-L110)、[设置读取](../app/Services/Settings/GeneralSettingsReader.php#L22-L45) | 2 | 只查询 `header` 和 `footer`，可直接初始化两个空值，再解码已读到的内容。无需判断 `per_page_limit`，也无需为前台构造后台设置上下文 |
| `getConfInfo` [客户认证](../app/Services/Clients/Home/CertificationApplications.php#L297-L308)、[OpenAPI](../app/Http/Controllers/OpenApi/UserController.php#L373-L384) | 2 | 共用配置转换，保留企业认证关闭时回落到个人上传设置的行为。保留两端可覆写的受保护方法 |
| `zjmf_authorize` [前台视图](../app/Http/Controllers/Home/ViewBaseController.php#L273-L292)、[OpenAPI](../app/Http/Controllers/OpenApi/UserController.php#L385-L404) | 2 | 仅记录重复。保留公开方法、原有授权流程及返回类型，区分无配置的 `false` 与[无效配置的整数 `0`](../tests/Feature/OptionalHelperDefaultsTest.php#L87-L95) |
| 关键词保存 [原因](../app/Http/Controllers/Admin/LinkCauseController.php#L187-L197)、[知识库](../app/Http/Controllers/Admin/LinkKnowledgeController.php#L217-L227) | 2 | 可共用按 `relid` 和 `belong` 替换关键词的写入。空串拆分后仍会产生一项，去空值、去重或改变事务范围都要另行评估 |

## 复核口径与限制

- **原评估已执行**　在固定提交的隔离副本中用 PHP 8.4 运行 `"$APP_PHP" scripts/check-app-file-size.php --all-methods`，体积检查通过。另用 PHP 语法解析器遍历 `app/`，对照源码、路由、模板、测试断言、工程脚本和 Git 历史。前端、脚本和上游的专项核对覆盖所列路径，未逐行人工检查所有依赖或生成物。
- **重复与分支**　方法统计只含有语句的类方法。从首条语句到末条语句，忽略空白和注释，保留变量名、常量及字符串，对完整词法序列分组。分支标记统计 `if`、`elseif`、`for`、`foreach`、`while`、`do`、`catch`、`case`、三目和 `match` 分支，包含方法内闭包，不计 `??`。用于选取复核样本，不代表标准圈复杂度。
- **近期变更**　用 `git log --no-merges -n 150 --no-renames --format='%H %as' --name-only 35a6a40c` 统计每个文件出现的提交数，窗口两端为 `a0d79f7e`（2026-12-22）和 `35a6a40c`（2027-01-01）。只反映文件修改频率，不能据此判断方法调用频率或线上流量。
- **异步方法**　按语法树从方法声明到结束行，7 个公开 `async*` 方法合计 **367 个物理行**，不计私有方法 `asyncPayload()`。整个[后台 PublicController](../app/Http/Controllers/Admin/PublicController.php) 为 579 个物理行。因此不采用 677 个有效代码行的估算。
- **查询与请求**　按字面量统计，`app/` 中 `ThinkDbBridge::name(` 有 3,530 处，其中 `app/Services/` 有 1,966 处。服务层的 `request()` 有 373 处文本匹配，语法树识别的无参数同名函数调用为 351 处。以上均为静态位置数，不能换算为每次请求的执行次数。
- **后台测试**　`resources/admin/tests/` 中共有 120 个 `.cjs` 文件，[默认测试命令](../resources/admin/package.json#L15) 匹配 100 个 `*.test.cjs` 文件，其中 82 个使用 `vm.runInNewContext` 或 `vm.Script`。这三个数字均按文件计数。
- **估算限制**　后端净减 2.7 万至 4.2 万行、前端维护范围减少约 6 万行及各阶段工期，均缺少同口径的试点前后数据，不作为交付承诺。优先比较同一规则的维护位置、同一请求的查询次数、故障恢复结果和回退成本。
- **尚未执行**　未启动应用或访问业务数据库，未运行 PHPUnit、前端构建、浏览器验收、业务定时任务或真实供应商操作。查询次数和构建次数是按调用路径推算的局部变化，净删行数、耗时、兼容性与回滚结果需在实施后验证。
