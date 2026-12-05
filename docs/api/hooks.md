# 插件事件、接口与调用契约

本文按 2026-12-05 当前源码整理，覆盖 `app/` 内的 `hook`、`hook_one`、`Hook::listen` 和已明确绑定到这些入口的回调。目录依据实际调用点生成，保留旧入口转发与职责服务的区别；不把转发闭包再算一次业务事件。模板、插件 SDK、数据库或扩展代码可另行触发事件，不在这份 app 静态调用清单内。文档只说明源码契约，不代表已对所有插件做运行验收。

## 调用入口与分发行为

| 接口 | 实现与当前行为 |
| --- | --- |
| `hook(string $hook, mixed $params = null): array` | [helper](../../app/Support/helpers.php#L34) 调用 [PluginManager::hook](../../app/Services/PluginManager.php#L18)，返回所有非 null 插件响应的顺序数组 |
| `hook_one(string $hook, mixed $params = null): mixed` | [helper](../../app/Support/LegacyFunctions/Cmf/Framework.php#L54) 仍执行完整 `hook()`，最后只取首个非 null 响应；无响应返回 null；不会在第一个插件后停止 |
| `Hook::listen(string $tag, mixed $params = null, bool $once = false)` | [兼容 facade](../../app/Compat/Think/facade/Hook.php#L9) 同样先执行全部插件；once 只影响最终返回数组还是首个响应 |
| `Hook::exec(string\|array\|object $class, mixed $tag = '', mixed $params = null)` | [直接调用接口](../../app/Compat/Think/facade/Hook.php#L15) 对字符串类或 `[类名, 方法]` 使用容器实例调用；缺省方法是 run；有效载荷为 `$params ?? $tag`。签名虽接受 object，当前未实现 object 分支，返回 null |
| `zjmfhook(name, module, data, method)` | [插件方法 helper](../../app/Support/LegacyFunctions/Common/Plugins.php#L63) 解析供应商类后调用 `Hook::exec`；认证类的无效配置返回错误，不是下表的广播事件 |
| `shook(name, data)` | [旧网关入口](../../app/Support/legacy_home_common.php#L3) 查网关类/方法后直接调用 `Hook::exec`，不是按 hook_plugin 分发 |

`PluginManager` 只从启用的 `hook_plugin.status=1` 映射读取插件，按 `list_order ASC` 顺序处理；关联到的 plugin 状态非 null 且不是 1 时跳过。module 为空时回退 addons。每次分发新建插件实例，事件名经 Laravel `Str::camel` 转为方法名，例如 `before_module_create` → `beforeModuleCreate`；不存在该方法但有 run 时回退 run。null 响应省略，`false`、`0`、空字符串和空数组响应均保留，分发器不自动合并 payload、不识别业务拒绝，也不自动停止后续插件。

事件配置查询异常时返回空数组；插件构造或业务方法抛出的异常不由 `PluginManager` 统一吞掉，是否捕获、回滚或记为履约失败取决于具体调用点。数组参数不是以引用传给插件；需要过滤/阻断的调用方明确读取返回数组。不要从 before/after 名字推断统一的事务或通知保证。

[SiteDataCache](../../app/Support/SiteDataCache.php) 缓存的是映射元数据，不缓存插件运行结果。hook_plugin/plugin 写入使 hooks 代际失效；事务内使用隔离的请求缓存，共享失效在提交后发布。相同事件连续调用仍执行插件。旧控制器绑定闭包、Context 和 CronEffects 只保留原命名空间/覆写解析，不构成第二次事件分发。

## 返回值与时机中容易混淆的差异

| 事件或流程 | 调用方实际消费方式/时机 |
| --- | --- |
| `before_module_*` | Host 多数动作依次合并数组响应到本地 hook 参数，再检查 `exit_module`；实际驱动接收的参数由各动作决定，并非分发器自动覆盖所有模块参数 |
| `pre_cart_product_config` | Home 与 OpenAPI 都经 `hook_one` 取首个非 null 响应；仅 truthy 响应替换 options，空数组/false 不替换 |
| `custom_field_save` | 逐个响应取 `value` 并转字符串，后面的响应可以覆盖前面的值 |
| `client_details_validate` | 创建入口检查返回数组的首项是否非空，并组合错误消息；不等价于通用 false 表示拒绝 |
| `after_shop_add_promo` | 使用 `hook_one`，响应 status 非 200 时返回该优惠码拒绝 |
| `email_code_send_limit` / `sms_send_limit` | 发送限制接口检查数组 status；邮件接口仅当首结果严格等于 false 才调用旧 sms 限制回退 |
| `before_email_send` | 当前邮件入口忽略返回值，随后调用发送插件/PHPMailer；不是任意改写 subject/content 的统一过滤器 |
| `invoice_paid` | 至少有两种字段拼写：支付入口用 `invoice_id`，履约步骤用 `invoiceid`。同一账单可能经过入口与持久履约两处调用，接收者应按具体来源处理，不能假定一个事件只调用一次 |
| 信用额支付的 `invoice_paid` | [CreditLimitSettlement](../../app/Services/Logic/CreditLimitSettlement.php#L89) 注册在 afterCommit 中，并分别捕获钩子与后续履约异常 |
| 履约中的 `invoice_paid` / `invoice_paid_before_email` | [PaidInvoiceFulfillment](../../app/Services/Billing/Core/PaidInvoiceFulfillment.php) 经 PaidInvoiceEffects 步骤进度执行；失败恢复仍受该步骤协议约束，不宣称外部插件副作用 exactly-once |
| `shopping_cart_settle` | [CheckoutCompletion](../../app/Services/Cart/CheckoutCompletion.php#L27) 在订单写入服务返回后调用；零金额账单在该调用后才标 Paid；调用异常由 attempt 捕获 |
| `product_divert_delete` / `invoice_mark_cancelled` | [前台取消用例](../../app/Services/Billing/Home/InvoiceCancellation.php) 中前者在取消事务内，后者在提交和活动日志后；不能统一迁到 afterCommit |
| `check_divert_invoice` / `product_divert_upgrade` | [模板网关确认](../../app/Services/Billing/Home/GatewayPayment.php) 前者在映射变更事务中，后者在成功提交后；失败恢复保留原映射 |
| `after_product_upgrade` / `after_config_upgrade` | 仅在 [PaidUpgradeCompletion](../../app/Services/Upgrades/PaidUpgradeCompletion.php#L142) 的模块确认和本地完成后调用，异常捕获并报告；已完成的重入分支可提前返回 |
| Cron before/after | [原命令](../../app/Compat/Legacy/admin/command/Cron.php) 仍控制调度窗口、锁和 runCronStep 失败聚合；事件是实际到达该分支时调用，不代表每次系统定时器都执行全部任务 |

事件 payload 可能包含密码、令牌、联系方式或邮件正文（例如 client_add、client_login、client_reset_password）。这是既有扩展协议，插件不应把完整 payload 当作普通诊断日志；本目录只列字段/表达式，不包含任何实际凭据。

## 静态调用目录

AST 盘点得到 **117 个字面量事件名、181 个字面量调用点**，另有下节的动态表达式调用。`hook_one callback` 是 OpenAPI 控制器明确传入的闭包；`hook callback` 是前台取消用例绑定到原控制器的 hook 闭包。payload 列保留调用表达式；局部变量的详细赋值见同一来源方法，不强行合并不同入口的字段。

### 管理、商品及通知

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `add_admin` | `hook` | `["adminid" => $aid]` | [Http/Controllers/Admin/UserController.php:188](../../app/Http/Controllers/Admin/UserController.php#L188) |
| `admin_custom_login_open` | `hook_one` | `null` | [Http/Controllers/Admin/PublicController.php:535](../../app/Http/Controllers/Admin/PublicController.php#L535)<br>[Http/Controllers/Admin/PublicController.php:730](../../app/Http/Controllers/Admin/PublicController.php#L730) |
| `admin_index_index_view` | `hook_one` | `null` | [Http/Controllers/Admin/IndexController.php:54](../../app/Http/Controllers/Admin/IndexController.php#L54)<br>[Http/Controllers/Admin/IndexController.php:93](../../app/Http/Controllers/Admin/IndexController.php#L93) |
| `admin_login` | `hook_one` / `hook` | `null`<br>`["adminid" => $result["id"], "admin" => $result["user_login"], "nickname" => $result["user_nickname"]]` | [Http/Controllers/Admin/PublicController.php:523](../../app/Http/Controllers/Admin/PublicController.php#L523)<br>[Http/Controllers/Admin/PublicController.php:811](../../app/Http/Controllers/Admin/PublicController.php#L811) |
| `admin_logout` | `hook` | `["adminid" => $adminid]` | [Http/Controllers/Admin/PublicController.php:949](../../app/Http/Controllers/Admin/PublicController.php#L949) |
| `admin_setting_site_view` | `hook_one` | `null` | [Http/Controllers/Admin/SetController.php:30](../../app/Http/Controllers/Admin/SetController.php#L30) |
| `admin_user_add_view` | `hook_one` | `null` | [Http/Controllers/Admin/AdminController.php:75](../../app/Http/Controllers/Admin/AdminController.php#L75) |
| `admin_user_edit_view` | `hook_one` | `null` | [Http/Controllers/Admin/AdminController.php:165](../../app/Http/Controllers/Admin/AdminController.php#L165) |
| `admin_user_index_view` | `hook_one` | `null` | [Http/Controllers/Admin/AdminController.php:27](../../app/Http/Controllers/Admin/AdminController.php#L27) |
| `after_admin_add_account` | `hook` | `$hook_data` | [Http/Controllers/Admin/AccountController.php:303](../../app/Http/Controllers/Admin/AccountController.php#L303) |
| `after_admin_delete_account` | `hook` | `["account_id" => $id]` | [Http/Controllers/Admin/AccountController.php:432](../../app/Http/Controllers/Admin/AccountController.php#L432)<br>[Services/Billing/Admin/InvoiceAccountingItems.php:203](../../app/Services/Billing/Admin/InvoiceAccountingItems.php#L203) |
| `after_admin_edit_account` | `hook` | `$hook_data` | [Http/Controllers/Admin/AccountController.php:406](../../app/Http/Controllers/Admin/AccountController.php#L406) |
| `after_admin_edit_service` | `hook` | `["adminid" => cmf_get_current_admin_id(), "hostid" => $hostid]` | [Http/Controllers/Admin/ClientsServicesController.php:865](../../app/Http/Controllers/Admin/ClientsServicesController.php#L865) |
| `alipay_handle` | `hook` | `null`<br>`$data` | [Http/Controllers/Home/DemoController.php:31](../../app/Http/Controllers/Home/DemoController.php#L31)<br>[Http/Controllers/Home/DemoController.php:33](../../app/Http/Controllers/Home/DemoController.php#L33)<br>[Http/Controllers/Home/DemoController.php:38](../../app/Http/Controllers/Home/DemoController.php#L38) |
| `auth_admin_login` | `hook` | `null` | [Http/Controllers/Admin/PublicController.php:758](../../app/Http/Controllers/Admin/PublicController.php#L758) |
| `before_delete_log` | `hook` | `$hook_data` | [Http/Controllers/Admin/LogRecordController.php:336](../../app/Http/Controllers/Admin/LogRecordController.php#L336) |
| `before_email_send` | `hook` | `["email" => $email, "subject" => $subject, "content" => $message]`<br>`["email" => $email, "subject" => $subject, "content" => $body]` | [Services/Logic/Email.php:74](../../app/Services/Logic/Email.php#L74)<br>[Services/Logic/Email.php:138](../../app/Services/Logic/Email.php#L138)<br>[Services/Logic/Email.php:226](../../app/Services/Logic/Email.php#L226)<br>[Services/Logic/Email.php:286](../../app/Services/Logic/Email.php#L286)<br>[Services/Logic/Email.php:346](../../app/Services/Logic/Email.php#L346)<br>[Services/Logic/Email.php:415](../../app/Services/Logic/Email.php#L415)<br>[Services/Logic/Email.php:484](../../app/Services/Logic/Email.php#L484) |
| `cancellation_request` | `Hook::listen` | `["uid" => $uid, "relid" => $id, "reason" => $reason, "type" => $type]` | [Http/Controllers/Home/HostController.php:2436](../../app/Http/Controllers/Home/HostController.php#L2436)<br>[Http/Controllers/OpenApi/HostController.php:644](../../app/Http/Controllers/OpenApi/HostController.php#L644) |
| `custom_field_save` | `hook` | `["fieldid" => $v["id"], "relid" => $value_relid, "value" => $update[$v["id"]]]` | [Models/Customfield.php:108](../../app/Models/Customfield.php#L108) |
| `delete_admin` | `hook` | `["adminid" => $id]` | [Http/Controllers/Admin/UserController.php:475](../../app/Http/Controllers/Admin/UserController.php#L475) |
| `edit_admin` | `hook` | `["adminid" => $uid]` | [Http/Controllers/Admin/UserController.php:436](../../app/Http/Controllers/Admin/UserController.php#L436)<br>[Http/Controllers/Admin/UserController.php:675](../../app/Http/Controllers/Admin/UserController.php#L675) |
| `email_code_send_limit` | `hook_one` | `$params` | [Services/Logic/Email.php:435](../../app/Services/Logic/Email.php#L435) |
| `get_client_only_payment` | `hook` | `["uid" => $id]` | [Http/Controllers/Home/UserController.php:143](../../app/Http/Controllers/Home/UserController.php#L143) |
| `log_activity` | `hook` | `["description" => $description, "user" => $username, "uid" => \intval($uid), "ipaddress" => $remote_ip]`<br>`$activity`<br>`["description" => $description, "user" => $username, "uid" => intval($uid), "ipaddress" => $remote_ip]` | [Services/Logic/Log.php:43](../../app/Services/Logic/Log.php#L43)<br>[Support/LegacyFunctions/Common/ActivityLogs.php:130](../../app/Support/LegacyFunctions/Common/ActivityLogs.php#L130)<br>[Support/LegacyFunctions/Common/ActivityLogs.php:136](../../app/Support/LegacyFunctions/Common/ActivityLogs.php#L136)<br>[Support/LegacyFunctions/Common/ActivityLogs.php:230](../../app/Support/LegacyFunctions/Common/ActivityLogs.php#L230) |
| `pre_cart_product_config` | `hook_one` / `hook_one callback` | `["uid" => $uid, "pid" => $pid, "options" => $alloption]` | [Services/Cart/Home/ProductConfiguration.php:72](../../app/Services/Cart/Home/ProductConfiguration.php#L72)<br>[Services/Cart/OpenApi/Configuration.php:110](../../app/Services/Cart/OpenApi/Configuration.php#L110) |
| `product_create` | `hook` | `["pid" => $id]` | [Services/Products/Admin/ProductLifecycle.php:47](../../app/Services/Products/Admin/ProductLifecycle.php#L47) |
| `product_delete` | `hook` | `["pid" => $id]` | [Http/Controllers/Admin/ProductController.php:147](../../app/Http/Controllers/Admin/ProductController.php#L147) |
| `product_edit` | `hook` | `["pid" => $pid]`<br>`["pid" => $id]` | [Http/Controllers/Admin/AdvancedOptionsController.php:307](../../app/Http/Controllers/Admin/AdvancedOptionsController.php#L307)<br>[Http/Controllers/Admin/ConfigOptionsController.php:97](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L97)<br>[Http/Controllers/Admin/ConfigOptionsController.php:320](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L320)<br>[Http/Controllers/Admin/ConfigOptionsController.php:422](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L422)<br>[Http/Controllers/Admin/ConfigOptionsController.php:467](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L467)<br>[Http/Controllers/Admin/ConfigOptionsController.php:514](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L514)<br>[Http/Controllers/Admin/ConfigOptionsController.php:563](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L563)<br>[Http/Controllers/Admin/ConfigOptionsController.php:1021](../../app/Http/Controllers/Admin/ConfigOptionsController.php#L1021)<br>[Http/Controllers/Admin/ProductController.php:291](../../app/Http/Controllers/Admin/ProductController.php#L291)<br>[Services/Logic/AdminProductEditor.php:196](../../app/Services/Logic/AdminProductEditor.php#L196) |
| `server_add` | `hook` | `["serverid" => $serverid]` | [Http/Controllers/Admin/ConfigServersController.php:181](../../app/Http/Controllers/Admin/ConfigServersController.php#L181) |
| `server_delete` | `hook` | `["serverid" => $id]` | [Http/Controllers/Admin/ConfigServersController.php:373](../../app/Http/Controllers/Admin/ConfigServersController.php#L373) |
| `server_edit` | `hook` | `["serverid" => $serverid]` | [Http/Controllers/Admin/ConfigServersController.php:287](../../app/Http/Controllers/Admin/ConfigServersController.php#L287) |
| `service_delete` | `Hook::listen` | `["hostid" => $hostid, "uid" => $uid]` | [Http/Controllers/Admin/ClientsServicesController.php:982](../../app/Http/Controllers/Admin/ClientsServicesController.php#L982) |
| `sms_send_limit` | `hook_one` | `$params`<br>`["phone" => (string) $phone]` | [Services/Logic/Email.php:437](../../app/Services/Logic/Email.php#L437)<br>[Support/LegacyFunctions/Common/Notifications.php:61](../../app/Support/LegacyFunctions/Common/Notifications.php#L61) |
| `transfer_service` | `Hook::listen` | `["hostid" => $hostid, "uid" => $uid, "transfer_uid" => $transfer_uid]` | [Http/Controllers/Admin/ClientsServicesController.php:922](../../app/Http/Controllers/Admin/ClientsServicesController.php#L922) |

### 客户与认证

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `affiliate_activation` | `hook` | `["uid" => $id, "affid" => $aid]` | [Http/Controllers/Home/UserAffiliateController.php:79](../../app/Http/Controllers/Home/UserAffiliateController.php#L79)<br>[Http/Controllers/OpenApi/AffiliateController.php:64](../../app/Http/Controllers/OpenApi/AffiliateController.php#L64) |
| `client_add` | `hook` | `["userid" => $userid, "username" => $params["username"], "password" => $params["password"] ?? "", "initiative_renew" => 0] + $this->context->callbacks["clientHookDetails"]($params)` | [Services/Clients/Admin/ClientCreation.php:132](../../app/Services/Clients/Admin/ClientCreation.php#L132) |
| `client_api_login` | `hook` | `["uid" => $result["id"], "name" => $result["username"], "ip" => $data["lastloginip"]]` | [Http/Controllers/Home/LoginController.php:486](../../app/Http/Controllers/Home/LoginController.php#L486) |
| `client_close` | `hook` | `["userid" => $uid]` | [Services/Clients/Admin/ClientLifecycle.php:38](../../app/Services/Clients/Admin/ClientLifecycle.php#L38) |
| `client_delete` | `hook` | `["userid" => $uid]` | [Services/Clients/Admin/ClientLifecycle.php:89](../../app/Services/Clients/Admin/ClientLifecycle.php#L89) |
| `client_details_validate` | `hook` | `["username" => $params["username"] ?? "", "marketing_emails_opt_in" => $params["marketing_emails_opt_in"] ?? null] + $this->context->callbacks["clientHookDetails"]($params)` | [Services/Clients/Admin/ClientCreation.php:54](../../app/Services/Clients/Admin/ClientCreation.php#L54) |
| `client_edit` | `hook` | `["userid" => $uid] + $this->context->callbacks["clientHookDetails"]($params + $resultuid)` | [Services/Clients/Admin/ClientProfileWriter.php:141](../../app/Services/Clients/Admin/ClientProfileWriter.php#L141) |
| `client_login` | `hook` | `["uid" => $result["id"], "name" => $result["username"], "ip" => $data["lastloginip"], "jwt" => createJwt($userinfo, clientPassword: $result["password"])]`<br>`["uid" => $client["id"], "name" => $client["username"], "ip" => $clientIP, "jwt" => $jwt]` | [Compat/Legacy/home/model/ClientsModel.php:123](../../app/Compat/Legacy/home/model/ClientsModel.php#L123)<br>[Compat/Legacy/home/model/ClientsModel.php:215](../../app/Compat/Legacy/home/model/ClientsModel.php#L215)<br>[Compat/Legacy/home/model/ClientsModel.php:306](../../app/Compat/Legacy/home/model/ClientsModel.php#L306)<br>[Compat/Legacy/home/model/ClientsModel.php:410](../../app/Compat/Legacy/home/model/ClientsModel.php#L410)<br>[Http/Controllers/OpenApi/LoginController.php:320](../../app/Http/Controllers/OpenApi/LoginController.php#L320) |
| `client_logout` | `hook` | `["uid" => $this->request->uid]`<br>`["uid" => (int) $uid]` | [Http/Controllers/Home/UserController.php:1826](../../app/Http/Controllers/Home/UserController.php#L1826)<br>[Http/Controllers/Home/ViewClientsController.php:250](../../app/Http/Controllers/Home/ViewClientsController.php#L250) |
| `client_product_details_output` | `hook` | `["host_id" => $host_id]` | [Http/Controllers/Home/HostController.php:479](../../app/Http/Controllers/Home/HostController.php#L479)<br>[Http/Controllers/Home/HostController.php:1343](../../app/Http/Controllers/Home/HostController.php#L1343)<br>[Http/Controllers/Home/HostController.php:2749](../../app/Http/Controllers/Home/HostController.php#L2749) |
| `client_reset_password` | `hook` | `["uid" => $result["id"], "password" => html_entity_decode($user["password"], ENT_QUOTES)]`<br>`["uid" => $account["id"], "password" => html_entity_decode($password, ENT_QUOTES)]`<br>`["uid" => $client["id"], "password" => html_entity_decode($data["password"], ENT_QUOTES)]` | [Compat/Legacy/home/model/ClientsModel.php:439](../../app/Compat/Legacy/home/model/ClientsModel.php#L439)<br>[Compat/Legacy/home/model/ClientsModel.php:456](../../app/Compat/Legacy/home/model/ClientsModel.php#L456)<br>[Http/Controllers/Home/UserController.php:1517](../../app/Http/Controllers/Home/UserController.php#L1517)<br>[Http/Controllers/OpenApi/LoginController.php:606](../../app/Http/Controllers/OpenApi/LoginController.php#L606)<br>[Http/Controllers/OpenApi/UserController.php:240](../../app/Http/Controllers/OpenApi/UserController.php#L240) |
| `pre_client_delete` | `hook` | `["userid" => $uid]` | [Services/Logic/AdminClientService.php:453](../../app/Services/Logic/AdminClientService.php#L453) |
| `user_action_log` | `hook` | `["type" => "user", "mid" => $uid]`<br>`null` | [Http/Controllers/Home/WechatController.php:147](../../app/Http/Controllers/Home/WechatController.php#L147)<br>[Http/Middleware/Check.php:54](../../app/Http/Middleware/Check.php#L54)<br>[Http/Middleware/UserCheck.php:39](../../app/Http/Middleware/UserCheck.php#L39) |
| `user_login_start` | `hook_one` | `$hookParam` | [Compat/Legacy/home/model/ClientsModel.php:96](../../app/Compat/Legacy/home/model/ClientsModel.php#L96)<br>[Compat/Legacy/home/model/ClientsModel.php:144](../../app/Compat/Legacy/home/model/ClientsModel.php#L144)<br>[Compat/Legacy/home/model/ClientsModel.php:174](../../app/Compat/Legacy/home/model/ClientsModel.php#L174)<br>[Compat/Legacy/home/model/ClientsModel.php:186](../../app/Compat/Legacy/home/model/ClientsModel.php#L186)<br>[Compat/Legacy/home/model/ClientsModel.php:236](../../app/Compat/Legacy/home/model/ClientsModel.php#L236)<br>[Compat/Legacy/home/model/ClientsModel.php:266](../../app/Compat/Legacy/home/model/ClientsModel.php#L266)<br>[Compat/Legacy/home/model/ClientsModel.php:279](../../app/Compat/Legacy/home/model/ClientsModel.php#L279)<br>[Compat/Legacy/home/model/ClientsModel.php:327](../../app/Compat/Legacy/home/model/ClientsModel.php#L327)<br>[Compat/Legacy/home/model/ClientsModel.php:357](../../app/Compat/Legacy/home/model/ClientsModel.php#L357)<br>[Compat/Legacy/home/model/ClientsModel.php:369](../../app/Compat/Legacy/home/model/ClientsModel.php#L369) |

### 订单、账单与购物车

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `after_shop_add_promo` | `hook_one` | `["uid" => $uid, "id" => $id]` | [Services/Cart/Home/CartPromotions.php:45](../../app/Services/Cart/Home/CartPromotions.php#L45) |
| `check_divert_invoice` | `hook` | `["invoice_id" => $id]` | [Services/Billing/Home/GatewayPayment.php:184](../../app/Services/Billing/Home/GatewayPayment.php#L184) |
| `flow_packet_invoice_create` | `hook` | `array_intersect_key($record, array_flip(['invoiceid', 'hostid', 'price', 'name', 'capacity'])) + ['flowpacketid' => $record['relid']]` | [Services/Logic/DcimAddOnOrders.php:272](../../app/Services/Logic/DcimAddOnOrders.php#L272) |
| `invoice_combine` | `hook` | `["invoiceid" => $result["id"], "combined_invoice" => $result["source_ids"]]` | [Services/Billing/Admin/InvoiceCombination.php:64](../../app/Services/Billing/Admin/InvoiceCombination.php#L64) |
| `invoice_mark_cancelled` | `hook callback` | `["invoiceid" => $id]` | [Services/Billing/Home/InvoiceCancellation.php:74](../../app/Services/Billing/Home/InvoiceCancellation.php#L74) |
| `invoice_mark_unpaid` | `hook` | `["invoiceid" => $id]` | [Services/Billing/Admin/InvoiceStatusTransitions.php:43](../../app/Services/Billing/Admin/InvoiceStatusTransitions.php#L43) |
| `invoice_notes` | `hook` | `["invoiceid" => $id, "content" => html_entity_decode($notes, ENT_QUOTES)]`<br>`$hook_data` | [Services/Billing/Admin/InvoiceNotesAndMail.php:67](../../app/Services/Billing/Admin/InvoiceNotesAndMail.php#L67)<br>[Services/Billing/Admin/InvoiceOptions.php:74](../../app/Services/Billing/Admin/InvoiceOptions.php#L74) |
| `invoice_paid` | `hook` | `["invoice_id" => $invoiceId]`<br>`["invoice_id" => $invoiceid]`<br>`["invoiceid" => $invoiceId]`<br>`["invoiceid" => $invoiceid]`<br>`['invoice_id' => $invoiceId]` | [Http/Controllers/Admin/ClientsServicesController.php:1212](../../app/Http/Controllers/Admin/ClientsServicesController.php#L1212)<br>[Http/Controllers/OpenApi/PayController.php:164](../../app/Http/Controllers/OpenApi/PayController.php#L164)<br>[Services/Billing/Core/PaidInvoiceFulfillment.php:24](../../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L24)<br>[Services/Billing/Core/PaidInvoiceFulfillment.php:185](../../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L185)<br>[Services/Billing/Home/BalancePayment.php:97](../../app/Services/Billing/Home/BalancePayment.php#L97)<br>[Services/Logic/CreditLimitSettlement.php:91](../../app/Services/Logic/CreditLimitSettlement.php#L91) |
| `invoice_paid_before_email` | `hook` | `["invoiceid" => $invoiceid]` | [Services/Billing/Core/PaidInvoiceFulfillment.php:85](../../app/Services/Billing/Core/PaidInvoiceFulfillment.php#L85) |
| `invoice_refunded` | `hook` | `$hook_data` | [Services/Billing/Admin/InvoiceRefunds.php:162](../../app/Services/Billing/Admin/InvoiceRefunds.php#L162) |
| `order_pass_check` | `hook` | `["orderid" => $ids1["id"]]` | [Http/Controllers/Admin/OrderController.php:786](../../app/Http/Controllers/Admin/OrderController.php#L786) |
| `product_divert_delete` | `hook callback` | `["id" => $id]` | [Services/Billing/Home/InvoiceCancellation.php:62](../../app/Services/Billing/Home/InvoiceCancellation.php#L62) |
| `product_divert_upgrade` | `hook` | `["id" => $invoiceId, "new_id" => $newId]` | [Services/Billing/Home/GatewayPayment.php:174](../../app/Services/Billing/Home/GatewayPayment.php#L174) |
| `renew_invoice_create` | `hook` | `["invoiceid" => $invoiceId, "hostid" => $hostid]` | [Services/Billing/Core/RenewalInvoiceCreation.php:141](../../app/Services/Billing/Core/RenewalInvoiceCreation.php#L141) |
| `shopping_cart_add_product` | `hook` | `$hook_data` | [Services/Logic/Shop.php:209](../../app/Services/Logic/Shop.php#L209) |
| `shopping_cart_clear` | `hook` | `["data" => $hook_data]` | [Http/Controllers/OpenApi/CartController.php:224](../../app/Http/Controllers/OpenApi/CartController.php#L224)<br>[Services/Cart/Home/CartContents.php:223](../../app/Services/Cart/Home/CartContents.php#L223) |
| `shopping_cart_modify_num` | `hook` | `["pid" => $pid, "num" => $qty]` | [Services/Logic/Shop.php:370](../../app/Services/Logic/Shop.php#L370) |
| `shopping_cart_remove_product` | `hook` | `$remove_data` | [Services/Logic/Shop.php:244](../../app/Services/Logic/Shop.php#L244) |
| `shopping_cart_settle` | `hook` | `['orderid' => $order['order_id'], 'total' => $total, 'invoiceid' => (int) $order['invoice_id'], 'hostid' => array_column($order['hosts'], 'hid')]` | [Services/Cart/CheckoutCompletion.php:27](../../app/Services/Cart/CheckoutCompletion.php#L27) |

### 模块动作

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `after_module_change_package` | `hook` | `["params" => $hookData]` | [Services/Logic/Host.php:954](../../app/Services/Logic/Host.php#L954) |
| `after_module_change_package_failed` | `hook` | `["params" => $hookData, "msg" => $message]` | [Services/Logic/Host.php:946](../../app/Services/Logic/Host.php#L946) |
| `after_module_crack_password` | `hook` | `["hostid" => $id, "oldpassword" => $hook_data["password"], "newspassword" => $new_pass]` | [Services/Logic/Host.php:1085](../../app/Services/Logic/Host.php#L1085) |
| `after_module_crack_password_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:1093](../../app/Services/Logic/Host.php#L1093) |
| `after_module_create` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:127](../../app/Services/Logic/Host.php#L127) |
| `after_module_create_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:175](../../app/Services/Logic/Host.php#L175) |
| `after_module_reinstall` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:790](../../app/Services/Logic/Host.php#L790) |
| `after_module_reinstall_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:796](../../app/Services/Logic/Host.php#L796) |
| `after_module_renew` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:1163](../../app/Services/Logic/Host.php#L1163) |
| `after_module_renew_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:1167](../../app/Services/Logic/Host.php#L1167) |
| `after_module_rescue_system` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:1298](../../app/Services/Logic/Host.php#L1298) |
| `after_module_rescue_system_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:1303](../../app/Services/Logic/Host.php#L1303) |
| `after_module_suspend` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:292](../../app/Services/Logic/Host.php#L292) |
| `after_module_suspend_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:309](../../app/Services/Logic/Host.php#L309) |
| `after_module_sync` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:540](../../app/Services/Logic/Host.php#L540) |
| `after_module_sync_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:546](../../app/Services/Logic/Host.php#L546) |
| `after_module_terminate` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:483](../../app/Services/Logic/Host.php#L483) |
| `after_module_terminate_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:490](../../app/Services/Logic/Host.php#L490) |
| `after_module_unsuspend` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:398](../../app/Services/Logic/Host.php#L398) |
| `after_module_unsuspend_failed` | `hook` | `["params" => $hook_data, "msg" => $module_res["msg"]]` | [Services/Logic/Host.php:416](../../app/Services/Logic/Host.php#L416) |
| `before_module_change_package` | `hook` | `["params" => $hookData]` | [Services/Logic/Host.php:915](../../app/Services/Logic/Host.php#L915) |
| `before_module_crack_password` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:1069](../../app/Services/Logic/Host.php#L1069) |
| `before_module_create` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:95](../../app/Services/Logic/Host.php#L95) |
| `before_module_reinstall` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:756](../../app/Services/Logic/Host.php#L756) |
| `before_module_renew` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:1136](../../app/Services/Logic/Host.php#L1136) |
| `before_module_rescue_system` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:1276](../../app/Services/Logic/Host.php#L1276) |
| `before_module_suspend` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:268](../../app/Services/Logic/Host.php#L268) |
| `before_module_sync` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:516](../../app/Services/Logic/Host.php#L516) |
| `before_module_terminate` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:438](../../app/Services/Logic/Host.php#L438) |
| `before_module_unsuspend` | `hook` | `["params" => $hook_data]` | [Services/Logic/Host.php:362](../../app/Services/Logic/Host.php#L362) |

### 工单与合同

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `after_sign_contract` | `hook` | `["id" => $id]` | [Http/Controllers/Home/ContractController.php:474](../../app/Http/Controllers/Home/ContractController.php#L474) |
| `ticket_add_note` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketNotes.php:60](../../app/Services/Tickets/Admin/TicketNotes.php#L60) |
| `ticket_admin_reply` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketReplies.php:83](../../app/Services/Tickets/Admin/TicketReplies.php#L83) |
| `ticket_close` | `hook` | `["ticketid" => $ticket["id"]]`<br>`["ticketid" => $id]` | [Http/Controllers/Home/TicketController.php:650](../../app/Http/Controllers/Home/TicketController.php#L650)<br>[Services/Tickets/Admin/TicketEditor.php:125](../../app/Services/Tickets/Admin/TicketEditor.php#L125)<br>[Services/Tickets/Admin/TicketLifecycle.php:101](../../app/Services/Tickets/Admin/TicketLifecycle.php#L101) |
| `ticket_delete` | `hook` | `["ticketid" => $id, "adminid" => cmf_get_current_admin_id()]` | [Services/Tickets/Admin/TicketLifecycle.php:175](../../app/Services/Tickets/Admin/TicketLifecycle.php#L175) |
| `ticket_delete_reply` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketReplies.php:183](../../app/Services/Tickets/Admin/TicketReplies.php#L183) |
| `ticket_department_change` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketEditor.php:119](../../app/Services/Tickets/Admin/TicketEditor.php#L119) |
| `ticket_open` | `hook` | `$hook_data` | [Http/Controllers/Home/TicketController.php:309](../../app/Http/Controllers/Home/TicketController.php#L309)<br>[Http/Controllers/OpenApi/TicketController.php:197](../../app/Http/Controllers/OpenApi/TicketController.php#L197) |
| `ticket_open_admin` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketCreation.php:136](../../app/Services/Tickets/Admin/TicketCreation.php#L136) |
| `ticket_reply_admin` | `hook` | `$hook_data` | [Http/Controllers/Api/HostController.php:468](../../app/Http/Controllers/Api/HostController.php#L468)<br>[Http/Controllers/Api/HostController.php:549](../../app/Http/Controllers/Api/HostController.php#L549) |
| `ticket_status_change` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketEditor.php:123](../../app/Services/Tickets/Admin/TicketEditor.php#L123)<br>[Services/Tickets/Admin/TicketLifecycle.php:98](../../app/Services/Tickets/Admin/TicketLifecycle.php#L98) |
| `ticket_title_change` | `hook` | `$hook_data` | [Services/Tickets/Admin/TicketEditor.php:115](../../app/Services/Tickets/Admin/TicketEditor.php#L115) |
| `ticket_user_reply` | `hook` | `$hook_data` | [Http/Controllers/Home/TicketController.php:595](../../app/Http/Controllers/Home/TicketController.php#L595)<br>[Http/Controllers/OpenApi/TicketController.php:382](../../app/Http/Controllers/OpenApi/TicketController.php#L382) |

### 计划任务

| 事件 | 入口 | payload 表达式 | 实际调用来源 |
| --- | --- | --- | --- |
| `after_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:48](../../app/Compat/Legacy/admin/command/Cron.php#L48) |
| `after_daily_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:138](../../app/Compat/Legacy/admin/command/Cron.php#L138) |
| `after_five_minute_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:76](../../app/Compat/Legacy/admin/command/Cron.php#L76) |
| `after_half_hour_minute_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:100](../../app/Compat/Legacy/admin/command/Cron.php#L100) |
| `before_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:35](../../app/Compat/Legacy/admin/command/Cron.php#L35) |
| `before_daily_cron` | `hook` | `null` | [Compat/Legacy/admin/command/Cron.php:124](../../app/Compat/Legacy/admin/command/Cron.php#L124) |
| `cron_config_save` | `hook` | `["adminid" => cmf_get_current_admin_id()]` | [Http/Controllers/Admin/CronController.php:286](../../app/Http/Controllers/Admin/CronController.php#L286) |

## 动态事件与旧声明

以下表达式是实际调用；有限分支的候选值由当前源码可确认，保留表达式而不是伪装成额外字面量调用。

| 表达式 | 当前变量来源/候选值 | payload | 来源 |
| --- | --- | --- | --- |
| `$delete ? "order_delete" : "order_cancel"` | delete 分支：order_delete / order_cancel | `["orderid" => $order["id"]]` | [Http/Controllers/Admin/OrderController.php:930](../../app/Http/Controllers/Admin/OrderController.php#L930) |
| `$delete ? "invoice_delete" : "invoice_mark_cancelled"` | delete 分支：invoice_delete / invoice_mark_cancelled | `["invoiceid" => $id]` | [Services/Billing/Admin/InvoiceStatusTransitions.php:126](../../app/Services/Billing/Admin/InvoiceStatusTransitions.php#L126) |
| `"before_module_" . $event` | power 的 event 由 on/off/reboot/hardOff/hardReboot 传入：on、off、reboot、hard_off、hard_reboot | `["params" => $hookData]` | [Services/Logic/Host.php:644](../../app/Services/Logic/Host.php#L644) |
| `"after_module_" . $event` | power 的 event 由 on/off/reboot/hardOff/hardReboot 传入：on、off、reboot、hard_off、hard_reboot | `["params" => $hookData]` | [Services/Logic/Host.php:654](../../app/Services/Logic/Host.php#L654) |
| `"after_module_" . $event . "_failed"` | power 的 event 由 on/off/reboot/hardOff/hardReboot 传入：on、off、reboot、hard_off、hard_reboot | `["params" => $hookData, "msg" => $result["msg"]]` | [Services/Logic/Host.php:658](../../app/Services/Logic/Host.php#L658) |
| `$event` | upgrade.type 为 product/configoptions 时分别为 after_product_upgrade/after_config_upgrade；其他类型 null 不调用 | `["upgradeId" => $upgradeId]` | [Services/Upgrades/PaidUpgradeCompletion.php:149](../../app/Services/Upgrades/PaidUpgradeCompletion.php#L149) |

`Hook::listen($tag)` 和 hook helper/Context 的透传没有另计成未知业务事件；任意 `$tag` 仍由外部调用方决定。`Hook::exec` / `zjmfhook` 的方法名也是运行时插件协议，不是广播事件名。

[原始钩子声明](legacy-hook-declarations.md) 保留旧 `HooksController` 的接口注释。该控制器空方法还被 [zjmf_app 配置](../../resources/legacy_config/zjmf_app.php#L9) 反射，用于构造 `shd_hooks` 目录，不能删除或重命名后只保留 Markdown。配置另加入两个模板事件，插件目录还会结合数据库 hook 记录；一个事件被声明/可选择不代表 app 中必定有调用路径，模板/扩展也可有自己的调用。业务参数以实际调用点为准，尤其不要把旧声明中的类型或拼写当作统一 schema。

`hook_add()` 目前校验 `getSystemHook()` 后调用 `Hook::add`，但当前兼容 facade 没有 add 方法；本页不把它列为可工作的动态注册 API。本批只整理文档，未改变这一历史行为。正常启用/停用和排序使用数据库映射及现有插件管理流程，见 [插件生命周期记录](../plugin-lifecycle-compatibility-audit.md)。

## 验证与维护

[PluginLifecycleCompatibilityTest](../../tests/Feature/PluginLifecycleCompatibilityTest.php) 验证启停/卸载、映射和目录；[SiteNavigationAndHookCacheTest](../../tests/Feature/SiteNavigationAndHookCacheTest.php) 验证只缓存元数据和状态失效。资金和动作的调用次序还分别由 [PaidInvoiceFulfillmentTest](../../tests/Feature/PaidInvoiceFulfillmentTest.php)、[TemplatePaymentWorkflowTest](../../tests/Feature/TemplatePaymentWorkflowTest.php)、[CartPricingBehaviorTest](../../tests/Feature/CartPricingBehaviorTest.php)、[PhysicalDcimUpgradeProgressTest](../../tests/Feature/PhysicalDcimUpgradeProgressTest.php) 等回归约束。

更新一个 hook 时同时检查：名字和 payload 是否与旧插件一致；调用方如何消费返回数组；事件是在事务内、提交后还是可重试履约步骤中；同名事件的其他入口是否使用不同字段。源码迁移后更新本目录的来源链接，保留旧声明目录与实际分发清单的区别。
