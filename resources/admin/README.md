# 后台源码还原 F1

输入基线为 `laravel13-baseline-2026-11-29`，对应提交 `2012eacff48761c8a702f2ada13a3c1bd76e5d4a`。F1 复编入口、全局注册、App、Router、Store、HTTP、polyfill、登录、主布局、年报和权限树的 14 个 factory。候选沿用基线的 Webpack JSONP 运行时、依赖 ID、厂商代码及其余路由。产物写入独立目录，供 F2 继续逐页还原。

## 安装与运行

```bash
export PATH="/www/server/nodejs/v24.16.0/bin:$PATH"
admin_npm=/www/server/nodejs/v24.16.0/bin/npm
node --version
"$admin_npm" --version
"$admin_npm" --prefix resources/admin ci --registry=https://registry.npmjs.org --no-audit --no-fund

admin_f1_work=$(mktemp -d)
"$admin_npm" --prefix resources/admin run unpack -- --output "$admin_f1_work/inventory"
"$admin_npm" --prefix resources/admin run restore -- --output "$admin_f1_work/source"
diff -r resources/admin/src "$admin_f1_work/source"
"$admin_npm" --prefix resources/admin run build -- --output "$admin_f1_work/candidate"
"$admin_npm" --prefix resources/admin test

"$admin_npm" --prefix resources/admin exec -- playwright install chromium
"$admin_npm" --prefix resources/admin run test:browser -- \
  --baseline "$PWD/public/admin" --candidate "$admin_f1_work/candidate"
```

命令使用 Node `24.16.0` 与 npm `12.2.1`。仓库锁定 Vue 和 SFC 编译器的相同版本 `2.6.11`，并记录已确认的后台依赖。F1 随候选保留冻结产物中的依赖字节，历史 polyfill 副本及版本未能唯一识别的包也随各自运行时加载。

`unpack` 输出模块清单 JSON 和静态路由表。通过 `--factories` 可同时导出可读 factory。三个构建工具默认用 `git archive` 读取冻结标签。需要从导出的资产输入时，使用 `--source /absolute/path/to/public/admin`。npm 子命令从 `resources/admin` 运行，建议使用绝对输出路径。浏览器测试使用临时 loopback 服务与响应夹具，支持通过 `PLAYWRIGHT_CHROMIUM_EXECUTABLE` 指定已有 Chromium。

## 还原与验证

- `src/restore-manifest.json` 记录来源模块 ID、路径、SHA256 和 Vue scope ID。`src/index.html` 保留同步语言预加载。由 Store 旁路导出的 observable 和请求层的 `window.global || "."` 带入复编。`config.js` 在候选继续作为可供部署注入的独立文件。
- `tools/vue-restore.cjs` 将 render AST 转译为 Vue 2 模板，再以固定编译器比较重新生成的 render 和 staticRenderFns 的结构。已验证的模板参与候选复编。登录验证码和主布局侧栏使用 `legacy-template` 块，将已恢复的子模板编回其原 factory。主布局顶部子组件保留可读 render 与来源说明，其编译结果尚无法通过结构对照。
- 年报与权限树的 scoped 样式来自原产物的 selector AST。构建以原作用域 ID 编译，Node 测试核对产物 CSS 字节。登录和主布局仍复用原样式文件。
- `tools/build.cjs` 将已恢复源码编译回原注册位置，给重新生成的 JS/CSS 写内容哈希，并重写 HTML 和运行时映射。权限树 helper 在空 chunk ID 注册中先于组件加载。受保护资源从标签复制到候选，候选的 `admin-build.json` 记录变更路径。
- Node 测试从标签重新解包、恢复并构建，核对源码、路由、资源与权限树注册。现有统计和权限套件可通过 `ZJMF_ADMIN_FRONTEND_DIR` 验证实际候选。浏览器对照验证登录、布局、年报和权限树的交互、计算样式与动态资源加载。

`public/admin/` 是现行发布目录。F1 验收使用临时候选目录，发布接管留到后续阶段。
