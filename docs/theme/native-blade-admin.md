# 第 3 批后台原生 Blade

> 本文记录该批次的交付状态。旧渲染器与冻结夹具的后续清理见[第 5 批收口](native-blade-final.md)。

`/admin/index` 和 `/admin/plugins` 使用 `resources/views/admin/` 下的 Blade 视图。共享布局按页头、侧栏、正文、页尾排列。首页正文沿用原空白占位。插件列表使用 Blade 分页片段构造链接，携带搜索词、每页条数和语言。原控件 ID、操作入口和静态资源路径继续使用。页头注入 CSRF，动态链接和提示分别按 URL、HTML、JavaScript 上下文处理。

路由清单中的后台 `View*` 类共有 76 个入口。除首页和插件页，客户、业务、商品、资源、系统、统计、财务、工单等控制器仍按原路由调用业务代码。缺少配套视图的入口保留空模板响应。`Admin\\ViewController` 没有注册路由，其保留的方法改用共享 Blade 入口。`/admin/ad_index` 返回日志与菜单 JSON。`/admin/ad_login` 保留会话门槛、跳转和登录钩子，仓库没有它的 `:login` 模板。`AdminController`、`SetController` 和 `IndexController::index()` 中未被路由使用的旧页面 `fetch()` 留给兼容层收尾。

13 个原 TPL 文件按原路径冻结在 `tests/Fixtures/legacy-themes/admin/`，其中 `default/.tpl` 对应 `admin.compatibility`，上层 `index.tpl` 原为说明标记。生产后台页面只从 Blade 目录读取模板。原后台主题目录仍用于加载 CSS、JS 和图片，资产 URL 随后台路径配置解析。后台 Vue 入口仍为 `public/admin/index.html`。

插件过渡期继续使用已有 Think View。已核对 `PluginBaseController` 通过插件的 `getThemeRoot()` 定位正文，`PluginAdminBaseController` 前置 `/admin`，并从原静态路径加载箭头 SVG。`demo_style` 的后台正文位于自身的 `template/admin/`，其中没有对已迁出页头、页尾或菜单 TPL 的显式引用。`user_custom` 与 `user_custom16` 的 `/admin_index` 是插件内相对名称；两者已随支付网关清理从包中移除，原先也未附带对应模板，主站主题目录原来就没有该文件。`__ADMIN_TMPL__` 资产路径与插件原调用链继续有效。现有后台插件测试夹具用独立存储目录并模拟应用市场响应，验证真实鉴权、插件目录读取和后台前缀。

Think View 中只删除原后台 `plugins.tpl` 分页专用的裸 HTML 规则。第三方插件与旧 Hook 继续由现有兼容层处理。
