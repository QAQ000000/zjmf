# 接口与扩展契约索引

| 文档 | 内容和使用边界 |
| --- | --- |
| [查询兼容接口](../compat/query-builder.md) | ThinkDbBridge、ThinkQueryBuilder、结果集合与模型；条件、绑定、分页、UNION、聚合和写保护的当前语义 |
| [插件事件与调用契约](hooks.md) | 实际 app 调用点、payload、返回值消费、事务/履约时机及动态事件 |
| [旧钩子声明](legacy-hook-declarations.md) | HooksController 原接口说明；保留名字与反射目录，实际 payload 以调用点为准 |
| [后台商品原接口说明](admin-products.md) | 商品控制器拆分前的完整接口注释 |

完整 HTTP 路由以 routes/ 及配置 PHP 运行的 artisan route:list --except-vendor 为准；这些文件是维护契约，没有替代运行时路由。前台页面与接口映射见 [frontend inventory](../frontend-inventory/api-page-map.md)，历史兼容审计应结合各文档日期阅读。

逐批拆分范围、验证结果及尚未清空的长度基线见 [app 拆分记录](../app-refactor.md)。
