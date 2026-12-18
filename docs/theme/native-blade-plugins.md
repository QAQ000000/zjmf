# 第 4 批插件和模块原生 Blade

> 本文记录该批次的交付状态。旧渲染器与冻结夹具的后续清理见[第 5 批收口](native-blade-final.md)。

`PluginBladeView` 负责插件视图的文件定位、实例级变量和内联 Blade 渲染。文件名可用无后缀、`.tpl`、`.html` 或 `.blade.php` 表达，最终在插件的模板根目录内查找 `.blade.php`。缺失插件视图继续抛出 `TemplateNotFoundException`，其中包含预期 Blade 路径。`user_custom` 和 `user_custom16` 未交付 `admin_index` 模板（两者已随支付网关清理从包中移除）。

历史资产占位符通过 Blade 变量注入，可写成 `{{ $__PLUGIN_TMPL__ }}`，也可通过 `$pluginAssets` 读取。变量包括 `__ROOT__`、`__PLUGIN_TMPL__`、`__PLUGIN_ROOT__`、`__ADMIN_TMPL__`、`__PLUGIN_ADMIN_TMPL__`、`__PLUGIN_CLIENTAREA_TMPL__`、`__STATIC__` 和 `__WEB_ROOT__`，保留已有 CDN 选择规则。插件目录纳入 Laravel `view:cache` 的视图查找路径。

`demo_style` 后台页面继续输出正文片段，保留 `PluginsAdminMenu`。用户中心页面通过 `ThemeSelection` 选择已安装的主题，按父主题到子主题的顺序加载词条，再叠加插件语言包。默认使用客户端原生布局和 CSRF，显式配置 `autoinclude=false` 时供插件调用方获取正文。仓库现有路由没有注册 addon 控制器入口，回归测试通过实际 addon 控制器动作验收。

模块共享同一个 Blade 文件解析器。`Provision` 依次在配置的模块目录和公开插件目录查找，保留模块变量、`MODULE_CUSTOM_API` 与空响应语义。`Dcim`、`DcimCloud` 使用相同的后缀解析，当前检出没有部署这两类模块引用的 `public/vendor/dcim*` 模板。旧 `.html` 模块名可映射到同名 Blade。宝塔状态按钮由模块从固定按钮集合生成，使用 `HtmlString` 将这段受控标记传给 Blade，其余数据继续转义。

微信支付页直接通过 Blade 渲染，支付选项作为数据交给 `Js::encode()`。支付结果文案以文本方式写入 DOM。Think View 中原有微信支付 JSON 特判已移除。

26 份原始模板冻结在 `tests/Fixtures/legacy-themes/plugins/`。10 份服务器模块模板与冻结基线对比，检查 DOM、CSS 与脚本输出。短信插件的 6 份 `config/description.html` 是直接读取的说明文件。
