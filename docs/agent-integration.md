# Agent 接入

本地运行的 Codex、Claude Code 和 DeepSeek Harness 可以通过同一个 MCP 服务读取 ZJMF 业务数据，并按授权写入工单内部备注。

## 启用与连接

1. 安装 Composer 依赖，按照站点升级流程执行迁移并发布后台构建。接入默认关闭。 [部署说明](deployment.md) · [原业务库升级流程](database-upgrade-script.md)
2. 超管进入「系统设置 → 系统相关 → Agent 接入」，启用并创建 Token。选定管理员、授权 IP、工具和有效期。授权支持 IPv4、IPv6 和 CIDR。填写运行 Agent 的机器访问站点时的出口 IP，经过 VPN 或 NAT 时以站点实际识别到的 IP 为准。
3. 选择客户端并复制安装提示词。创建和轮换时出现的 Token 明文单独保管，通过客户端启动环境的 `ZJMF_AGENT_TOKEN` 注入。DSH 也可使用同名的本地凭据。 [Codex MCP](https://learn.chatgpt.com/docs/extend/mcp) · [Claude Code MCP](https://code.claude.com/docs/en/mcp) · [DeepSeek Harness MCP](https://github.com/deepseek-ai/deepseek-harness/blob/master/packages/mcp/mcp-client/README.zh.md)
4. 在客户端确认可发现 `zjmf` 的授权工具。轮换后替换客户端密钥，旧 Token 立即失效。撤销和关闭总开关对下一次调用生效，重新开启总开关后未过期、未撤销的 Token 可继续使用。

## 地址与协议

- MCP 入口为 `/api/agent-mcp/v1`，使用 Streamable HTTP 与 `Authorization: Bearer`。站点地址优先使用 `ZJMF_AGENT_ORIGIN`，其次读取站点域名，域名为空时使用 `APP_URL`。配置值只填协议、主机和可选端口，改动环境变量后刷新已有的配置缓存。
- 生产访问使用 HTTPS。回环和私网 IP 可用于 HTTP 测试，Agent 执行机必须能够访问该地址。反向代理终止 TLS 时，明确配置 `ZJMF_TRUSTED_PROXIES` 并让代理覆盖转发头，使站点按真实协议、主机和来源 IP 判断。 [部署说明](deployment.md)
- 协议通过官方 `mcp/sdk` 0.10.0 和 Symfony PSR-7 HTTP 桥接接入 Laravel。Composer 的安全检查拦截了候选 `laravel/mcp` 版本涉及的 OAuth 客户端公告 `PKSA-88pq-9bwm-q4nh`。 [PHP MCP SDK](https://github.com/modelcontextprotocol/php-sdk)

## 工具与审计

| 工具 | 结果 |
| --- | --- |
| `list_clients` | 客户 ID、状态、分组与创建时间 |
| `list_invoices` | 账单、客户、状态、类型、金额、币种及关键日期。金额是两位小数字符串，币种沿用后台账单列表的客户币种或站点默认币种 |
| `list_hosts` | 主机、客户、商品、账期、状态与到期时间 |
| `list_tickets` | 工单号、客户、部门、状态、优先级及关键日期 |
| `add_ticket_note` | 为一张工单写入纯文本内部备注，返回备注 ID 和是否为重试 |

查询工具支持 `page` 与 `per_page`，每页默认 20，最多 100 条。响应包含 `items`、`page`、`per_page` 和当前筛选范围的 `total`。各工具的业务筛选参数由 MCP 工具定义公开。日期筛选使用 Unix 秒。

每次调用以 Token 已选工具和绑定管理员的当前权限为准。客户数据受销售归属限制，工单同时受部门权限限制。结果只返回固定字段，列表与备注接口均不传输客户联系方式或附件。备注内容最多 2,000 字符，无附件及客户通知。对同一写入重试时沿用 `idempotency_key`，同键同内容返回原备注，同键不同内容返回冲突。

后台调用记录包含 Token ID、管理员 ID、工具、可用的目标 ID、来源 IP、结果、请求 ID 和时间。记录保留操作元数据，备注正文和查询结果只出现在对应业务存储或响应中。
