# QRuser 与统一 Vue SPA：业务交互及浮层还原审计

审计日期：2026-12-01。源码基线：`04a0b58` 及当前工作树。范围为已安装 QRuser 的业务弹窗、操作步骤、反馈和遮罩层，与 `resources/client/src/` 的对应实现对照。本次只读检查应用源码，仅新增本文档；未运行全量测试，也未重新执行浏览器验收。下列差异均有源码依据，实际视觉、键盘焦点和移动端叠层效果仍需浏览器按本文场景验收。

主要问题是交互模型整体更换：旧站在服务详情、账单列表、安全中心上打开 Bootstrap 模态，Vue 大量改成独立路由或常驻表单；同时用浏览器原生确认框、页内文本代替主题确认框与 toastr。这些变化足以解释“接口可用，但不像原站”的感受。它们不等同于后端事务、权限或 API 已失效。

根审计的静态盘点另见 [audit-static-inventory.json](audit-static-inventory.json) 与 [audit-overlay-inventory.csv](audit-overlay-inventory.csv)：126 个 QRuser 和 9 个 qrccart 原始 TPL 中分别声明 74、1 个 `.modal` 根容器；64 个 Vue 文件中有 24 处原生 confirm、2 处 `.ui-modal-backdrop`、2 处 modal panel 和 2 处 dialog role。统计未对 includes/条件分支去重，既不等于运行时同时存在 75 个弹窗，也不能推断“丢失了 74 个业务流程”。本文按具体操作的前后源码逐项判定，不以容器数量代替还原结论。

## 1. 浮层与交互基线

| 类型 | QRuser 证据与行为 | 当前 Vue 证据与行为 |
| --- | --- | --- |
| 通用确认/自定义表单 | [`includes/modal.tpl:48`](../../public/themes/clientarea/QRuser/includes/modal.tpl#L48) 是 `confirmModal`；`:69` 是 `customModal`，均含独立页头、关闭、正文、页脚。 [`modal.js:6`](../../public/themes/clientarea/QRuser/assets/js/modal.js#L6) 填充正文并显示确认框；`:24` 填充业务表单/警告图标。 | 全 `src/**/*.vue` 静态统计：24 处 `window.confirm()`，0 处 `window.prompt()`，0 处 `window.alert()`。不是“用了原生 prompt 导致表单丢失”；主要是原有主题模态被原生 confirm 或页面表单替代。 |
| 二次验证 | [`includes/modal.tpl:16`](../../public/themes/clientarea/QRuser/includes/modal.tpl#L16) 通过 `$AllowType` 提供验证方式和脱敏账号；[`modal.js:98`](../../public/themes/clientarea/QRuser/assets/js/modal.js#L98) 保存 `tempFn`，`:117` 将验证码交给原操作回调。 | [`VerificationDialog.vue:50`](../../resources/client/src/components/VerificationDialog.vue#L50) 是自建模态；账号和区号改为手填；验证后只发出 `verified` 事件，调用页面通常提示用户重新操作。 |
| 业务模态尺寸 | 续费、专用机重装/密码使用 `modal-lg`，例如 [`renew.tpl:2`](../../public/themes/clientarea/QRuser/includes/renew.tpl#L2)、[`dedicated.tpl:850`](../../public/themes/clientarea/QRuser/servicedetail/dedicated.tpl#L850)；配置升级模态宽度为 1000px，见 [`upgrade-configoptions.tpl:2`](../../public/themes/clientarea/QRuser/servicedetail/upgrade-configoptions.tpl#L2)。 | [`base.css:639`](../../resources/client/src/styles/base.css#L639) 将通用 `.ui-modal` 统一为最多 560px；另有最多 520px 的 `.ui-dialog`（`:419`）。多数原业务大弹窗已变成全页，不能把 560px 通用框当作原站所有业务的布局样板。 |
| 遮罩与通知层 | [`bootstrap.min.css:6`](../../public/themes/clientarea/QRuser/assets/libs/bootstrap/css/bootstrap.min.css#L6) 的 modal backdrop 为 `z-index:1040`，模态使用 Bootstrap 自己的上层定位；[`toastr.min.css:1`](../../public/themes/clientarea/QRuser/assets/libs/toastr/build/toastr.min.css#L1) 的 toast 容器为 fixed、`z-index:999999`，右上角默认偏移 12px。 | [`tokens.css:96`](../../resources/client/src/styles/tokens.css#L96)：topbar 40、overlay 45、sidebar 50、dialog 70；两套 backdrop 都使用同一个 `--z-dialog`（[`base.css:410`](../../resources/client/src/styles/base.css#L410)、`:630`）。没有单独的 toast 层，反馈大多是页内段落。不同工程的 z-index 数字无需相等，当前缺的是明确的嵌套和通知层关系。 |
| focus / 滚动 / 关闭 | [`bootstrap.bundle.min.js:6`](../../public/themes/clientarea/QRuser/assets/libs/bootstrap/js/bootstrap.bundle.min.js#L6) 包含 `_enforceFocus`、模态 focus 与 body `modal-open`/滚动条恢复。主题模态通常有 `tabindex="-1"`、关闭按钮、取消按钮。 | `VerificationDialog` 没有挂载时聚焦、焦点约束/返回、背景 inert 或 body 滚动锁逻辑；只有容器内 `@keydown.esc`。救援模态有相同缺口，见 [`ServiceDetailPage.vue:550`](../../resources/client/src/pages/services/ServiceDetailPage.vue#L550)。必须实测键盘能否落到被遮挡页面，不能仅凭 `aria-modal` 宣称行为已对等。 |

重点扫描文件中没有发现正在驱动这些业务的 `Swal.fire()`/`swal()`，不能因为依赖目录里存在库就把旧体验归给 SweetAlert。`modal.js:62` 的 `layer.closeAll()` 已注释；`addfunds.js:72` 还有关闭调用，但“关闭残留”不足以证明这些业务使用 layer 创建浮层。已确认的主路径是 Bootstrap modal + toastr + Bootstrap popover/tooltip。

旧模态大多没有 `backdrop: 'static'` 或 `keyboard: false` 配置。因此不能把“旧站提交期间一律禁止关闭”列为既有契约。需要恢复的是每类动作清晰的 loading、禁重复提交、是否可关闭策略，而不是凭空宣称原站具有全局不可关闭规则。

## 2. 已确认的具体差异

这里的 P1/P2 是还原与交互影响优先级，不是安全漏洞等级。P1 表示操作说明、步骤或决策信息明显损失；P2 表示主要改变页面上下文、控件形态和反馈方式。

### I01 · P1：服务操作确认丢失模块提供的说明

旧 [`general.tpl:132`](../../public/themes/clientarea/QRuser/servicedetail/general.tpl#L132)、[`dedicated.tpl:378`](../../public/themes/clientarea/QRuser/servicedetail/dedicated.tpl#L378) 将 `item.desc ?: item.name` 放入 `data-desc`；[`servicedetail.js:191`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L191) 按 `desc` 调用 `getModalConfirm(desc, postFunc)`。

新 [`ServiceDetailPage.vue:176`](../../resources/client/src/pages/services/ServiceDetailPage.vue#L176) 只生成 `确认执行{操作名}？` 并调用 `window.confirm()`。这同时失去主题内标题/正文层级，以及供应商或模块提供的操作说明。恢复时还要检查 API 投影：[`OpenApi/HostController.php:1138`](../../app/Http/Controllers/OpenApi/HostController.php#L1138) 的通用按钮保留原字段，但专用机 `dedicatedAuth` 分支只生成 type/function/name，不能仅增加一个前端 desc 字段便宣称全类型已恢复。原业务操作仍存在；需要补齐的是说明数据和确认界面。

### I02 · P2：续费从服务详情上的居中大模态变成独立页面

旧 [`servicedetail.js:87`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L87) 请求续费内容后打开 `modalRenew`；[`renew.tpl:1`](../../public/themes/clientarea/QRuser/includes/renew.tpl#L1) 保留详情背景，周期按钮组、金额与周期单位集中在同一弹窗，右上角可关闭。

新 [`RenewPage.vue:54`](../../resources/client/src/pages/services/RenewPage.vue#L54) 是“产品续费”整页表单，周期变成卡片列表，提交后跳支付页（`:43`）。服务详情的空间上下文、关闭即返回和原模态金额排版均未还原。新折后计价应保留，不能为视觉还原恢复错误金额。

### I03 · P2：产品/配置升级不再有原站模态内加载与分步容器

旧 [`servicedetail.js:2`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L2) 先给来源按钮加 spinner，立即在模态正文显示 `loading-icon`，再替换返回内容；配置升级在 `:31` 同样处理，1000px 容器见 [`upgrade-configoptions.tpl:1`](../../public/themes/clientarea/QRuser/servicedetail/upgrade-configoptions.tpl#L1)。

新 [`UpgradePage.vue:190`](../../resources/client/src/pages/services/UpgradePage.vue#L190)、`:219` 为完整路由、Tab 和常驻表单，结算又通过 `:142` 的原生 confirm。虽然有真实报价和 busy 状态，但原来的“详情 → 浮层加载 → 选择 → 下一步”空间层次不在。不能把独立页面的功能成功当作模态流程已经还原。

### I04 · P1：取消服务丢失按时间区分的最终提示与原因选择

旧 [`cancelrequire.tpl:24`](../../public/themes/clientarea/QRuser/includes/cancelrequire.tpl#L24) 在模态选择取消时间；`:34` 从预设原因选择，仅“其他”展开输入框；`:80` 先关闭表单再给主题确认框，明确区分“立刻删除”与“到期当天删除”，并说明“操作不可逆，所有数据丢失”。

新 [`CancelPage.vue:21`](../../resources/client/src/pages/services/CancelPage.vue#L21) 无论时间都使用同一句原生确认；`:58` 为独立页，原因只有长文本框。页面仍有备份警告和时间选项，不能说“完全没有风险提示”，但决策时的具体删除时间与预设原因交互确实丢失。应在最终确认中复述所选时间、服务和原因。

### I05 · P1：重装免费次数与付费补次数不在原来的前置流程中

旧 [`servicedetail.js:121`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L121) 在打开重装弹窗前检查次数，`:136` 在模态内展示本周总额/已用/剩余；不足时 `:143` 直接显示单价并询问购买。

新 [`ServiceOperationPage.vue:290`](../../resources/client/src/pages/services/ServiceOperationPage.vue#L290) 打开完整重装表单；次数购买只通过 `:410` 附近的“查看重装次数 / 购买次数”链接去另一个页面。增值页和购买 API 已实现，差异是“检查并原地引导”变成“用户自己离开流程去查”，不是尚无次数能力。

### I06 · P2：重装系统组与镜像选择被压平

旧 [`dedicated.tpl:955`](../../public/themes/clientarea/QRuser/servicedetail/dedicated.tpl#L955) 先选带 OS 图标的系统组，再由 `:986` 的第二个 select 选具体镜像，`os_group` 变化会过滤镜像。

新 [`ServiceOperationPage.vue:304`](../../resources/client/src/pages/services/ServiceOperationPage.vue#L304) 只有一个 select，以文字拼接 `group_name + name`。系统图标、组内筛选和双栏控件关系未还原；这是已获取镜像数据的呈现问题。

### I07 · P1：重置密码缺少原随机生成与专用机“其他用户”控件

旧 [`dedicated.tpl:864`](../../public/themes/clientarea/QRuser/servicedetail/dedicated.tpl#L864) 为可见密码输入和骰子按钮；`:873` 开关展开其他用户名；[`servicedetail.js:161`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L161) 按产品密码规则预生成。重装也在 [`dedicated.tpl:998`](../../public/themes/clientarea/QRuser/servicedetail/dedicated.tpl#L998) 提供骰子。

新 [`ServiceOperationPage.vue:333`](../../resources/client/src/pages/services/ServiceOperationPage.vue#L333) 为两次隐藏密码输入，没有随机生成/显隐；`:145` 将 `other_user` 固定为 0、`user` 固定为空。成熟接口仍支持这组字段，属于前端流程/控件缺口，不能归为缺少后端 API。两次密码确认可保留，但不能代替原功能。

### I08 · P1：操作成功后缺少原详情内的状态反馈循环

旧重置/重装成功关闭原模态、toast 成功，再调用 `refreashPowerStatusCycle`，例如 [`servicedetail.js:514`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L514)；循环在 `:907` 每 3 秒查状态，最多 2 分钟并按条件刷新详情。

新 [`ServiceOperationPage.vue:162`](../../resources/client/src/pages/services/ServiceOperationPage.vue#L162) 仅写成功文字并清空密码，用户需自行进入重装状态页；[`ServiceDetailPage.vue:215`](../../resources/client/src/pages/services/ServiceDetailPage.vue#L215) 的电源类操作也仅关闭救援框、写成功信息，面板另有手动刷新电源按钮（`:474`）。专门状态页确实有有界轮询，不能说系统没有状态查询；缺少的是原操作完成后详情中的连续反馈。

### I09 · P1：二次验证的渠道、倒计时和操作续接改变

旧 [`includes/modal.tpl:19`](../../public/themes/clientarea/QRuser/includes/modal.tpl#L19) 直接选择已绑定脱敏渠道；[`modal.js:104`](../../public/themes/clientarea/QRuser/assets/js/modal.js#L104) 保留待执行回调，`:117` 将验证码带回原操作，`:159` 调 `setCutdown` 显示发送冷却。

新 [`VerificationDialog.vue:60`](../../resources/client/src/components/VerificationDialog.vue#L60) 要求手输完整手机号/邮箱及区号；`:13` 发送后仅显示“验证码已发送”，没有倒计时；[`ServiceOperationPage.vue:438`](../../resources/client/src/pages/services/ServiceOperationPage.vue#L438) 验证完只提示重新确认，必须再点原提交按钮。`SecondVerificationField` 另有渠道和倒计时实现，但它没有被这个通用弹窗复用。应先统一两种验证控件的数据和视觉；是否自动继续破坏性动作需保留明确确认，不能为还原削弱服务端门禁。

### I10 · P2：账单列表原地支付变成离开列表的全页

旧 [`billing.js:7`](../../public/themes/clientarea/QRuser/assets/js/billing.js#L7) 先开支付模态和 loading，再替换正文；[`paymodal.tpl:65`](../../public/themes/clientarea/QRuser/includes/paymodal.tpl#L65) 保留列表/账单背景与关闭按钮。

新 [`PaymentPage.vue:228`](../../resources/client/src/pages/commerce/PaymentPage.vue#L228) 是完整支付页，支付意图在 `:340` 内联展开。原站“关闭支付即回到原列表位置”没有对应模态行为。这里只审计外部容器和页面上下文；网关 HTML 的 sandbox、二维码由结构化接口生成属于安全设计，不作为视觉错误，也不建议恢复不受限脚本注入。

### I11 · P1：合并账单缺少提交前逐笔明细核对

旧 [`billing.js:26`](../../public/themes/clientarea/QRuser/assets/js/billing.js#L26) 取服务器合并报价，显示笔数/总价；[`combinebilling.tpl:23`](../../public/themes/clientarea/QRuser/combinebilling.tpl#L23) 展示每张账单和每项描述、金额，然后提供“立即支付 / 返回”。这是原流程中的独立核对页面，不应误写成 Bootstrap 弹窗。

新 [`InvoiceListPage.vue:48`](../../resources/client/src/pages/finance/InvoiceListPage.vue#L48) 点击后直接 POST 合并并跳支付；`:158` 只显示“合并选中账单 (数量)”。没有逐笔确认或合计预览步骤。应复用现有服务器报价能力恢复核对层，不能仅新增一个“是否合并”的原生 confirm 当作对等。

### I12 · P2：关闭工单的确认与成功去向变化

旧 [`viewticket.tpl:50`](../../public/themes/clientarea/QRuser/viewticket.tpl#L50) 使用带“关闭工单”标题和正文的 `getModal`，成功回调回到 `/supporttickets`；通用处理有 spinner 和 toast（[`modal.js:45`](../../public/themes/clientarea/QRuser/assets/js/modal.js#L45)）。

新 [`TicketDetailPage.vue:82`](../../resources/client/src/pages/support/TicketDetailPage.vue#L82) 使用原生 confirm，`:100` 显示页内成功并 `reload()` 留在详情。功能仍能关闭，但确认框样式、等待反馈和回到列表的流程不同。

### I13 · P2：工单回复评分从星级即时评价变成下拉表单

旧 [`viewticket.tpl:92`](../../public/themes/clientarea/QRuser/viewticket.tpl#L92) 使用 Bootstrap Rating 的星图控件，onchange 直接提交；`:32` 成功 toast 后禁用对应星图。

新 [`TicketDetailPage.vue:187`](../../resources/client/src/pages/support/TicketDetailPage.vue#L187) 使用“非常满意…非常不满意”下拉框和独立“提交评价”按钮。已评价的分支没有原来的已选禁用星图呈现。评分值仍走既有接口，属于可视控件和提交动作改变。

### I14 · P1：账号安全由按动作弹窗/分步验证变为常驻多组表单

旧 [`security.tpl:462`](../../public/themes/clientarea/QRuser/security.tpl#L462) 为改密模态；`:683` 是“验证原手机”，`:735` 是“绑定新手机”，原手机脱敏只读，原验证码校验通过后由 [`security.js:219`](../../public/themes/clientarea/QRuser/assets/js/security.js#L219) 隐藏第一层、再打开第二层。邮箱同样有两步模态。

新 [`SecurityPage.vue:218`](../../resources/client/src/pages/account/SecurityPage.vue#L218)、`:284` 将改密和新邮箱/手机输入放在安全中心内；绑定表单没有“原账号验证 → 新账号绑定”步进展示。这里确认的是原 UI 流程没有还原，不能仅从控件差异推导服务端存在安全绕过，也不据此扩张本轮 API。

### I15 · P2：登录提醒开启确认层消失，关闭验证移到页内

旧 [`security.tpl:836`](../../public/themes/clientarea/QRuser/security.tpl#L836) 是开启短信提醒确认模态，含警告图标、确定/取消；关闭提醒在 `:784` 的验证码模态中完成，成功隐藏并刷新（[`security.js:258`](../../public/themes/clientarea/QRuser/assets/js/security.js#L258)）。

新 [`SecurityPage.vue:398`](../../resources/client/src/pages/account/SecurityPage.vue#L398) 将开启/关闭入口及验证码放到常驻卡片，关闭时在 `:429` 展开验证表单。对应业务能力已存在，差异是确认与验证的层次被打平。

### I16 · P1：合同作废和删除共用不带动作名的原生确认

旧 [`contract.tpl:493`](../../public/themes/clientarea/QRuser/contract.tpl#L493) 正文明确“作废这份合同”；`:514` 正文明确“删除这份合同”。旧删除框标题本身误写成“作废合同”，该旧缺陷不值得照抄，但正文仍区分两种动作。

新 [`ContractsPage.vue:71`](../../resources/client/src/pages/finance/ContractsPage.vue#L71) 对 cancel/delete 均用 `window.confirm('确认此操作？')`。业务动作和目标信息消失，视觉上也离开主题层。应使用正确动作名、合同名称/编号和后果的统一 Vue 确认框。

### I17 · P2：合同正文与手写签名由分层模态改为长页面

旧 [`contract.tpl:556`](../../public/themes/clientarea/QRuser/contract.tpl#L556) 为合同正文大模态，正文限制高度 600px；`:670` 从正文开 `autographDialog`，`:678` 的第二个模态显示签字画布、生成和重置。

新 [`ContractSignPage.vue:84`](../../resources/client/src/pages/finance/ContractSignPage.vue#L84) 把正文和签名卡片连续排列，签署再调用 `:64` 的原生 confirm。画布和签署能力仍在，但阅读、签名的空间分组与关闭/返回关系未还原。富文本净化应保留，不应算作视觉回归。

### I18 · P2：推广提现由原地业务表单模态变成常驻金额框加原生确认

旧 [`affiliates/affiliates.tpl:2`](../../public/themes/clientarea/QRuser/affiliates/affiliates.tpl#L2) 隐藏提现表单；`:47` 用 `getModal('withdraw',...)` 打开；`:45` 在按钮 hover popover 提示最低提现额，并在余额不足时禁用。

新 [`AffiliatePage.vue:206`](../../resources/client/src/pages/account/AffiliatePage.vue#L206) 为常驻金额输入，最低金额变成 `:227` 的 small 文本，`:107` 再用原生 confirm。新表单保留 min/max 校验，不能说金额约束丢失；改变的是入口状态、popover 和模态层次。

### I19 · P2：toast 弹层被页内反馈替代，反馈与当前动作可能相距很远

旧多项业务调用 toastr，例如 [`modal.js:60`](../../public/themes/clientarea/QRuser/assets/js/modal.js#L60)、[`servicedetail.js:1370`](../../public/themes/clientarea/QRuser/assets/js/servicedetail.js#L1370)。toast 在右上角固定，不随业务正文滚动。

新 [`ActionFeedback.vue:4`](../../resources/client/src/components/ActionFeedback.vue#L4) 只有两个普通段落；[`SecurityPage.vue:101`](../../resources/client/src/pages/account/SecurityPage.vue#L101) 的多组动作共用页面 error/success。长页面底部提交时，反馈仍可能出现在上方布局位置。需要恢复可见、可定位的即时反馈；不应以“加大 z-index”修复一个根本不是浮层的段落。

### I20 · P2：支付成功由自动回跳变为留在成功页等待再次点击

旧 [`includes/pay.tpl:307`](../../public/themes/clientarea/QRuser/includes/pay.tpl#L307) 轮询支付状态；成功按服务器返回、ReturnUrl、账单 URL、商品组/服务详情的优先级回跳（`:317`）。

新 [`PaymentPage.vue:245`](../../resources/client/src/pages/commerce/PaymentPage.vue#L245) 展示独立成功卡片，用户点击“查看我的服务”。这是可以成立的产品设计，但与原站后续动作不同，验收时必须明示，不应称为原流程逐步还原。旧自动回跳不能未经安全校验直接照搬任意外部 URL。

## 3. 浮层层级、关闭和 loading 的专项问题

1. **没有共享的模态生命周期管理。** `VerificationDialog` 只负责显示和 emit，缺少 focus 首次落点、Tab 范围、关闭后焦点回到触发按钮、背景滚动锁。救援模态重复自写同类结构。建议先统一 Overlay/Dialog 基础组件，再按业务恢复大/中/小弹窗，而不是在每页继续加固定定位 div。
2. **救援与验证是同一层级的两个兄弟模态。** [`ServiceDetailPage.vue:550`](../../resources/client/src/pages/services/ServiceDetailPage.vue#L550) 和 `:589` 可同时存在；两个 backdrop 都是 z70。验证框因 DOM 顺序位于后面会覆盖救援，但没有显式的父子层级、焦点交接或可访问性隔离。此处应浏览器实测，不能只看截图或 z-index 数值判定正常。
3. **关闭策略不一致。** 救援模态在 busy 时禁用取消并拦 Esc（`:553`、`:578`）；验证框的取消和 Esc 在 pending 时仍可关闭（[`VerificationDialog.vue:50`](../../resources/client/src/components/VerificationDialog.vue#L50)、`:92`），且无请求取消/关闭后反馈契约。旧站并非一律不可关闭；新站应按“发送验证码 / 验证 / 下发破坏性命令”分别定义行为。
4. **原生 confirm 不属于 CSS 浮层栈。** 它由浏览器/系统绘制，无法通过 tokens 调整圆角、正文块、风险图标、按钮风格或与毛玻璃层级协调；确认完成后原生框立即关闭，实际 HTTP loading 在背后页面发生。主题确认框应在自己的页脚按钮上显示 busy，必要时保持操作摘要，而不是试图给 `window.confirm` 设置样式。
5. **表单加载和提交加载不能混为一类。** 旧升级模态先显示内部 loading；新有 PageState / 按钮 busy，不能写成“新站没有 loading”。确切差异是 loading 出现的位置、背景是否保持、重试发生在模态内还是整页。

## 4. 联系人与发票：避免错误归因

- **联系人旧主题对等证据为 N/A。** 当前 QRuser TPL 和已迁移 clientarea Blade 中未找到联系人/子账号专属页面；“联系人信息”搜索主要命中 SSL 和合同当事人字段。不能借用这些片段来声称联系人原来有某种 Bootstrap 编辑弹窗。当前 [`ContactsPage.vue:108`](../../resources/client/src/pages/account/ContactsPage.vue#L108) 确有原生删除确认，`:165` 是列表旁的内联编辑表单，可纳入新 Dialog 统一，但旧视觉基线仍需另找被批准的历史文件。
- **发票地址/抬头原版也不是删除确认弹窗。** [`invoicecompany.tpl:280`](../../public/themes/clientarea/QRuser/invoicecompany.tpl#L280)、[`invoiceaddress.tpl:294`](../../public/themes/clientarea/QRuser/invoiceaddress.tpl#L294) 直接 DELETE、toast、reload；新增/编辑是页面链接。当前 [`TaxInvoicePage.vue:116`](../../resources/client/src/pages/finance/TaxInvoicePage.vue#L116) 的原生 confirm 是新增的确认步骤，不能写成“丢失了旧发票删除模态”。抬头/地址集中 Tab 与内联编辑（`:230`）同样属于页面组织变化。
- **发票费用支付的真正旧浮层** 是 [`invoicelist.tpl:540`](../../public/themes/clientarea/QRuser/invoicelist.tpl#L540) 复用 `paymodal`；新流程跳到 PaymentPage，差异与 I10 相同，不应重复包装成另一个独立后端缺口。
- 网关文档 sandbox、富文本清理、Bearer 附件下载、未知插件只读预览、未安装外部 SDK，不计入本报告的视觉错误。具体 API 不存在也不以“弹窗没做”代替事实说明。

## 5. 按还原收益安排下一轮

先实现共享 Dialog/Confirm/Toast 与焦点、滚动、关闭策略；保留 Vue Router 与原生 JSON，不回引 Bootstrap/jQuery 来实现新页面。然后恢复服务详情上的重装/密码/续费/升级/取消业务浮层，重点补回描述、次数、报价和操作后的状态反馈。第三步恢复账单支付上下文和合并核对层；第四步整理安全中心、合同和提现的分步层次。联系人和发票只统一新控件，不冒充已经核对过的旧模态。

后续浏览器验收至少覆盖：桌面/移动打开和关闭每类浮层；Tab/Shift+Tab/Esc 与滚动；第二层验证覆盖第一层业务框；网络慢/失败/重试；验证成功后明确续接或重新确认；提交期间重复点击/关闭；付款完成回到原上下文；toast 在滚动和模态之上可见；合同阅读与签名层切换。应分别记录功能成功与旧布局/步骤是否还原，不能用“构建成功、API mock 全绿”替代这组验收。

## 6. 根审计补充的实际浏览器取证

根审计在隔离夹具上打开当前构建的服务控制面板，确认开机后以模拟的 `second_verify` 响应触发真实 Vue `VerificationDialog`。打开时 `document.activeElement` 是 BODY，焦点不在 dialog 内；按一次 Tab 后焦点落到背景“重启”按钮；再按 Escape，dialog 仍保持打开。三次状态均为 `body overflow: visible`。这验证了上文的焦点/关闭缺口，无需真实下发开机或发送验证码。

旧 `#modifyNotesModal` 用 Bootstrap 显示后，焦点实际落在 `modifyNotesModal`，宽500px、modal z1050、backdrop z1040。该采样为布局与焦点取证，非真实保存备注。旧 `global.css:1` 另外有 `.modal-open{overflow:auto !important}`，会覆盖库的滚动样式；不能仅因 Bootstrap 有 body class 管理便声称旧主题始终锁住背景滚动。

完整采样条件、48组页面/宽度实测及后续验收方法见 [根审计汇总](audit-summary.md)。源码声明数量也包含注释和未启用分支，不能当成活跃弹窗数量。
