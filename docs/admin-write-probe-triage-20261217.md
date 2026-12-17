# 后台写接口缺省载荷探针：剩余 500 分类（2026-12-17）

来源：`tests/E2E/admin-write-probe.cjs` 对 518 条 admin 写路由发送 `{}`，44 条返回 HTTP 500。
证据：`/tmp/zjmf-probe-full2/probe.json`、`/tmp/zjmf-probe-full2/laravel.log`、`/tmp/admin-write-triage/classification.json`。

根因统一为 PHP 8 warning 被全局 handler 提升为 `ErrorException`：Undefined array key 40 处、null 行偏移 3 处、sprintf 实参不足 1 处。

## 分类

### A 缺键无守卫读取（36 条）

直接读取未提交的请求键；应补守卫或先校验返回 400。

| 路由 | 位置 | 缺失键 | 说明 |
| --- | --- | --- | --- |
| POST /admin/aff/edit_affladder | `app/Services/Settings/AffiliateLadderSettings.php:109` | id | id used in where() to find ladder row; should 400 when missing. Covered by AdminConfigurationMissingDefaultsTest. |
| POST /admin/aff/productaffi_post | `app/Services/Admin/Affiliates/AffiliateSettings.php:120` | ArgumentCountError | sprintf of lang message Aff_admin_productaffiAdd needs 3 args but only $res passed; lang string has extra placeholder. Also many unguarded uid/pid/affiliate_* reads in same method. |
| POST /admin/aff/useraffi_post | `app/Services/Admin/Affiliates/AffiliateSettings.php:32` | uid | uid required; same method has more unguarded reads (id, affiliate_* at lines 45-89). |
| PUT /admin/certifi_alipay | `app/Http/Controllers/Admin/ConfigCertifiController.php:287` | certifi_select | implode over missing array; frontend always sends certifi_select. |
| POST /admin/client_group | `app/Http/Controllers/Admin/ClientGroupController.php:58` | group_name | docblock marks group_name require:1 but no backend validation before insert+active_log. |
| DELETE /admin/clients_services/host | `app/Http/Controllers/Admin/ClientsServicesController.php:280` | hostid | hostid required for transfer/delete flow. |
| POST /admin/clients_services/info | `app/Services/Admin/Hosts/HostUpdate.php:20` | hostid | empty body bypasses controller-level guards; existing full-payload tests in DcimCreationBindingTest and ActiveHostConfigurationSaveTest must stay green. |
| POST /admin/clients_services/searchclient | `app/Http/Controllers/Admin/ClientsServicesController.php:506` | client_id | client_id required for search. |
| POST /admin/config_certifi/setting | `app/Http/Controllers/Admin/ConfigCertifiController.php:80` | certifi_select | implode over missing array, same pattern as update(). |
| POST /admin/config_general/affiliate | `app/Services/Settings/AffiliateSettings.php:99` | affiliate_enabled | alias of postaffiliate; both route to postAffiliate and hit the same line. |
| POST /admin/config_general/postaffiliate | `app/Services/Settings/AffiliateSettings.php:99` | affiliate_enabled | covered by AdminPromotionSettingsContractTest. |
| POST /admin/config_general/apiconfig | `app/Services/Settings/ClientSettings.php:170` | allow_resource_api | ApiSetUp view always posts this switch. |
| POST /admin/config_general/buy_product | `app/Services/Settings/ClientSettings.php:141` | order_page_style | ThemeTemplate shoppingCart tab and OrderGoods both post order_page_style. |
| POST /admin/config_general/buyproduct | `app/Services/Settings/ClientSettings.php:141` | order_page_style | alias of buy_product. |
| POST /admin/config_general/navgrouporder | `app/Services/Settings/NavigationSettings.php:48` | id | payload is an ordered list; first element read without guard. Routability covered by AdminWriteMethodsTest. |
| POST /admin/config_general/productgroup | `app/Services/Settings/NavigationSettings.php:100` | data | data key carries the ordered group list. |
| POST /admin/config_general/send_email | `app/Services/Settings/MailSettings.php:180` | email | sendEmailTest target address. |
| POST /admin/config_general/support | `app/Services/Settings/LocalSupportSettings.php:200` | nologin_send_ticket | support form always posts this switch; partially covered by AdminOptionalInputRegressionTest. |
| POST /admin/config_message/send_sms | `app/Services/Admin/AdminMessageDelivery.php:56` | code | phone country code concatenated before phone. |
| POST /admin/config_message/test_message_template | `app/Services/Admin/AdminMessageDelivery.php:10` | code | same delivery helper. |
| POST /admin/contract/setting | `app/Http/Controllers/Admin/ContractController.php:87` | contract_number | frontend only requires contract_number when contract_number_custom==1; backend misses default branch. Covered by ContractSettingsCompatibilityTest. |
| PUT /admin/dcim/flowpacket | `app/Services/Dcim/Admin/BandwidthPackages.php:294` | id | PUT edit requires id. |
| PUT /admin/dcimcloud/server | `app/Http/Controllers/Admin/DcimCloudController.php:95` | id | PUT edit requires id; covered as routability in AdminWriteMethodsTest and DcimAdminBoundaryTest. |
| DELETE /admin/downloads/file | `app/Services/Downloads/Admin/ProductFiles.php:198` | id | id required. |
| POST /admin/downloads/uploaduserfile | `app/Services/Downloads/Admin/FileUploads.php:50` | uid | uid required. |
| DELETE /admin/downloads/userfile | `app/Services/Downloads/Admin/ClientFiles.php:41` | id | id required; partially covered by AdminRouteCompatibilityTest. |
| POST /admin/edit_servers_post | `app/Http/Controllers/Admin/ConfigServersController.php:240` | type | AddInterface enforces type via frontend rules only; backend reads without validation. Covered by LegacyOptionalFileCleanupCompatibilityTest with full payloads. |
| POST /admin/edit_stock | `app/Services/Products/Admin/ProductLifecycle.php:53` | id | id required; routability covered by AdminWriteMethodsTest and AdminProductRequestWorkflowTest. |
| POST /admin/email_template/create_template_post | `app/Http/Controllers/Admin/EmailTemplateController.php:149` | type | type required. |
| POST /admin/email_template/disabled | `app/Http/Controllers/Admin/EmailTemplateController.php:262` | language | language required. |
| POST /admin/email_template/disabled_template | `app/Http/Controllers/Admin/EmailTemplateController.php:565` | id | id required. |
| POST /admin/email_template/manage_language_post | `app/Http/Controllers/Admin/EmailTemplateController.php:224` | language | language required. |
| POST /admin/email_template/operator_switch | `app/Http/Controllers/Admin/EmailTemplateController.php:118` | email_operator | operator value required. |
| POST /admin/get_modules_group | `app/Http/Controllers/Admin/ConfigServersController.php:105` | modules | AddInterface always sends modules on type change. |
| POST /admin/invoice/duplicate | `app/Services/Billing/Admin/InvoiceStatusTransitions.php:135` | ids | ids array required; routability covered by AdminWriteMethodsTest. |
| POST /admin/knowledge_base/tags_list | `app/Http/Controllers/Admin/KnowledgeBaseController.php:128` | tag | tag filter key; route is documented POST list endpoint. |

### B find() 空行后读列（2 条）

| 路由 | 位置 | 说明 |
| --- | --- | --- |
| DELETE /admin/client_group/1 | `app/Http/Controllers/Admin/ClientGroupController.php:152` | db()->find() returns null; delete() already ran before active_log reads group_name. Missing-row should be 400/406. |
| DELETE /admin/del_reason | `app/Services/Clients/Admin/ClientCancellation.php:138` | same root cause; listed here because the failure is the null row, not a request key. |

### C async 机器回调（6 条）

读取 `php://input` 后直接取 `sign`/`token`；缺签名应提前非 500 退出。

| 路由 | 位置 |
| --- | --- |
| POST /admin/async | `app/Http/Controllers/Admin/PublicController.php:484` |
| POST /admin/async_create | `app/Http/Controllers/Admin/PublicController.php:379` |
| POST /admin/async_email_message | `app/Http/Controllers/Admin/PublicController.php:214` |
| POST /admin/async_sms | `app/Http/Controllers/Admin/PublicController.php:442` |
| POST /admin/async_sms_message | `app/Http/Controllers/Admin/PublicController.php:153` |
| POST /admin/async_system_message | `app/Http/Controllers/Admin/PublicController.php:312` |

## 修复策略

Category A: guard each read with isset/null-coalesce or validate-and-400 before use. Category B: check the fetched row exists before column reads and return 400/406 for missing rows. Category C: early non-500 exit when sign/token missing. Expected outcome: probe reports 0 HTTP 500 and 0 PHP runtime issues. The full-payload feature tests listed below must stay green; fixes must not change behavior for valid payloads.

## 既有测试覆盖

- tests/Feature/AdminWriteMethodsTest.php (routability of 70+ write routes incl. edit_stock, invoice/duplicate, navgrouporder, postaffiliate)
- tests/Feature/AdminOptionalInputRegressionTest.php (config_general/support, downloads)
- tests/Feature/ContractSettingsCompatibilityTest.php (contract/setting)
- tests/Feature/LegacyOptionalFileCleanupCompatibilityTest.php (edit_servers_post)
- tests/Feature/AdminConfigurationMissingDefaultsTest.php (aff/edit_affladder)
- tests/Feature/DcimCreationBindingTest.php and tests/Feature/ActiveHostConfigurationSaveTest.php (clients_services/info)
- tests/Feature/AdminPromotionSettingsContractTest.php (config_general/affiliate)
- tests/Feature/AdminRouteCompatibilityTest.php (downloads/userfile)

## 路由别名

- config_general/affiliate = config_general/postaffiliate
- config_general/buy_product = config_general/buyproduct
- config_general/buy_product_page is read-only

## 备注

- `aff/productaffi_post` 的 sprintf 报错是语言包 `Aff_admin_productaffiAdd` 占位符与实参数量不匹配，应按语言包补齐实参，不要简单删占位符。
- `config_general/affiliate` 与 `postaffiliate`、`buy_product` 与 `buyproduct` 指向同一方法，修复一次覆盖两条路由。
- `PROBE` 结果中业务 400/406 属于合法拒绝；只有 500 与日志 warning 算失败。
