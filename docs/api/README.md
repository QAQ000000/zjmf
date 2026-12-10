# 接口与扩展契约索引

| 文档 | 内容和使用边界 |
| --- | --- |
| [查询兼容接口](../compat/query-builder.md) | ThinkDbBridge、ThinkQueryBuilder、结果集合与模型；条件、绑定、分页、UNION、聚合和写保护的当前语义 |
| [扩展插件与钩子退役](hooks.md) | 已删除的入口、保留的业务驱动与模块、历史履约记录处理 |
| [旧钩子声明](legacy-hook-declarations.md) | 已退役 HooksController 的原接口说明，仅供历史查阅 |
| [后台商品原接口说明](admin-products.md) | 商品控制器拆分前的完整接口注释 |
| [Agent 接入](../agent-integration.md) | MCP 连接、后台授权、业务工具与审计 |

完整 HTTP 路由以 routes/ 及配置 PHP 运行的 artisan route:list --except-vendor 为准；这些文件是维护契约，没有替代运行时路由。前台页面与接口映射见 [frontend inventory](../frontend-inventory/api-page-map.md)，历史兼容审计应结合各文档日期阅读。

逐批拆分范围、验证结果及尚未清空的长度基线见 [app 拆分记录](../app-refactor.md)。
