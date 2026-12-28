# Blade 前台开发入口

| 业务 | 模板目录 | 维护指南 |
| --- | --- | --- |
| 官网 | `resources/views/themes/web/zjmf/` | [首页结构、样式与导航](theme/zjmf-web-styles.md) |
| 客户中心与登录 | `resources/views/themes/clientarea/QRuser/` | [共享组件与配色](theme/qruser-qrccart-styles.md) |
| 购物车 | `resources/views/themes/cart/qrccart/` | [结算选择器与主题联动](theme/qruser-qrccart-styles.md) |

静态资源、主题配置与语言包在 `public/themes/` 对应目录。变更多主题继承或资源回落时查[多主题说明](theme/native-blade-multitheme.md)。从[页面与 API 对照](frontend-inventory/api-page-map.md)定位接口，再核对 `routes/` 和实际控制器。

## 服务详情动态面板

在浏览器中把详情页、`GET /provision/custom/content` 和具体操作分开核对。按[面板排查技能](../.agents/skills/zjmf-service-panel/SKILL.md)从实例绑定追踪菜单、驱动、模板和 [QRuser 加载器](../public/themes/clientarea/QRuser/assets/js/service-detail-module-tabs.js)。本地服务器插件模板位于 `public/plugins/servers/<模块>/templates/` 等实际插件目录，Kangle 系列还依赖[共享视图](../resources/views/themes/shared/kangle-panel.blade.php)。发布时核对两处及实际编译的视图。

- 验证可嵌入片段、异常提示及登录表单，运行 `bash scripts/test-mysql57.sh tests/Feature/PluginBladeThemeTest.php`。
- 已安装后台 Playwright 依赖和 Chromium 时，用 `node tests/E2E/service-detail-modules-browser.cjs` 模拟模块操作。安全组库另用 `node tests/E2E/service-detail-security-groups-browser.cjs`。模拟结果只覆盖页面交互。

## 按改动验证

- 登录二次验证运行 `node tests/Frontend/login-second-verification.cjs`，模态框重复提交运行 `node tests/Frontend/client-modal.cjs`，购物车交互运行 `node tests/Frontend/qrccart.cjs`。
- 模板与路由按 [PHPUnit 运行方式](../README.md#开发与验证)选 `tests/Feature/` 中的 `BladeFrontendRoutingTest`、`WebBladeThemeTest`、`QruserBladeParityTest` 或 `QrccartBladeParityTest`。多主题行为另看 `BladeMultiThemeTest`。
- 共享主题切换及真实加购结算按[主题指南](theme/qruser-qrccart-styles.md)在隔离环境验收。脚本断言无法验证浏览器布局和后端订单结果。
