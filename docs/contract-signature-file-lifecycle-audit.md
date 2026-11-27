# 合同签名及可选文件清理排查（2026-11-27）

用户报告签订合同时 `Home/ContractController.php:350` 执行 `unlink(.../contract/sign/)`，报 `Is a directory`。

## 问题特征与批量核对

对 `app/`、`resources/`、`routes/` 的 **406 个 PHP 文件**组合搜索文件删除、目录拼接、旧文件字段和写入顺序，识别 **68 处 `unlink()`、涉及 26 个文件**。沿实际调用方核对文件名是否选填、文件是否仍存在、删除目标是否仍被引用，以及移动后的真实文件名是否写入数据库。

```bash
rg -n '\bunlink\(' app resources routes -g '*.php'
rg -n 'sign_addr|pdf_address|contract_sign|base64DecodeImage' app public/themes/clientarea/default -g '*.php' -g '*.tpl'
rg -n 'noc|attachment_path|getattachments|attachments|moveTo' app/Http/Controllers/Admin/{ConfigServers,EmailTemplate}Controller.php
```

确认的问题均与只读旧版 `/www/wwwroot/zjmf` 核对；旧版有相同代码，不应把旧版保留的缺陷继续作为正确行为。

| 特征 | 实际触发场景 | 修复 |
| --- | --- | --- |
| `unlink(目录 . 可选文件名)` | 首次签订时旧 `sign_addr/pdf_address` 为空，实际尝试删除目录 | 旧文件名非空、文件存在且已被替换时才删除 |
| 在合同记录保存前删除旧文件 | 新 PDF 已输出，旧路径清理异常导致记录仍为待签；更新失败也可能丢失旧文件 | 新 PDF 输出和记录更新成功后清理旧文件 |
| `$img` 只在传入新签名时初始化 | 前台“查看下载”发送 `type=I`，不带 `sign`；生成器却尝试把签名目录当图片 | 明确预览、已有签名、新签名三种来源；无签名预览不加载用户签名图 |
| 删除旧文件时未与保留文件比较 | 已保存签名复用、服务器未更换图片时，把仍在使用的文件删除 | 保留当前引用，只删除实际被替换的文件 |
| 对查询结果数组而非附件内容判断非空 | 自定义邮件模板的 `attachments=''`，`['attachments'=>'']` 仍为非空数组 | 按附件字符串拆分，跳过空成员和缺失文件 |
| 附件写入目录与清理目录不同 | 邮件写入 `email_attachments`，删除仍使用旧目录 `upload/admin/emailattachments` | 清理使用与上传相同的 `attachment_path` |

已有正确处理的下载、递归目录删除、上传成功后的源文件移除等调用没有机械替换。其他仅凭静态搜索推测可能缺失文件的调用，未据此扩展修改。

## 合同签名行为

两个前台合同页的签名按钮都直接提交 `sign/content/enclosure` 到 `POST /contract/contract/{id}`，不先调用单独的签名保存接口。首次签订记录中的旧签名、旧 PDF 为空是正常数据，前后台两处无条件删除均需修复。

- 首次签订保存新签名和 PDF，成功后更新状态。
- 不带新签名时可以复用已保存且存在的签名；普通签约没有可用签名则返回原格式业务错误，在 PDF 输出前停止。
- `type=I` 预览只替换 PDF 地址，保留合同状态和已保存签名。没有用户签名时仍可生成预览，有已保存签名时复用；预览中临时提交的新签名使用后清理。
- 后台生成 PDF 同步处理空/缺失旧文件和已有签名引用，保留原 PDF 生成方式。
- 单独的签名保存接口更换签名后只清理旧签名，保留 PDF。
- 前台签约详情、签名保存及 PDF 提交三个入口按可信认证 `uid` 限定合同，文件操作前拒绝其他客户的合同 ID。

签约的 PDF 页眉还调用真实 `getOS()`。测试使用未知 User-Agent 时复现旧正则 `/FreeBSD` 缺少结束分隔符的警告；补齐分隔符，并为缺失 User-Agent 提供空字符串，保留已有系统分类行为。

`Pdf::createPDF()` 成功返回 `null`，`TCPDF::Output(..., 'F')` 成功返回空字符串；修复没有把它们当作布尔失败。PDF 输出或记录更新异常时，原记录和旧文件保留。

## 服务器和邮件模板

服务器修改/删除允许旧图片为空或已缺失；未提交图片字段或传入相同图片引用时保留原引用。更换图片时写入 `moveTo()` 返回的实际文件名，更新成功后只删除旧图片，避免实体解码后的文件名与数据库不一致。

邮件模板删除使用真实上传目录；空附件、CSV 空成员、已缺失附件均可处理，仍存在的附件正常清理。

## 验证

新增回归测试通过实际路由和认证中间件，使用 SQLite 内存库、array cache/session/mail 和临时文件。签名解码实际落盘；PDF 失败、记录更新失败、空/缺失/复用旧文件、首次签订、预览及跨客户 ID 拒绝分别验证。正常 PDF 测试替代严格保留原返回契约，外部 hook、通知和产品恢复动作隔离，不操作真实合同或上游。

- `ContractSigningCompatibilityTest`：**26 项、293 个断言通过**，包括直接使用真实 `Pdf/TCPDF` 完成合成合同签订、实际写出 `%PDF-` 文件并保留 PNG 签名。
- `LegacyOptionalFileCleanupCompatibilityTest`：**15 项、165 个断言通过**，覆盖服务器旧图为空/缺失/未更换/省略/替换/移除/实体文件名，以及邮件空/缺失/多个附件和后台未登录拒绝。
- 修改和新增的 9 个 PHP 文件语法检查通过；`route:list --except-vendor` 正常加载 1686 条路由，diff 检查通过。

- 完整套件 **875 项通过、10761 个断言**，以 `www` 用户和 `/www/server/php/84/bin/php` 执行；`storage/`、`bootstrap/cache/` 保持 `www:www 775`。
