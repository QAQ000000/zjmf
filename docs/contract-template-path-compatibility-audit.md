# 合同页模板路径兼容排查（2026-11-27）

用户报告 `GET /contract` 报 `is_file(): open_basedir restriction in effect. File(/contract)`。`ZjmfServiceProvider.php` 的堆栈行是转交 PHP 警告的位置，实际文件检查发生在 `think\View::resolveTemplatePath()`。

## 问题特征与旧版证据

调用链为 `ViewClientsController::contract()` → `view('/contract')` → `think\View::fetch()` → `resolveTemplatePath()`。`/contract` 是相对于主题根目录的逻辑模板名，实际模板为 `public/themes/clientarea/default/contract.tpl`。迁移实现先执行 `is_file($template)`，会尝试检查磁盘根目录的 `/contract`，在网站的 `open_basedir=项目根:/tmp/` 下触发异常。

旧版 `/www/wwwroot/zjmf/vendor/thinkphp/library/think/view/driver/Think.php` 的 `fetch()` 先用 `pathinfo(..., PATHINFO_EXTENSION)` 区分输入：无扩展名的名称先经 `parseTemplate()` 转换到主题目录，再检查文件。`parseTemplate()` 明确支持前导 `/`，并去掉这个前导字符后拼接主题根和 `.tpl` 后缀。

修复恢复这个判定顺序：只有带扩展名的输入才直接检查文件；无扩展名的逻辑名称进入已有的主题目录解析。显式绝对 `.tpl` 文件、已配置的 `view_path`、主题候选目录、include 和编译缓存继续使用原有逻辑。

## 组合搜索与确认范围

对 `app/`、`resources/`、`routes/` 的 **406 个 PHP 文件**组合搜索 `is_file()`、`file_exists()`、`is_dir()`、`realpath()`，共命中 **243 个文件检查调用点、62 个文件**。同时搜索带前导 `/` 的 `view()/fetch()` 调用，并沿模板、上传、下载、插件和合同文件路径的生产者核对实际类型。

```bash
rg -n 'is_file\(|file_exists\(|is_dir\(|realpath\(' app resources routes -g '*.php'
rg -n '(view|fetch)\(["\x27]/' app -g '*.php'
rg -n 'contract_get|contract_sign|app_file_url|view_path|parseTemplate' app resources routes -g '*.php'
```

确认三个现有前台页面共享同一问题：

| 页面 | 调用处 | 逻辑名称对应的真实模板 |
| --- | --- | --- |
| 合同管理/签订入口 | `ViewClientsController.php:2355` | `/contract` → `clientarea/default/contract.tpl` |
| 可签订产品列表 | `ViewClientsController.php:2337` | `/contracthost` → `clientarea/default/contracthost.tpl` |
| API 管理 | `ViewClientsController.php:2319` | `/apimanage` → `clientarea/default/apimanage.tpl` |

`/admin_index` 的同类调用所在方法没有当前实际路由，只作为逻辑模板解析兼容用例。插件父类先将逻辑名称转换为插件目录内的文件；下载和临时上传先拼接项目根；合同 PDF、印章和签名使用项目内磁盘配置；图片编码已有 `/upload/` 到 `public_path()` 的转换。未确认这些调用存在同样问题，因此本轮业务改动限于模板解析器。

## 验证

新增 `tests/Feature/FrontendTemplatePathCompatibilityTest.php`，每次渲染在全新的 PHP 子进程中实际启用与网站一致的 `open_basedir`，所有 `E_WARNING/E_NOTICE` 都转为异常，核对真实合同主题及 include、前导斜杠名称、子目录模板与显式文件路径。合同页实际渲染待签合同记录、签订按钮和支付弹窗 include，另外覆盖合同申请页和 API 管理页。测试使用隔离的 SQLite/array 环境和临时文件，不签署真实合同、生成业务流水或调用上游。

- 修复前 **14 项失败、1 项通过**，日志中的错误直接来自 `is_file('/contract')` 等逻辑名称，绝对 `.tpl` 文件用例通过。
- 修复后 **15 项通过、48 个断言**，真实限制下无路径警告；缺失的逻辑模板返回空字符串。
- `route:list --except-vendor` 正常加载 1686 条路由，三个页面均保留 `web/cross.domain/user.check` 中间件。两个 PHP 文件语法及 diff 检查通过。

- 完整套件 **834 项通过、10303 个断言**，使用 `www` 用户及 `/www/server/php/84/bin/php` 执行。`storage/`、`bootstrap/cache/` 保持 `www:www 775`。
