# 迁移问题特征组合排查（2026-11-27）

基线：`9ad0e8a`。迁移项目为 Laravel 13 / PHP 8.4；旧版 `/www/wwwroot/zjmf` 仅用于源码对照。

## 筛选方式

从历史修复提取特征，先搜索候选，再组合核验：实际路由或调用方、输入或数据库结果来源、旧版语义、前端消费方式、隔离复现。搜索命中不直接等于业务故障。

| 历史问题特征 | 组合核验条件 |
| --- | --- |
| 循环内才赋值，随后返回列表或调用数组函数 | 查询能否为空；返回值是否进入 `foreach`、`array_values`、`array_map` 或前端数组方法 |
| TP5 helper 与 Laravel helper 同名 | 读取还是创建对象；调用方期望的类型；同一请求中的写入、删除、再次读取 |
| 请求类型修饰符、字段存在判断被当作普通键 | `input("uid/d")`、`input("amount/f")`、`input("?ids")`；实际保存、分页与部分更新 |
| `false`、`0`、空字符串和缺省值混淆 | 清零操作、未提交字段是否保留、默认值是否在类型转换前被改成零 |
| PHP 7 可容忍、PHP 8 抛异常的引用调用 | `end(explode(...))`、`array_pop(explode(...))`；确认成功业务分支可以走到该行 |
| 旧类型闭包传入新查询对象 | `where`、`whereOr`、`union` 是否已构造 `think\db\Query` 包装对象 |
| 解码、配置或查询返回空值后参与数组处理 | 验证数据允许为空，区分正常缺省、无效参数和孤立的旧模块 |
| 路径、上传或复制失败后继续执行 | 核对 public 路径、失败返回、数据库写入顺序；不改插件厂商 SDK |

## 可重复搜索

以下范围覆盖控制器、服务、旧业务代码和 helper，不扫描 `vendor/` 和 `public/plugins/` 厂商 SDK。

```bash
rg -n --pcre2 --glob '*.php' -e '\b(end|reset|current|next|prev|array_pop|array_shift)\s*\(\s*[\\A-Za-z_]\w*\s*\(' app/Http/Controllers app/Services app/Support app/Compat/Legacy

rg -n --pcre2 --glob '*.php' -e '(?<![A-Za-z_\\:>])\bcookie\s*\(' app/Http/Controllers app/Services app/Support app/Compat/Legacy

rg -n --glob '*.php' 'input\(' app/Http/Controllers app/Services
rg -n --glob '*.php' -e '->scene\(' -e 'json_decode\(' -e 'array_merge\(' -e 'in_array\(' app/Http/Controllers app/Services app/Support

rg -n --glob '*.php' -e 'function.*\\think\\db\\Query' app/Http/Controllers app/Services app/Support app/Compat/Legacy
rg -n --glob '*.php' -e 'array_values\(' -e 'array_map\(' -e 'foreach\s*\(' app/Http/Controllers/Admin/ConfigOptionsController.php app/Http/Controllers/Home/CartController.php

rg -n --glob '*.php' -e '\b(copy|chmod|is_file|file_put_contents)\(' app/Http/Controllers app/Services app/Support
```

基线中，引用调用候选命中 7 行、全局 `cookie()` 命中 3 行、带类型修饰符的 `input()` 命中 26 行、`input("?字段")` 命中 2 行、旧查询类型闭包命中 281 行；直接传数组给 `scene()` 为 0 行。这里统计的是匹配行，不是故障数量或调用数量。

修复后，活动调用链中的 6 行引用错误已处理，保留 1 行无调用证据的候选；业务代码中 3 行全局 `cookie()` 已清除。`input()` 调用和查询闭包保留原写法，通过共享兼容层恢复其语义。

## 已复现并修复

| 确认的问题 | 实际触发条件及影响 | 本轮处理 |
| --- | --- | --- |
| 全局 `input()` 绕过 TP5 请求解析 | 余额、信用额度、客户备注提交 `uid/d`、`amount/f` 等得到空值；过滤器未执行；存在性判断始终失败 | 转交兼容 Request；解析类型、来源、过滤器和 `?字段`；保留缺省值，支持合法零值 |
| 游客购物车误用 Laravel `cookie()` | `Shop` 读取的是 Cookie 对象而非游客购物车内容，导致游客项和优惠码未读取、未合并 | 三处改为项目的 `think_cookie()` |
| 删除 Cookie 后仍从 Request 读到旧值 | 登录合并后，同一请求再次创建 `Shop` 又导入同一批游客商品 | 删除时同步清除 Laravel Request cookie bag |
| 购物车目录空结果返回空变量 | 无分组、无商品、商品全隐藏或下架、指定无商品分组，触发 `foreach(null)` 或 `array_values(null)` | 在目录动作入口初始化商品数组 |
| 货币空结果没有进入业务错误分支 | 指定货币或客户货币被删除、没有默认货币、货币表为空，触发 `array_map(null)` 或 `foreach(null)` | `currencyPriority()` 无记录返回空数组；`get_currency()` 初始化列表，恢复既有 `NO_THIS_CURRENCY` 响应 |
| 工单及认证图片下载传引用错误 | 文件存在且通过原有校验后，`end(explode(...))` 报错 | 拆分结果保存到变量，再调用 `end()`，保留原下载名 |
| 高级配置规则校验传引用错误 | 有高级规则时，下单、配置变更、升降配会进入 `array_pop(explode(...))` | 两处改为变量传引用，保留规则判断及提示 |
| KVM/IKVM 下载成功分支传引用错误 | 上游已返回成功及 JNLP 内容，本地提取文件名时报错 | 两处改为变量传引用，保留文件内容、令牌、日志和失败响应 |

Request 的缺省值处理同时与旧版 `think/Request.php::input()` 对照：缺少字段时先返回默认值，不能将缺省的 `null` 强制变成 `0`、`false` 或 `[]`。信用额度部分更新回归专门检查未提交日期保持不变、显式提交额度 `0` 可以清零。

## 排除项及未确认项

| 候选 | 核验结论 |
| --- | --- |
| 281 行 `think\db\Query` 类型闭包 | `where()`、`whereOr()`、`union()` 已构造对应包装对象，不能批量删类型或修改查询 |
| `ConfigOptions::addOptionsPage()` 的部分 `cycle` 缺省 | 实际编译前端读取已初始化的 `pay_type_recurring`，未证实该字段引起页面故障 |
| `ConfigOptions::editConfig()` 未传 pid 时缺少部分字段 | 前端相关数组消费由 pid 条件保护，未修改 |
| Cart 私有分组方法 | `getProductFirstGroups()` 无调用；`getProductGroups()` 的调用处已有 `?? []` |
| `Download::getFileType()` 的 `array_shift(unpack(...))` | 全项目只找到定义，没有调用证据；保留为静态候选 |
| API 工单回复可选附件 | 实际发送端 `pushTicketReply()` 固定传入数组，未证实正常调用链出现 null |
| `ClientCareController` 的触发规则配置 | 保留路由读取的配置在旧版也无定义，当前编译前端没有入口；直接调用存在缺配置风险，但无法据旧版还原完整规则，未猜测填入业务配置 |
| 认证 Request 动态属性、OpenAPI 文档可选参数顺序 | 核验中观察到 PHP 弃用提示，未出现本轮修复的类型异常；本轮记录，未扩大修改范围 |

## 验证

新增回归覆盖真实后台路由的余额增减、信用额及备注保存，真实 JWT 认证的购物车目录，以及隔离的购物车合并、附件下载、高级规则和模拟上游控制台下载。

测试采用 SQLite `:memory:`、array cache/session/mail、sync queue、临时文件目录；控制台请求和日志在隔离进程内模拟。后台写接口保留真实 `AdminCheck`，验证伪造输入身份不能绕过登录。

```bash
runuser -u www -- /www/server/php/84/bin/php artisan test --compact --do-not-cache-result
runuser -u www -- /www/server/php/84/bin/php artisan route:list --except-vendor --json
node tests/Frontend/permissions-tree.cjs
node tests/Frontend/dashboard-charts.cjs
```

最终结果：PHP 全套 **628 passed / 7680 assertions**（50.99 秒），其中本轮新增 37 项测试；权限树前端检查 **10/10**、实际编译首页检查 **7/7**；18 个变更 PHP 文件 lint 及 `git diff --check` 通过。路由清单成功生成，共 1683 条；命令同时输出了上表记录的 OpenAPI 文档参数顺序弃用提示。

本轮未做浏览器人工端到端验收。上述 HTTP 回归通过 Laravel 测试客户端进入真实路由；下载及文件内容通过临时目录验证。`storage/` 与 `bootstrap/cache/` 仍为 `www:www 775`。
