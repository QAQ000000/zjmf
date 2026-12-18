# ThinkPHP 5.1 → Laravel 13 迁移说明与已知限制

## 1. 兼容层架构摘要

- **查询构造器**：[ThinkQueryBuilder.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Support/ThinkQueryBuilder.php) 与 [ThinkDbBridge.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Support/ThinkDbBridge.php) 兼容 ThinkPHP 5.1 链式调用（`alias`、`field`、`leftJoin`/`__TABLE__`、`orderField`、`orderRaw`、`page`/`limit` 顺序无关分页、`update(['id' => ...])` 主键自动定位、`cursor()` 数组行）。
- **模型兼容**：[Model.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Compat/Think/Model.php) 保留静态 `Model::get($id)` 返回单条模型、`Model::save($data, $where)` 条件/主键更新，并透传查询链。
- **请求与校验**：
  - [Request.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Compat/Think/Request.php) 支持 `/a`、`/d`、`/f`、`/b`、`/s` 类型修饰符，且 `uid`、`contactid`、`uname`、`is_api`、`admin_id` 等身份字段只读取可信上下文，不接受输入参数伪造。
  - [Validate.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Compat/Think/Validate.php) 兼容数组规则、动态场景方法（`scene<Name>()`）、`only()`/`remove()`、`{%LANG_KEY}` 翻译，以及 `number|max:N` 按字符长度校验。
- **模板与插件**：
  - Laravel Blade 渲染官网、客户中心、购物车、后台 SSR、noVNC 及插件模块。主题视图位于 `resources/views/themes/`，插件视图随插件存放。见[原生 Blade 迁移收口](theme/native-blade-final.md)。
  - [PluginManager.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Services/PluginManager.php) 通过 `shd_hook_plugin` + `shd_plugin` 分发已启用插件的 Hook。
- **队列与命令**：[Queue.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Compat/Think/Queue.php) 与 [LegacyThinkJob.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Jobs/LegacyThinkJob.php) 适配旧版 `fire(\think\queue\Job $job, $data)` 任务；`zjmf:cron` 接入旧 `Cron::execute()`。

## 2. 已知限制与不兼容项

### 2.1 PHP 7.2 ionCube 加密插件（已移除）

以下 4 个 `addons` 插件（共 19 个文件）在原版 3.5.8 中使用 PHP 7.2 ionCube 加密，PHP 8.4 的 ionCube Loader 不支持直接执行 PHP 7.2 编码文件，已从仓库中移除：

- `public/plugins/addons/expired_auto_delete_bill/`
- `public/plugins/addons/expired_ip_log/`
- `public/plugins/addons/export_excel/`
- `public/plugins/addons/product_divert/`

[ZjmfServiceProvider.php](file:///www/wwwroot/mf/zjmf-laravel13/app/Providers/ZjmfServiceProvider.php) 在自动加载阶段仍保留对 `ionCube` / `HR+` 加密文件的安全跳过保护，避免后续放入不兼容加密插件时引发 `Fatal error`。

### 2.2 已注释的历史遗留死路由

以下 6 条路由在原版 3.5.8 与 3.7.6 的控制器中均无对应实现方法，已在 [routes/home.php](file:///www/wwwroot/mf/zjmf-laravel13/routes/home.php) 中注释（按 404 处理）：

- `order_list`（`PayController::orderList`）
- `finance_record`（`UserInvoiceController::financeRecord`）
- `consume_record`（`UserInvoiceController::consumeRecord`）
- `cart/advanced_config`、`cart/set_config_post`（`CartController`）
- `/cart/check_promo_code`（`TestController::checkPromoCode`）

### 2.3 其他注意事项

- **旧支付网关**：PayPal 驱动已下架，升级会停用旧登记并清除关联的默认支付选项。旧账单及交易记录保留，未付账单可另选已启用的网关。旧 PayPal 回调停止接收，升级前需核对尚未完成的 PayPal 交易。
- **已移除的内置支付通道**：本地支付宝/微信（`ali_pay`、`wx_pay`）、四个易支付变体（`epay_*`）与两个线下模板（`user_custom`、`user_custom16`）已从仓库移除。升级及 `migrate --force` 会把对应 `driver_lifecycles` 标为退役、停用残留 `plugin` 行并清空指向它们的 `clients.defaultgateway`；现有账单与交易记录保留。
- **旧代理下载**：移除 `mf_finance` 和 `mf_finance_dcim` 下载包，原 `/api/product/{id}/resource` 返回 410。若在旧目录上覆盖部署，需要从 Web 根目录移除这两个旧 ZIP 文件。现有 DCIM、DCIMCloud 的供应商协议继续使用。
- **遗留插件分类**：移除未接入驱动的 `firewall` 和 `automatic` 分类。
- **第三方登录**：旧版 QQ 和微博登录已退役，内置驱动保留微信和支付宝。升级后保留旧配置与账号绑定，残留的 QQ 和微博插件文件也不会被加载。原来使用这两种方式的客户和管理员需改用其他已启用的登录方式。
- **空字符串保留**：[bootstrap/app.php](file:///www/wwwroot/mf/zjmf-laravel13/bootstrap/app.php) 已移除 `ConvertEmptyStringsToNull`，以适配 `shd_*` 表中的 `NOT NULL DEFAULT ''` 字段。
- **Cookie 兼容**：历史代码中使用 `think_cookie()`（而非 Laravel 返回 `Cookie` 对象的 `cookie()`）。
- **认证边界**：`routes/admin.php` 与 `routes/openapi.php` 必须在 `routes/home.php` 之前注册，防止前台 `{html}` 兜底路由吞掉 API 或后台路由。
