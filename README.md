# ZJMF Laravel 13

智简魔方（ZJMF v3.5.8）从 ThinkPHP 5.1 / ThinkCMF 5.1 迁移至 **Laravel 13**（PHP 8.4）的兼容重构项目。

## 目录结构

- `app/Http/Controllers/{Admin,Home,OpenApi,Api}/`：后台、前台、OpenAPI 与内部 API 控制器
- `app/Services/Logic/`：核心业务逻辑层
- `app/Models/`：核心数据模型
- `app/Compat/Think/`、`app/Compat/Cmf/`、`app/Compat/Legacy/`：ThinkPHP 5.1 / ThinkCMF 兼容层与历史模块
- `app/Support/`：`ThinkQueryBuilder`、`ThinkDbBridge` 与全局兼容函数（`cmf_helpers.php`、`legacy_*_common.php`）
- `routes/{admin,home,openapi,api,web,console}.php`：路由定义与中间件边界
- `public/plugins/`、`public/themes/`、`public/admin/`：插件、前台主题模板与后台前端资源

## 常用命令

在隔离的测试检出中，先用 `touch data/install.lock` 为全量测试准备已安装站点的运行状态。安装回归会单独验证缺少锁文件的路径。

```bash
# 运行自动化测试
php artisan test

# 查看路由列表
php artisan route:list --except-vendor

# 手动执行定时任务
php artisan zjmf:cron
```

更多开发与迁移约束请参考 [AGENTS.md](AGENTS.md)。

## Retired extensions

The local mini-program `/v1` alias, addons extensions and plugin event hooks were retired on 2026-12-05. OpenAPI, business drivers and servers modules remain available. See [the retirement scope](docs/api/hooks.md).
