# 产品详情模板未定义常量排查（2026-11-27）

用户报告 `GET /servicedetail` 在魔方云产品详情页报 `Undefined constant "ontrial"`。堆栈中的 `storage/framework/views/tp_*.php` 是生成文件，真实来源为 `public/themes/clientarea/default/servicedetail/zjmfcloud.tpl:625`。

## 特征、搜索与核对

先组合搜索主题条件中的裸字比较、条件内部的过滤器、数组下标和原生 PHP 常量引用，再通过 PHP AST 区分字符串、函数调用、常量和 JavaScript。扫描范围为 `app/`、`resources/`、`routes/` 的 413 个 PHP 文件，以及 `public/themes/` 的 190 个 `.tpl/.html` 模板。模板先经过当前 `think\View::compileThinkTags()` 编译，再分析实际生成的 PHP；全部文件解析成功。

组合搜索示例：

```bash
rg -n '\{(?:if|elseif)\b[^\r\n}]*([=!]=\s*|\b(?:eq|neq)\s+)[A-Za-z_][A-Za-z0-9_]*\b' public/themes -g '*.tpl' -g '*.html'
rg -n '\{[^}]*\|count' public/themes -g '*.tpl' -g '*.html'
rg -n '\bontrial\b|\bASC\b|\bDESC\b|\bAPP_DEBUG\b' app public/themes -g '*.php' -g '*.tpl' -g '*.html'
```

不能仅凭正则命中就替换。AST 扫描排除 `true/false/null` 后有 938 个常量引用、96 个常量名，已对照定义位置、加载时机和实际调用条件逐项排除合法引用。业务 PHP 中的 `ASC/DESC` 已在 `legacy_common.php` 定义；`PDF_*` 在 TCPDF 加载时定义；`VIEW_TEMPLATE_*` 由控制器定义或有 `defined()` 判断。两处 `APP_DEBUG` 分别位于不可达代码和无实际路由的方法，未据此扩大修复范围。

## 已确认并修复的五处

下列行号均指原始主题文件，目录为 `public/themes/clientarea/default/servicedetail/`：

| 文件 | 行号 | 实际问题与修复 |
| --- | --- | --- |
| `zjmfcloud.tpl` | 625 | `==ontrial` 把试用周期当成常量，改为 `== 'ontrial'` |
| `cloud.tpl` | 372 | 条件中的 `console\|count` 被编译为位运算和常量，改为 `count($Detail.module_button.console)` |
| `dedicated.tpl` | 393 | 同上 |
| `general.tpl` | 147 | 同上 |
| `zjmfdcim.tpl` | 421 | 同上 |

旧版 `/www/wwwroot/zjmf` 保留相同表达式。`ontrial` 原意是试用付款周期；该条件位于“已付且非免费/一次性付款”的分支，因此正常月付也会触发错误。PHP 7 允许未定义裸字常量退化为字符串，PHP 8 直接抛异常。修复后月付可操作自动续费开关，试用禁用开关，免费、一次性或未付不显示此开关。

另四处原意是按控制台按钮数量选择单按钮或下拉菜单。当前兼容编译器在输出标签中支持 `|count`，在条件表达式中将 `|` 原样保留，因此只有存在控制台按钮并进入此分支时才报 `Undefined constant "count"`。改用模板中已有的显式 `count(...)` 写法，保留原条件、按钮动作和显示结构；DCIM 的外层控制按钮条件也保持原状。

只修改五处源模板，不修改生成缓存、不新增常量，也不把所有未知常量全局转成字符串。模板缓存键包含源文件修改时间，正常渲染会编译新版本。

## 验证

新增 `tests/Feature/ProductDetailTemplateCompatibilityTest.php`，通过真实父模板 `servicedetail.tpl` 和实际子模板、include 链进行渲染；插件 hook 使用测试替代，测试环境使用 SQLite 内存库，不调用上游或写入业务数据。

- 修复前，18 个用例中 11 个失败，分别复现 `ontrial` 和 `count` 未定义常量，其余 7 个非触发分支通过。
- 修复后，18 个用例、102 个断言通过：月付、试用、免费、一次性、未付、自动续费开启/关闭，以及四类产品的零个、单个、多个控制台按钮。每个用例重复渲染以覆盖缓存；断言实际 DOM 中开关状态、控制台动作及下拉样式。
- 完整套件 **819 项通过、10255 个断言**。新增测试使用独立进程，避免其他页面测试遗留的后台主题常量干扰前台模板解析。
- 修复后复扫 413 个 PHP 文件、190 个模板，解析错误为 0；主题中的 `ontrial`、`count` 常量引用均已清零。测试文件语法、产品详情路由和 diff 检查通过，`storage/`、`bootstrap/cache/` 保持 `www:www 775`。

命令使用 `/www/server/php/84/bin/php`，Laravel 命令以 `www` 用户执行。原主题中 CRLF 文件保留原换行，diff 检查使用 `git -c core.whitespace=cr-at-eol diff --check`。
