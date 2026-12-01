# 服务详情：旧 QRuser 与统一 Vue SPA 差距审计

审计日期：2026-12-01。源码基线：`18475b2`，已发布前端的 `release.json.revision` 为 `d997da6088ce80ae7a9eeecabff4de89fae75132`。本轮仅记录审计结果，不修改业务实现或重新发布前端。

结论：旧版按产品类型、模块发布的能力、服务状态和业务开关组织页面；当前 SPA 把大部分产品统一成了两列信息卡和一组通用入口。恢复产品专属信息层级与能力描述，应先于增加动画。后端已有较完整的操作与所有权校验，可以复用；页面入口及读取契约还未完成对齐。

## 1. 审计方法与证据边界

- 对照 QRuser 的 `servicedetail.tpl`、产品子模板、已交付 Blade、共享 JavaScript，以及 Home/OpenApi/Client 服务链。
- 在 Chromium 中加载当前站点已发布的 `/client/` 静态产物，拦截全部 `/v1/client/**`，使用仓库浏览器夹具及针对性的延迟/乱序响应。拦截器拒绝非 GET 请求，没有操作真实主机、供应商面板或生产订单。
- 共检查 13 个场景：9 类产品、云面板双入口、慢详情/慢模块、重复刷新乱序、390px 暂停服务；其余场景为 1440px。浏览器未出现 JS 异常，但复现了下述 UI 和请求生命周期问题。
- 旧版动画与请求顺序根据实际源码核对；没有对真实旧模块、全部产品或上游设备作端到端操作验收，也没有作新旧像素一致性声明。
- 本地证据：`output/playwright/service-detail-audit-20261201/audit.json` 及同目录截图；复现脚本 `/tmp/zjmf-service-detail-audit.mjs`。这些本地调试产物不纳入提交。

## 2. 产品与控制面板矩阵

旧入口见 [servicedetail.tpl](../../public/themes/clientarea/QRuser/servicedetail.tpl#L106)，共 9 类产品分支；其中 hostingaccount、cdn 显式包含 general，并非各有一套独立实现。`dcim` 还需要按 BMS 与普通物理机区分模块能力。

| 产品 | 旧版布局 / 面板来源 | 当前 SPA 差距 | 对齐依据 |
|---|---|---|---|
| `hostingaccount` | `hosting` → `general`；产品摘要、订购表和模块发布的区域 | 使用统一连接卡；未按模块区域组织首屏 | `module_button`、`module_client_area`、业务开关 |
| `server` | `dedicated`；服务器摘要、控制/控制台、配置与资源区域 | 与普通服务使用相同两列卡，模块能力要额外点开 | 实际 driver capability，不能仅凭 `server` 显示所有 DCIM 操作 |
| `cloud` | `cloud`；电源/OS/IP 摘要、图表和模块区域 | 图表和扩展面板改为离开详情的独立页面 | 模块发布的按钮、图表定义、扩展区域 |
| `dcimcloud` | `zjmfcloud`；云资源摘要、图表、快照/备份、安全组、设置及有条件的 NAT | NAT 摘要仅按 type 显示；已适配的云功能还出现第二个只读预览入口 | `DcimCloud::moduleClientArea()`、原生 `CloudPanel` 的 sections/actions |
| `dcim` 普通物理机 | `zjmfdcim`；控制/控制台依 `dcim.auth`，流量图还依交换机/端口与授权 | 缺专属摘要；入口无法区分实际硬件授权与普通云能力 | `config_option1 != bms`、Active、每项 auth；图表还需对应资源存在 |
| `dcim` BMS | 业务服务单独发布 BMS 按钮与快照/备份区域；不能按普通物理机 auth 处理 | 详情不返回 BMS 标识；已有云 JSON 面板仅接收 `dcimcloud`，BMS 区域只能落入只读预览 | `ClientHostModuleDetails::activeLocal()`、`Dcim::moduleClientArea()` |
| `software` | `software`；授权域名/目录、重置授权、文件下载、交易与日志 | 只展示通用 IP/用户/密码卡；授权主信息未投影 | `module_client_main_area` 和已支持的授权操作 |
| `cdn` | `cdn` → `general`，使用模块声明的区域 | 无能力也展示服务器控制/增值入口 | 实际模块声明，不推测 CDN 固有操作 |
| `other` | `general`；3/12 产品摘要 + 9/12 订购表，底部模块页签 | 统一两列卡、所有配置全部展开、个人分类编辑占一个大卡片 | 模块与业务描述；无能力时不输出空控制入口 |
| `ssl` | `ssl`；证书状态、域名、CSR/DCV、签发、到期与下载 | 首屏仍显示服务器连接信息；通用控制面板和流量包/重装次数仍在，仅追加 SSL 管理链接 | 证书订单状态与 `SslPanel` 原生接口 |

云产品也不能按 `type` 一次性开放五个云页签：

- [DcimCloud.php](../../app/Services/Logic/DcimCloud.php#L206)：无 `dcimid` 不发布区域；快照/备份数量配置决定是否提供 snapshot；NAT 还需 host/lightHost（或原有空类型）及对应 limit 配置。
- [CloudPanel.php](../../app/Services/Client/CloudPanel.php#L25) 已执行这些条件并返回 `sections`、`actions`；前端可以复用，不能绕过。
- [Dcim.php](../../app/Services/Logic/Dcim.php#L2791)：BMS 区域与普通物理机是不同路径；当前 BMS 的专属可写 JSON 接口仍是适配缺口，不能把 `dcim` 简单改名后送入云接口。

## 3. 按优先级排列的差距

### P1：不属于产品的入口被展示

[ServiceDetailPage.vue](../../resources/client/src/pages/services/ServiceDetailPage.vue#L315) 的续费、升降级、申请取消只看 `orders` 权限；控制面板、日志、下载、流量包/重装次数是固定导航。NAT 摘要仅判断 `type === dcimcloud`。

浏览器中，9 类产品在模块能力为空时仍有相同五项导航和三项业务按钮。SSL 额外多一项证书管理，点击通用控制面板后显示“请求未完成，请稍后再试”。这与 [OpenApi HostController](../../app/Http/Controllers/OpenApi/HostController.php#L1049) 明确拒绝 SSL 服务器模块的契约一致，属于前端错误入口。

旧版条件更细：

- [general.tpl](../../public/themes/clientarea/QRuser/servicedetail/general.tpl#L88)：续费与周期、状态有关；取消还需 `cancel_control`。云、物理机也有对应判断。
- [general.tpl](../../public/themes/clientarea/QRuser/servicedetail/general.tpl#L193)：配置项存在才显示配置页签；升级需 `allow_upgrade_config/product`；下载需实际 `download_data`。
- [zjmfdcim.tpl](../../public/themes/clientarea/QRuser/servicedetail/zjmfdcim.tpl#L340)：控制操作需 Active，且各项 `dcim.auth` 等于 `on`。
- [Home HostController](../../app/Http/Controllers/Home/HostController.php#L1340)：升级、转移、续费、当期支付有各自状态/周期/付费方式条件。
- [ServiceDetailPage.vue](../../resources/client/src/pages/services/ServiceDetailPage.vue#L387) 的自动续费开关目前也仅判断管理权限，没有旧模板对免费、一次性、试用及账单状态的区分。

应将“业务不支持而隐藏”和“支持但暂时不能执行而禁用/提示原因”分开；最终写操作继续由后端鉴权。这里的误显示不能直接等同于已存在越权漏洞。

### P1：详情读取契约不足，前端不能准确决定面板

[ClientHostDetails::OPENAPI_HOST](../../app/Services/Logic/ClientHostDetails.php#L108) 返回产品 `type`，还返回 `config_options_upgrade` 等部分数据，但没有 BMS 区分、取消控制、完整升级资格、系统动作和流量显示描述。前端不能用名称、分组或本地猜测补齐。

[Home HostController::getHeader](../../app/Http/Controllers/Home/HostController.php#L1185) 已有许多成熟判断，适合抽取或复用其规则。不要直接在 SPA 首屏完整调用重型 `getHeader()`：它还计算升级页面、加载模块/上游、NAT 等，会抵消分区加载的目标。

建议由一个服务生成面向 SPA 的轻量显示描述：面板种类、可见区域、动作资格、必要摘要与明确的不可用原因。对 driver 慢请求保留异步区域；在能力未知期间显示该区域的 loading，不预先宣称支持，也不显示未开放。上下游归属与面板种类仍以既有 `HostUpstreamBinding` 快照为准。

### P1：产品主面板和自定义动作的语义在投影时丢失

[ClientHostModuleDetails.php](../../app/Services/Logic/ClientHostModuleDetails.php#L58) 生成 `module_client_main_area`，但 [moduleCapabilities()](../../app/Http/Controllers/OpenApi/HostController.php#L1124) 只输出按钮、扩展区域、图表和状态。旧软件页直接使用主区域的授权域名/目录（[software.tpl](../../public/themes/clientarea/QRuser/servicedetail/software.tpl#L95)）；当前详情无法展示。

此外，[Provision::clientButtonOutput()](../../app/Services/Logic/Provision.php#L341) 的自定义动作按钮和 `module_client_area` 区域都被转换成 `type=custom`。前端将所有 custom 当只读区域链接（详情 529 行），固定动作白名单之外的自定义按钮不会按旧动作语义执行。需要在描述中明确区分动作、区域和图表；这是源代码可确认的语义缺口，未对真实第三方动作执行验证。

已支持能力应使用原生 JSON/Vue 适配；未知模块保留现有隔离边界。不能为恢复效果而执行任意供应商 HTML/JS，或放开 iframe 同源与脚本权限。

### P1：控制面板没有 loading，重复刷新存在乱序覆盖

[modules()](../../resources/client/src/pages/services/ServiceDetailPage.vue#L153) 点击后切到 module，再请求能力，没有 `moduleLoading`、请求序号、取消或防重复请求；只有 host ID 检查。

浏览器复现：

1. `/module` 延迟 1000ms，点击 100ms 后已经显示“当前服务未开放控制操作”，局部 loading 数量为 0；响应返回后才出现开机按钮。
2. 第一请求延迟 1000ms 返回开机能力，第二请求 80ms 返回空能力。第二请求先正确显示空态，第一请求稍后把已过时的开机按钮重新显示出来。
3. 面板容器计算样式为 `animation-name: none`、`transition-duration: 0s`。

电源状态读取也仅检查 host ID；页面卸载未统一作废这些独立请求。应采用仓库 `CloudPanelPage` 已使用的 AbortController + epoch 模式，保证同一主机也是最后一次请求生效。刷新期间如何处理旧按钮，应有明确的禁用/不可执行状态。

### P2：云功能重复入口，专属页签变成独立跳转

[cloudSections](../../resources/client/src/pages/services/ServiceDetailPage.vue#L114) 已给五种已适配区域提供原生入口，529 行又给所有 custom 输出只读预览。浏览器实际同时显示“快照 / 安全组”和“快照 · 只读预览 / 安全组 · 只读预览”。

已适配区域只保留一个原生入口。图表、云管理、日志、下载、SSL 当前分别在独立路由，返回详情会重新读取并回到基本信息；原先页内摘要和上下文不再保留。服务账务已有 [ServiceLifecyclePage](../../resources/client/src/pages/services/ServiceLifecyclePage.vue#L76) 和路由，但详情本身没有交易记录入口。

建议保留单一服务详情外壳与服务摘要，将既有页面逻辑拆成可复用区域，页签写入 query/hash 支持刷新与返回，不再另维护第二套相同业务实现。

### P2：首屏信息层级与字段展示不匹配

当前页面是等宽“连接信息 / 订购信息 / 产品配置 / 个人分类”卡片，配置全部展开。旧版通用页是产品摘要 + 订购表；云/物理机是电源、产品、OS、资源/IP 的横向摘要；软件与证书突出的是授权与证书状态。

旧云/物理机配置只先展示前四项，点击查看更多展开；新页面将分类的创建、重命名、删除等管理操作放进详情主区域，挤占产品操作的位置。应保留分类能力，但按原有服务信息优先级组织。

字段显示也需对齐：[general.tpl](../../public/themes/clientarea/QRuser/servicedetail/general.tpl#L247) 检查自定义字段 `showdetail`；[ClientHostDetails::customFields()](../../app/Services/Logic/ClientHostDetails.php#L198) 读取非 adminonly 字段后，OpenApi 只投影 id/name/value，新详情全部显示，无法恢复这个可见性条件。

### P2：刷新会拆卸整页，操作后状态反馈断开

[useResource](../../resources/client/src/composables/useResource.ts#L19) 每次刷新都清空 data；[PageState](../../resources/client/src/components/PageState.vue#L11) 用 spinner 替换整个内容。备注保存和自动续费后 reload，会拆卸摘要、配置、分类，再触发分类请求。慢详情场景中，页面内容区仅有 spinner，信息卡数量为 0。

当前控制操作成功后只显示“操作已提交”，详情没有触发电源状态的后续更新。旧 [refreashPowerStatusCycle](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L906) 在相关操作后每 3 秒查状态，最多两分钟，并有过程图标。SPA 已有独立重装进度页的轮询，但未融入当前控制面板上下文。

电源状态文案也未对齐：旧版区分 process、waiting、suspend、wait_reboot 及迁移中等状态；新详情 `powerLabel` 只翻译 on/off/unknown，其余值直接输出原字符串。过程图标与状态文案需要一起恢复。

建议保持已加载摘要，局部更新备注/续费；电源动作按实际驱动状态短时更新，稳定、离页或错误时停止。不能把旧全页 reload 或永久轮询直接照搬进 SPA。

## 4. 旧版“流畅感”的实际组成

| 行为 | 旧实现证据 | 准确含义与恢复方向 |
|---|---|---|
| 先出现基础布局和占位 | `servicedetail` 各类型模板；`zjmfcloud.tpl:239` 起的摘要与电源加载图标 | 基础信息服务端渲染后，慢数据分区补充；SPA 应稳定保留摘要和区域占位 |
| 图表局部加载动画 | `includes/chart.tpl:494` 的 showLoading；523 行 hideLoading | 加载期间图表容器保留，不用整个页面的 spinner 替换 |
| 图表在 DOM 就绪后读取 | `includes/chart.tpl:53` 的 ready + setTimeout(0) | 这段实际会请求各图表，并非用户点击才全部懒加载；0ms 是让出事件循环，不能解释为业务延迟 |
| 点击部分页签才读取 | `software.tpl:203`、241 行交易/日志点击处理 | 这是明确的按需读取，可转为页签首次激活请求并保留结果 |
| 配置展开/收起 | `zjmfdcim.tpl:1237`，四项之后 toggle(500)；云模板也有对应展开逻辑 | 保留信息折叠和高度变化反馈，避免一次堆满所有字段 |
| 全站可选入场遮罩 | `header.tpl:55` 的 CustomDepot.Loading；`assets/js/app.js:96` | window.load 后 status fadeOut，preloader 延迟 350ms 淡出；这是可选站点效果，不是模块数据都等待它加载 |
| 操作后过程反馈 | `assets/js/servicedetail.js:906`、1250 | 开关机等返回后状态图标/短时轮询，不应只停留在“已提交” |

旧 general/cloud/zjmfcloud 的部分日志、财务和自定义区域首屏即发 AJAX。应还原它们的分区呈现和反馈，避免复刻隐藏页签也并发加载全部数据的旧开销。

建议 SPA 时序：进入路由立即显示外壳与占位 → 基础详情/轻量显示描述返回 → 展示正确产品摘要和可用导航 → 当前激活区域请求数据，局部 loading 后渐入 → 其他区域首次激活才加载 → 返回时保留必要上下文，敏感/可变状态按需刷新。动画时长由现有 token 管理，并保留 `prefers-reduced-motion` 支持。

## 5. 验证结果与后续验收

本轮运行原有相关测试：

| 验证 | 结果 | 范围 |
|---|---|---|
| Vue 专项 7 文件 | 56 passed | capabilities、add-ons、cloud、console、lifecycle、order navigation、SSL |
| Laravel 专项 5 类 | 49 passed，986 assertions | OpenApiHostModuleProjection、ClientCloudPanel、ClientHostAddOns、ClientSpaSsl、ProductDetailTemplateCompatibility |
| 当前产物浏览器探查 | 13 场景，0 JS 异常，明确复现上述差距 | 所有 API 为隔离夹具，含慢响应和乱序；不代表真实设备验收 |

PHP 使用 `www`，临时 PHPRC 关闭 CLI OPcache/JIT，memory_limit=512M。日志为 `/tmp/zjmf-service-detail-audit-{frontend,php}.log`。本轮未改业务代码，未重跑全量套件。

原有测试能够证明部分操作与安全边界，却没有覆盖完整的“产品只看自己的功能”矩阵：浏览器统一夹具主要是 dcimcloud；部分 ServiceDetail 单测甚至没有 type。以上 56/49 项通过与本轮发现的问题并不矛盾。

下一轮实施顺序：

1. 先补产品/模块显示描述与分类测试；覆盖 9 类产品和 BMS，能力为空/部分能力、Active/Pending/Suspended 等状态，以及 products/manageproducts/orders/invoices 不同权限。
2. 在同一详情外壳恢复通用、云、物理机、软件和证书摘要，清除不适用入口与原生/只读重复入口；配置/下载/升级等按真实资格显示。
3. 补模块读取 loading、乱序/卸载作废、局部刷新；将已实现云/图表/账务/日志区域复用为页内面板，恢复按需读取和过程反馈。
4. 最后调整展开、渐入、图表动画及移动端层级；用慢接口、失败重试、标签返回、浏览器前后退验证体验。非本产品区域既不渲染，也不产生对应数据请求。

必须继续保留 HostUpstreamBinding、服务所有权检查、RequireContactPermission、敏感操作二次验证与未知插件的隔离；不增加当前仓库未实现的 V10 专属能力。
