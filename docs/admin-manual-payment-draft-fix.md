# 后台账单手动入账：保留金额与失败草稿

触发页面：`/admin/#/bill-detail?id=970026&uid=2`。本轮只读核对该账单：invoices.subtotal/total/credit 均为 0.00、状态 Unpaid、没有有效 invoice_items 或入账 accounts。没有修改该账单或业务库，没有真实收款、通知或履约。

## 根因与修复

原表单用 Element UI `el-input-number`，上限直接绑定 `parseFloat(billInfo.surplus)`。输入期间文本暂存在 userInput，失焦／确认时 `setCurrentValue()` 将大于上限的输入替换为上限。剩余应付为 0 时，输入 12.34 会在点击确认后变为 0。旧构建 Chromium 已复现，并捕获到 `invoice/addpay` 发出 amount=0。

另有两处异步覆盖：账单汇总 `getBilldSummary()` 和新增付款页面 `addpayPage()` 返回后都会重设 newPayFormData.amount，即使管理员正在编辑。业务拒绝时原确认流程还会关闭弹窗；网络异常则没有 finally 释放 loading。

修复 `BillDetail.vue`：

- 金额改用现有 `el-input` 和 `inputmode=decimal`，保留原始输入文本。Element Form Validator 明确提示金额必须大于 0、不能超过当前剩余应付；显示待入账金额。零应付时提示先核对账单项目，保持草稿，不发送请求。
- 默认金额仅在弹窗关闭状态同步，打开时从当前汇总初始化；零应付默认留空。汇总／付款页面的晚响应不覆盖打开弹窗中的金额，付款页面刷新也不改正在编辑的日期。
- 确认时使用表单校验、独立提交对象和防重入标记；提交过程中禁用表单。业务拒绝或请求异常均保留金额和弹窗、释放 loading，允许修改或原值重试；只有成功后关闭、重置并刷新账单。
- 未修改资金服务、上限规则、舍入、余额选用、事务／锁、流水去重、通知或履约。前端仅做表单检查，后端仍在锁内核对实时应付。不会为了保留输入而允许零账单入账正数或超额入账。

因此账单 970026 如需入账正数，应先补齐实际账单项目及金额并保存，再手动入账；输入框修复不替代该业务编辑。

## 验证

产物：`output/bill-manual-entry-20261206/`。

1. 使用上一轮旧构建复现真实 Element UI 的输入→点击确认：12.34 变为 0，发出的 amount 也为 0，见 browser-old.json。旧版测试服务返回金额错误，不产生数据库写入。
2. 新候选及安装后产物分别跑 Chromium：零应付输入 12.34 保留、不提交；20.00 应付输入 21.25 保留并提示超额；12.34 经 summary／addpayPage 并发刷新后仍保留；后台第一次拒绝后弹窗和值均保留，第二次原值成功，两个请求均精确传 `amount: "12.34"`。现有客户端的付款日期毫秒→秒转换、账单 ID 和网关也校验通过。无页面异常或外部网络请求。
3. Node 客户数据／请求回归 24 项通过，包含新增三个用例，覆盖零应付、原默认网关和日期、异步刷新、金额校验、防重复提交、请求对象隔离、业务拒绝和网络失败；主机选择器／全局搜索另 19 项通过，合计 43 项。
4. Docker MySQL5.7 随机隔离库：原 `AdminManualInvoiceWorkflowTest` 与并发测试共 35 项、1,147 次断言通过；新增零总额正数入账保护专项另 1 项、28 次断言通过，合计验证 36 项、1,175 次断言。专项确认后端拒绝后 accounts／credit／dispatch 均未写入，客户余额和账单状态不变。没有使用 SQLite。
5. 构建 1,567 个恢复模块成功；PHP 语法、app 长度、路由加载和资源发布校验通过。没有运行全项目测试或真实 Cron；既有完整前端 build.test.cjs 的 checkout browser runner 缺少位置参数问题未在本批扩修，本轮未重复该已知失败命令。

## 本地产物

原 publish 工具只新增 BillDetail 分包及引用其哈希的 runtime 两个 JS，更新入口和清单；保护 443 个既有文件，旧哈希资源、CSS 和部署 config.js 保留。验证 `http://127.0.0.1/admin/` 的 475 个资源和 54 个静态引用。备份位于 `/tmp/zjmf-bill-entry-release-20261206`，不提交。

```bash
node resources/admin/tools/publish.cjs rollback --release /tmp/zjmf-bill-entry-release-20261206 --target public/admin --web-user www --url http://127.0.0.1/admin/
```

修复创建本地提交，远程推送需明确要求。
