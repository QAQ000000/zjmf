# 账单页空购物车计数排查（2026-11-27）

用户打开 `GET /viewbilling` 时，编译模板 `tp_5f122ebb2a9ed3042e5f78cdcfc18a33.php:135` 对 `null` 调用 `count()`，页面返回 500。错误位于公共页头，尚未进入付款提交或支付回调。

## 根因与旧版核对

`ViewBaseController::view()` 会为账单页及其他会员页读取 `Shop::getShoppingCart()`，赋给 `CartShopData`。`Shop::_init()` 读取既有购物车记录后直接 `json_decode(cart_data, true)`，空字符串或 JSON `null` 都得到 `null`，随后 `save()` 还会将它保存成字符串 `null`。

这不是只能由损坏数据触发的情况：前台 `clearCart()`、OpenAPI `cartClear()` 本来就写入空字符串；前台和 OpenAPI 结算也以空字符串作为默认的剩余购物车。这些约定在 `/www/wwwroot/zjmf` 旧版中同样存在。

公共 `header.tpl:134/135` 的条件与输出直接执行 `count($CartShopData)`。这段模板位于 HTML 注释内，但旧 ThinkPHP 模板引擎同样会编译执行；HTML 注释只隐藏浏览器中的内容，不能跳过 PHP。因此不修改全局模板注释语义。

## 组合搜索与确认范围

组合搜索模板中的原生 `count()`、HTML 注释里的模板标签、`CartShopData`、`getShoppingCart()`、购物车 JSON 解码及清空写入路径。

- 模板共 35 处原生 `count()`，分布于 23 个文件；8 处位于 HTML 注释内。
- 确认公共页头的两次计数可收到空购物车 `null`。所有使用默认公共页头的会员页面，以及回退该页头的子主题，都可能受影响。
- 附加 IP、实名认证选项、控制台按钮和购物车商品计数，经核对已有数组生产保证或条件守卫，未批量替换。
- 同时核对账单、支付和共享购物车调用链的计数；没有追加仅凭字段名称推测的上游数据修复。

## 修复

仅在 `Shop::_init()` 的存量购物车解码处，将解码后的空值归一为 `[]`；传入 JSON 解码器的 SQL NULL 也先转为空字符串。这样既保护页头读取，也避免内部再次保存 JSON `null`。

合法购物车结构、商品、配置与优惠码保持原样，游客合并继续遵循既有规则。未修改全局空字符串处理、认证、结算选择、金额计算或支付流程。现存空字符串或 JSON `null` 记录在正常读取后即可恢复，无需批量修改业务数据或清理模板缓存。

## 验证

PHP 命令使用 `/www/server/php/84/bin/php`，以 `www` 用户执行；测试使用 SQLite 内存库与 array 缓存、会话，插件钩子隔离。

- 修复前，真实 `Shop` 的空字符串读取稳定返回 `null`；真实账单模板加公共页头的回归精确复现附件中的相同缓存文件、第 135 行 `count(null)`。
- `ShopEmptyCartCompatibilityTest`：9 项通过、84 个断言。覆盖空字符串、JSON null、SQL NULL、空数组、空商品列表、完整商品配置与优惠码、首次创建、游客空车和清空后重新合并游客购物车；核对保存结果及再次读取。
- `BillingEmptyCartTemplateCompatibilityTest`：4 项通过、88 个断言。覆盖空字符串/JSON null 与已付款/未付款账单；真实账单、公共页头、页脚、支付弹窗均正常渲染，账单金额保持 12.00，每项再次渲染以验证缓存路径。
- 完整测试套件：1088 项通过、13719 个断言，耗时 175.46 秒。保留项目已有的 Request 动态属性弃用提示。
- 三个 PHP 文件语法及差异检查通过，1687 条路由正常加载；路由命令保留既有 API 文档生成器弃用提示。`storage/` 和 `bootstrap/cache/` 保持 `www:www 775`，Web 用户可写。

未重放附件 Cookie、调用真实付款、扣库存、开通产品或上游接口，未执行会修改业务状态的定时任务。
