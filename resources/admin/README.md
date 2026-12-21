# 后台前端开发与发布

冻结输入为 `laravel13-baseline-2026-11-29`，对应提交 `2012eacff48761c8a702f2ada13a3c1bd76e5d4a`。F2 恢复 factory、有效 CSS 与依赖图。已发布的后台路由数见[构建清单](../../public/admin/admin-build.json)的 `stats.routeRecords`。日常修改在 `src/` 完成，生产构建由发布脚本接管 `public/admin/` 的生成资源。

## 开发与隔离构建

`npm run build` 的 `prebuild` 会把浏览器脚本和许可证写入 `public/vendor/simplewebauthn/`，即使指定 `--output` 也会写入。请在隔离检出中运行下列流程。若仅需生成后台候选且已安装依赖，可直接运行 `node resources/admin/tools/build.cjs --output "$admin_f2_work/candidate"`，跳过 WebAuthn 资源同步。先按下例创建临时目录。

```bash
export PATH="/www/server/nodejs/v24.16.0/bin:$PATH"
admin_npm=/www/server/nodejs/v24.16.0/bin/npm
node --version
"$admin_npm" --version
"$admin_npm" --prefix resources/admin ci --registry=https://registry.npmjs.org --no-audit --no-fund

admin_f2_work=$(mktemp -d)
chmod 0755 "$admin_f2_work"
"$admin_npm" --prefix resources/admin run unpack -- --output "$admin_f2_work/inventory"
"$admin_npm" --prefix resources/admin run restore -- --output "$admin_f2_work/source"
"$admin_npm" --prefix resources/admin run build -- \
  --output "$admin_f2_work/candidate"
"$admin_npm" --prefix resources/admin test
```

`unpack` 生成完整模块图和路由表，`--factories` 可额外导出所有 factory。三个命令默认通过 `git archive` 读取标签，也支持 `--source /absolute/path/to/frozen/admin`。`build` 默认读仓库内的 `src/`，传入 `--restored-source` 可直接用本次还原结果。还原目录用于追溯冻结源码，日常构建使用已维护的仓库源码。npm 子命令的工作目录为 `resources/admin/`，因此示例使用绝对输出路径。

生成的源码和候选目录对 Web 用户可读。通过 `mktemp` 创建外层目录时，示例显式开放其遍历权限。候选部署边界、内容哈希和产出统计记录在 `admin-build.json`。

## 源码定位

- `src/restore-manifest.json` 索引 `src/restore-manifest/` 中按顺序读取的分卷，记录每条路由的源码、懒加载 chunk、factory 位置与 SHA256，以及样式与组件 scope 的配对。`src/coverage.md` 列出模板校验结果及逐条回退原因。
- 清单的 `retiredChunks`、`retiredFactories` 明确记录停止输出的整块资源和单个 factory；保留原冻结来源信息用于严格对照。
- `src/views/` 按路由页面命名。商品详情沿用分包里的三部分，`CustomerProductInnerpage.entry.js` 装配组件，`CustomerProductInnerpage.vue` 持有 render 或模板，`CustomerProductInnerpage.script.js` 持有业务逻辑。主路由、布局、编辑器和已打补丁的页面有固定名称。
- `src/components/` 存放未直接映射到路由的组件。一个 factory 内的子模板通过带索引的 `legacy-template` 块重新编回原位置。`src/factories/` 按 chunk 存放公用逻辑、资源引用与编译形成的模块边界，键为 `注册序号:模块ID`。
- 单一组件独占的样式随组件保存。共享、跨文件和全局样式在 `src/styles/` 按原加载顺序编译。`data-scope` 记录原作用域 ID。无法逆推出唯一选择器的合并规则以 `data-compiled` 片段保留。
- 已验证的模板使用 Vue 和模板编译器同版 `2.6.11`，经 render 与 staticRenderFns 结构往返检测后参与构建。回退的组件保留可读 render 及来源说明。未替换的冻结 vendor 字节随候选输出。

JS 和 Vue 源码可用独占一行的 `// @include ./path.js`，Vue 模板可用 `<!-- @include ./path.html -->`。构建先按原位置展开片段，再解析工厂和模板。路径相对于引用文件，构建会拒绝循环引用和越出引用文件目录的路径。样式使用 `<style src="./path.css"></style>`，按声明顺序编译，路径须位于源码目录内，CSS 中的资源 URL 以产出样式的位置为准。`npm run restore` 从冻结输入生成分卷和可直接构建的源码。验收测试核对分卷内容及仓库内每个片段的引用。

构建时 `4328`、`cee4`、`2ef0`、`c1df` 四个入口分别使用锁定的 qs、Axios、Lodash、Moment 浏览器发行文件，优先于冻结 vendor 实现。 图表入口 `313e` 从 ECharts 4.8 的源码重新打包并使用锁定的 ZRender 4.3.3，候选移除旧入口独占的冻结代码，保留共享模块和许可证。后台富文本编辑器使用锁定的 HugeRTE（MIT）。构建从 npm 包复制浏览器运行资源到版本化目录 `hugerte/<version>/`，并由入口页加载。简体和繁体词表沿用冻结版词表，发布目录分别保留核心 MIT 许可和原词表许可。候选移除 TinyMCE 4 核心、Vue 包装和插件 factory，也不再复制旧 `tinymce/` 运行目录。原部署中的旧目录仍受发布脚本保护，以便历史页面和回滚使用；候选不会引用它。

## 验收

Node 专项从标签重新还原以校验来源清单，并用仓库源码构建候选，对照路由、分包注册、依赖边、CSS 字节及本地资源引用，并用候选运行现有前端回归。可单独用以下命令验证同一个候选。

```bash
(
  set -e
  for admin_frontend_test in tests/Frontend/*.cjs; do
    ZJMF_ADMIN_FRONTEND_DIR="$admin_f2_work/candidate" node "$admin_frontend_test"
  done
)

"$admin_npm" --prefix resources/admin exec -- playwright install chromium
mkdir "$admin_f2_work/frozen"
git archive laravel13-baseline-2026-11-29 public/admin | tar -xf - -C "$admin_f2_work/frozen"
ZJMF_FRONTEND_PHP=/www/server/php/84/bin/php \
  "$admin_npm" --prefix resources/admin run test:browser -- \
  --baseline "$admin_f2_work/frozen/public/admin" --candidate "$admin_f2_work/candidate"
```

Playwright 使用隔离 loopback 响应夹具。可通过 `PLAYWRIGHT_CHROMIUM_EXECUTABLE` 指定已有 Chromium。

浏览器对照覆盖登录权限、冷启动、三语言、配置注入、历史补丁、商品编辑、建单和编辑器。本地驱动列表与主题页面由真实 Laravel 路由使用隔离 SQLite 渲染，外部请求由测试替身提供；候选检查已退役的商店、Debug 和收益提现入口。冻结版的商品编辑调试输出、重复请求取消及登录后版本探测取消单独核对。候选要求零控制台错误和资源失败。

## 发布、清理与回滚

发布前保留本次候选和通过的验收结果。将 `admin_url` 指向实际后台入口，末尾带斜杠。

```bash
admin_url=http://127.0.0.1/admin/
mkdir -p "$PWD/storage/backups/admin-releases"
admin_release=$(mktemp -d "$PWD/storage/backups/admin-releases/release.XXXXXX")

"$admin_npm" --prefix resources/admin run deploy -- \
  --candidate "$admin_f2_work/candidate" --release "$admin_release" \
  --url "$admin_url" --web-user www
"$admin_npm" --prefix resources/admin run deploy:verify -- \
  --url "$admin_url" --web-user www
```

脚本核对候选清单、逐文件哈希和 `www` 可读权限，备份现有入口及可清理的旧资源，先安装新哈希资源并验证 HTTP 响应，再原子切换 `index.html`。旧资源继续服务已打开的页面。切换后验收失败时，脚本恢复此前的入口与清单。部署配置、站点语言包、主题、旧 TinyMCE 静态目录和站点自有文件保持原路径与哈希。新 HugeRTE 资源与其它新生成资源一起在切换入口前验证。冻结输入缺少 favicon 时，构建入口使用内联备用值。部署已有自定义图标时，可将该文件放入冻结输入副本，并通过 `build --source` 构建带原相对图标路径的候选。

待旧入口页面完成刷新后，按此次发布快照清理。清理只删除仍与已备份指纹相符、当前入口已不引用的文件。

```bash
"$admin_npm" --prefix resources/admin run deploy:prune -- \
  --release "$admin_release" --url "$admin_url" --web-user www
```

需要还原时，使用对应发布快照。回滚先恢复此前入口使用的资源，再切换入口并校验 HTTP 指纹。切换异常后，若入口和清单的指纹分别匹配快照中的任一版本，修复文件系统故障后可使用同一命令恢复。

```bash
"$admin_npm" --prefix resources/admin run deploy:rollback -- \
  --release "$admin_release" --url "$admin_url" --web-user www
```
