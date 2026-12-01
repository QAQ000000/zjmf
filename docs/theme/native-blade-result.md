# QRuser / qrccart 原生 Blade 交付说明

> 本文记录该批次的交付状态。旧渲染器与冻结夹具的后续清理见[第 5 批收口](native-blade-final.md)。

> 本文记录 `5fb041a` 的首次原生化交付。后续多主题第 1 批已将视图移至 `resources/views/themes/`，并清理 public 下的主题 TPL；当前安装与继承约定见 [多主题说明](native-blade-multitheme.md)。

## 模板维护入口

`resources/views/clientarea/` 与 `resources/views/cart/qrccart/` 为这两个主题的模板真相源。
不要再修改 TPL 后批量覆盖这些手工维护的 Blade。静态 CSS、JavaScript、字体和图片
继续从原 public 主题目录加载，本轮没有修改这些资产或旧 TPL 文件。

`scripts/tpl-to-blade.php` 仅是第三方旧主题的离线迁移工具，测试生成结果存放临时目录；
前台请求不调用转换器，不检查对应 TPL 是否存在。

## 渲染和数据职责

- `BladeRenderer` 只选择视图、资产根目录、整页/片段布局及请求展示数据，然后调用
  Laravel `view()->render()`。没有缓冲后替换、手动编译路径、生成前缀、HTML 后处理
  或全局 `View::share('Think', ...)`。
- `clientarea.layouts.app` 保留原页头、正文、页脚节点顺序，并提供 styles/scripts 栈；
  `auth` 复用原认证页条件，`fragment` 用于 AJAX。购物车布局继承同一 Blade 外壳，
  页头/页脚明确使用 QRuser 资产根目录，正文使用 qrccart。
- `includes/csrf` 在模板页头生成 token meta 与 browser-csrf.js；不再事后修改 HTML。
- 共享 alert、notifications、tablefooter、tablesearch、verify、pay、modal、secondVerify
  等均是普通 Blade include，通过具名数组传参；没有 output buffer 或占位符字符串替换。
- `ThemeComposer::compose` 提供夜间模式与语言选择展示数据，不修改全局时区；
  `navigation` 读取公共导航；`ticketHelp` 批量装配分类和文章；`cartNavigation`、
  `cartConfiguration` 装配选中的分类与 OS 分组，保留旧选配器的空字符串和 URL 选择语义。
- `ThemePresentation` 提供头像 URL、下载图标、OS 图标映射。
- 普通文本使用 Blade 转义，完整 JSON 使用 Laravel `Js::encode`。
  `ThemeOutput` 只处理安全 URL、嵌套 HTML 属性及已有内联 JavaScript 字符串片段；
  片段编码不能机械替换成完整 `@js()` 表达式，否则会破坏旧脚本的字符串拼接协议。
- 样式和脚本保持原来的 DOM 位置及加载顺序。可以安全移动的订单摘要已使用
  `@push('styles')` / `@push('scripts')`，其余既有页内资源保留位置，避免改变层叠顺序。

其他主题、插件、自定义 view_path 和 web 页头模式继续走原兼容边界，不在本轮移除。
旧引擎中仅删除不再使用的“TPL 包装已编译 Blade 正文”扩展，原 TPL 编译器继续可用。

## 回归方法

QRuser 交付测试直接渲染仓库模板，取消临时转换目录覆盖；转换器只保留独立夹具测试。
QRuser 的 126 个原页面/片段和 qrccart 的 9 个页面/片段与旧引擎比较：保留节点顺序、
属性、表单字段、CSS、脚本内容、Vue v10 插值和资源顺序。仅规范化格式空白、无效 HTML
注释、CSRF 随机值及等价 Unicode/slash 编码，不删除实际 script/style 内容。

新增检查逐个编译所有交付 Blade 并通过 PHP Token 语法解析；禁止生成标记、缓冲替换、
Think 调用、裸 PHP、全局 Think 数据及 HTML 注释中的 @php。六个核心 SSR 路由在临时
public 目录完全没有 TPL 文件的情况下仍须返回实际内容和唯一 CSRF 标记。
另覆盖通知/验证码的脚本注入边界、跨次渲染数据隔离以及 OS 分组选配契约。

真实站点匿名验收范围为登录、注册、找回密码、购物车，1440px / 390px 共 8 次访问：
全部 HTTP 200，CSRF 各一份，无 JavaScript 异常、缺失本地资源、横向溢出。
与重构前归档截图比较，移动端登录和购物车像素一致；桌面端仅侧栏动画图标存在帧差，
差异范围分别为 (25,108)-(42,126) 和 (25,108)-(42,125)。
已登录业务和支付/设备写操作以隔离数据库 Feature 测试验证，没有在真实业务数据上操作。

## 验证记录

2026-12-01 最终验证（www 用户，临时 PHPRC 关闭 CLI OPcache/JIT，memory_limit=512M）：

| 检查 | 结果 |
|---|---|
| `php artisan test` | 2,537 passed / 56,025 assertions，0 errors / failures / risky，24 skipped，415.80s |
| `php artisan view:cache` | 所有 Blade 预编译成功；140 个主题视图另经 TOKEN_PARSE 校验 |
| `php artisan route:list --except-vendor` | 1,664 条，与基线一致 |
| 实际 modal.js Node 回归 | 15/15 |
| 实际登录二次验证脚本 Node 回归 | 23/23 |
| 真实浏览器匿名页面 | 桌面/移动 8/8 |
| storage、bootstrap/cache、PHPUnit 缓存属主 | www:www |

24 项均为既有环境条件跳过，没有新增跳过规则：

| 测试类 | 数量 | 缺少的隔离环境 |
|---|---:|---|
| AdminManualInvoiceMysqlConcurrencyTest | 7 | ZJMF_BILLING_TEST_MYSQL_SOCKET |
| AffiliateCommissionMysqlConcurrencyTest | 3 | ZJMF_AFFILIATE_TEST_MYSQL_SOCKET |
| CheckoutOrderMysqlConcurrencyTest | 4 | ZJMF_CHECKOUT_TEST_MYSQL_SOCKET |
| DcimAddOnMysqlConcurrencyTest | 7 | ZJMF_DCIM_ADD_ON_TEST_MYSQL_SOCKET |
| InstallAndUpgradePolicyTest | 1 | ZJMF_INSTALL_TEST_MYSQL_SOCKET |
| DatabaseBackupMysqlRecoveryTest | 1 | ZJMF_INSTALL_TEST_MYSQL_SOCKET |
| AdminCacheIsolationTest 的独立 Redis 实例用例 | 1 | www 环境中可发现的 redis-server / phpredis |

完整测试日志和 JUnit 位于本机 `/tmp/zjmf-native-blade-full.{log,xml}`，浏览器证据在
`output/playwright/native-blade/`；这些运行产物不纳入 Git。原有无关权限差异及未跟踪文件保留。
