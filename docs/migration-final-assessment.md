# ZJMF Laravel 13 迁移收尾评估报告

> 生成时间：2026-11-27
> 评估对象：`/www/wwwroot/mf/zjmf-laravel13`（HEAD `6068aa1`）
> 运行环境：PHP 8.4.21 / Laravel 13.44.1 / MySQL 5.7.43 / Redis
> 源码基线：`/www/wwwroot/zjmf-manger-decoded-fb`（原版 ThinkPHP 5.1）

---

## 一、总体结论

**迁移主体已完成，可以进入验收阶段。** 但存在 **4 类必须处理的问题** 和 **若干建议项**，其中「GET 路由实现写操作」是最高风险项——它已经在本次迁移过程中造成过一次真实数据误删。

| 维度 | 状态 | 说明 |
|---|---|---|
| 自动化测试 | ✅ 通过 | 1085 passed / 3 skipped / 13708 assertions |
| 路由目标完整性 | ⚠️ 9 处失效 | 其中 3 处为**迁移遗漏**，6 处为上游死链 |
| 控制器迁移完整性 | ⚠️ 3 处缺失 | 1 个文件缺失、4 个方法丢失 |
| 错误日志 | ⚠️ 仍有存量 | 过滤测试噪音后约 20 类真实错误 |
| 测试覆盖率 | ❌ 不足 | 95 个 Admin 控制器中 60 个无任何测试 |
| 生产配置 | ❌ 未就绪 | `APP_DEBUG=true`、`APP_ENV=local` |
| 插件完整性 | ⚠️ 8→1 | 7 个 addons 插件被移除或未迁移 |

---

## 二、必须处理的问题（P0）

### P0-1　38 条 GET 路由执行写操作（最高风险）

**问题**：大量破坏性操作通过 HTTP GET 暴露，可被浏览器预取、爬虫、链接预览、<img> 标签触发，无需用户确认即可删除数据。

**证据**：本次迁移过程中，批量路由探测脚本请求 `GET /admin/delete_client/{uid}`，把 `{uid}` 替换为真实主键后**真的删除了客户 id=1 及其 2 个实例、12 个订单、13 个账单、217 个账单项**。数据已通过 11-06 备份恢复。

**完整清单（38 条）**：

| 路由 | 控制器@方法 | 后果 |
|---|---|---|
| `admin/delete_client/{uid}` | UserManageController@deleteClient | **删客户 + 22 张表级联删除** |
| `admin/close_client/{uid}` | UserManageController@closeClient | 关闭客户 |
| `admin/delete_servers/{id}` | ConfigServersController@deleteServers | 删服务器 |
| `admin/delete_server_groups/{id}` | ConfigServersController@deleteServerGroups | 删服务器分组 |
| `admin/del_product` | ProductController@delete | 删商品 |
| `admin/del_product_group` | ProductController@deleteGroup | 删商品组 |
| `admin/del_product_first_group` | ProductController@deleteFirstGroup | 删一级商品组 |
| `admin/product/del_productgroup` | ProductController@delProductgroup | 删商品分组 |
| `admin/options/delete_options/{cid}` | ConfigOptionsController@deleteOptions | 删配置项 |
| `admin/options/delete_groups/{gid}` | ConfigOptionsController@deleteGroups | 删配置组 |
| `admin/options/delete_sub_options/{subid}` | ConfigOptionsController@deleteSubOptions | 删子配置项 |
| `admin/currency/delete_currency/{id}` | CurrencyController@deleteCurrency | 删货币 |
| `admin/email_template/delete_template/{id}` | EmailTemplateController@deleteTemplate | 删邮件模板 |
| `admin/knowledge_base/delete_article/{id}` | KnowledgeBaseController@deleteArticle | 删知识库文章 |
| `admin/knowledge_base/delete_category/{id}` | KnowledgeBaseController@deleteCategory | 删知识库分类 |
| `admin/client_care/delete_care/{id}` | ClientCareController@deleteCare | 删关怀记录 |
| `admin/config_message/delete_template` | ConfigMessageController@deleteTemplate | 删消息模板 |
| `admin/del_reason` | UserManageController@DelReason | 删原因配置 |
| `admin/aff/del_affladder` | ConfigGeneralController@delAffLadder | 删分销阶梯 |
| `admin/sale/del_salegroup` | SaleController@delSalegroup | 删销售组 |
| `admin/sale/del_saleladder` | SaleController@delSaleLadder | 删销售阶梯 |
| `admin/link_cause/delete` | LinkCauseController@delete | 删关联原因 |
| `admin/link_knowledge/delete` | LinkKnowledgeController@delete | 删关联知识 |
| `admin/del_ticket_custom_param` | TicketDepartmentController@delTicketCustomParam | 删工单自定义参数 |
| `admin/delete_ticket_prereply_category/{id}` | TicketPrereplyController@deleteCategory | 删预设回复分类 |
| `admin/log_record/delete_log_page` | LogRecordController@getDeleteLogPage | 删日志 |
| `admin/log_record/affirm_delete_log_page` | LogRecordController@getAffirmDeleteLogPage | 删日志 |
| `admin/clear_cache` | SetController@clearCache | 清缓存 |
| `admin/ban/{id}` | UserController@ban | 封禁用户 |
| `admin/cancelBan/{id}` | UserController@cancelBan | 解封用户 |
| `admin/logout` | PublicController@ad_logout | 登出 |
| `logout` | ViewClientsController@logout | 登出 |
| `logOut` | UserController@logOut | 登出 |
| `pwreset` | ViewClientsController@pwreset | 重置密码 |
| `openapi/pwreset` / `v1/pwreset` | LoginController@pwresetPage | 重置密码 |
| `del_cwxt_home_login` | IndexController@del_cwxt_home_login | 删登录记录 |
| `delete_messgage` | SystemMessageController@deleteSystemMessage | 删站内信 |

**建议**：
- 最小改动方案——为上述路由加 `confirm` 中间件，要求带一次性 token 才执行；
- 或统一改为 `POST`/`DELETE`，前端同步调整（工作量大，需回归测试）；
- **过渡期至少**：在 nginx 层对 `delete_client`、`delete_servers`、`del_product` 等加二次确认。

---

### P0-2　3 处迁移遗漏（源系统有实现，迁移时丢失）

路由指向不存在的方法，访问必然 500/报错。

| 路由 | 缺失目标 | 源系统实现位置 |
|---|---|---|
| `api/product/upgrade_product` | `Api\ProductController::getUpgradeProduct` | `app/api/controller/ProductController.php:662` |
| `contract/post_cancel/{id}` | `Home\ContractController::postCancel` | `app/home/controller/HostController.php:2672` |
| `oauthBind/bind/{dirName?}` | `Home\OauthBindController::bind` | `app/home/controller/ViewClientsController.php:244` |

**佐证**：同文件的其他方法（`listing`、`untie`、`postPage`、`postPost`）均已迁移，仅这几个漏掉，属迁移疏漏而非有意删除。

**额外**：`Home\HooksController` 丢失 3 个方法（`before_create_ticket`、`email_code_send_limit`、`sms_send_limit`），当前无任何调用点，影响小。

---

### P0-3　生产配置未就绪

```
APP_ENV=local
APP_DEBUG=true          ← 生产必须为 false，否则异常页泄露 SQL、路径、密钥
APP_URL=http://localhost ← 影响密码重置链接、邮件链接、回调地址
```

**影响**：`APP_DEBUG=true` 时任何异常都会把完整堆栈、数据库结构、`.env` 部分内容渲染到浏览器。上线前必须修改。

---

### P0-4　7 个 addons 插件缺失

源系统 8 个 addons，当前仅 1 个：

| 插件 | 源文件数 | 状态 | 影响 |
|---|---|---|---|
| `demo_style` | 7 | ✅ 保留 | — |
| `email_whitelist` | 9 | ❌ 未迁移 | 邮箱白名单功能不可用 |
| `expired_auto_delete_bill` | 6 | ❌ 已删除（ionCube） | 账单到期自动删除不可用 |
| `expired_ip_log` | 6 | ❌ 已删除（ionCube） | IP 日志到期清理不可用 |
| `export_excel` | 841 | ❌ 已删除（ionCube） | **Excel 导出功能完全不可用** |
| `product_divert` | 11 | ❌ 已删除（ionCube） | 商品分流不可用 |
| `sms_rate_limit` | 7 | ❌ 未迁移 | 短信限流不可用 |
| `zjmf_mcp` | 27 | ⚠️ 未迁移 | MCP 接口不可用 |

**说明**：`expired_auto_delete_bill`、`expired_ip_log`、`export_excel`、`product_divert` 因 PHP 7.2 ionCube 加密无法在 PHP 8.4 运行，已在提交 `6068aa1` 中移除（理由正当）。

但 `email_whitelist`、`sms_rate_limit`、`zjmf_mcp` **并非 ionCube 加密**，属于未迁移，需要确认是否有意省略。

---

## 三、建议处理的问题（P1）

### P1-1　测试覆盖率不足

**现状**：95 个 Admin 控制器中 **60 个完全无测试引用**（63%）。

重点缺口（业务关键）：

| 控制器 | 风险 |
|---|---|
| `InvoiceController` | 账单查询/创建/支付状态流转 |
| `ProductController` | 商品配置、定价、上架 |
| `ConfigOptionsController` | 可配置项（购物车核心） |
| `CurrencyController` | 多货币、汇率 |
| `PromoCodeController` | 优惠码 |
| `AccountController` | 资金流水 |
| `GetUserController` | 销售员数据隔离（**本次 409 问题的所在地**） |
| `SendMessageBatchController` | 批量短信/邮件（群发不可回滚） |
| `SaleController` | 销售业绩、提成 |

前台/OpenAPI 缺口：`PayController`、`RegisterController`、`VoucherController`、`PayController`(OpenApi)、`ProductController`(OpenApi) 等 30 个控制器无测试。

**建议**：优先为「涉及金额流转」和「不可逆操作」补测试，不必追求全面覆盖。

---

### P1-2　存量错误日志（过滤测试噪音后约 20 类）

按出现次数排序，均未修复：

| # | 次数 | 错误 | 位置 | 性质 |
|---|---|---|---|---|
| 1 | 10 | `Only variables should be passed by reference` | `Services/Logic/Upgrade.php:105` | `array_pop(explode(...))` 表达式传引用 |
| 2 | 4 | `Undefined constant "ontrial"` | 编译后模板 `tp_*.php:627` | 模板变量未定义 |
| 3 | 4 | `foreach() argument must be of type array\|object, null given` | `Admin/OrderController.php:1249` | `find()` 返回 null |
| 4 | 3 | `array_keys(): null given` | `Services/Logic/ConfigOptions.php:23` | 参数为 null（旧日志） |
| 5 | 3 | `array_merge(): null given` | `Compat/Legacy/admin/model/PluginModel.php:292` | `column()` 空结果返回 null |
| 6 | 2 | `Call to undefined method think\captcha\Captcha::getConfig()` | `Admin/ConfigGeneralController.php:2057` | 兼容层缺方法 |
| 7 | 2 | `Column 'paid_time' cannot be null` | — | 账单支付时间未赋值 |
| 8 | 2 | `Array to string conversion` | `Support/legacy_common.php:5782` | 数组误用为字符串 |
| 9 | 2 | `unlink(...): Is a directory` | `Home/ContractController.php:350` | 目录被当文件删 |
| 10 | 2 | `Class "gateways\codex_callback\controller\ParentController" not found` | — | 插件父类缺失 |
| 11 | 1 | `Cannot access offset of type string on string` | `Compat/Legacy/home/model/ClientsModel.php:50` | `$data` 为字符串 |
| 12 | 1 | `View [..vendor.dcim.novnc.html] not found` | — | VNC 模板路径错误 |
| 13 | 1 | `chmod(): Operation not permitted` | `Services/Logic/Upload.php:19` | 权限问题 |
| 14 | 1 | `count(): null given` | 编译后模板 | 模板变量未定义 |

**注意**：`open_basedir restriction`、`sqlite :memory:`、`MaintainException <script>alert(1)</script>` 等均为测试用例产生的噪音，不是真实故障。

---

### P1-3　6 条上游死链路由

源系统中同样不存在实现方法，属上游遗留：

`api/product/.../upgradeconfig/select`、`person_query_post`、`company_query_post`、`cart/resource_product`、`shell`（调试用）、`upgradeConfigSelect`

**建议**：删除路由或在控制器中返回明确的 501，避免 500。

---

### P1-4　`FlowPacketController` 整文件缺失

`app/Http/Controllers/Api/FlowPacketController.php` 在源系统中存在，迁移后完全缺失。当前无路由引用（流量包功能走 `DcimController`），但如有代码动态调用会 500。

---

## 四、可接受项（P2）

| 项目 | 说明 |
|---|---|
| 兼容层体积 | 134 个文件 / 8904 行（`app/Compat/`），占 `app/` 总代码 6%。迁移期合理，长期应逐步削减 |
| 3 个 skipped 测试 | 需确认跳过原因（环境依赖？） |
| `modules/` 路径残留 | 仅 `cmf_helpers.php` 中的注释与说明，实际代码已全部走 `plugin_root()` |
| `REDIRECT_URL` 残留 | 20 处，但均已有 `?? ""` 兜底或注释说明，无实际风险 |
| 日志体积 1.2M | 正常，建议加 logrotate |

---

## 五、值得肯定的部分

1. **测试体系扎实**：88 个测试文件、1085 个用例、13708 个断言，全部通过。覆盖了大量 TP5 → Laravel 的语义差异（`UnionQueryCompatibilityTest`、`QueryCompatibilityTest`、`LegacyInputHelperCompatibilityTest` 等）。
2. **文档完备**：`docs/` 下 29 份专项审计文档，每份对应一次修复，可追溯。
3. **兼容层设计合理**：`ThinkQueryBuilder` / `ThinkDbBridge` 把 TP5 链式语法完整映射，避免了大规模重写控制器。
4. **架构约束明确**：`AGENTS.md` 里列出的 6 条硬约束（空字符串保留、中间件顺序、`think_cookie()` 等）都是踩过坑总结的，很有价值。
5. **迁移完整性高**：仅 3 处控制器方法遗漏，其余 95 个 Admin + 42 个 Home + 16 个 OpenApi + 5 个 Api 控制器均已对齐。

---

## 六、建议的收尾顺序

**第一批（上线前必须）**
1. 关闭 `APP_DEBUG`，修正 `APP_URL`
2. 处理 3 处迁移遗漏（`getUpgradeProduct`、`postCancel`、`bind`）
3. 为 `delete_client`、`delete_servers`、`del_product` 等破坏性 GET 路由加确认机制
4. 确认 `email_whitelist`、`sms_rate_limit`、`zjmf_mcp` 是否需要迁移

**第二批（上线后尽快）**
5. 清理 6 条上游死链路由
6. 修复 P1-2 中前 5 类高频错误（约 24 次，占真实错误 1/3）
7. 为金额流转相关控制器补测试

**第三批（持续优化）**
8. 破坏性操作全面改为 POST/DELETE
9. 逐步补齐测试覆盖
10. 削减兼容层

---

## 七、附：评估方法说明

| 检查项 | 方法 |
|---|---|
| 测试通过率 | `php artisan test` |
| 路由目标完整性 | 遍历 `app('router')->getRoutes()`，`class_exists()` + `method_exists()` 双重校验 |
| 控制器迁移完整性 | 逐文件正则提取 `public function`，与源系统做集合差 |
| 高危路由识别 | 筛选仅 `GET` 且 URI 含 delete/remove/reset 等关键词的路由 |
| 错误分析 | 解析 `storage/logs/laravel.log`，按异常类型聚类，排除测试用例噪音 |
| 覆盖率缺口 | 提取测试文件中的控制器类名，与 `app/Http/Controllers/` 实际文件做差集 |

> 本报告仅做分析，未修改任何代码。工作区保持干净（`git status` 无改动）。
