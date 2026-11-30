# 专用服务面板与遗留功能边界

本轮统一 SPA 复用现有业务能力，以下区分核心产品转移、专用服务 JSON 和依赖外部插件的旧页面。这里只做源码契约核对，没有连接业务供应商、真实实名服务或收费插件。

## 产品转移

仓库中有两套独立链路，不能混称同一个已还原功能。

| 链路 | 当前源码 / 数据 | 本轮交付 |
| --- | --- | --- |
| 核心站内转移 | `Home/HostController::postTransfer/postReceiveTranfer/postRefuseTranfer/postCancelTranfer`；真实 `shd_transfer` | `/client/transfers` 与 `/v1/client/transfers*`；原生查询和事务，沿用 `manageproducts` 门槛与 Active / 预付费 / 非试用、小时、日计费限制；接收时锁住记录和当前所有者；所有者变更后旧申请不能抢回产品。 |
| ProductDivert 收费插件 | `ViewProductDivertController`、`ProductDivertController::divertInvoice`；`product_divert` 表、`ProductDivert` 插件配置、双方费用和账单 | 当前 `public/plugins/addons` 仅有 `demo_style`，标准 `mysql-schema.sql` 没有 `product_divert` 表。该付费插件依赖未交付，不用免费核心转移冒充插件收费流程，不新造收费/退款规则。 |

核心转移回归覆盖：参与者列表范围、联系人 `manageproducts` 负对照零写库、外部 uid 无效、他人主机与自转移拒绝、提交/接收/拒绝/取消、重复操作、过期所有权与完成后旧所有者不可读取新 IP/域名。SQLite 验证了事务回滚和归属条件；没有执行隔离 MySQL 并发竞争试验。

## NAT 信息

[旧 NAT 分片](../../resources/views/clientarea/servicedetail/nat.blade.php) 只展示和复制 `Detail.dcimcloud.nat_acl`（远程地址）、`nat_web`（建站解析），没有 NAT 规则增删 UI。

[OpenApi HostController::module](../../app/Http/Controllers/OpenApi/HostController.php) 已支持 `GET /hosts/{id}/module?nat=1`：适用的已激活 dcimcloud 或上游 zjmf_api 返回模块 sections，其中可含 `dcimcloud.nat_acl/nat_web`，其他情况可返回普通 capabilities 数组。必须按实际返回类型区分，不能把数组当 sections，也不能把未返回字段编造为可管理的 NAT 功能。

[Home HostController::getHeader](../../app/Http/Controllers/Home/HostController.php) 的 NAT 读取也走 `ClientHostModuleDetails` 与上游快照；所有权需要在上游返回后继续复核。新前台如呈现 NAT，仅消费这些已授权的文本字段及复制动作，不新增原系统不存在的规则管理功能。

## SSL 专用面板

[旧 SSL 模板](../../resources/views/clientarea/servicedetail/ssl.blade.php) 有完整专用表单，不能用通用连接信息卡片声称已经等价还原。主要字段和动作如下。

| 能力 | 原字段 / 接口 |
| --- | --- |
| 状态/订单/域名 | `host_data.domainstatus`、`domainstatus_desc`、`invoice_id`、`certssl_orderinfo`；状态有 `Verifiy_Active`、`Issue_Active`、`Overdue_Active` 等，不止常规 Active/Pending/Suspended。 |
| 签发/重签 | `POST /provision/sslCertFunc`，`func=issue`；`used_domainNames/domainNames/is_csr/csr_text`，联系人姓名/邮箱/电话，公司名称/信用代码/地址、注册地区与时间等。 |
| 验证 | 同入口固定动作 `getVerifiedStatus/getVerifiedInfo/issueBeforeCheckInfo/replaceDcvMethod/cancelVerify`；`domainName/verifyMethod`，返回 DNS/文件/邮件验证所需数据。 |
| 下载 | `downloadCert`、`GET /provision/certDown/{orderNo}`，需保持文件响应与所有权。 |

`OpenApi HostController::module()` 对 SSL 明确返回无 server module interface；现有普通 `/hosts/{id}/module/*` 不能自动替代上述 SSL 专用协议。[Home ProvisionController::sslCertCustomButton](../../app/Http/Controllers/Home/ProvisionController.php) 提供本地 Provision/上游 `zjmf_api` 分派及归属校验。仓库没有以 certssl 命名的本地 server 插件，但远程上游仍可能提供 SSL 能力；不能根据本地目录直接断言生产不支持 SSL。

已新增 `/client/services/:id/ssl`、`Client/SslController`、`Client/SslPanel` 与固定 `/hosts/{id}/ssl/actions/{action}` 协议，提供 CSR 自动/手动、主/附加域名、联系人/企业字段、签发与重签、DNS/文件验证、供应商明确支持时的邮件验证、取消审核、刷新状态和证书下载。读取要求 `products`，操作及私钥下载额外要求 `manageproducts`；`func` 不作为任意方法代理，页面只插值显示验证内容。原本地 Provision SDK 与上游快照绑定保留为供应商边界。

证书以 Bearer 下载临时 `0600` ZIP，响应 `private, no-store`，发送后删除；JSON 不返回 CSR 私钥或证书正文，也不把文件写入公开目录。`ClientSpaSslTest` 覆盖本地模拟供应商、字段白名单、联系人和越权拒绝、固定动作验证、ZIP 内容及模式，以及上游快照路由和供应商调用后的归属复核（6 项、147 条断言）。Vue 3 项回归覆盖 CSR/域名提交、私有下载和 DNS 文本转义。真实 CA 签发、验证及下载仍需供应商配置验收。

## 云/DCIM 增值与自定义模块

`GET /host/flowpacket` 返回 `dcim.flowpacket[{id,name,capacity,price,leave}]`、`flow_packet_use_list`、可购买次数等。已有 `POST /hosts/{id}/module/flow_packet_buy`（`fid`）与 `reinstall_buy` 复用 `DcimAddOnOrders` 生成账单；前端不能直接增加余额、流量或次数。

`GET /hosts/{id}/module` 返回 capabilities（`function/type/name`）；custom capability 代表模块扩展区域。旧 `/provision/custom/content` 返回 HTML/脚本并携带上游状态，不能直接放入主 SPA 的 `v-html`。独立 noVNC、供应商跳转与下载保留受控边界；真实插件提供了什么能力，以返回的授权契约和已安装 SDK 为准。

## 内置 DcimCloud 原生面板

`CloudPanel`、`CloudPanelController` 与 `client-cloud.php` 提供五个固定 section 的 JSON、单个安全组规则读取与固定动作白名单；Vue `CloudPanelPage` 用固定控件接入，未引入任意 `func` 透传或供应商 HTML。读取为 products，写入额外为 manageproducts；主机必须 Active 且属于 Bearer 账号，provider 返回前后重新确认 HostUpstreamBinding。写入持有主机行锁，快照/磁盘、安全组/规则、ISO 与 NAT ID 均从该主机真实读取结果验证。

`DcimCloud::moduleClientAreaData()` 从旧模板流程提取结构化 vars，消除旧代码重复读取 cloud 详情；`moduleClientAreaDetail()` 继续渲染同名旧 HTML，并保留 snapshot v10 的既有字段顺序与每页100条。原生投影去掉 user_id、node_id、real_file、密码等供应商内部数据，远程连接信息仍走单独受控控制台边界。bootorder、direction、action 在当前仓库没有枚举字典，前端保留显式输入而不伪造枚举；协议选项使用 provider 返回值。

上游请求通过原有供应商 Bearer/绑定快照到同一个 `/v1/client/hosts/{remote_id}/cloud/*` 原生协议。此能力需要上游也部署 JSON 适配；旧上游不支持时明确失败，旧 HTML 与成熟 `provision/custom` 保留。当前本地 vendor/dcimcloud 模板缺失已不阻止这五个原生面板；其他未知插件和 BMS 外部模板仍保留隔离只读边界。

## 运维专用入口

`loginAccessToken` 是管理员代登录/操作员交接的旧入口，涉及额外令牌信任边界。本轮不把它改成“在 URL 传 JWT”的新 SPA 登录方式；用户密码登录和 OAuth 采用 Bearer。保留旧运维入口不等于将其算作已迁移的普通用户页面。
