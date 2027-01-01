# zjmf 前台主题样式维护

前台（web）主题 `zjmf` 的页面结构、样式分层与验证方式。客户中心与购物车见
[QRuser 和 qrccart 样式维护](qruser-qrccart-styles.md)。

## 首页结构

| 文件 | 职责 |
| --- | --- |
| `resources/views/themes/web/zjmf/index.blade.php` | 整个首页：`<head>`、SEO/OG/JSON-LD、页头、主视觉、产品选购与帮助、SSH 终端演示、页脚与悬浮服务全部内联 |

首页是单文件 HTML，不再依赖 `common` 片段或其他页面模板。导航与页脚数据仍取站点设置、
后台导航/页脚菜单和 `$www_top`/`$www_bottom`；首页固定使用 modern 分支，只加载
`theme-web.css`、`qrweb.css`、`home.css` 与首页专用的 `home-terminal.js`（defer），不加载旧版 CSS 与 jQuery。
`themes.shared.csrf` 的 CSRF meta 与 `/browser-csrf.js` 也直接内联在 `<head>`。

`resources/views/themes/web/zjmf` 下只保留首页模板，其余 web 页面会返回 404；
`public/themes/web/zjmf` 下供首页使用的 CSS、JS 与图片资源继续保留。

页头/页脚采用 `qrweb.css` 的 QRWeb 风格：白色固定导航、页脚与悬浮服务；首页已不再输出
`.qr-service` 服务保障条（`qrweb.css` 中相关样式保留）。
首页的主视觉与 SSH 终端演示区（替换原上云 CTA）复用同一套 `qr-*` 命名空间；终端区只展示 SSH 登录循环动画，不放介绍文案、按钮或链接。

主视觉副标题优先取站点 SEO 描述，其次取公司简介。产品选购从含公开商品的分组中优先展示不同一级分类，再按目录顺序补至 8 个。「全部产品」进入 `/cart`，分组卡片的标题链接到 `/catalog/groups/{id}`，卡片正文和「立即选购」进入 `/cart?fid=一级分类ID&gid=分组ID`。标题与选购使用两个独立链接，键盘可分别聚焦。页脚「网站目录」保留 `/catalog` 入口。首页不计算价格或同步库存。帮助中心按发布时间和 ID 倒序显示最多 4 篇公开文章，链接取当前主题的规范路径。无内容时省略对应区块，维护模式或站点域名无效时省略两个区块。

首页输出链接前会按当前主题实际存在的页面过滤：

- 动态导航递归过滤，叶子链接指向不存在的 `.html` 模板时删除；子项全部被删除的父项也删除。
- 搜索、文档、页脚法务/热门产品/联系链接、悬浮广告与客服入口按同一规则省略。
- `/supporttickets`、`/catalog`、`/cart`、`/clientarea`、`/login`、`/register` 等
  非 web 模板路由不受影响。

## 样式分层

| 文件 | 职责 |
| --- | --- |
| `public/themes/web/zjmf/assets/css/theme-web.css` | 设计令牌、基础排版与内页通用组件；旧外壳样式由 `qrweb.css` 覆盖 |
| `public/themes/web/zjmf/assets/css/qrweb.css` | QRWeb 外壳：站点头尾、搜索样式、页脚、悬浮服务（服务保障条样式保留，首页不再输出） |
| `public/themes/web/zjmf/assets/css/home.css` | 首页内容：主视觉、产品和帮助链接（`.qr-discover`）、SSH 终端演示区（`.qr-terminal`/`.qr-ssh`） |
| `public/themes/web/zjmf/assets/css/pages.css` | 已移除内页的内容样式，当前首页不加载 |
| `public/themes/web/zjmf/assets/css/base.css` | 旧版页面内容样式，已移除的页面使用，当前首页不加载 |
| `public/themes/web/zjmf/assets/js/theme-web.js` | 外壳行为：导航下拉、移动端菜单、搜索展开（入口存在时）、回到顶部与 Esc 关闭 |
| `public/themes/web/zjmf/assets/js/home-terminal.js` | 首页终端演示：12.6s SSH 登录循环、暂停/继续、离屏与后台暂停、reduced-motion 与无 JS 降级 |

令牌统一使用 `--zj-*` 前缀，取值与 QRuser 的 `--qr-*` 一致（主色 `#245bd8`、圆角 6/8/12px、
控件高度 40px），两套主题因此读起来是同一个系统。令牌只允许新增，不允许改值或删除。

浅色外壳上的站点 Logo 使用 `logo_url_home`（深色字版），缺失时回退 `logo_url`（白色字版，
只在深色背景上可读）。

## SSH 终端演示

`<section class="qr-terminal" aria-label="SSH 登录演示">` 内只有 `.qr-sr-only` 说明与一张
`.qr-ssh` 终端卡（标题栏 + 14 行日志），没有标题、按钮或链接。`home.css` 用
`.qr-home .qr-ssh` 显式声明等宽字体，覆盖 `theme-web.css` 的 `.zj-shell *` 字体规则；
日志与标题栏装饰文本 `aria-hidden`，暂停按钮留在 `aria-hidden` 外并同步 `aria-label`
与 `aria-pressed`。

14 行日志由 SSR 直接输出为最终帧；桌面日志固定高度（base 240px、≤1280 236px、≤1024 222px）、
底部对齐，无 JS 时即显示最后 10 行。`home-terminal.js` 只做渐进增强：给 `.qr-ssh` 加
`is-enhanced` 后才显示暂停按钮并开始 12.6s 循环，按累计 elapsed 用单调度器驱动打字、滚动、
状态切换与淡出复位；≤768px 先按最终帧量测并固定日志高度，再用 `transform` 滚动避免 CLS。
IntersectionObserver 与 `visibilitychange` 负责离屏/后台暂停；浏览器不支持 IntersectionObserver
时脚本直接返回，页面保持 SSR 最终帧。`prefers-reduced-motion: reduce` 下脚本不启动，
CSS 直接展示全部 14 行静态画面、光标不闪并隐藏暂停按钮。≤480px 隐藏 ED25519 指纹行
（`.qr-ssh__line--fingerprint`），JS 的 `finalHeight`/`scrollTo` 按可见行重算；≤768px 标题栏
隐藏 `-p 30097`，≤480px 再隐藏状态文字与交通灯圆点，保证 `ssh root@154.12.**.***` 完整显示。
`section-bg.png` 只作用于 `.qr-terminal`；≤1280px 给 `.qr-terminal .qr-container` 加右内边距，
避开右侧悬浮服务条。

## 导航行为

带子项的一级菜单渲染为 `<button class="zj-menu__toggle">` 而不是链接：触屏设备没有 hover，
父项若是指针，点击会跳走而子菜单永远打不开。展开状态由 `theme-web.js` 维护，
并同步 `aria-expanded` 与 `aria-controls`。

1023px 以下菜单收进 `.zj-nav__toggle`，展开时给 `.zj-nav` 加 `is-open`。搜索按钮仅在
`/helpsearch.html` 模板存在时输出，并通过 `is-search-open` 展开 `.qr-search`；
`data-qr-top` 控制悬浮栏里的回到顶部按钮。

页脚在桌面端显示过滤后的页脚菜单，移动端改为热门产品、联系卡与版权行；
没有可用链接的菜单栏目会移除。悬浮服务条在缺少对应页面时只保留回到顶部按钮。

## 验证

在[隔离检出](../../README.md#开发与验证)中设置 `APP_PHP`，先运行普通契约测试。

```bash
"$APP_PHP" -d disable_functions= -d opcache.enable_cli=0 -d opcache.jit=0 \
  -d memory_limit=1G vendor/bin/phpunit --filter='WebBladeThemeTest|WebShellTest'
```

若首页标记、导航、页脚或资源版本参数有预期变化，先核实渲染差异。仅在需要更新契约时，给上条命令加前缀 `ZJMF_UPDATE_THEME_CONTRACTS=1`，并把过滤器缩至 `WebBladeThemeTest`。核对 `tests/Fixtures/native-theme-contracts.json` 只改变目标摘要，再去掉更新变量重跑普通测试。

源码检查见 [README](../../README.md#开发与验证)。需要真实浏览器巡检时，在隔离 MySQL 5.7 和 Chromium/WebKit 环境运行 `node tests/E2E/home-sweep.cjs --output=/tmp/home-sweep-out`，按环境配置 `PLAYWRIGHT_CHROMIUM_EXECUTABLE`。
