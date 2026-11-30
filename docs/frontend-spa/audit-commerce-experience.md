# QRccart 与统一 Vue SPA：购物体验还原差异审计

审计日期：2026-12-01；源码基线：`04a0b58` 与当前工作树。范围为 `public/themes/cart/qrccart/` 的全部 9 个 TPL、对应 CSS/JS、生成的 Blade，以及当前 Vue 购物目录、配置、购物车、付款和完成页。本轮只新增本文档，没有改应用代码、主题或测试，没有调用真实下单、支付、供应商接口，没有运行全量测试。

**结论：当前 SPA 已有独立可用的通用选配与结算链路，但其商品目录、配置控件、结算版式和移动购买入口经过重新设计，不能视为 QRccart 的高保真还原。** 差异主要在信息结构和状态流，不只是颜色、圆角或图标。V10 云/DCIM 的专属订购界面与通用配置项也不是同一能力；应分别标注已实现、尚未还原和缺少后端依赖。

本文是源码对照。所有 px/rem、断点和布局比例均来自声明，未以浏览器计算样式或截图证明最终像素效果；旧主题公共 CSS 的覆盖顺序、`cartround` 等开关、商品配置和登录状态会改变结果。后续浏览器基线必须固定这些输入，不能把源码中的可选分支当成线上默认。

## 1. 全部旧模板覆盖范围

| 旧模板 | 原有职责与实读内容 | 当前 Vue 对应 |
| --- | --- | --- |
| [product.tpl](../../public/themes/cart/qrccart/product.tpl) | 四列商品、库存角标、折扣/原价/节省/试用、描述、售罄 | `CatalogPage.vue` |
| [topbar-categories.tpl](../../public/themes/cart/qrccart/topbar-categories.tpl) | 一级分类、二级产品组、介绍、公告条/公告确认框、fid/gid/site URL | `CatalogPage.vue` 的筛选区，公告未对应 |
| [configureproduct.tpl](../../public/themes/cart/qrccart/configureproduct.tpl) | 20 类配置选项分支、系统/地区、数量段、联动、自定义字段、周期、主机名/密码 | `ConfigurationPage.vue` 通用配置 |
| [ordersummary.tpl](../../public/themes/cart/qrccart/ordersummary.tpl) | 基础价格、每项配置与初装费、客户折扣、总计、桌面及移动 CTA | `ConfigurationPage.vue` 配置概览 |
| [viewcart.tpl](../../public/themes/cart/qrccart/viewcart.tpl) | 登录/注册、客户资料、余额/信用/网关、优惠码、商品汇总、删除确认、移动结算栏 | `CartPage.vue` + 独立认证页 + `PaymentPage.vue` |
| [complete.tpl](../../public/themes/cart/qrccart/complete.tpl) | 静态英文四步向导与通用完成文案 | `CheckoutCompletePage.vue`；新实现使用真实回执 |
| [configureproduct-v10-common.tpl](../../public/themes/cart/qrccart/configureproduct-v10-common.tpl) | 类型化控件、计费类型、自定义商品、固定右侧价格预览 | 没有等价专属页面；部分通用能力可映射 |
| [configureproduct-v10-cloud.tpl](../../public/themes/cart/qrccart/configureproduct-v10-cloud.tpl) | 快速/自定义套餐、国家/城市、CPU/内存/磁盘、镜像、VPC、线路、底部固定费用面板 | 没有等价 V10 订购页面 |
| [configureproduct-v10-dcim.tpl](../../public/themes/cart/qrccart/configureproduct-v10-dcim.tpl) | 地域、机型筛选表、可选内存/磁盘/GPU、多行硬件、网络与固定费用面板 | 没有等价 V10 订购页面 |

旧配置页实际加载的是 [assets/legacy-default/js/configureproduct.js](../../public/themes/cart/qrccart/assets/legacy-default/js/configureproduct.js)，见 `configureproduct.tpl:576`，不是同名的其他备份文件。V10 的资源根是 `qrccart/v10/`，不是 `assets/v10/`。这些入口区别会影响“旧界面到底做了什么”的判断。

## 2. 五个维度的判定

| 维度 | 源码结论 | 主要证据 |
| --- | --- | --- |
| 布局 | 明显重排 | 商品四列→三列；结算左账户/支付、右商品→左商品、右摘要；原移动固定操作栏消失 |
| 交互 | 部分保留、部分降级或改流 | 分类和离散联动存在；默认组、URL恢复、选配专用控件、数量段反馈、结算内认证和余额选择不同 |
| 字体/密度 | 有具体尺寸差异 | 商品名22px→1.1rem，普通价26px→1.4rem；根字号14px时分别15.4px/19.6px；价格红→品牌蓝 |
| 弹窗/确认 | 未按原组件还原 | 旧删除为站内 Bootstrap 模态框，新为 `window.confirm`；可选公告确认缺失；V10购物成功弹窗则原本未启用 |
| 信息/流程层级 | 多处信息被合并或后置 | 商品折扣/试用、逐配置价格/初装费、客户折扣解释被压缩；余额/信用从下单前移到下单后 |

## 3. 商品目录与导航：8 项差异

| 编号/优先级 | QRccart 原行为 | 当前 SPA | 对还原的影响 |
| --- | --- | --- | --- |
| C01 / P1 默认范围与可恢复 URL | [topbar-categories.tpl:30](../../public/themes/cart/qrccart/topbar-categories.tpl#L30) 无参数时默认首个一级分类和首个二级组；链接保留 `fid/gid/site` | [CatalogPage.vue:12](../../resources/client/src/pages/commerce/CatalogPage.vue#L12)、27–39 行用局部 refs；一级默认首个，二级 `null` 表示全部；不读写路由查询 | 分类和产品组**没有消失**，但默认展示跨组商品；刷新、收藏、后退不能恢复原筛选状态，旧推广链接语义未映射 |
| C02 / P1 组介绍被遗漏 | `topbar-categories.tpl:65–76` 在选中组有 tagline 时显示“介绍”、headline/tagline；关键词查询有结果数量 | [CommerceCatalog.php:38](../../app/Services/Client/CommerceCatalog.php#L38) 已返回 headline/tagline；[CatalogPage.vue:65](../../resources/client/src/pages/commerce/CatalogPage.vue#L65) 未使用 | 后端已有数据，前端仍丢失商品组说明；新增通用宣传文案不能替代组说明 |
| C03 / P2 公告配置与新增横幅 | `topbar-categories.tpl:8–24,80–94` 由 `GG/AlertGG/ConfirmGG` 决定内联公告或 jquery-confirm；可定标题、内容、颜色 | `CatalogPage.vue:43–59` 总是插入英文 eyebrow 和蓝色“从这里，开启云上之旅”横幅，没有公告分支 | 原可选公告内容及确认状态未还原；新增横幅占首屏高度。不能假定每个原站点都启用公告 |
| C04 / P1 导航结构 | 原 `project-item` 左侧50px纵向“产品导航”，内有“分类/产品/介绍”三行；[topbar.css:325](../../public/themes/cart/qrccart/assets/css/topbar.css#L325)；选项40px高、min-width130px、12px字 | 新为无纵轨的两层 tabs+右侧搜索；`CatalogPage.vue:167–194`；选中为浅蓝底，原为蓝底白字 | 不是只换分类按钮皮肤，而是层级、选项密度及视觉锚点改变；原 <=750隐藏纵轨、<=576选项50%宽，新断点也不同 |
| C05 / P1 商品网格 | [product.tpl:3](../../public/themes/cart/qrccart/product.tpl#L3) `.col-sm-3`，Bootstrap sm及以上四列；小屏整列 | [CatalogPage.vue:204](../../resources/client/src/pages/commerce/CatalogPage.vue#L204) 三列，<=1100两列，<=650单列 | 同样商品数量的行数、卡片宽和滚动距离均变；必须在同一正文可用宽度下对比，不能只比较屏幕宽 |
| C06 / P1 促销与试用层级 | `product.tpl:15–49` 同时支持折扣徽标、成交价、划分的原价/节省、试用价及小时/天数 | [CommerceCatalog.php:28](../../app/Services/Client/CommerceCatalog.php#L28) 投影为单一 price，丢原价/节省/试用信息；`CatalogPage.vue:117–126` 只显示一价、周期及库存文本 | 顾客无法在目录中理解折扣及试用，需先补齐 API 投影再还原 UI；原折扣价把周期写死为“月”的错误不应照搬 |
| C07 / P1 商品字号与卡片层次 | `topbar.css:83–126,389–394` 白底轻阴影 `0 3px 10px /10%`、内距2.5rem、标题22px/600、普通价26px红色、描述分隔线、38px整宽按钮 | `CatalogPage.vue:209–228` 标题1.1rem、价格1.4rem品牌蓝、内距1.7rem，统一Cloud图标；[base.css:83](../../resources/client/src/styles/base.css#L83) 默认拟态渐变/双向阴影/10px圆角 | 标题和主价格缩小，所有卡片强化拟态，偏离原商品白卡。新根字号14px对应15.4/19.6px；旧折扣价受 `custom.css:579` 的20px覆盖，不能把所有旧价一律说成26px |
| C08 / P2 库存与空态 | `product.tpl:8–9,56–70` 库存角标、售罄SVG、区域空态empty.svg；CTA约4px圆角，cartround只在开启时使卡10px | `CatalogPage.vue:114,124–139` 统一Cloud/ShoppingBag图标、库存底部小字、通用“暂无可选产品”；默认所有card10px | 售罄功能有保留，但位置、图像、空态上下文和圆角开关不同；应列为视觉欠缺，不能误报为仍可买售罄商品 |

## 4. 通用配置与价格预览：11 项差异

| 编号/优先级 | QRccart 原行为 | 当前 SPA | 对还原的影响 |
| --- | --- | --- | --- |
| F01 / P1 页面分区与顺序 | [configureproduct.tpl:10](../../public/themes/cart/qrccart/configureproduct.tpl#L10) 左8/12选项、右4/12带图“配置您的产品”与价格表；商品标题与正文上下相接；自定义字段后为周期，再主机名/密码 | [ConfigurationPage.vue:215](../../resources/client/src/pages/commerce/ConfigurationPage.vue#L215) 商品简介独立card，“1选择配置/2付款周期”两张编号card；主机名/密码放自定义字段前；右19rem概览，gap1.5rem | 卡片数量、内容顺序、配图及列比例均变；“同样左右两列”不足以称还原 |
| F02 / P1 6/8/10/13配置选项 | `configureproduct.tpl:211–230` 为可直接点选的大按钮卡 | `ConfigurationPage.vue:262–299` 只有2/20使用radio卡，其余非数量/非checkbox统一原生select | 多个可见选项变成隐藏菜单，扫描、比较与点击反馈不等价；不能仅以提交值仍正确判定交互对等 |
| F03 / P1 系统与地区专用选择器 | `configureproduct.tpl:236–349` OS先家族再版本并显示系统SVG；地区国旗/中文区域，下拉或min-width200px×40px按钮；移动纵排 | [safety.ts:34](../../resources/client/src/modules/commerce/safety.ts#L34) 把 child/area 展平成 `id,label`；配置页使用同一select | 家族/版本两级选择、国旗/系统图标与地域按钮丢失；配置值可提交不代表原有选择体验已还原 |
| F04 / P1 数量步长和不可选区间 | `configureproduct.tpl:170–197,578–602` 注入 `qty_stage`、sub区间和灰色range_none；[旧配置JS:94](../../public/themes/cart/qrccart/assets/legacy-default/js/configureproduct.js#L94) 校验倍数/区间并吸附有效点 | `ConfigurationPage.vue:232–248` number/range仅min/max，未设置qty_stage step或区间遮罩/吸附 | 用户可滑到原本无效的中间值，缺少即时原因提示；这是前端约束与反馈差异，本文不据此断言服务端接受非法订单 |
| F05 / P1 联动的完整范围 | 旧配置JS:29–85调用getLinkAgeList更新子radio；250行后处理高级seq/sneq规则与数量范围/禁用态 | 新 [safety.ts:88](../../resources/client/src/modules/commerce/safety.ts#L88)、114–140实现条件与离散choice过滤；`ConfigurationPage.vue:106–125` reconcile主动跳过数量/checkbox | **离散联动已经存在**；问题是数量结果范围未投影到min/max/区间控件、checkbox未统一协调，不应笼统称“没有联动” |
| F06 / P2 周期选择层级 | `configureproduct.tpl:397–411` 周期横向按钮，有 `cycle_discount` 折扣角标 | `ConfigurationPage.vue:375–391` 独立编号card，每个选项展示周期+基础价格，没有折扣徽标 | 周期可选，但客户优惠比较线索和原按钮层级变化 |
| F07 / P1 主机名和密码反馈 | `configureproduct.tpl:416–448` 主机名禁用显示+隐藏值；密码可显隐、有骰子生成；550–574及summary151行起即时检查密码规则 | `ConfigurationPage.vue:304–324` 主机名可编辑，password始终隐藏且无重生成入口；[CommerceCatalog.php:137](../../app/Services/Client/CommerceCatalog.php#L137) 只投影show/value，未给规则 | 原自动生成值仍保留，不应说“没有生成密码”；真正缺失为可见的生成/查看/规则反馈及主机名只读语义 |
| F08 / P1 自定义字段校验 | `configureproduct.tpl:355–390,515–547` 保留字段原类型、required/regexpr，blur加无效状态 | `ConfigurationPage.vue:326–372` 有required及textarea/dropdown/tickbox/password；其他统一text，无regexpr/blur错误定位 | 服务端失败前的字段定位与格式反馈缺失；不应为还原而把任意数据库正则直接无条件注入浏览器执行 |
| F09 / P1 每项价格/折扣解释 | [ordersummary.tpl:32](../../public/themes/cart/qrccart/ordersummary.tpl#L32) 展示基础价格/初装费、每个配置项价格/初装费、OS/国旗、折前总价、客户折扣方式与抵扣额 | `ConfigurationPage.vue:399–428` dl只有选项名称和值，单一sale_total和“含初装费” | 计价仍由服务端提供，但“为什么是这个价格”的费用分解消失，无法逐配置对照原summary |
| F10 / P1 固定购买入口 | `ordersummary.tpl:6–18,115–126` 桌面CTA定位摘要底部；移动为bottom0、height4rem固定总价+加入购物车，JS按mobile UA切换 | `ConfigurationPage.vue:556–559` 桌面sticky top6rem；<=1000概览变static，CTA随表单末尾 | 长配置页手机上看不到价格/购买入口；建议用响应式与safe-area恢复固定条，保留新quote过期禁用，而非照搬UA判断 |
| F11 / P2 计价与加入购物车状态 | 旧配置JS:235–242以HTML替换summary，配置改变后重新报价；原summary负责提交按钮 | 新 `ConfigurationPage.vue:135–166` 250ms合并报价、LatestRequest防旧请求覆盖；168–190加入/保存后转购物车 | 后者是应保留的工程改善；待恢复的是旧summary信息密度和交互反馈，不能为像素还原重新引入竞态/密码console输出 |

## 5. 购物车、付款与完成页：10 项差异

| 编号/优先级 | QRccart 原行为 | 当前 SPA | 对还原的影响 |
| --- | --- | --- | --- |
| K01 / P1 主次栏完全反转 | [viewcart.tpl:211](../../public/themes/cart/qrccart/viewcart.tpl#L211) 左col-md-8账户/认证/备注/支付，右col-md-4商品与提交；标题左3px蓝边，form-control40px直角（199–207行） | [CartPage.vue:162](../../resources/client/src/pages/commerce/CartPage.vue#L162) 左侧商品cards+备注，右20rem优惠码/网关/总价；353行grid，默认统一圆角拟态 | 核对商品与身份付款的视觉路线变了；统一SPA并不必然要求反转栏位，应明确这是改版而非还原 |
| K02 / P1 结算内身份确认 | `viewcart.tpl:229–410` 登录后显示姓名/电话/邮箱/地址/销售；游客同页切换注册/登录、手机/邮箱、验证码与自定义字段；[ViewCartController.php:298](../../app/Http/Controllers/Home/ViewCartController.php#L298) 认证后继续结算 | `CartPage.vue:85–112` 游客导航到独立login，redirect回cart后再提交；没有该账户确认区或同页注册切换 | 认证能力可复用独立页面，但原“同页完成”流程多一步，当前不能称全流程不变；需验证注册路径也保留return target |
| K03 / P1 余额/信用付款后置 | `viewcart.tpl:523–541` 下单前显示余额/信用，余额够付时预选；[ViewCartController.php:345](../../app/Http/Controllers/Home/ViewCartController.php#L345) 创建账单后按先前选择直接apply | [PaymentPage.vue:286](../../resources/client/src/pages/commerce/PaymentPage.vue#L286) 创建账单后才显示“使用余额/信用额支付”，用户再次点击 | 新功能**存在**，但选择时点、默认状态和完成步数改变；下单之前无法从购物车确认余额支付。恢复时仍须以服务端余额/权限为准 |
| K04 / P1 网关图像与确认流程 | `viewcart.tpl:547–559` 每行4个图片网关tile，无图退回title，active选中 | `CartPage.vue:270–286` 为文字select；付款页265–281为文字radio卡，333行再次显式确认 | 网关识别度和布局没有还原；显式确认、隔离供应商HTML与服务端轮询属应保留的安全边界 |
| K05 / P1 商品列表密度与展开 | `viewcart.tpl:594–626` 右栏max-height50vh滚动；conf_child可点击折叠（26–30行JS），编辑/删除为紧凑图标 | `CartPage.vue:162–218` 每件独立大卡，配置dl展开显示，没有折叠或限定滚动区 | 多商品/多配置时占屏显著增加，支付区位置与移动滚动成本都改变 |
| K06 / P1 单件价格分解 | `viewcart.tpl:630–666` 商品原价、客户折扣方式/金额、小计×qty分行显示 | `CartPage.vue:200–215` 单一商品金额（pricing+setup），右侧总计/优惠码 | 可下单不等于费用解释对等；商品级折扣信息被抹平，不应仅补一个“优惠码已使用”替代 |
| K07 / P2 数量更新方式 | `viewcart.tpl:602–607` 70px×33.33px输入+明确“更新”按钮；旧viewcart.js:3–15提交后刷新 | `CartPage.vue:77–83,200–210` input change立即mutation，无更新按钮 | 改动触发时机不同，失焦就更新；需显示更新中/失败状态并验证连续修改行为，不能只对最终qty断言 |
| K08 / P1 删除确认弹窗 | `viewcart.tpl:761–779` 站内居中Bootstrap modal，标题/正文/取消/确认；旧 [viewcart.js:82](../../public/themes/cart/qrccart/assets/js/viewcart.js#L82) 处理loader、结果toast | `CartPage.vue:73–75` 使用阻塞式 `window.confirm` | 对话框不可按主题控制圆角/字体/按钮状态，浏览器外观不统一；应恢复Vue站内确认组件及焦点管理，不必加载Bootstrap JS |
| K09 / P1 移动固定提交条 | `viewcart.tpl:179–188,713–758` 底部固定件数、总价、条款和CTA；桌面有独立摘要提交 | `CartPage.vue:432–435` 只有桌面sticky；<=1000 static，手机<=600仅堆叠商品详情 | 手机上的结算入口落在长列表末尾；与配置页同样应恢复固定操作区，并预留正文底部空间/safe-area |
| K10 / P1 受限下单的恢复动作 | `ViewCartController.php:371–377` status410/415给“去认证/去绑定”链接 | `CartPage.vue:113–116` 只errorMessage、清空展示数据并取消条款；没有业务码对应恢复链接 | 防线仍可拒绝下单，但用户不知道下一步；应以结构化业务码映射安全路由，不恢复拼接HTML错误文本 |

另外两项不应被误判为功能丢失：优惠码在新页仍支持应用/移除和错误反馈（`CartPage.vue:237–268`）；`terms` 在重载/变更时清零（39–68行）是重新确认当前服务端购物车的安全语义。不能为“保持选中”而允许旧条款状态批准已变更订单。

旧9个qrccart模板**没有专属支付页**，实际结算跳去 QRuser 的 `viewbilling`，见 `ViewCartController.php:366` 与 [viewbilling.blade.php:66](../../resources/views/clientarea/viewbilling.blade.php#L66)。对付款页的视觉还原应继续核对该客户中心页，不能编造一个被迁移遗漏的 `qrccart/payment.tpl`。

旧 `complete.tpl:4–46` 是“Seller Details / Company Document / Bank Details / Confirm Detail”的英文示例四步及占位句，没有真实订单摘要。新 [CheckoutCompletePage.vue:9](../../resources/client/src/pages/commerce/CheckoutCompletePage.vue#L9) 有回执、账单ID、权限对应的服务/账单入口，无回执时明确说明。这是功能改善，无需恢复与真实流程无关的假向导。

## 6. 旧与新的实际状态流

```text
旧通用目录：fid/gid/site URL → 默认首个子组 → 产品折扣/试用比较
             → 类型化选配 → 分项报价 → 加入购物车
旧结算：账户资料或同页注册/登录 → 下单前选余额/信用/图像网关
         → 条款+结算 → 按预选余额/信用执行 → QRuser viewbilling / service

新目录：一级首分类+全部子组（局部state）→ 单价商品卡
         → 通用配置表单+独立周期卡 → 最新报价 → 加入购物车
新结算：商品大卡 → 总价/文字网关 → 游客到login再回cart → 再提交
         → 创建账单 → payment中再选余额/信用或显式启动网关
         → 服务端支付结果确认 / 权限对应完成回执
```

这里的差异不是要求把身份、付款和供应商脚本混回一个旧控制器。可以共用原生 API 和独立业务状态机，同时把用户看见的分区、信息和关键操作位置还原；支付回调验签、余额原子性、revision/条款绑定、联系人orders/invoices权限、竞态防护必须继续保留。

## 7. V10：需独立列为产品能力范围，不能归为普通下拉框换皮

| 场景 | 旧源码的具体界面/交互 | 当前状态及限制 |
| --- | --- | --- |
| 云快速/自定义 | [configureproduct-v10-cloud.tpl:19](../../public/themes/cart/qrccart/configureproduct-v10-cloud.tpl#L19) tab；23–89国家/城市与推荐套餐，按CPU/内存/磁盘/IP/GPU展示 | 当前Configuration只有统一configoption。缺少套餐组及套餐/自定义双流，不能用任意通用product_type声称已还原 |
| 云磁盘表 | cloud.tpl:450–541区分系统/数据磁盘，类型/大小，多行增删及数量限制 | 没有专属数据结构和交互表；通用数字输入不是多盘行替代 |
| 网络与镜像 | cloud.tpl:136–191、416–444、551–710含普通/VPC、自定义CIDR、已有VPC、镜像、线路/带宽/流量/IP/防火墙 | 既有服务的CloudPanel/NAT/快照功能不等于购买时的V10资源选配 |
| DCIM机型表 | [configureproduct-v10-dcim.tpl:43](../../public/themes/cart/qrccart/configureproduct-v10-dcim.tpl#L43) CPU/内存筛选，270px高表格，55px单选列，CPU/GPU/参数/内存/磁盘与tooltip | 没有对应模型表、过滤器和多列比较；不能把展平select算作相同机型体验 |
| DCIM增值硬件 | dcim.tpl:79–175内存/磁盘/GPU开关、可重复id/num行、硬件数量大小约束 | 需要原购买能力与完整校验，前端虚构开关无意义 |
| V10费用与固定面板 | cloud.tpl:821–975、dcim.tpl:314–450有周期、配置/费用popover、优惠码、数量、立即购买；[mf_cloud.css:592](../../public/themes/cart/qrccart/v10/css/mf_cloud.css#L592)、mf_dcim.css:584为120px固定底栏；common [common_product.css:258](../../public/themes/cart/qrccart/v10/css/common_product.css#L258) 固定右侧360px、top138px，滚动后70px | 新通用摘要19rem/sticky不等价；原V10大标题28px/max1500也不同于新统一20px标题 |

**后端可用性边界：** [CommerceCatalog.php:143](../../app/Services/Client/CommerceCatalog.php#L143) 当前明确 `v10_module=false`，是正确的能力声明。旧 `v10/api/*.js` 使用 `/v10/host/product/{id}/mf_cloud/order_page|image|duration`、`/ssh_key`、`/security_group`、`/cart/v10/add|edit` 等独立协议，见 [mf_cloud.js:7](../../public/themes/cart/qrccart/v10/api/mf_cloud.js#L7)、37–73行，不能直接换前缀就接入新的 `/v1/client`。

本轮只读路由与这些wrapper交叉核对：42个原始method+URL写法；统一前导斜杠、参数占位后为**41种**，其中**37种没有相应专用路由**。其余四种同路径是GET country及GET/POST cart、POST pay；后面三种命中HTML/混合页面入口，不能据此断言符合旧V10 JSON协议。此数字只描述仓库当前注册路由，不证明外部模块服务不存在；没有实测外部V10端点。应先决定接入真实模块协议或明确暂不支持，再谈等价还原，避免展示会失败的VPC/硬件下单控件。

## 8. 不应“恢复”的旧无效或不安全实现

- `viewcart.tpl:31–106` 有批量选择/删除JS，但真实批量按钮在703–705、741–743行被注释，未见配套son_check选择控件。**不能把SPA缺少子集选择当成已确认旧功能回归。** 新checkout对当前cart.items/revision的约束应保留。
- V10模板确有“继续购物/结算”dialog标记（cloud980、dcim453），但实际加购物车成功时 `cartDialog = true` 被注释：[v10/js/mf_cloud.js:2011](../../public/themes/cart/qrccart/v10/js/mf_cloud.js#L2011)、mf_dcim.js:1850；实际为保存sessionStorage、toast后转cart。不能要求恢复一个未激活的成功弹窗。
- 旧ordersummary的密码console输出、未经净化的description/HTML错误拼接及直接执行供应商HTML不属于需要保留的视觉契约。新RichText净化、支付隔离、服务端权威金额/状态、权限对应导航应保留。
- `topbar.css` 后部还有 `.package-box` 等未被product.tpl引用的布局；未加载/未命中的样式不能当成实际旧商品目录。旧通用配置需以第1节的真实script入口为准。

## 9. 浏览器基线建议与修复次序

先用隔离固定夹具拍旧页，再在相同数据和主题开关下拍SPA；不调用生产结算或外部供应商。代表路径和必须覆盖的状态如下。

| 对照页 | 固定夹具与视口 | 需保存的证据 |
| --- | --- | --- |
| `/cart?fid=<分类>&gid=<子组>` ↔ `/client/catalog` | 至少两个分类、每类两个组、4个以上商品；折扣/试用/缺货各一个；1440×1000、768、375×812 | 首组默认、组介绍、URL恢复、四列/三列、价格信息、公告开关；product title/price/card computed styles |
| `/cart?action=configureproduct&pid=<商品>` ↔ `/client/catalog/<id>/configure` | option2/5/6/12/20、qty_stage>1、两个不连续数量段、seq/sneq、自定义字段regex、周期折扣；桌面/375px | 一项项切换前后截图，OS家族/版本、地区图标、子联动、无效区、密码操作、分项报价、手机固定条 |
| `/cart?action=viewcart` ↔ `/client/cart` | 游客与已登录各一组；至少3件多配置商品；余额足够/不足、信用可用/禁用、两种网关、优惠码 | 同页身份流程、商品折叠/滚动、数量更新、删除确认、费用解释、协议确认、移动底栏；付款只用测试替身 |
| QRuser `/viewbilling?id=<测试账单>` ↔ `/client/payment/<id>` | 未付/余额抵扣/信用/网关失败/支付中/已付；主账号及权限受限联系人 | 页面分区与网关logo、真实可用操作；同时验证不跳过确认、失败可恢复、无越权入口 |
| V10三种模板 | 仅在隔离fixture渲染器提供确定数据；先标明后端未支持 | 模型/磁盘表、费用popovers、120px底栏、360px预览。**不要以猜测URL冒充已在线可运行的旧V10页** |

每组保存：旧/新HTML、资源加载顺序、主题配置、数据夹具、computed font-size/line-height/padding/radius/shadow、关键容器rect和状态转换；等待字体/图片稳定。现有功能测试和构建成功只能证明契约或编译，不证明视觉/交互对等。

建议按以下顺序收敛：

1. 先定目录/选配/结算的信息结构基线，恢复分类URL、组介绍、促销/试用与费用分解；这些项决定API投影，先改阴影不能解决。
2. 恢复类型化配置组件、数量段与联动反馈、密码/字段验证，并保留现有服务端校验与最新报价保护。
3. 恢复移动固定操作条、站内删除确认和410/415恢复动作，再对齐商品卡、网关、表格与字号/间距；统一布局仍维持同一应用、同一认证。
4. 将V10购买定义为单独待实现能力，并明确真实后端接入与验收数据；通用选配及已开通资源管理不能作为其完成证据。

本报告共列 **29项** 目录、配置及结算的源码差异/判定，另覆盖V10专属结构。当前实现的安全与原生化收益可保留；下一轮应以逐区和逐状态还原完成度作为验收标准，而非仅以“接口可用、组件齐全、测试通过”替代体验还原。
