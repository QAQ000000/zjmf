# 客户中心 / 购物车原生 Blade 多主题（第 1 批）

> 本文记录该批次的交付状态。旧渲染器与冻结夹具的后续清理见[第 5 批收口](native-blade-final.md)。

## 视图与资产

- 客户中心：`resources/views/themes/clientarea/{theme}/`。
- 购物车：`resources/views/themes/cart/{theme}/`。
- 静态资产、`theme.config`、`language/`：继续保留在 `public/themes/{area}/{theme}/`。
- 已安装主题由 Blade 视图目录或 `theme.config` 声明识别，纯资产目录或单独的 TPL 文件不构成主题。

本批迁移 QRuser 的 130 个视图、qrccart 的 10 个视图（包含布局与 CSRF 分片），另将示例子主题的首页、404 改为原生 Blade，共 142 个视图。未改变已有 CSS、JS、字体、图片或业务表单字段。

生产 public 目录中的 135 个 QRuser/qrccart TPL 源文件退出运行时，移到 `tests/Fixtures/legacy-themes/` 作为冻结的 HTML/DOM/安全行为对照夹具。示例子主题的两个 TPL 删除。测试夹具不参与主题发现、渲染器视图搜索或生产发布所需资源；前端脚本测试读取实际交付的 Blade。离线转换器只用于外部旧主题，不参与请求。

## 安装独立主题与子主题

在对应的 Blade 目录中增加主题即可被后台识别；主题可以完全独立，也可以只覆盖部分页面。在 public 主题目录的 `theme.config` 声明：

```text
name:"child-theme-example"
config-parent-theme:"QRuser"
```

视图、布局、局部片段按「当前主题 → 父主题 → 更上层父主题」查找。父主题不存在、名称非法或出现环时终止链，不会额外混入其他独立主题的页面。配置的主题不存在时，仍按已安装主题安全选择默认主题。

客户中心引用示例：

```blade
@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
    @include('theme::includes.example', ['value' => $value])
    <img src="@themeAsset('assets/images/example.png')">
@endsection
```

购物车正文使用 `cartTheme::`，客户中心外壳使用 `theme::`。例如购物车 `layouts/app.blade.php` 可以 `@extends('theme::layouts.app')`，正文再 `@include('cartTheme::topbar-categories')`。布局中的客户中心页头/页尾显式使用 `$clientareaAssetRoot`，不会把购物车资产根带进公共导航。

`BladeRenderer` 每次渲染绑定两条独立主题链，清空 Finder 的已解析路径缓存，并在 `finally` 恢复原命名空间与缓存；顺序切主题、渲染失败或嵌套渲染均不会永久覆盖已有绑定。Composer 同时匹配物理视图名与命名空间名。

## 资产与语言

`@themeAsset` 相对路径首先检查子主题资产，未覆盖则检查父主题；保留相对 URL 前缀、查询串与片段。QRuser/qrccart 继承链继续支持 `sourceTheme='default'` 的 legacy-default 内置映射，其他独立主题不被强制映射为 QRuser。

客户中心语言包按父到子覆盖；购物车再应用其自身的父到子语言包。示例子主题保留 `language/` 和 `custom.css`，在购物车复用客户中心外壳时，也会加载被选中的客户中心子主题 CSS。

## 对外契约与保留边界

菜单与后台主题设置改为扫描 Blade 主题链。菜单接口仍保留 `service_cloud => service_cloud.tpl` 等历史返回值，`.tpl` 在这里仅是兼容的显示值，不是磁盘路径或模板后缀。

`web` 官网主题、后台 SSR、插件和 `App\Compat\Think\View` 保留本批前的边界。显式自定义 `view_path` 的旧渲染请求继续由兼容层处理；已迁移的客户中心/购物车视图不再依赖 public TPL。历史 `site=web` 元数据不会使原生客户中心正文退回已经移除的 TPL 源文件。

## 验证

- `NativeBladeThemeTest` 对 themes 下全部模板执行 TOKEN_PARSE，禁止裸 PHP、Think 命名空间和机器转换胶水。
- QRuser/qrccart 对等测试比较冻结的旧模板与实际交付 Blade，保留 DOM、脚本、样式和 XSS 边界检查。
- `BladeMultiThemeTest` 验证独立主题、父子链、环/非法路径、资产回落、外壳隔离、Composer 注入与 Finder 恢复。
- `ClientSsrQueryBudgetTest` 通过真实路由验证仅 Blade 的独立主题、示例子主题、无 TPL 核心 SSR，以及购物车脚本与 CSS。
- 后台主题列表和菜单接口、密码加密、支付、工单、VNC 和前端脚本继续在全量套件中覆盖。

最终测试计数与 CLI 命令证据见本批提交说明及交付回复。CLI 使用临时 PHPRC，关闭 OPcache/JIT、memory_limit=512M，不修改全局 PHP/FPM 配置。

### 本批实测结果

- `www` 用户全量 PHPUnit：**2,568 passed / 57,247 assertions / 24 skipped / 0 Errors / 0 Failures / 0 Risky**，418.78 秒。
- 跳过项：隔离 MySQL 并发/备份/安装用例 23 项，独立 Redis 缓存隔离用例 1 项；未将其标记为通过。
- `www` 用户 `php artisan view:cache` 成功；`route:list --except-vendor` **1,664** 条。
- 前端脚本：`client-modal.cjs` **15/15**、`login-second-verification.cjs` **23/23**。
- 真实站点 HTTP 检查：`/login`、`/cart` 均 200，各有一份 CSRF meta 与 `browser-csrf.js`；分别检查 33、32 个本地静态引用，缺失文件为 0。该检查不等同于本批重新执行浏览器视觉验收。
- `storage/`、`bootstrap/cache/` 与 `.phpunit.result.cache` 均归 `www:www` 且可写，无非 www 属主的运行文件。
- 日志：`/tmp/zjmf-multitheme-final-full.{log,xml}`、`/tmp/zjmf-multitheme-view-cache.log`、`/tmp/zjmf-multitheme-final-routes.json`，均不纳入 Git。

后续状态：官网主题与 noVNC 已在第 2 批迁入原生 Blade；详见 [native-blade-web.md](native-blade-web.md)。上文 `web` 保留说明描述的是第 1 批交付边界。
