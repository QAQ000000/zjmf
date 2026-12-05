# 插件安装、启停与卸载兼容排查

> 历史兼容排查记录。2026-12-05 已移除 addons/事件钩子和应用商店在线更新链，当前仅保留业务驱动的本地安装、配置、启停与卸载；`pl_update` 及市场版本/下载接口已退役。下文提到的原钩子与更新实现不代表当前接口。

## 故障与旧版依据

用户在安装阿里云邮件模块时收到 `array_merge(): Argument #2 must be of type array, null given`，发生于 `PluginModel::getHooks()`，由 `PluginController::plInstall()` 调用。

旧 `/www/wwwroot/zjmf/app/common.php::getSystemHook()` 读取 `app.shd_hooks`。迁移后的配置加载器把 `resources/legacy_config/zjmf_app.php` 中的键加载到顶层，完整钩子列表位于 `shd_hooks`，因此旧命名空间读取为空。修复读取位置，保留完整业务钩子；没有把 null 强转空数组掩盖缺失。

继续对照：

- 旧 `vendor/thinkphp/library/think/model/concern/Attribute.php` 的 `data()`、`allowField()`，以及 `think/Model.php::isUpdate()`；安装和更新代码实际使用这些链式方法。
- 旧 `vendor/thinkcmf/cmf-app/src/admin/model/HookPluginModel.php` 是继承 Think Model 的空模型，迁移时没有带入；启停需要它更新所有关联钩子。
- 旧 `vendor/thinkcmf/cmf/src/behavior/InitHookBehavior.php` 使用 `cmf_get_plugin_class_shd()` 解析实际 snake_case 插件目录。迁移 hook 调度器使用的另一 helper 原来将 Studly 名直接作为目录，不能找到同一插件。
- 旧 `vendor/thinkphp/library/think/cache/driver/{File,Redis}.php::clear($tag)` 只清指定标签；迁移 shim 原来忽略传入参数，总是 flush 全部缓存。

## 修复

1. `legacy_common.php::getSystemHook()` 读取正确的顶层配置。
2. Think Model 兼容类补 `data/allowField/isUpdate/startTrans/commit/rollback`，保留属性替换、真实表字段过滤、重复使用模型时强制插入、指定条件更新和事务行为。`save($data, $where)` 同步对象属性。没有全局启用 Eloquent 时间戳或改变空字符串规则。
3. 补回旧 `HookPluginModel`。`cmf_get_plugin_class()` 复用实际 SHD 类命名规则，使安装登记的钩子可以被运行时找到。
4. `Cache::clear($tag)` 按标签失效；支持标签的缓存驱动调用 Laravel tags，其他驱动仅尝试删除同名项；无参数的全量清理语义保持。当前 PluginManager 每次从数据库读取钩子，不依赖旧初始化钩子缓存。
5. 启停使用当前插件标题写日志，插件、所有钩子、默认项和日志在同一事务内更新。避免非支付模块查询支付插件标题，或错误改动客户默认支付方式。
6. 支付禁用和卸载按前端传入的替代插件 ID 处理；卸载前保留旧插件名称，成功后更新匹配客户的默认网关，无替代项时写空字符串。
7. 短信和邮件按前端实际传入的插件名称更新默认项。短信卸载修正 `smg_operator` 拼写，并从 `find()` 改为 `select()`，逐条处理国内／国际模板。
8. 卸载检查不存在的 ID；按 ID 删除目标插件，清理其钩子与菜单。PHP 8 `Error/TypeError` 纳入 Throwable 回滚；卸载控制器将默认项和模板数据库操作纳入事务，失败时不单独保留这些改动。
9. 安装仅在注册与菜单步骤成功后切换选中的短信／邮件默认项，避免原报错路径先切默认项、却没有成功注册插件。

第 5–7 项中的支付日志、全模块更新客户支付方式、删除后再查询插件名称、短信字段拼写和模板 `find()` 问题，旧站控制器也有同样代码，属于一并修复的旧缺陷。

## 前端契约

没有修改前端或插件 SDK。

| 模块 | 禁用时 `default` | 卸载时替代参数 |
| --- | --- | --- |
| gateways | 插件 ID | `default=插件ID` |
| sms | 插件名称 | `sms_default_send_name=名称` |
| mail | 插件名称 | `mail_default_send_name=名称` |
| addons | 不传 | 不传 |

状态仍为 3 未安装、0 禁用、1 启用；接口成功后页面刷新列表。实际模板和 SPA 的 `disable` 可为 `1` 或 `disable`，两种路径保持支持。短信、邮件下拉值是名称，不能一律转换成插件 ID。

## 阿里云邮件模块核验

实际类为 `mail\alimail\AlimailPlugin`。其 `install()` 与 `uninstall()` 只返回 true，没有建表、删表或网络操作；只有 `send()` 才调用阿里云 SDK。本次没有调用 send，没有修改该模块源码。

现场脚本 `/tmp/zjmf-plugin-readonly.php` 在执行前拒绝非 SELECT，使用 array cache/session，核验结果：

- 顶层系统钩子 123 个，合并基础／数据库钩子后 172 个，包含 `after_module_create`。
- Alimail 元信息校验通过，默认配置有 4 个键；与现场 MySQL plugin 表结构核对，没有缺少必填元数据字段。
- Alimail 当前安装记录为 0；默认邮件通道不是 alimail。本次异常没有留下 Alimail 安装记录或切换后的默认项。
- 共 8 条 SELECT，0 次非 SELECT 尝试；未输出邮件凭据或配置值。

## 回归与验证边界

- `PluginLifecycleCompatibilityTest`：8 项、186 断言，使用自造 addons 插件并继承真实 Plugin 基类。覆盖完整安装→禁用→启用→卸载、额外元数据字段过滤、配置 false/0、重复安装、系统／业务／数据库钩子登记与实际调用、所有关联钩子状态、关联菜单清理、卸载 false/Error 回滚、无效 ID、模型重复插入和缓存标签隔离。
- `PluginModuleDefaultsTest`：9 项、150 断言，覆盖支付替代 ID、短信／邮件替代名称、非支付模块不改客户网关、短信多模板删除及保留分支，以及实际 Alimail 类的安装→禁用→启用→卸载。Alimail 的四个空默认配置与接口状态均验证，未调用 SDK 发送方法。
- 两组 17 项、336 断言全部通过，均为 SQLite `:memory:`、array cache/session、sync queue、array mail，以 www 运行。HTTP 请求保留真实路由、中间件、控制器 action、模型、helper；仅省略无关的后台登录构造钩子，使用测试管理员会话。
- 完整测试：367 项、3254 断言全部通过。仍有原有 Request 动态属性弃用提示。
- 路由共 1683 条，安装／启停／卸载为 POST；PHP 语法、`git diff --check` 和运行目录权限检查通过。

没有在业务库执行安装、启停或卸载，没有发送邮件、短信或运行生产 cron。PHP 7.2 ionCube 插件继续按既有规则跳过，未宣称其兼容 PHP 8.4。短信远端删除、机器人退出等外部系统操作不在本次动态验收范围，数据库事务也不能撤回远端操作。

另记录旧更新接口的独立问题：其废弃钩子差集计算恒为空，且更新依赖应用市场下载。本次请求范围是安装、启停、卸载，未修改该更新算法，也未发起应用市场下载或生产更新。
