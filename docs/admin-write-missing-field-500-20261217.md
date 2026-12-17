# 生产 500 与测试全绿的缺口（2026-12-17）

## 现场

真实后台操作有三处返回 `{"message":"Server Error","trace_id":"..."}`：

| 操作 | trace_id | 日志
| --- | --- | --- |
| 虎皮椒支付插件保存配置 | `3f1fab3b-…` | `Undefined array key "module_name"`，`PluginController.php:552` |
| 编辑优惠码保存 | `f64f1d9e-…` | `Trying to access array offset on null`，`PromotionCodeWriter.php:193` |
| 工单部门编辑保存 | `f369c93b-…` | `Undefined array key "customfieldname"`，`TicketDepartmentController.php:304` |

三次都是 PHP 8 的 warning 被 Laravel 的 `HandleExceptions` 转成 `ErrorException`，再由生产环境的 500 响应分支包装成 `Server Error`。

## 为什么测试没拦住

`phpunit.xml` 没有开启 `failOnWarning`。PHPUnit 会把 PHP warning 记成测试 issue，但默认只影响退出码之外的展示；`HandleExceptions::handleError()` 又依赖 `error_reporting()` 判断是否抛出异常。测试进程里这条路径要么被 PHPUnit 的处理优先级遮蔽，要么只记为 issue，所以接口仍返回 500，用例却继续通过。

## 修复

- `TicketDepartmentController::save()`：`description` 改为 `$params["description"] ?? ""`；`customfieldname` 先判空再 `is_array()`；`add_*` 一组可选字段改为 `?? ""` / `?? 0`。
- `PluginController::plSettingPost()` 与 `PromotionCodeWriter::update()` 的空键读取已分别在 `0ec9f32e`、`6fe6d6a8` 修复，本次补上回归覆盖。
- `phpunit.xml` 打开 `failOnWarning`、`failOnPhpunitWarning` 与 `displayDetailsOnTestsThatTriggerWarnings`，让同类 warning 直接使测试失败。

## 回归

新增 `tests/Feature/AdminSaveMissingFieldCompatibilityTest.php`，覆盖三处真实写接口的部分字段提交：

- 支付插件只提交 `sample_setting`，省略 `module_name`、`return_url`、`notify_url`；
- 优惠码更新把 `appliesto` 指向已不存在的商品，覆盖原先对 `find()` 结果直接取下标；
- 工单部门只提交 `id`、`name`、`email`，省略 `description` 与全部自定义字段数组。

逐个回退修复后测试失败，恢复后通过。

`tests/E2E/admin-write.cjs` 的写接口更新请求改为只带页面实际会提交的部分字段，跑真实 PHP + 隔离 MySQL 时输出 `19/19 resources clean, 0 PHP runtime issues`。

## 验证

- 新增回归与受影响套件在开启 warning 失败后全部通过；
- `phpunit.xml` 生效后无关套件（导航、工单缺省、商品批量编辑）仍通过；
- E2E 写接口 19/19，无 PHP 运行异常；
- 未执行真实支付、供应商请求或生产 Cron。