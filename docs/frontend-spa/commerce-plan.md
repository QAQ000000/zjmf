# 统一 SPA 商务闭环：接口与迁移方案

源码基线 `0e46ba4`。本文件只基于当前源码审查，不把供应商插件调用视为已联调通过。所有接口相对 `/v1`；`/openapi` 当前复用同一路由文件，因此 SPA 专用改造应放入独立的 `/v1` 扩展文件，避免改变旧 OpenAPI 输出。

## 已有可复用链路

| 阶段 | 现有接口 | 输入与输出 | SPA 处理 |
| --- | --- | --- | --- |
| 目录 | `GET /goods/{fgid?}/{gid?}/{pid?}` | `data.first_group[].group[].products`、`currency`；组含 `order_frm_tpl`、`tpl_type` | 统一目录与分类；按服务端可见性过滤，不直接调用 V10 的缺失 URL。 |
| 配置 | `GET /goodsconfig?pid=&billingcycle=` | `product.cycle[]`、`option`、`custom_fields`，高级版另有 `links` | 周期、选项、数量、联动与自定义字段渲染为 Vue 控件。读取失败/缺商品需明确 400/404，不能让旧方法的空数组访问变成 500。 |
| 实时报价 | `POST /goods/total` | `{pid,billingcycle,configoption,qty}` → `data.products`，金额服务端重算 | 防抖、取消过期请求，只有最新报价生效；前端不计算最终可支付价。 |
| 加入 | `POST /cart/goods` | `pid,billingcycle,serverid,configoption,customfield,qty,os,host,password,hostid,checkout` | 保留手机绑定、实名、库存、试用限制；开发者应用 hostid 必须由服务端查所有权。 |
| 购物车 | `GET /cart` | `data.cart_products`（位置键）、`total_price`、`currency`、`promo`、`gateway_list`、`default_gateway`、登录后的余额/信控摘要 | 当前普通商品 OpenAPI 投影刻意删掉了配置展示字段；建议 SPA 专用投影调用 `Shop::getShopPageData()`，保留完整 QRccart 摘要。 |
| 编辑 | `GET/PUT /cart/goods/{position}`、`PUT /cart/goods/{position}/qty` | GET 返回配置数据和已有行，数量写入后返回重报价 | 每次修改后刷新整个购物车位置/报价，禁止继续使用旧位置选择。 |
| 删除 | `DELETE /cart/goods/{position}`、`DELETE /cart/clear` | 删除单行/登录后清空 | 清空原接口要求登录；SPA 应给游客同等能力并使用现有 Shop 的 Cookie 逻辑。 |
| 优惠码 | `POST/DELETE /cart/promo` | POST `{promo}`；成功后重新 GET cart | 失败不沿用旧报价。 |
| 下单 | `POST /cart/checkout` | `payment,position[],notes`；200→`data.invoiceid`，1001→`data.hostid[]/url` | 登录+`orders` 权限；按钮在提交中锁定，200 导向统一支付页，1001 导向新主机/完成页。 |
| 账单 | `GET /invoices/{id}` | `detail`、`invoice_items`、交易/网关数据（见源方法） | 严格发票所有权；不以 UI 隐藏代替权限。 |
| 网关准备 | `POST /pay` | `{invoiceid,payment,flag}`；`flag=1` 仅摘要，默认调用插件返回 `data.pay_html` | SPA 中禁止 `v-html` 执行支付 HTML；新增结构化 payment intent 或隔离的服务端支付文档。 |
| 余额 | `POST/DELETE /invoices/{id}/fund` | `{use_credit}`；200/1001，服务端 `InvoiceBalance` 原子处理 | 二次确认并重取账单，避免多次点击与支付方式竞争。 |
| 信控 | `POST /invoices/{id}/credit` | `{use_credit_limit}`；需配置/客户允许 | 后端继续检查不能与余额混付、额度、账单类型与状态。 |
| 轮询 | `GET /invoices/{id}/status` | 1000→已支付及 host IDs；1001→当前未支付（旧消息写 Payment failed） | SPA 适配为 `pending/paid`，pending 不是终态失败；限制轮询频率、卸载/隐藏时停止。 |

源证据：`app/Http/Controllers/OpenApi/CartController.php`（`goods`、`goodsConfig`、`goodsTotal`、`addGoods`、`cartPage`、`cartCheckout`）；`OpenApi/PayController.php`；`OpenApi/InvoicesController.php`；`app/Services/Logic/Shop.php`；`app/Services/Cart/{CheckoutCartInput,CheckoutProductQuote,CheckoutOrderWriter,CheckoutCompletion}.php`。

## 必须保留的边界

- 身份只来自中间件可信 `uid/contactid/is_api` 属性；所有前端 `uid` 字段均不能参与身份决策。
- 游客购物车在 `shop_cookie`；登录购物车在 `cart_session`。`new Shop($uid)` 默认会合并游客 Cookie 并写库/清 Cookie，`new Shop($uid, false)` 才是无持久化读取。引导接口不能无意把一次 GET 变成额外合并/写入。
- `CheckoutCartInput::prepare()`：**缺少 `position` 会选择整个存储购物车**；显式空数组/全无效位置在非直接购买模式会拒绝。SPA 只提交当前刷新后确认的非空位置集合；修改数量/配置、删除、窗口重新激活后使旧选择失效，待刷新再下单。不得把空选择去掉该键后提交。
- 现有结账在 Service 内重新计算金额、库存、优惠码和客户可购买数量，并通过事务+行锁/原子扣减落库，不能换成信任浏览器报价。
- 联系人下单必须具有 `orders`；支付与账单必须具有 `invoices`。登录成功不等于有权付款。
- 网关回调 URL、签名、金额、网关归属和支付幂等继续走 Laravel 后端。前端支付状态只能由拥有者账单接口确认。
- 无支付网关、失效商品、无可用周期、缺实名/手机和供应商错误均需可读错误与恢复入口，不可生成假的价格/成功状态。

## V10 cloud / DCIM / 通用商品

现存 `public/themes/cart/qrccart/v10/api/` 的 41 个唯一 method+URL 调用有 **37 个没有专属路由**，其余 3 个 `/cart`/`/pay` 命中 HTML 或混合契约，只有 `/country` 的 GET 可视为结构兼容。`/v10/host/product/*`、`/cart/v10/*`、`/login/v10/auth` 等不能直接复用；模板存在不代表相关插件服务已安装。

本轮以本地已有 ConfigOptions/Cart/CheckoutProductQuote 等统一 JSON 配置树为主，保留 `option_type`、`sub`、`links`、周期、OS、自定义字段的表达能力。供应商 `api_type=zjmf_api/resource` 和 `location_version/upstream_version` 对应能力在后端成熟适配层调用，前端不直连上游、不透传供应商密钥。V10 专属套餐/线路/VPC/磁盘/镜像如本地业务服务缺少契约，必须显式报告 capability=false；需要后续实际模块/隔离替身联调，不能用通用下拉框声称已还原这些功能。

对应证据：`docs/frontend-inventory/v10-api-compatibility.csv`、`integration-dependencies.md`；`resources/views/cart/qrccart/configureproduct-v10-{cloud,dcim,common}.blade.php`；`Home/CartController::getProductConfig()`；`OpenApi/CartController::goodsConfig()`。

## SPA 专用 JSON 增补建议

1. `/v1/spa/catalog`：批量目录+客户货币，归并当前 `goods` 的分组字段，删除不必要上游细节。
2. `/v1/spa/catalog/{id}/configuration` 与 `/quote`：安全空商品处理、完整配置树和 capability 标识；复用配置/报价服务，避免重复计价。
3. `/v1/spa/cart`：完整可读购物车投影、位置与数量，以及版本摘要；写入仍复用现有 Shop 验证。
4. `/v1/spa/cart/checkout`：强制显式非空 `positions`，适配为旧 `position`，保持事务写链路和 200/1001 语义。对过期购物车版本拒绝并要求刷新。
5. `/v1/spa/invoices/{id}/payment`：返回 `redirect`/`form`/`qr`/`hosted` 的类型化目标与状态 URL。旧插件只能输出任意 HTML 时，在专属后端文档中隔离，不把其脚本引入主应用域的 DOM。
6. `/v1/spa/invoices/{id}/payment-status`：标准 `{state:'pending'|'paid'|'expired',host_ids}`，同时保留原 API 不改，按原服务端账单状态判定。

所有写路径需 Feature 测试覆盖游客、主账号、无 `orders/invoices` 联系人、其他客户账单/hostid、显式空位置、陈旧位置、库存竞争/回滚、余额/信控混付、网关回调不匹配与重复提交。测试数据库使用内存 SQLite 或显式隔离 MySQL，不连接业务库执行写入。
