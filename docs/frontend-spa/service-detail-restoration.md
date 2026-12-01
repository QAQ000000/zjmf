# 服务详情产品分流与渐进加载还原

本轮按 [差距审计](service-detail-parity-audit.md) 的顺序实施：补显示描述、收敛入口、恢复产品摘要与页内区域、处理请求生命周期，最后添加局部动效。旧 `/openapi` 和 `/v1` 业务返回结构保留。

## 读取契约

新增两个仅供统一 SPA 使用的接口，均在 `ClientCheck` 与 `RequireContactPermission:products` 下：

| 接口 | 用途 | 读取边界 |
|---|---|---|
| `GET /v1/client/hosts/{id}/presentation` | 基础详情、产品版型、可见区域、续费/升级/取消/转移/自动续费资格 | 仅本地读取；不等待供应商接口，不执行凭据回填 |
| `GET /v1/client/hosts/{id}/panel` | 分组控制/控制台、图表、扩展区域、模块主信息及实际 NAT/用量能力 | 独立加载；使用既有 driver/上游能力，响应前重新检查主机归属 |

`presentation.kind` 区分 general、dedicated、cloud、dcimcloud、dcim、bms、software、ssl。hostingaccount、cdn、other 继续复用通用布局。产品与供应商分流以 `HostUpstreamBinding` 快照为准，不能通过请求参数更换用户或模块。

配置项仍使用既有配置投影；自定义字段额外遵守 `showdetail`。资格判断保留周期、付费方式、服务状态、产品开关、真实升配候选与子账户权限。`auto_renew_visible` 表示状态字段可见，`actions.auto_renew` 表示可以修改，试用期间显示状态并禁用操作。SSL 不提供服务器控制与凭据入口。

模块描述区分动作与展示区域，避免将自定义动作当成只读页面。已适配的五类云区域使用原生 JSON/Vue，只有一个入口；未知插件区域保留 sandbox 隔离，未适配的自定义动作不会通过任意方法代理执行。BMS 的未知扩展也不冒充 dcimcloud 原生面板。

增值入口由真实可售流量包/重装配置或上游提供的目录决定，用量统计不会自动变成购买能力。模块请求失败显示局部重试，不将失败伪装成空能力。

## 页面与交互

- 基础设施产品采用 OS/IP/计费周期摘要，软件突出授权主信息，SSL 默认进入证书管理；通用产品保留订购与配置层级。
- 云管理、图表、操作日志、下载、账务、重装、SSL 与模块预览复用既有组件，以 `embedded` 模式显示在同一详情外壳；原独立路由继续可用。
- 页签通过 `?tab=` 记录，支持刷新、分享及浏览器前后退。未开放的页签回退到产品默认区域，不请求对应资源。
- 先显示本地摘要，模块描述独立补齐；业务数据在页签激活后读取，云/图表复用已发现能力，减少第二次模块发现请求。分类编辑移入按需弹窗。
- 配置先显示四项，其余通过展开区域呈现；备注和自动续费成功后只更新本地对应字段，保留摘要与当前页签。
- 模块、详情、电源与 NAT 各有取消/版本控制；同一主机连续刷新、主机 A→B→A、卸载后的旧结果均失效。模块刷新中或失败时暂停驱动区域交互。
- 控制操作仍使用原有确认弹窗、二次验证和固定操作白名单；开关机等操作后仅在处理态进行短时状态查询，稳定、失败、离页或达到两分钟上限即停止。
- 面板淡入、配置展开、加载骨架与过程状态全部使用现有语义 token，并适配 `prefers-reduced-motion`。动画不人为延迟接口请求。

页签切换会卸载当前业务区域，取消请求与轮询；保留的是详情摘要和 URL 中的区域选择，不将敏感模块响应写入跨请求共享缓存。

## 查询预算

在隔离数据库中通过 Laravel 查询日志实测：

| 读取 | 数据规模变化 | SQL |
|---|---|---|
| 普通详情可见自定义字段 | 0 → 20 | 11 → 12 |
| 开启升配的配置项 | 1 → 20 | 24 → 24 |

升配资格复用实际带价格候选规则，没有为降低查询数而放宽业务条件。相关查询预算、产品类型、权限、上游失败/转移与旧模块契约由 `ClientHostPresentationTest` 等 Feature 测试覆盖。

## 验证边界

最终 PHP 全量以 `www` 运行：**2,673 passed，56,090 assertions，0 errors / failures / risky**，另有 24 项隔离环境条件跳过。跳过分布为：独立 Redis 1 项；未显式传入 MySQL Socket 的后台账单并发 7 项、联盟佣金并发 3 项、购物车并发 4 项、DCIM 增值并发 7 项、安装 1 项、备份恢复 1 项。没有新增跳过规则。

前端单元测试为 **36 文件、238 项通过**；TypeScript 与 Vite 构建通过。浏览器验收包括 233 项原有桌面/移动端检查、23 组金额场景，以及本轮新增的 26 个服务详情产品、按需加载、页签历史与动效场景。

前端回归覆盖产品矩阵、慢响应、重复刷新、卸载取消、页签历史、原生云区域、试用自动续费、备注回写及动效；浏览器测试使用静态构建与隔离 API 夹具，未向真实设备执行开关机、重装、签发、付款等操作。后端通过隔离 Feature 测试验证实际控制器与服务。

验证命令：

```bash
su -s /bin/bash www -c 'PHPRC=/tmp/zjmf-qruser-release.BbL6qk/php-cli.ini php artisan test'
su -s /bin/bash www -c 'PHPRC=/tmp/zjmf-qruser-release.BbL6qk/php-cli.ini php artisan route:list --except-vendor'
npm --prefix resources/client test
npm --prefix resources/client run build
npm --prefix resources/client run test:browser
```

临时 PHPRC 仅用于当前测试主机：关闭 CLI OPcache/JIT 并设置 `memory_limit=512M`，不改变 PHP-FPM 或系统配置。路由总数由 1,916 增为 1,918，新增即上述两个接口。前端发布沿用源码提交后构建、生成带源码 revision 的 release.json、原子切换入口的流程，旧 hash 资源继续保留。
