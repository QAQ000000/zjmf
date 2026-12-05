# 购物车与 OpenAPI 批量续费查询修复（2026-12-06）

本批处理实际购物车、结算展示与 OpenAPI 批量续费预览的逐条查库。保留现有 Laravel Builder、报价计算器与续费服务，没有新增运行依赖、通用 Repository 或跨请求资金缓存，也没有数据库结构变更。

## 购物车

`Shop::quoteCartPage()` 在本次读取中统一准备商品、当前币种价格、配置/子项/价格、商品字段、客户折扣、服务器及导航。普通与递归阶梯配置继续使用原计算、舍入和折扣分摊；可选的绑定活动及资源展示数据在有效条目首次需要时按整批读取。无效条目仍先走原业务校验，避免因为读取无用的可选旧表而改变原错误结果。

快照通过局部变量显式传给原行价格计算器，每次报价重新准备。修改同一 Shop 实例的数据库价格或客户折扣后，再次读取立即反映新值。实际下单仍不传入该快照，继续实时查询、复核归属和事务锁内检查。

继续展示整车，positions 只影响合计；保持空位置、默认配置、type20、数字字符串、隐藏子项、必填字段、有效服务器、OS、绑定主机、供应商倍率、资源及 Home/OpenAPI 展示差异。优惠码的一次性单位分配、客户折扣叠加和原币种也有完整旧报价对照。

配置展示层单次读取所有配置和所选子项，经原 `getProductDetail` 委托显式传递，保留控制器覆写入口。真实 `/cart?action=viewcart` 的前台商品行、配置描述、DOM 和折扣合计都有回归覆盖。前台配置展示使用只读 Shop 构造，不在读取页面时保存购物车或清除访客 cookie。OpenAPI 购物车保留原有构造持久化与访客合并，保持与该端下单输入的衔接；没有扩大本批资金写入改动范围。

## OpenAPI 批量续费

两个入口 `/openapi/hosts/renew/batch`、`/openapi/products/renew/batch` 先验证所选主机，再通过现有 `Renew` / `RenewalQuote` 一次准备主机绑定、商品、价格、配置组、实际选项、阶梯与客户折扣。`Product::getProductCycle()` 使用已有的预读参数，所有主机复用同一个续费报价实例。导航组一次读取，结束前保留最终主机归属复查。

保留返回顺序、可续费状态、试用转正常周期、锁价、手工金额、资源等级、安装费与续费价格区别和逐阶段舍入。普通配置缺失/负价/隐藏、阶梯、不同客户、联系人权限、报价途中转移归属、绑定快照和写入前清除预览输入均有回归覆盖。未修改资金写入、实际续费或模块履约流程。

## 查询证据

Docker MySQL 5.7 下，用原审计相同调用边界复测：

| 读取服务 | 原 100 项 SQL | 修复后 1 / 20 / 100 项 SQL |
| --- | ---: | ---: |
| 无配置购物车，冷缓存 | 902 | 8 / 8 / 8 |
| 无配置购物车，热缓存 | 901 | 7 / 7 / 7 |
| OpenAPI 批量续费，热缓存 | 1603 | 9 / 9 / 9 |

两个真实批量续费 HTTP 路由，无配置均为冷 13 / 热 11 条 SQL；普通与阶梯配置、相同或不同商品均为冷 17 / 热 15 条。购物车真实 HTTP 路由对 1/20/100 行、相同或不同商品、带或不带配置保持固定查询预算；100 个配置及多档阶梯边界另有验证。真实 SSR 购物车 1/20/100 行查询固定，并检查完整商品行、配置和金额，而不再以商品目录页代替购物车测试。

读取服务、前台 SSR 与批量续费查询预算期间使用 SELECT 守卫。OpenAPI 购物车仅放行原构造对当前客户 cart_session 的一条 UPDATE，其他写入仍拒绝，并核对原始商品数据不变。另核对钱包、订单和账单状态；没有写业务库或发起真实支付/续费。计数来自各自隔离夹具，服务读取和完整 HTTP/SSR 的公共开销不同，不表示线上整页耗时。

## 验证入口

新增 `CartQuoteQueryBudgetTest`、`CartConfigurationDetailsQueryBudgetTest`、`OpenApiBatchRenewalQueryBudgetTest`，以及真实 SSR 用例。报价与批量续费另对照冻结旧实现完整返回值。

三组既有购物车财务/配置/OS 回归移植为原生 MySQL 验证，保留业务、库存和事务断言；旧 OpenAPI 续费的 SQL 监听适配 MySQL 标识符引号，使归属转移竞态断言实际生效。

```bash
runuser -u www -- env APP_PHP=/www/server/php/84/bin/php \
  bash scripts/test-mysql57.sh \
  tests/Feature/CartQuoteQueryBudgetTest.php \
  tests/Feature/CartConfigurationDetailsQueryBudgetTest.php \
  tests/Feature/OpenApiBatchRenewalQueryBudgetTest.php \
  tests/Feature/OpenApiBatchRenewPreviewTest.php
```

本机 CLI 另使用隔离 INI 扫描目录；全部数据库验证采用 Docker MySQL，未使用 SQLite。既有超限 app 文件只能缩短，新文件保持在 600 行内。

最终相关回归两组分别为 145 项与 214 项，共 359 项通过。最终报价 23 项另行复验通过，不重复计入总项数；另有独立只读复核的 7 项隔离用例。路由仍为 1,532 条；PHP 语法、严格 UTF-8、差异和文件长度检查通过。Shop 从 791 缩至 767 行，新增预读类为 226 行，并已收紧旧文件基线。
