# 购物车生成订单的选填 OS 排查（2026-11-27）

用户提交 `POST /cart`（`action=viewcart&statuscart=checkout`）时，在 `Home/CartController::settle()` 的第 2203 行出现 `array_keys(null)`。上一轮已覆盖商品配置、加购和报价，但没有覆盖此次实际生成订单的分支。

## 特征、批量搜索与旧版核对

出错写法为 `array_keys($v["os"])[0] ?? 0`，以及同一行的 `array_values($v["os"])[0] ?? ""`。外层 `??` 只能保护最终的数组下标，不能保护函数接收到的 `null`。普通商品没有操作系统选项时，`Shop::checkProductToArr()` 不保存 `os`，这种缺省记录符合原有购物车契约。

先检索 `app/Http/Controllers` 和 `app/Services/Logic` 中全部 `array_keys()` / `array_values()`，共 165 个命中行；再组合筛选“调用后才写 `??`”及“直接读取 os/configoption/customfield 映射”，追踪数据生产入口和调用链。确认以下六处与本次错误相同：

| 生成订单入口 | 免费分支 | 付费分支 | 旧版对应行 |
| --- | --- | --- | --- |
| Home/CartController.php | 2137 | 2203 | 1992 / 2055 |
| OpenApi/CartController.php | 818 | 884 | 818 / 881 |
| Admin/OrderController.php | 1621 | 1673 | 1302 / 1351 |

旧版对照目录为 `/www/wwwroot/zjmf/app/{home,openapi,admin}/controller/`。六处均沿用了相同表达式，是旧代码在 PHP 8.4 下发生的类型错误。

排除的命中：

- `Shop` 两处 OS 显示逻辑已先提供空数组默认值；Home/OpenAPI 的配置差集计算已有条件守卫。
- Home 商品详情中的配置映射由 `Shop::getShopPageData()` 重验并保存，当前正常调用链得到数组；主机详情相关数组来自始终返回数组的 `ConfigOptions::showInfo()`。
- 未将未经验证的上游响应、损坏数据假设扩展为本轮修改。

## 修复

仅将六处表达式的函数参数改为 `$v["os"] ?? []`。缺省、`null` 或空数组保存为 `dcim_os=0`、`os=""`；已选操作系统继续使用映射的首个键值。保留价格计算、付款、库存、结算选择和认证逻辑。

## 验证

使用 `/www/server/php/84/bin/php`，以 `www` 用户运行测试。所有新增用例先断言 SQLite `:memory:` 与 array 缓存、会话；使用合成客户、商品、购物车及订单表，队列伪造，通知或异步出口隔离，商品不自动开通。

- 修复前，前台付费商品缺省 OS 的真实 `settle()` 调用在第 2203 行精确复现附件异常；后台真实 `save()` 的免费、付费缺省 OS 用例分别在第 1621 / 1673 行复现相同错误。后台合法 OS 基线正常。
- `CartCheckoutOsCompatibilityTest`：16 项通过、328 个断言。覆盖前台/OpenAPI、免费/付费，以及 missing/null/empty/selected OS；核对真实订单与主机落地、付费账单和明细合计 12.00、购物车已选项移除、合法 OS 映射、库存保持及事务结束。
- `AdminOrderOptionalOsCompatibilityTest`：4 项通过、94 个断言。覆盖后台免费/付费与缺省/合法 OS；核对订单、主机、付费账单和明细合计 110.00，以及异步通知未执行。
- 完整测试套件：1075 项通过、13547 个断言，耗时 194.42 秒；保留项目已有的中间件 Request 动态属性弃用提示。
- 五个 PHP 文件语法检查通过，差异检查通过；路由正常加载 1687 条，保留既有 API 文档生成器弃用提示。`storage/`、`bootstrap/cache/` 保持 `www:www 775`，对 Web 用户可写。

未重放附件 Cookie 或向实际业务数据库提交结账、付款、库存扣减、资源开通；未运行会修改业务状态的定时任务。
