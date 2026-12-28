---
name: zjmf-service-panel
description: 排查或修改 ZJMF 服务详情页的动态模块、主机信息、面板登录、NAT、共享建站、安全组及 VNC。适用于入口缺失、加载失败、操作卡住和插件模板联动。普通主题布局或账单续费另查对应技能。
---

# 服务详情动态面板

从一个实例和一次操作定位问题。只读排查先用脱敏日志、源码和模拟数据。面板可能包含账号、密码和票据，记录时间、模块、接口路径、状态及响应类型即可。真实供应商查询按[上游对接](../zjmf-upstream-integration/SKILL.md)确认对象与授权范围。

## 区分入口、内容和操作

1. **找不到入口**　按 [HostUpstreamBinding](../../../app/Services/Logic/HostUpstreamBinding.php) 核对实例快照、服务器模块与远端绑定。产品类型不能直接推出驱动。检查主机状态、联系人权限和菜单的实际 `key`。本地模块可由 `_ClientArea` 只声明菜单，再由 `_ClientAreaOutput` 选模板。安全组库另查 [U21](../../../docs/zjmf-380-upstream-tracking.md)，区分本地保存、远端创建和实际关联。
2. **出现加载失败**　对照 [ClientContent](../../../app/Services/Provisioning/Home/ClientContent.php) 和 [QRuser 加载器](../../../public/themes/clientarea/QRuser/assets/js/service-detail-module-tabs.js)。在详情页请求中定位 `GET /provision/custom/content` 的同一主机与 `key`，检查重定向、登录态、HTTP 状态、正文类型及开头。即使是 200，空内容、JSON 或以 `<!DOCTYPE`、`<html` 开头的整页也会被拒绝。登录页先查会话，插件整页在输出端改成局部 HTML，保留异常拦截。
3. **确定谁生成内容**　普通本地模块沿 [ModuleViews](../../../app/Services/Provisioning/Modules/ModuleViews.php) 和 [PluginBladeView](../../../app/Services/Theme/PluginBladeView.php) 核对实际目录优先级及 `.html` 到 `.blade.php` 的映射。检查共享视图、编译结果和线上 JS 版本。DCIM、云主机、财务代理和资源池按内容接口的实际分支追踪，远端返回的 HTML 可能没有本地模板。
4. **点击后卡住**　区分打开弹窗、提交请求和刷新结果。参考当前 NAT 与共享建站的交互，核对 `POST /provision/custom/{id}` 的动作名大小写、字段和业务状态。立即反馈并防重复提交，结束后恢复控件。写操作超时先查最新状态，结果未知时提示核对，避免自动重发。
5. **面板登录或控制台失败**　遇到 497 检查驱动的协议、端口和表单目标。VNC 按[控制台验收](../../../docs/vnc-page-compatibility-audit.md)核对一次性票据、授权和连接握手。不要把密码放进 URL 或日志。

## 验收

用 [PluginBladeThemeTest](../../../tests/Feature/PluginBladeThemeTest.php) 验证正常片段、错误提示、转义及登录表单。按需运行 [模块交互](../../../tests/E2E/service-detail-modules-browser.cjs) 或 [安全组交互](../../../tests/E2E/service-detail-security-groups-browser.cjs)。发布后分别说明模拟渲染、登录态下真实面板和实际操作验证到了哪一步。未登录跳转只能证明访问门槛。
