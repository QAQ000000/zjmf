# zjmf 前台主题样式维护

前台（web）主题 `zjmf` 的页面结构、样式分层与验证方式。客户中心与购物车见
[QRuser 和 qrccart 样式维护](qruser-qrccart-styles.md)。

## 首页结构

| 文件 | 职责 |
| --- | --- |
| `resources/views/themes/web/zjmf/index.blade.php` | 整个首页：`<head>`、SEO/OG/JSON-LD、页头、主视觉、权益卡片、上云 CTA、页脚与悬浮服务全部内联 |

首页是单文件 HTML，不再依赖 `common` 片段或其他页面模板。导航与页脚数据仍取站点设置、
后台导航/页脚菜单和 `$www_top`/`$www_bottom`；首页固定使用 modern 分支，只加载
`theme-web.css`、`qrweb.css` 与 `home.css`，不加载旧版 CSS 与 jQuery。
`themes.shared.csrf` 的 CSRF meta 与 `/browser-csrf.js` 也直接内联在 `<head>`。

`resources/views/themes/web/zjmf` 下只保留首页模板，其余 web 页面会返回 404；
`public/themes/web/zjmf` 下供首页使用的 CSS、JS 与图片资源继续保留。

页头/页脚采用 `qrweb.css` 的 QRWeb 风格：白色固定导航、搜索下拉、服务保障条与
五列页脚。首页的主视觉、四项权益卡片和「即刻开启」CTA 复用同一套 `qr-*` 命名空间。

## 样式分层

| 文件 | 职责 |
| --- | --- |
| `public/themes/web/zjmf/assets/css/theme-web.css` | 设计令牌、基础排版与内页通用组件；旧外壳样式由 `qrweb.css` 覆盖 |
| `public/themes/web/zjmf/assets/css/qrweb.css` | QRWeb 外壳：站点头尾、搜索、服务保障条、五列页脚、悬浮服务 |
| `public/themes/web/zjmf/assets/css/home.css` | 首页内容：主视觉、权益卡片、上云 CTA |
| `public/themes/web/zjmf/assets/css/pages.css` | 已移除内页的内容样式，当前首页不加载 |
| `public/themes/web/zjmf/assets/css/base.css` | 旧版页面内容样式，已移除的页面使用，当前首页不加载 |
| `public/themes/web/zjmf/assets/js/theme-web.js` | 外壳行为：导航下拉、移动端菜单、搜索展开、回到顶部与 Esc 关闭 |

令牌统一使用 `--zj-*` 前缀，取值与 QRuser 的 `--qr-*` 一致（主色 `#245bd8`、圆角 6/8/12px、
控件高度 40px），两套主题因此读起来是同一个系统。令牌只允许新增，不允许改值或删除。

浅色外壳上的站点 Logo 使用 `logo_url_home`（深色字版），缺失时回退 `logo_url`（白色字版，
只在深色背景上可读）。

## 导航行为

带子项的一级菜单渲染为 `<button class="zj-menu__toggle">` 而不是链接：触屏设备没有 hover，
父项若是指针，点击会跳走而子菜单永远打不开。展开状态由 `theme-web.js` 维护，
并同步 `aria-expanded` 与 `aria-controls`。

1023px 以下菜单收进 `.zj-nav__toggle`，展开时给 `.zj-nav` 加 `is-open`。搜索按钮
通过 `is-search-open` 展开 `.qr-search`；`data-qr-top` 控制悬浮栏里的回到顶部按钮。

页脚在桌面端显示服务保障条与五列菜单，移动端改为热门产品、联系卡与版权行；
悬浮服务条在窄屏只保留客服入口。

## 验证

```bash
# 契约测试（页面标记、脚本与样式摘要）
php -d memory_limit=512M vendor/bin/phpunit --filter='WebBladeThemeTest|WebShellTest'

# 改动了页面标记后重新生成契约基线（只有这一节会被改写）
ZJMF_UPDATE_THEME_CONTRACTS=1 php -d memory_limit=512M vendor/bin/phpunit --filter='WebBladeThemeTest'

# 门禁
php scripts/check-app-file-size.php
node scripts/check-source-regressions.cjs

# 前端巡检（隔离 MySQL 5.7 + Chromium/WebKit）
PLAYWRIGHT_CHROMIUM_EXECUTABLE=/bin/google-chrome node tests/E2E/home-sweep.cjs --output=/tmp/home-sweep-out
```

`tests/Fixtures/native-theme-contracts.json` 的 `WebBladeThemeTest` 节只记录首页标记的
sha256 摘要；导航、页脚或 `<head>` 的结构调整都要同批重新生成。
