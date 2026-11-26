# 后台添加订单／账单付款周期加载排查

## 故障与旧版依据

用户附件异常为 `in_array(): Argument #2 ($haystack) must be of type array, null given`，发生于 `Home/CartController::getOptions()`，由 `Admin/OrderController::setConfig()` 调用。空值是控制器属性 `$allowSystem`，当前 `config('allow_system')` 本身为完整数组。

后台选择产品的实际顺序：

1. `GET /admin/orders/set_config?pid=...` 获取产品及可配置项。
2. 上一步 `status === 200` 后才请求 `GET /admin/order/create_page?uid=...&pid=...&flag=1`。
3. 使用 `data.product.cycle` 的 `{value,label}` 填充付款周期，再请求报价。

因此第一个接口抛异常会使第二个接口根本不发出，页面表现为付款周期无法加载。

新旧 AddOrder 前端 bundle 内容完全相同，SHA256 为 `4f72d0200acc51b50accb3f6f195973d1bec15f57468d7f14f402dcc983f5946`。本次没有修改前端或计费周期规则。

对照文件：

- 旧版 `/www/wwwroot/zjmf/vendor/thinkphp/library/think/Controller.php:61`：构造时依次准备 App、Request、View，再执行动态 `initialize()`。
- 旧版 `/www/wwwroot/zjmf/app/home/controller/CartController.php:23`：在 `initialize()` 设置系统名称、图片目录等属性；`getOptions()` 同样直接使用这些属性。
- 旧版 `/www/wwwroot/zjmf/app/admin/controller/OrderController.php:907`：`setConfig()` 的调用和返回结构相同。
- 旧版 `/www/wwwroot/zjmf/app/admin/controller/BaseController.php:17`：独立准备请求、模板后执行初始化，没有调用父构造。
- 旧版 `/www/wwwroot/zjmf/app/openapi/common.php:53`：`home_system_lang()` 返回前台语言字典的 `zh-cn` 项。

## 修复

1. `app/Compat/Think/Controller.php` 恢复构造后的 `initialize()` 调用，并先设置 `$app`、Request、View。Cart 的 `allowSystem/system/imageaddress/osIco` 随控制器创建正常赋值。
2. `app/Http/Controllers/Admin/BaseController.php` 按旧版独立构造，保留 `_initializeView()` → View 初始化 → `initialize()` 顺序，避免父构造恢复初始化后后台执行两次。
3. `app/Compat/Cmf/controller/HomeBaseController.php` 恢复旧版已有的 `$lang` 属性。
4. 补入 OpenAPI 登录初始化所需的 `home_system_lang()`；旧前台字典中实际使用的 137 个中文键逐项原样迁入 `resources/legacy_config/home_lang.php`。字典使用独立 `home_lang` 配置名，避免覆盖后台字典。

没有使用 `(array) $this->allowSystem` 或空数组默认值掩盖初始化缺失；名称识别的普通类型 OS 仍走旧版系统分组逻辑。

## 同类检查范围

| 位置 | 原问题或恢复的行为 | 验证 |
| --- | --- | --- |
| Home Cart | 系统识别数组和图片路径未赋值 | 真实嵌套控制器及配置加载回归通过 |
| Home News / Certification | 新闻、实名图片路径及实名类型未初始化 | 控制器构造回归通过 |
| OpenAPI Login | 初始化依赖的 `home_system_lang()` 未迁入 | 字典及控制器构造回归通过 |
| Admin Base | 全局恢复初始化可能造成重复调用和顺序变化 | 独立构造回归证明仅执行一次，模板顺序保持 |
| Home Dcim / OpenAPI Host | 初始化内包含二验、实名等前置检查 | 隔离通过分支回归；保留真实中间件、构造、初始化，最终设备动作替换为探针 |
| Home Contract / OpenAPI Affiliate / Api Install | 初始化内含功能开关、版本或安装门禁 | 已对照源码，未调用业务操作验证 |

未登录请求在控制器初始化前被中间件拒绝。隔离认证用例验证初始化使用中间件写入的可信 `uid/is_api`，不接受伪造同名参数。生产环境没有触发设备动作、二验缓存消费或账单创建。

另记录一项独立的请求兼容差异：旧 ThinkPHP `Request::action(false)` 默认返回小写动作名，当前 shim 保留方法名大小写。Home Dcim 中对 `hardoff/crackpass` 等名字的转换依赖此差异；OpenAPI 部分动作名单在旧版自身也存在命名不一致。本次未改动 Request 的全局动作命名规则，不将该静态发现表述为已完成的认证验证。

## 验证结果

- 修复前生命周期回归：2 失败、1 通过；修复后通过。
- 新增 15 个回归用例：生命周期／路径／语言 4 项，产品配置及付款周期 8 项，初始化认证顺序 3 项。
- 配置场景包括普通配置和价格、自定义字段、按名称识别 OS（`option_type=1`）、机房、数量、无配置组；周期包括免费、零价一次性、周期负价隐藏／零价可用、追加试用。
- 完整隔离测试：`316 passed (2036 assertions)`。数据库为 SQLite 内存库，缓存和会话为 array，队列为 sync，邮件为 array；全部用 `www` 运行。
- 路由检查：1683 条，两个加载接口均为 `GET|HEAD`。
- 8 个本次 PHP 文件语法检查及 `git diff --check` 通过。
- `storage/`、`bootstrap/cache/` 相关运行目录仍为 `www:www`、775。

真实数据只读核验使用 `/tmp/zjmf-order-config-readonly.php`：33 个产品均成功执行配置加载和周期加载，其中 26 个带配置项，33 个有可选周期；总共 1777 条 SELECT，0 个错误、0 次非 SELECT 尝试。通过 `beforeExecuting` 在执行前拒绝非 SELECT 语句，仅输出计数。

真实数据核验直接调用两个控制器 action，省略后台认证构造（该既有构造会更新 `last_act_time`）；购物车控制器正常构造。它不等同于浏览器全流程验收。真实 HTTP 路由契约在 SQLite 回归中验证；未提交创建订单、生成账单或开通主机请求。包含 `exit` 的初始化拒绝分支本次未动态验证。

完整测试仍有原有 PHP 8.4 动态属性弃用提示；路由列表有原有 OpenAPI 文档类参数顺序弃用提示。它们不影响本次通过结果，未扩改相关代码。
