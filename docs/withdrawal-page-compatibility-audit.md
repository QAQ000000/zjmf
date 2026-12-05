# 后台收益提现持续加载排查

> 历史排查记录。2026-12-05 已移除未实现的“收益提现”页签、审核弹窗、前端 API 封装及 501 占位控制器/路由；旧 `GET/POST /admin/withdraw/withdraw` 返回 404。“推介提现”列表、审核及前台佣金申请继续使用原接口。当前回归见 `IncomeWithdrawalRetirementTest` 与 `tests/Frontend/withdrawal-loading.cjs`，下文描述的是移除前的修复。

页面：`/admin/#/customer-withdrawal?searchObj&page=1&limit=100&order=id&sort=desc`。

## 已确认原因

- 该页面默认“推介提现”调用 `POST /admin/aff/affiwithdraw_record`，切换“收益提现”后调用 `GET /admin/withdraw/withdraw`。两者是不同业务。
- 收益列表仅在业务 `status === 200` 时关闭 `tableLoading02`；非成功响应直接返回，HTTP 异常没有收尾，因此表格一直显示“正在加载”。推介列表也缺少 HTTP 异常处理，非成功且无 msg 时同样不能关闭加载。
- Laravel 当前项目和提供的旧版 `/www/wwwroot/zjmf` 均没有 `WithdrawController`、收益提现列表及审核路由。修复前，本机未登录 GET 请求落到前台路由，返回 302 跳转 `/clientarea`。
- 旧版有 `shd_withdraw`、`shd_withdraw_method` 表结构，以及 `withdraw_status`、`withdraw_method` 配置；这不足以还原缺失的财务审核实现。用户随后确认旧版该功能也不能正常使用。
- 已对照旧版 `public/admin/js/WithdrawalAudit~f71cff67.80cace4b.js`，两个列表的错误收尾缺陷与迁移版一致。

## 修复行为

- 对缺失的 `GET/POST /admin/withdraw/withdraw` 注册后台接口，继承 `AdminBaseController` 并保留 `admin.check`。返回业务错误 `status: 501` 和明确的不可用提示；符合项目现有未实现接口的响应约定。
- 收益提现不再落入前台路由，也不返回伪造的空记录成功响应。审核请求同样明确报不可用。
- 两个列表在成功、业务错误、HTTP/网络异常后都结束加载。失败原因显示在表格空状态中并提示用户，成功重试后清除旧错误。
- 正常列表响应、请求方法、筛选、排序及已有推介提现审核行为保留。修正两个列表切换每页条数时没有重置页码的问题，以及收益列表误写 `size` 而非 `limit` 的问题。
- 修改编译前端时保留原始 chunk，以构建脚本生成新内容哈希文件，更新 runtime 中 JavaScript 映射及入口缓存标记，保持 CSS 映射。

## 验证

`IncomeWithdrawalAvailabilityTest` 覆盖两个方法的后台路由、登录限制、明确未实现响应、不假造列表、只读数据库查询，以及伪造输入身份无法绕过登录。使用 SQLite 内存数据库和 array cache/session/mail。

```bash
runuser -u www -- /www/server/php/84/bin/php artisan test --compact --do-not-cache-result
node tests/Frontend/withdrawal-loading.cjs
node tests/Frontend/permissions-tree.cjs
node tests/Frontend/dashboard-charts.cjs
```

- PHP 全套测试：634 项通过、7740 个断言，耗时 52.13 秒；其中本轮收益提现接口测试 6 项、60 个断言。既有弃用提示仍存在。
- 提现页真实编译组件测试：19/19 通过，涵盖正常/空列表、业务失败、缺失或错误 JSON、网络失败、同步异常、重试恢复、分页和给定 URL 的初始化。原 chunk 同组测试仅 1/19 通过。
- 相邻前端回归：权限树 10/10、首页图表 7/7 通过。
- 本机 HTTP 核验：`/admin/`、带新缓存标记的 runtime 和新提现 chunk 均返回 200，响应内容与磁盘一致。入口缓存标记等于 runtime 内容 SHA256 的前 8 位，新 chunk 文件名与内容哈希一致，CSS 映射保持 `850108af`。
- `route:list` 确认 `GET/POST /admin/withdraw/withdraw` 在 `admin.check` 内；未登录真实 HTTP 返回项目约定的登录错误，不再 302 到前台；已登录不可用提示由隔离测试核验。
- 未执行真实财务审核、扣款或提现操作。前端验证执行实际编译组件及 render，尚未进行登录浏览器端到端验收。

完整收益提现业务仍属于未实现功能，本次修复加载和失败提示。
