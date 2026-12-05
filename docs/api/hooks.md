# 扩展插件与钩子退役

2026-12-05 起移除 addons 扩展插件及插件事件体系。`hook()`、`hook_one()`、`hook_add()`、Think Hook facade、PluginManager 和 HooksController 已删除，不再读取、注册或执行 `hook_plugin` 映射。旧 hook/plugin 数据表和既有记录保留，本次没有数据清理迁移。

`/addons`、`/plugin` 及其子路径返回 404；后台插件中心和 addons 安装、更新、配置入口不再提供。共享驱动管理接口只接受保留的业务驱动类型。小程序 `/v1` 别名前缀同时退役，`/openapi` 继续提供共享 API。

支付网关、短信、邮件、验证码、OAuth、实名认证和 servers 服务器模块继续保留。模块开通、暂停、恢复、删除、重装、升级及生命周期方法由原模块调度器执行；模块 HTML、支付与认证驱动模板仍可渲染。

应用商店及开发者市场页面也已退役：`/admin/app_store/*` 和 `/admin/pl_update` 返回 404，`/cart/market_app` 明确返回 404，避免被前台模板兜底。驱动列表只读取本地版本；本地安装、配置、启停和卸载继续使用 `pl_*`、OAuth 等现有管理接口，不再提供市场下载或在线更新。资源池 token、主题切换及核心系统升级继续保留。历史订单、应用商品和权限记录没有清理。

`zjmfhook(name, module, data, method)` 和 `shook(name, data)` 的旧名称暂留给业务驱动调用，内部直接解析驱动并执行实例方法，与已删除的广播钩子无关。供应商远程地址中的 `/v1`、`/modules/addons/...` 属于对方协议，不受本地退役影响。

已存在的账单履约记录中，`paid_hook` 和 `before_email_hook` 不再阻塞完成；真实开通、续费和通知步骤的进度与失败检查继续执行。

部署时按项目既有流程重建 Composer 自动加载及路由/视图缓存，避免旧 classmap 或路由缓存指向已删除的类和 v1 别名。本地验证使用配置 PHP 执行 Composer 的 `dump-autoload --optimize --no-scripts`，没有更新依赖或连接业务数据库。

[旧钩子声明原文](legacy-hook-declarations.md) 仅作历史资料，不是当前扩展接口。
