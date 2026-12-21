---
name: zjmf-admin-development
description: 开发或排查 ZJMF 管理后台的 Vue 页面、后台 Blade、页面与管理接口联动，以及后台生成资源的构建与交付。仅涉及内部业务逻辑、OpenAPI、客户中心主题或一般测试计划时无需使用。
---

# 管理后台开发

从 [后台开发与发布](../../../resources/admin/README.md) 进入源码定位、候选构建与验收。先确认问题出现在 Vue SPA、后台 SSR，还是管理接口响应。

## 定位与修改

- Vue 页面在 `resources/admin/src/views/`。由 `router.js`、`restore-manifest.json` 及其分卷定位实际加载的 factory、模板和样式。共享逻辑查看 `factories/`、`components/` 和 `styles/`。保留模块 ID、`legacy-template` 索引和作用域样式的配对，按原编译方式处理 `@include` 片段。新增模块或路由需要核对 `admin-extensions.json` 的构建映射。异步改动使用原生 async/await，避免引入 `regeneratorRuntime`。
- SSR 页面查 `resources/views/admin/` 和 `app/Http/Controllers/Admin/ViewAdminBaseController.php` 的渲染路径。先确认路由实际返回页面还是兼容空响应，避免为历史入口自行补页面。
- 联动接口从实际请求回到 `routes/admin.php`、`bootstrap/app.php` 和控制器。核对方法、参数、分页及响应中的 `status`、`msg`、`data`。`resources/admin/src/request.js` 会根据业务 `status` 跳转、根据响应 `rule` 刷新权限菜单，并在发送阶段取消重复请求，页面逻辑需要兼容这些行为。接口基址由 `api-base.js` 读取 `window.global`，保留自定义后台路径。
- 菜单可见、页面访问和操作授权需分别核对。检查 `app/Http/Middleware/AdminCheck.php` 的会话边界和 `app/Http/Controllers/Admin/AdminBaseController.php` 中 `checkAccess()` 的控制器动作规则。涉及新增或改名接口时查 `auth_rule` 的实际映射，并验证无权限账号无法执行操作。

## 构建与验收

日常修改在 `resources/admin/src/` 完成。仅需候选产物时按[隔离构建](../../../resources/admin/README.md#开发与隔离构建)直接调用构建脚本，避开 npm `prebuild` 对 `public/vendor/simplewebauthn/` 的写入。只有明确要求发布时才走发布流程，核对清单、入口和回滚资源，保留站点自有配置。

按 [回归选择技能](../zjmf-select-regression-tests/SKILL.md) 选择验证。页面动作先找 `resources/admin/tests/` 对应的请求与状态断言，必要时以候选运行前端脚本和隔离浏览器。管理接口可从 `tests/Feature/AdminRouteCompatibilityTest.php` 核对路由、请求字段和登录边界，SSR 查 `tests/Feature/AdminBladeThemeTest.php`。资金与履约一致性另用 [账务履约审查技能](../zjmf-review-billing-fulfillment/SKILL.md)。

## 触发示例

- 使用本技能处理“后台商品编辑保存时参数丢失，修复页面与接口联动”和“后台样式改完后生成候选并验证”。
- 排除“只审查续费扣款与远端履约一致性”和“调整 QRuser 客户中心的按钮样式”。
