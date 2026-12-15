# 全站原生 Blade 迁移收口

第 5 批以 `23ee996` 为基线，移除了 Think 视图类及其 Facade、TPL 解析和调试辅助函数、模板转换脚本，以及 221 个冻结旧模板及其辅助代码。官网、客户中心、购物车、后台 SSR、noVNC、插件和服务器模块均使用 Laravel Blade。缺少交付视图的历史入口继续返回空响应。官网的 404 和跳转由原路由处理。

- `think\Controller` 保留请求、初始化和校验等契约。基础 `assign()` 将数据保存在控制器实例，基础 `fetch()` 只解析已存在的 Laravel 视图。
- 后台菜单 API 使用 `service.blade.php` 等 Blade 文件选项标签。页面发现读取 Blade 文件。服务器模块的历史 `.html` 模板名可映射到 Blade。
- 插件的六份短信说明 HTML 仍由插件直接读取。第三方 SDK 路径独立于应用模板。
- 后台 Vue 登录框限制为视口宽度以内，桌面仍为 400px。重建发布清单和两项相关哈希资产，保留旧入口引用的哈希资源。

## 回归覆盖

在移除旧引擎前，实际交付的 Blade 与旧模板通过了 76 项对照测试。随后保留了 209 个原生渲染场景的结构摘要，分别校验 HTML、按出现顺序保存的脚本及样式正文。路由测试继续直接检查表单字段、CSRF、XSS、模板路径、多主题继承和购物车资源加载顺序。守护测试检查旧视图类、转换器与对照夹具目录已退出，递归扫描生产目录中的 TPL 文件，并编译主题、后台、插件与 noVNC 视图。

## 升级现有部署

重新生成 Composer 自动加载映射，避免旧 classmap 继续指向已删除的视图类。用 Web 用户清除 `storage/framework/views/` 中的旧 `tp_*.php`，再运行 `php artisan view:cache`。后台静态入口和两个新哈希资源应随同一版本交付。

## 验收记录

- 使用 PHP 8.4，以 `www` 用户关闭 CLI OPcache 和 JIT，内存限制为 512M。全量 PHPUnit 运行 2,646 项，2,622 通过、24 跳过，60,592 条断言，0 Errors、0 Failures、0 Risky。跳过项需要显式配置隔离的 MySQL Socket（23 项）或 Redis（1 项）。
- 删除 56 个旧 `tp_*.php` 后，`view:cache` 成功，`route:list --except-vendor` 返回 1,664 条路由。`storage/`、`bootstrap/cache/` 及 `.phpunit.result.cache` 均归 `www:www` 且 `www` 可写。
- 客户弹窗 15/15、登录二次验证 23/23、后台前端单测 31/31。noVNC 的原生 Blade 输出通过 Node 脚本校验。后台登录的 Blade CSRF 夹具在隔离浏览器运行中完成真实 Laravel 登录和登出校验。
- 当前站点用无头 Chromium 在 1440px 和 390px 访问 `/`、`/login`、`/register`、`/pwreset`、`/cart`、`/admin/`。12 次访问均为 HTTP 200，无 Console 错误、PageError、静态资源 404 或横向溢出。五个 Blade 页面每次均仅有一份 CSRF meta 和引导脚本，后台 Vue 登录每次使用一枚 XSRF Cookie。真实站点检查覆盖匿名页面，后台鉴权路径由 Feature 测试和隔离浏览器夹具覆盖。
