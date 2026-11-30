# Vue 3 统一用户中心与购物车

本轮实施基线 `0e46ba4`，2026-11-30。一个 Vue 应用、一个 Router、同一个登录状态和购物车，不单独构建 Cart。原有 QRuser / qrccart 作为视觉、业务和回归对照；已删除的 default / area / province 主题不恢复。

## 阶段 1：方案

- [135 个模板的逐项路由归属与实际视觉 Token](visual-and-routes.md)：模板包含分片，不等同于 135 个独立页面。浅色皮肤采用原主题 6px/10px 圆角、5px 毛玻璃、双向拟态阴影；所有颜色和表面效果集中到语义变量。
- [接口覆盖、鉴权和新增 JSON 契约](api-plan.md)：现有 1,664 条路由为只读盘点基线；保留 `/openapi`，新客户端扩展集中到 `/v1/client/*`，显式复用成熟服务及控制器，禁止任意方法代理。
- [目录、配置、报价、结算与支付闭环](commerce-plan.md)：统一配置树与位置校验；已不存在的 V10 包装 API 不作为可调用能力；支付插件 HTML 与主应用隔离。

### 技术选择与目录

`resources/client/` 独立 npm 工程：Vue 3 + TypeScript + Vite + Vue Router + Pinia；原生 fetch；DOMPurify 仅用于白名单富文本；轻量图标；自建基础控件。Node 只负责测试和构建，线上无 Node 服务依赖。

```text
resources/client/
  src/api/             # JSON 请求、错误与业务 API
  src/stores/          # 单一身份、引导数据与页面反馈
  src/router/          # /client/ 下唯一一套路由表
  src/layouts/         # 共用 Topbar、侧栏、认证布局
  src/components/      # 表格、分页、状态、富文本、二次验证
  src/pages/           # auth / commerce / services / finance / support / account
  src/styles/          # tokens.css + 基础布局（只实现 light）
  tests/               # 请求、状态、组件与业务负对照
public/client/         # Vite 生成的静态入口与哈希资源
routes/client.php      # /v1/client 结构化接口
routes/client-commerce.php
```

统一认证选择 **JWT Bearer**，沿用 `Check` 的签名、登录缓存、改密和停用校验；只从可信 attributes 获取身份。前端令牌放内存和当前标签页 sessionStorage，不放 URL。Cookie 仅承担游客购物车、验证码等兼容上下文，不作为新 API 的认证回退；接口不用 web 认证组。新客户端 API 采用同源检查，不扩大既有 CORS。

部署从 `/client/` 独立历史路由入口开始，构建资产位于 `/client/assets/`。页面刷新仅回退这个前缀；不覆盖原 SSR、API、支付/OAuth 回调、下载和 noVNC 路由。旧页进入新 SPA 的切换在闭环验收后进行；添加入口不代表已批准生产切流。

### 实施与验收顺序

1. 基础工程、Token、请求/鉴权、玻璃认证卡片和统一布局。
2. 商品目录→配置→报价→购物车→结算→付款状态。
3. 仪表盘与服务/主机详情、续费、升降配和模块控制。
4. 账单/充值/交易/税务发票/合同，工单/实名/资料/安全/推广/消息/帮助。
5. www 全量 PHP、前端类型检查/测试/构建、桌面与移动浏览器验收；分阶段本地提交，不推送。

后端测试使用内存 SQLite 或显式隔离服务；不向业务数据库写测试数据，不触发真实付款、供应商资源操作、短信或 SMTP。尚缺插件/上游实现的能力要在运行界面明确不可用并列入验收记录，不能用展示页或假成功替代业务闭环。

## 实施交付

统一应用已实现于 `resources/client/`，用户中心和购物车共用 `/client/` 下的一套路由、导航、认证与购物车状态。页面和真实 JSON 能力逐项核对见 [就绪清单](readiness.md)，云/DCIM、SSL、插件和上游要求见 [模块边界](module-boundaries.md)。

构建、静态发布与回退方式见 [部署说明](deployment.md)，全量测试、浏览器检查、路由对照及交付范围见 [验收记录](verification.md)。根级旧 SSR 入口和主题资产继续保留，不自动切换生产流量。

## 还原质量复审（2026-12-01）

当前功能与基本运行验证通过，但旧版的页面骨架、排版和操作层级尚未高保真还原。新的 [五维审计汇总](audit-summary.md) 包含全部135个旧模板的专题扫描、48组浏览器尺寸取证、手机固定操作栏和验证弹窗焦点问题。后续UI工作以该审计及旧版实际CSS覆盖结果为依据，不能将本轮功能测试结果当作视觉等价验收。
