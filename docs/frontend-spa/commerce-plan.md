# 统一 SPA 商务闭环：接口与迁移方案

源码基线 `0e46ba4`。本文件只基于当前源码审查，不把供应商插件调用视为已联调通过。所有接口相对 `/v1`；`/openapi` 当前复用同一路由文件，因此 SPA 专用改造应放入独立的 `/v1` 扩展文件，避免改变旧 OpenAPI 输出。

## 已有可复用链路

| 阶段 | 现有接口 | 输入与输出 | SPA 处理 |
| --- | --- | --- | --- |
| 目录 | `GET /goods/{fgid?}/{gid?}/{pid?}` | `data.fgs[].group[].products`；组含 `order_frm_tpl`、`tpl_type` | 统一目录与分类；按服务端可见性过滤，不直接调用 V10 的缺失 URL。 |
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


## 本轮交付的 SPA 商务接口

相对 `/v1/client`：`GET commerce/catalog`；`GET commerce/products/{id}/configuration` 与 `POST .../quote`；`GET/DELETE commerce/cart`；`POST commerce/cart/items`；`GET/PUT/DELETE commerce/cart/items/{position}` 与 `PUT .../quantity`；`POST/DELETE commerce/cart/promotion`；`POST commerce/cart/checkout`；`GET commerce/invoices/{id}`，以及该账单的 `POST payment`、`GET status`、`POST/DELETE balance`、`POST credit`。

目录缓存沿用原站点默认货币，并显式返回 `currency` 与 `checkout_currency`，不把默认价错误标记成客户货币。具体配置、报价、购物车及下单使用客户真实货币。购物车配置摘要使用两条批量查询补齐可读标签，不从不透明 OpenAPI 投影猜测配置。结账强制非空 `positions`、购物车 `revision`、条款确认；revision 在报价规范化内存副本之前计算，避免与实际存储状态不一致。Laravel JSON 与传统 POST InputBag 同步后再调用现有事务写链路，用户输入 `cart_data/uid/downstream_*` 不进入该委托。

支付 `redirect` 只接受完整 HTTP(S) 地址；`qr` 为二维码数据；HTML 支付文档只能放入不含 `allow-same-origin` 的 iframe sandbox，不能使用主应用 `v-html` 执行。`status` 返回 `pending/paid/closed`，页面轮询有次数、页面隐藏及卸载边界。组件不会自动发起网关支付。

验证包括真实配置→报价→购物车→账单/主机/库存落库、游客购物车数量修改→Bearer 登录合并、空/陈旧/部分陈旧结账选择、联系人无权限零写入、账单越权拒绝，以及支付沙箱、报价竞态、登录返回购物车、税务发票零费用/费用账单、续费折扣和合同申请等回归。V10 专属套餐、VPC、线路、磁盘和远程插件的运行能力仍以实际安装与业务接口为准，不能仅靠本轮统一配置控件声明完成。


## 服务管理补充与验证

统一服务列表现支持显式多选批量续费；预览只显示后端确认可续费的主机，金额以 `amount - saleproducts`、总额以 `total - totalsale` 展示。更改周期、筛选、页码和返回数据后清除旧确认；只有 `orders` 联系人才可创建续费账单，`products` 联系人仍可查看报价。

`HostCategoryManager` 与 SPA 原生分类 API 只操作当前客户的分类/主机，删除空分类正常成功，删除分类仅将当前客户对应主机重置到默认分类。管理动作保留 `manageproducts`，展示保持 `products`。服务模块图表由后端真实 capability/select 定义驱动，原生 SVG 支持 line/area/bar 与数据明细；无定义不制造 CPU/流量请求。专用 DCIM 保留原有 `detail` 交换机端口与 `traffic` 进出流量链路：新 `/hosts/{id}/module/traffic/ports`、`/traffic` 适配只公开端口白名单，校验当前所有者、Active 状态、traffic 授权、端口归属和时间范围；复用 `Dcim` 服务的上游绑定及发送前所有权复核。电源状态仅在模块声明 status 能力时读取。

支付页在切换账单或卸载后丢弃旧网关、二维码、余额/信控和轮询响应；旧账单请求不会覆盖新账单，也不会为新账单意外启动支付轮询。前端测试覆盖旧网关文档竞态、旧余额请求完成后不得刷新新账单，以及 HTML 网关的不透明 sandbox。该批次不包含远程模块安装或生产支付/SMTP/短信调用；已有 V10 配置能力按本地业务服务提供的真实选项处理。

## 附加服务与 NAT

新增 `/hosts/{id}/addons` 汇总现有 `Home\HostController::getFlowpacket()` 的可售包、当前流量及本期已购包，白名单投影并保留已有售罄/上游加价语义；本地重装次数展示实际本周已用及可用总额，重装报价沿用 `ClientDcimOperations`。`POST addons/flow` 与 `POST addons/reinstall` 均要求 `orders`，继续使用 `DcimAddOnOrders` 的事务、库存保留和支付后交付流程；`products/manageproducts` 权限不授予产生新订单的能力。无账单权限的联系人得到当前 SPA 内的订单结果回执，不跳转到无权限的支付页面。

`GET /hosts/{id}/nat` 固定可信路由主机、强制 `nat=1` 读取既有模块接口，只返回 `dcimcloud.nat_acl/nat_web` 两个字符串；Vue 以插值显示，不执行供应商 HTML。所有附加读取与写入在调用旧业务前先检查当前客户所有权，忽略客户端 `uid/host_id/id` 覆盖。专项覆盖实际包与次数账单落库、只读联系人零写入、越权先拒绝、NAT 字段白名单及 HTML 作为文本显示。
