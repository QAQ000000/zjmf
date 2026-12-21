---
name: zjmf-theme-development
description: 开发或排查 ZJMF 官网、客户中心与购物车的 Blade 主题、布局、静态资源、语言、多主题继承或浏览器交互。只改后台页面、接口业务规则、第三方插件私有模板或制定一般测试计划时无需使用。
---

# Blade 主题开发

按 [前台开发入口](../../../docs/blade-frontend.md) 定位主题、页面和接口。官网样式查 [zjmf 主题指南](../../../docs/theme/zjmf-web-styles.md)，客户中心与购物车查 [QRuser 和 qrccart 指南](../../../docs/theme/qruser-qrccart-styles.md)。

## 选择修改层级

- 模板在 `resources/views/themes/{web,clientarea,cart}/`，对应资源、`language/` 和 `theme.config` 在 `public/themes/`。先确定当前主题与实际命中的模板。共享组件在 `resources/views/components/qruser/`。官网 zjmf 目前仅有首页，修改导航时核对现有模板过滤规则和显式业务路由。
- 涉及主题发现、继承、语言或资源回落时，查 [多主题说明](../../../docs/theme/native-blade-multitheme.md#安装独立主题与子主题) 对应设计，并核对 `app/Services/Theme/ThemeSelection.php` 和 `BladeRenderer.php`。主题发现依据 Blade 目录或 `theme.config`，缺页按当前主题及父主题链查找，语言包按父到子覆盖。保留 Finder 命名空间的恢复。`theme::` 用于客户中心，`cartTheme::` 用于购物车正文，`webTheme::` 用于官网。购物车共用客户中心外壳时，页头页尾继续使用 `$clientareaAssetRoot`，相对资源通过 `@themeAsset` 或现有资产解析器查找。
- 缺少视图数据时，追溯实际控制器和 `app/Services/Theme/ThemeComposer.php` 等视图数据服务。避免在需要重复渲染的模板内增加逐条查询。保留表单字段、路由、AJAX 响应与脚本依赖的 `id`、`name`、`data-*` 和选择器。购物车尤其注意 `#addCartForm`、`#submit-form`、`.son_check` 和 `.price-num`；涉及结算选择时以实际提交数据核对。
- QRuser 与 qrccart 共用主题配色和 `zjmf_theme_mode` Cookie，优先在现有令牌、组件或布局样式的对应层调整。核对深浅模式及共享外壳，避免独立主题被强制使用默认主题逻辑。
- 动态文本用 Blade 转义输出，完整 JS 表达式用 `@js`，URL、JS 字符串片段和富文本复用 `app/Services/Theme/ThemeOutput.php` 的对应方法。新增页面或改布局时核对共享 CSRF 引导、脚本加载顺序及表单提交。

## 验收

按 [回归选择技能](../zjmf-select-regression-tests/SKILL.md) 和前台入口选择实际页面渲染、前端脚本或隔离浏览器。主题切换、独立主题和继承查 `tests/Feature/BladeMultiThemeTest.php` 的对应断言；模板变动先检查普通契约测试的渲染差异，只有明确的预期变化才按维护指南更新对应摘要。共享外壳或购物车交互需要浏览器证据时，从主题指南选择主题切换及结算用例，结算结果还要核对实际业务响应。

## 触发示例

- 使用本技能处理“qrccart 子主题中导航仍加载父主题错误的 CSS”和“修改 QRuser 登录表单布局且保持原交互”。
- 排除“只修复后台商品列表分页”和“调整账单续费规则但没有主题或浏览器交互变动”。
