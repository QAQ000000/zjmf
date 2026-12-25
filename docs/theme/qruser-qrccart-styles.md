# QRuser 和 qrccart 样式维护

qrccart 使用 QRuser 的顶栏、布局和主题配色。两个默认主题共用浏览器偏好，优先读取同源 `zjmf_theme_mode` Cookie。未设置时使用浅色。切换按钮会重新请求当前页面，服务端直接输出对应的 `data-theme`。历史自动夜间配置仍可由独立主题读取。

`public/themes/clientarea/QRuser/assets_custom/css/` 下的样式按职责维护。

| 文件 | 职责 |
| --- | --- |
| `theme-tokens.css` | 浅色和深色配色、圆角、阴影、间距和控件尺寸 |
| `theme-components.css` | 按钮、卡片、表单字段、提示、状态、分页、表格和弹窗 |
| `theme-layout.css` | 共享页面外壳、登录布局及购物车布局 |

购物车专用配色位于 `public/themes/cart/qrccart/assets/css/theme-colors.css`，复用共享颜色变量。商品列表和选配页通过 `ProductDescription::html()` 渲染 `products.description`，用 `.qr-product-description` 限制表格、图片和代码块的显示宽度。

Blade 展示组件在 `resources/views/components/qruser/`。表单字段和按钮接受原有 `id`、`name`、`data-*` 及 Bootstrap 属性，便于复用已有交互。购物车逻辑继续使用 `#addCartForm`、`#submit-form`、`.son_check` 和 `.price-num` 等选择器。样式改动限定在页面或组件的类名下。

在隔离 MySQL 5.7 上运行 `tests/E2E/theme-mode.cjs`，验证 Chromium 桌面和 WebKit 移动端的主题切换、重点组件配色和文字对比度，并保存截图。改动购物车模板后同时运行 `tests/E2E/checkout-browser.cjs`，以实际配置、加购和结算结果验证模板契约。
