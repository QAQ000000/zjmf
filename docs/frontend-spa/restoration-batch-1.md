# QRuser / qrccart 还原修正：第一批

日期：2026-12-01。基于 `25e8f49` 的只读审计，本批恢复公共骨架、认证、仪表盘和普通购买闭环，并统一浮层。旧主题和旧入口保留；Vue 仍在单一 `/client/` 应用中，通过同源 `/v1/client` Bearer API 工作。

## 已实施的还原

| 对象 | 本批实现 | 保留的业务边界 |
| --- | --- | --- |
| 公共布局 | 230px 侧栏、250px 正文偏移、70px 折叠、992px 移动断点；当前导航祖先展开、图标/纯文本标签；用户下拉和快捷入口 | 菜单权限仍由原有服务器投影与前端权限裁剪共同控制；外链协议校验保留 |
| 排版与材质 | 正文13px、表格12px、控件字体、16px页标题、20px卡片内距；正向卡片阴影、独立拟态控件；浅色语义变量 | 不加载旧 jQuery/Bootstrap JS，不运行主题注入脚本；不增加暗色皮肤 |
| 登录/注册/找回 | 登录800px插画与376px表单、手机密码/验证码二级切换；注册和找回恢复居中单栏，独立标题条/输入高度；移动登录贴边 | 原有登录API、验证码、OAuth、二次验证、返回路径及密码显隐保留 |
| 仪表盘 | 账户横条、左8/右4，安全四格、已开通导航分组、资源表/到期排序、推广入口；右侧新增统计、余额环、公告时间线 | 私有字段按profile/products/invoices分别裁剪；未授权金额/安全状态为null，不假装为0或已绑定 |
| 商品目录/选配 | 删除额外宣传区，首分类与URL恢复、三行分类、桌面四列；现价/原价/试用，类型化选项、OS/地区、数量区间与逐项费用；手机64px固定操作条 | 仍使用服务端报价、显式配置、旧请求版本保护与仓库已有商品能力 |
| 购物车 | 左侧单一订单面板内账户→备注→付款→优惠码、右商品/摘要；商品配置可展开、支付图标、余额/信用意图；手机80px固定结算条 | 提交仍包含明确positions/revision；付款意图仅绑定成功回执，账单页另行确认，不自动扣款 |
| 浮层与反馈 | UiDialog、Confirm、Toast单一实现；24处原生confirm替换；二次验证/救援/移动抽屉复用，清除废弃模态CSS | 目标/版本在异步确认前捕获、确认后复核；保留内联aria反馈，不自动重放破坏性操作 |

`UiDialog` 使用body Teleport和栈管理：小/中/大业务尺寸、顶层Esc、Tab/Shift+Tab约束、背景inert、滚动锁与焦点归还；pending期间禁止误关。主题确认默认聚焦取消，换页取消未决确认。Toast独立于inert背景，计时器和重复消息统一管理。

构建验收还发现顶栏声明顺序会使压缩后的CSS仅剩`-webkit-backdrop-filter`，Chrome实际计算为`none`；已调整为前缀在前、标准属性在后，并保留浏览器对`blur(5px)`的严格断言。

## 数据与查询契约

- 仪表盘保留既有`hosts/tickets/unpaid/balance/currency/unread`，仅增加白名单展示数据。资源与数量使用常数次批量查询，6条与20条主机夹具都只有2条host查询、1条clients查询；当前请求客户记录仍会在写后失效。
- 产品分组来自`Menu::getOneNavs('client', null)`中`nav_type=2`的`relid`商品集合；组ID为导航ID，链接使用`/services?cate_id=...`，没有误当商品groupid。
- 旧SSR近期数量来自Active主机`create_time`；旧`accounts30`实际复用7天窗口。新API的`activity.payments30`明确统计30天入账，文案同步为“30天内入账金额”。旧SSR字段及接口保持原样；`finance.monthly_total`为本月入账，未称消费。
- `unpaid.amount`继续保留原有全期值，新增`unpaid.month_amount`供旧版当前月余额环使用。
- 购物车新增`account/finance`只读展示投影。访客为null；非profile联系人不含主账户邮箱/手机/地址；非invoices联系人不含余额/信用数据。GET购物车仍可能维护既有cart_session，没有将其误称为完全无写入的接口。
- 商品目录仅增加公开原价/试用摘要，选配仅增加密码生成/校验策略白名单，不返回商品内部配置、其他客户组价格或密钥。

## 验证结果

| 验证 | 实测结果 |
| --- | --- |
| `www` 全量 `php artisan test`，CLI OPcache/JIT关闭、512M | 2,648 Passed、55,109 Assertions、24 Skipped，493.14s；无错误/失败/Risky |
| 客户端 `npm test`、TypeScript/Vite生产构建 | 175/175通过；类型检查与构建成功 |
| SPA隔离浏览器 | 139项通过；1440/390各47个模块页及购买、付款、云操作、焦点/键盘闭环 |
| 旧新截图与几何对照 | 48张，1440/992/390和Android UA；新SPA无JS错误、404、失败请求、页面溢出或损坏图片 |
| 后台 `npm test` | 31/31通过 |
| `route:list --except-vendor` | 1,916条，与本批基线相同（原1,664 + SPA/API252） |
| 文件权限 | storage与bootstrap/cache全树无属主偏差；结果缓存www:www/0644 |

24项跳过均为隔离环境门禁：账单并发7项（`ZJMF_BILLING_TEST_MYSQL_SOCKET`）、佣金并发3项（`ZJMF_AFFILIATE_TEST_MYSQL_SOCKET`）、下单并发4项（`ZJMF_CHECKOUT_TEST_MYSQL_SOCKET`）、DCIM并发7项（`ZJMF_DCIM_ADD_ON_TEST_MYSQL_SOCKET`）、安装/备份恢复各1项（`ZJMF_INSTALL_TEST_MYSQL_SOCKET`）；Redis隔离1项因www的PATH未找到redis-server且未设置`ZJMF_TEST_REDIS_SERVER`，phpredis已加载。没有连接生产服务替代这些门禁。

## 浏览器验收范围

隔离浏览器使用内存API夹具与固定浅色配置`round/Nitai/Xuhua/LoginCardXuhua/LoginNo=1, OpenNight=0`，购物车另启用`cartround=1`；不是生产主题配置。旧页面通过SQLite `:memory:`、array缓存/Session、空Hook与仓库现有模板夹具渲染；不连接业务数据库，不触发真实供应商、SMTP/SMS或支付。

冻结构建入口为`assets/index-DYSqSNWv.js`，SHA256为`a45589f6049d7b5e9f1c3e4e0c59c88741b272f364da66b1f52b425d89c825d9`。旧主题取本批前应用基线`04a0b58`；246条关键区域记录保存在[尺寸CSV](restoration-batch-1-measurements.csv)。本机完整HTML、加载资源指纹、计算样式、21张逐页并排图及4张contactsheet位于忽略的`output/playwright/theme-fidelity-batch1/`，不纳入Git。

| 关键区域 | 旧版 | 本批Vue |
| --- | --- | --- |
| 1440登录卡 x/y/w/h | 932 / 231 / 376 / 438 | 相同 |
| 1440注册/找回 x/y/w | 366 / 68 / 708 | 相同 |
| 1440展开侧栏宽 | 230 | 230；可折叠至70 |
| 1440商品分类区域高度 / 商品卡高度 | 282 / 368 | 282 / 369 |
| 390注册/找回 x/y/w | 13.66 / 58.5 / 362.69 | 相同 |
| 390登录卡 y/h/中心 | 248 / 348 / 422 | 243 / 358 / 422 |
| Android选配固定栏 y/h | 780 / 64 | 相同 |
| Android购物车固定栏 y/h | 764.47 / 79.53 | 764 / 80 |

**仍有可见差异，不是逐像素验收通过。** 注册/找回的可见表单高度分别多35.97/19px；移动商品卡多12px；正文起点相差约2.5px。普通选配左卡多37px、右汇总多135.31px，购物车右汇总多110.11px，包含现有Vue的说明、数量和行项目排列差异。认证页保留SPA返回入口、区号选择和密码显隐，仍使用当前API可用能力；用户中心移动开户/安全提醒的呈现及部分文案/标签仍需继续对齐。旧访客主题另有9条既存`tthetop=null`脚本错误，未把这些旧错误作为Vue需要复刻的行为。

本批不宣称审计76条分项全部解决。服务列表默认多选范围/列序/批量菜单、按产品类型的详情首屏，以及续费/升级/重装等完整业务模态，仍需后续逐页还原。V10仅采用仓库已有能力；未虚构VPC/额外磁盘等缺失接口。安全净化的富文本、隔离支付文档、JWT、联系人权限与主机所有权继续作为边界，不照搬旧脚本执行模型。

## 提交与产物

仅提交本批源码、回归测试、验收记录及由该源码构建的静态发布文件。保留工作区原有chmod差异、主题演示/压缩包/备份杂项，不纳入提交，不推送。源代码提交先于静态产物发布，`public/client/release.json`记录实际源提交，旧哈希资源按现有发布机制保留供已打开的页面使用。
