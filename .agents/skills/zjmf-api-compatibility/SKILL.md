---
name: zjmf-api-compatibility
description: 排查 Laravel 13 下旧 TP5 接口迁移与兼容问题，包括缺键报错、旧类或方法不可用、前台与 OpenAPI 参数差异、写入后报错、语言占位符和请求上下文。供应商返回协议另查上游对接。
---

# 接口兼容与迁移

选一个真实入口的脱敏请求，按路由、控制器、校验、写库、响应及后续任务追踪同一个字段。对照调用方实际读取的业务状态、数据层级和类型。前台、后台与 OpenAPI 可以复用规则，各自保留鉴权和响应约定。

## 从第一个不一致处排查

- **缺键或类型异常**　分别检查字段省略、空字符串、`null`、零值和数组。区分新增的默认值与编辑时的“不更新”。实名编辑先确认未填写的证件字段是否要保留，避免把空值作为他人的重复证件。不要用统一的 `empty()` 覆盖合法零值。
- **校验通过但数据异常**　按最终写入路径校验，例如 [OpenAPI 注册](../../../app/Http/Controllers/OpenApi/RegistrationActions.php) 的 `system_fields`。对照[注册字段规则](../../../app/Services/Settings/RegistrationFields.php)、列宽、枚举和提示文案。验证上限、超一位及异常类型，非严格 MySQL 可能静默截断。
- **接口失败但记录已存在**　查主记录、关联表及令牌生成的事务边界。需要一起成功的写入一起回滚，通知等外部动作核对提交时机。用隔离库模拟关联写入失败，检查无残留、无通知且可重试。注册成功时核对 JWT 用户名与实际保存值，覆盖省略、空值及显式填写。
- **旧类或方法不存在**　查 Composer 映射、[兼容别名](../../../app/Providers/ZjmfServiceProvider.php)、`app/Compat/` 和实际对象类型。确认动态转发及插件加载条件。替换批量写入时核对返回值、部分失败、事务和模型事件，同一调用方式再按业务入口查找。
- **文案或地址错误**　[lang()](../../../app/Support/LegacyFunctions/Cmf/Presentation.php) 数组参数使用 `{:0}` 等占位符，区分显式 `sprintf` 的调用。断言最终可见文本。生成链接时核对 HTTP 与队列中的协议、域名、非标准端口以及任务结束后请求上下文的恢复。

## 验证入口

按场景选 [注册与默认值](../../../tests/Feature/HomeAcceptanceDefaultsRegressionTest.php)、[实名提交](../../../tests/Feature/CertificationSubmissionWorkflowTest.php) 或 [结算接口](../../../tests/Feature/CheckoutChannelCompatibilityTest.php)。在[隔离环境](../zjmf-select-regression-tests/SKILL.md)核对正常、拒绝和失败后的实际写入。涉及框架版本差异时优先查锁定版本源码和对应官方文档，近期社区方案需在本项目复验。
