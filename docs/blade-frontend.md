# 当前前台：QRuser / qrccart Blade

统一 Vue SPA 已撤回。用户中心与购物车继续使用现有 Laravel Blade 主题，原业务控制器、登录、权限、支付回调和队列保持工作。

## 活跃入口与代码

| 范围 | 入口 | 模板与资产 |
|---|---|---|
| 用户中心 | `/clientarea`、`/service`、`/servicedetail`、`/billing` 等 | `resources/views/themes/clientarea/QRuser/`、`public/themes/clientarea/QRuser/` |
| 登录与账号 | `/login`、`/register`、`/pwreset` | QRuser 对应 Blade 模板与主题 JavaScript |
| 购物车 | `/cart` 及既有配置/结算路径 | `resources/views/themes/cart/qrccart/`、`public/themes/cart/qrccart/` |
| 业务接口 | 原 Home 接口及 `/openapi` | 原路由与权限中间件 |

`ViewBaseController` 仍通过 `BladeRenderer` 优先渲染已迁移模板。现有 TPL / 插件渲染桥保留，本轮没有重新安装已删除的 default、area、province 主题，也没有改动后台 Vue 工程。

QRuser 与 qrccart 随后的原生 Blade 重构已解除对 TPL 源文件和机器转换产物的运行时依赖；
当前布局、Composer、上下文编码与回归边界见 [原生 Blade 交付说明](theme/native-blade-result.md)。

2026-12-05 已退役小程序使用的 `/v1` 别名，根路径及子路径统一返回 404；`/openapi` 与模块接口继续保留。下面的 SPA 撤回数量与验证结果是当时的历史记录，当前路由以 [路由清单](frontend-inventory/routes.csv) 为准。

## 已撤回的 SPA 范围

- `resources/client/`：Vue 工程、测试、构建工具以及本地 node_modules / dist。
- `public/client/`：已发布入口、release.json 和历次 hash 资源。
- `app/Http/Controllers/Client/`、`app/Services/Client/`：SPA 专用适配控制器与服务。
- `routes/client*.php`、SPA 专用中间件、`/client/{path?}` history fallback、`/v1/client/*` 接口。
- SPA 专用 PHP 测试、文档、截图与静态发布备份。
- 公共控制器中的 SPA OAuth 接入、模块显示描述、专用 JSON 投影与辅助函数。

撤回 SPA 时，旧 `/v1`、`/openapi` 及 Blade 路由曾恢复原先的 1,664 条业务路由，并通过历史接口清单逐项比较方法、目标和权限中间件。独立的安全修复继续保留：登录二次验证的国家码键、PHP 8.4 安全初始化、子账户显式清空权限，以及 DCIM 重装参数中的既有错误修复。

## 回到实际主题脚本的回归

之前两个前端脚本测试在旧 default 目录缺失时改跑了 Vue 单测。撤回后，它们直接验证 QRuser 实际交付脚本，不再依赖 Vue / Vitest。

- 将既有加固后的登录脚本行为用于 QRuser 的普通和加密登录分支：保留原登录表单、正确区分登录账号与验证码渠道、替换验证字段、处理网络失败、避免 HTML 插值。
- 将既有防重复提交的模态框脚本用于 QRuser：打开多次不累计提交处理器，pending 期间不重复请求，失败后正确解锁。
- 修改后的脚本 URL 带内容指纹，Blade 和 TPL 引用一致。
- 登录、注册和找回密码页没有“回到顶部”按钮时，页脚不注册不存在节点的事件。

测试：`node tests/Frontend/client-modal.cjs` 为 15/15，`node tests/Frontend/login-second-verification.cjs` 为 23/23。`BladeFrontendRoutingTest` 同时检查历史路由、移除的 SPA 入口、保留的 Blade 主题及实际脚本行为；路由枚举使用独立进程，避免旧控制器的全局主题常量污染其他测试。

撤回后的全量 PHPUnit 由 `www` 运行，关闭 CLI OPcache/JIT、内存上限 512M：**2,525 passed，54,100 assertions，0 errors / failures / risky**。另有 24 项既有隔离 MySQL / Redis 环境用例按条件跳过；SPA 专项测试随代码归档，不计入当前套件。桌面 1440px 与移动 390px 的登录、注册、找回密码、购物车共 8 次真实页面访问均为 200，CSRF 标签存在，无 JavaScript 异常、资源 404 或页面横向溢出。

## 归档与恢复

撤回前的完整源码提交为 `bd9569d`。已创建 `archive/vue-spa-20261201-154225` 本地恢复分支；文件归档位于工作区同级的 `zjmf-vue-spa-backup-20261201-154225/`，目录权限为 0700，不放入站点 public 目录。

归档包含原 Vue 工程（含已安装依赖）、静态产物、专用接口/测试/文档，以及公共文件修改前副本。`manifest.json` 记录源 revision、路径和 1,309 个受跟踪文件的 SHA-256；移动后已逐项核对。现有主题脚本修改前版本另存于 `blade-before/`。不需要删除历史提交即可单独取回归档代码。

原生 Laravel 迁移、Blade 模板、站点业务数据、JWT / Session / 锁、待消费队列均未清除。恢复归档不应覆盖数据库或整个当前工作区。


## 原生多主题底座（第 1 批）

当前客户中心与购物车以 `resources/views/themes/{clientarea,cart}/{theme}/` 为视图来源。
公共主题目录仅提供资产、`theme.config` 和语言包，不再根据 TPL 文件识别主题。
多主题继承、命名空间、资产回落与验收记录见 [多主题迁移说明](theme/native-blade-multitheme.md)。

官网 `zjmf` / `clientareaonly` 与 noVNC 的原生 Blade 路径、数据声明及继承机制见 [第 2 批迁移说明](theme/native-blade-web.md)。
