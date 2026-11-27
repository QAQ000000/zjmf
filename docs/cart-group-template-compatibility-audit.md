# 购物车商品分组显示排查（2026-11-27）

用户反馈购物车商品分组不显示。本机只读核验：`GET /cart/index` 返回 1 个一级分组、3 个二级分组和 2 个商品；`GET /cart` 为 HTTP 200，商品卡片存在，分组导航链接为 0。

## 根因与旧版依据

购物车父模板使用完整主题名称引用组件，例如 `{include file="cart/default/sidebar-categories"}`。迁移的 `think\View::resolveTemplatePath()` 先定位到具体主题目录，再拼接这个名称，形成 `public/themes/cart/default/cart/default/sidebar-categories.tpl`，未找到文件后静默输出空字符串。

旧版 `/www/wwwroot/zjmf/vendor/thinkphp/library/think/view/driver/Think.php:63` 配置 `view_directory_themes` 与公共 `view_themes`；`think/Template.php:1256` 对带购物车主题前缀的引用切换到 `public/themes/` 根目录。迁移兼容层遗漏了这条解析规则。

组合搜索确认有 4 个实际引用：默认主题的 `sidebar-categories`、区域和省份主题的 `topbar-categories`，以及区域主题的 `config`。独立渲染三个导航组件均正常，渲染各自的完整 `product.tpl` 时分组全部消失。隔离 SQLite 核对真实分组查询和 `productFun()` 后，一级/二级关系、隐藏过滤及排序正常。

## 修复

在已有路径解析器中，为 `cart/<theme>/...` 名称优先加入公共 `public/themes/` 根目录候选，恢复旧版购物车主题引用的含义。分组导航和区域商品配置组件共同恢复。

## 验证

所有自动化验证使用 SQLite 内存库及 array 缓存/会话，PHP 命令以 `www` 用户和 `/www/server/php/84/bin/php` 执行。页面核验仅执行 GET 请求。

- 新增 `CartGroupTemplateCompatibilityTest`，通过真实购物车父模板及 include 链核对单组默认选择、多组显式选择、分组名称/链接/高亮、商品内容、区域配置表单、付款周期和实际 `open_basedir` 边界；每个父模板重复渲染以覆盖缓存。
- 修复前的父模板用例均因缺失导航链接失败；修复后精简专项 **7 项通过、255 个断言**。
- 修复后本机 `GET /cart` 返回 HTTP 200、3 个分组链接。真实浏览器显示分组，并成功点击切换分组、显示选中状态，无页面脚本异常。
- `route:list --except-vendor` 正常加载 1686 条路由，PHP 语法与 diff 检查通过。
- 完整测试套件 **987 项通过、12485 个断言**，耗时 144.96 秒；`storage/`、`bootstrap/cache/` 保持 `www:www 775`。
