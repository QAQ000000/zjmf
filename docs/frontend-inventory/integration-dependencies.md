# 用户中心发起的独立页面依赖

> 依赖快照。仅在旧版本存在的文件标为仓库相对路径，可用 `git show 48c62c2:路径` 核查。当前开发入口见 [Blade 前台](../blade-frontend.md)。

基线 48c62c2。以下文件位于 QRuser/qrccart 目录以外，由用户中心发起的独立 noVNC 页面或 Laravel 会话适配加载。两套主题的 1,461 文件清单不包含这些独立资产。[文件指纹](integration-files.csv) · [版本数据](integration-dependencies.json)

| 依赖 | 当前准确证据 | 入口 |
| --- | --- | --- |
| noVNC | 随包 VERSION 为 **1.0.0**。该编号表示本地包声明，未证明所有文件均未修改。 | GET /dcim/novnc 渲染独立 HTML，该页按 ES module 导入 core/rfb.js |
| noVNC 配套 jQuery | **3.3.1**，本地 JS banner 与 jquery 字段 | 独立页面 script 标签 |
| noVNC 配套 Bootstrap JS | **4.0.0-alpha.4**，本地 JS banner | 独立页面 script 标签 |
| noVNC 配套 Bootstrap CSS | **4.1.3**，本地 CSS banner，与 JS 版本不同 | 独立页面 link 标签 |
| Promise polyfill | Taylor Hakes / Forbes Lindesay 2014 版权及 MIT，精确发行版本无法从随包文件确认 | 页面载入 vendor/promise.js |
| pako inflate | Nodeca pako 来源可确认，当前 ES module 文件没有可核实的精确发行版本 | RFB 核心解压路径 |
| DES 实现移植 | Flashlight VNC、Acme.Crypto、AT&T 移植链有文件注释，无独立发行号 | RFB 认证使用的 core/des.js |
| browser-csrf.js | 站内代码，没有第三方产品版本 | Laravel 页面注入，向同源旧 XHR 与 form 补 Token |

本页版本来自当前文件内容。精确版本未知项均以 SHA256 固定本轮字节，未把版权年份或 zlib 协议编号当作软件版本。

Vue/React 可以继续打开独立的 noVNC URL，保留 host token、编码后的连接 URL、密码、重启和剪贴板语义。如果改为嵌入 RFB，则需管理连接、断开、鉴权、焦点及组件卸载。主题改造不要求把 noVNC 配套旧 Bootstrap 引入 SPA 全局样式。

依据为 独立页面（`resources/views/home/dcim/novnc.html`）、[客户端控制器](../../app/Http/Controllers/Home/DcimController.php#L631-L673) 和 [现有回归](../../tests/Feature/VncPageCompatibilityTest.php)。
