# zjmf 前台主题样式维护

前台（web）主题 `zjmf` 的页面结构、样式分层与验证方式。客户中心与购物车见
[QRuser 和 qrccart 样式维护](qruser-qrccart-styles.md)。

## 页面与壳层

| 文件 | 职责 |
| --- | --- |
| `resources/views/themes/web/zjmf/common/header.blade.php` | 站点外壳：`<head>`、SEO/OG/JSON-LD、导航、移动端菜单、搜索与登录态操作 |
| `resources/views/themes/web/zjmf/common/footer.blade.php` | 站点外壳：服务保障条、页脚栏目、移动端页脚、版权与悬浮服务条 |
| `resources/views/themes/web/zjmf/index.blade.php` | 首页内容（主视觉、四项权益卡片、上云 CTA） |
| `resources/views/themes/web/zjmf/common/page-*.blade.php` | 内页区块：页头、特性卡片、套餐表、帮助文档 |
| `resources/views/themes/web/zjmf/common/article-*.blade.php` | 新闻/帮助列表、文章页与侧边栏 |
| `resources/views/themes/web/zjmf/common/category-list.blade.php` | 新闻/帮助分类列表与分页 |
| `resources/views/themes/web/zjmf/common/solution-page.blade.php` | 解决方案页统一布局，数据来自 `App\Services\Theme\WebSolutions` |

全部 web 页面（包括地图页）通过 `@include('webTheme::common.header', [...])` 与
`@include('webTheme::common.footer', [])` 复用同一套浅色外壳，导航与页脚在全站保持一致。
`404.blade.php` 通过 `errors.404` 渲染独立的 `404` 页面。所有随主题发布的页面都传
`modern => true`，不加载旧版 CSS 与 jQuery。

页头/页脚采用 `qrweb.css` 的 QRWeb 风格：白色固定导航、搜索下拉、服务保障条与
五列页脚。首页的主视觉、四项权益卡片和「即刻开启」CTA 复用同一套 `qr-*` 命名空间，
页面数据仍取站点设置与后台导航/页脚菜单。

header 的 include 参数：

| 参数 | 说明 |
| --- | --- |
| `title` | 文档标题前缀，与站点名拼成 `<title>` |
| `keywords` / `description` | meta 描述与关键词 |
| `canonical` | 非空时输出 canonical 与 `og:` 标签 |
| `documentUrl` | 非空时输出 Markdown 文档链接 |
| `structuredJson` | 非空时输出 JSON-LD |
| `modern` | 默认 `false`。为 `true` 时不加载旧版 `base.css` 与 jQuery，只用新壳层样式 |
| `styles` | 额外样式表（主题资产路径），在壳层样式之后加载 |

`@tagdata` 必须是字面量：改成变量拼接会静默丢失新闻、帮助与产品数据。

## 样式分层

| 文件 | 职责 |
| --- | --- |
| `public/themes/web/zjmf/assets/css/theme-web.css` | 设计令牌、基础排版与内页通用组件；旧外壳样式由 `qrweb.css` 覆盖 |
| `public/themes/web/zjmf/assets/css/qrweb.css` | QRWeb 外壳：站点头尾、搜索、服务保障条、五列页脚、悬浮服务 |
| `public/themes/web/zjmf/assets/css/home.css` | 首页内容：主视觉、权益卡片、上云 CTA |
| `public/themes/web/zjmf/assets/css/pages.css` | 内页内容：页头、卡片、套餐表、对比、文章与法务页、解决方案架构 |
| `public/themes/web/zjmf/assets/css/base.css` | 旧版页面内容样式（Bootstrap 3 + 页面私有块），仅非 `modern` 页面加载 |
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

`tests/Fixtures/native-theme-contracts.json` 的 `WebBladeThemeTest` 节记录页面标记的
sha256 摘要；任何结构调整都要同批重新生成。首页与内页共用外壳后，导航、页脚或 `<head>`
的改动都会同时影响全部页面基线。
