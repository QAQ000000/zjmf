# Blade 前台开发入口

| 业务 | 模板目录 | 维护指南 |
| --- | --- | --- |
| 官网 | `resources/views/themes/web/zjmf/` | [首页结构、样式与导航](theme/zjmf-web-styles.md) |
| 客户中心与登录 | `resources/views/themes/clientarea/QRuser/` | [共享组件与配色](theme/qruser-qrccart-styles.md) |
| 购物车 | `resources/views/themes/cart/qrccart/` | [结算选择器与主题联动](theme/qruser-qrccart-styles.md) |

静态资源、主题配置与语言包在 `public/themes/` 对应目录。变更多主题继承或资源回落时查[多主题说明](theme/native-blade-multitheme.md)。从[页面与 API 对照](frontend-inventory/api-page-map.md)定位接口，再核对 `routes/` 和实际控制器。

## 按改动验证

- 登录二次验证运行 `node tests/Frontend/login-second-verification.cjs`，模态框重复提交运行 `node tests/Frontend/client-modal.cjs`，购物车交互运行 `node tests/Frontend/qrccart.cjs`。
- 模板与路由按 [PHPUnit 运行方式](../README.md#开发与验证)选 `tests/Feature/` 中的 `BladeFrontendRoutingTest`、`WebBladeThemeTest`、`QruserBladeParityTest` 或 `QrccartBladeParityTest`。多主题行为另看 `BladeMultiThemeTest`。
- 共享主题切换及真实加购结算按[主题指南](theme/qruser-qrccart-styles.md)在隔离环境验收。脚本断言无法验证浏览器布局和后端订单结果。
