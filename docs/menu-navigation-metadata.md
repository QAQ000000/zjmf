# 菜单数据契约

后台菜单生命周期由 `auth_rule.is_display` 与 `status` 控制，父子关系来自 `pid`，标题读取 `title` / `language_map`。`navigation` 保存 JSON 展示元数据：

- `presentation`: `sidebar` 或 `dropdown`。
- `target`: `internal` 或 `external`。
- `inherit`: 为 `true` 时，从当前角色可见的子树中选择默认入口。
- `audience`: 可选的 `super_admin`；用于仅超级管理员可见的栏目。

规则主键只作关联和选中标识，不再决定栏目身份、链接、展示方式或退役状态。后台 API 返回已解析的 `navigation` 对象，前端校验整棵树的契约；缺少元数据的旧缓存会被清除，由菜单 API 重新加载。空授权结果同时清空侧栏。

客户端 `nav.availability` 是可选能力标识。空值表示没有额外条件；已注册的能力由对应领域服务判断，未知能力不显示。`credit-history` 由账单领域判断当前可信用户是否有历史信用账单；每请求缓存判断，公共菜单缓存不保存用户结果。菜单改名或换 URL 不改变条件。

## 旧数据升级

`AdminNavigationData` 与 `ClientNavigationData` 在安装迁移及显式数据库升级中转换历史数据；普通页面请求不改写菜单。历史菜单名称、控制器或地址仅用于这一转换。转换保留规则 ID、父子关联和角色授权记录；混合的资源/商店父节点保留活动资源，退役分支置为不显示。信用历史文案来自 `lang/*/navigation.php` 并写入菜单语言数据，保留自定义语言。

发布时先完成数据库升级，再切换前端候选资源。现有部署使用项目的显式、带备份数据库升级流程（参见 [数据库升级流程](database-upgrade-script.md)，入口为 `scripts/upgrade-database.php`）；全新安装由 Laravel migration 执行。前端构建和发布方式见 `resources/admin/README.md`。源码提交和隔离测试不代表业务数据库或已发布静态资源已经更新。

新增栏目应在数据创建处填充展示元数据，新增条件应注册领域能力；禁止重新引入按固定 ID、URL 或页面名称在渲染器中分支的逻辑。
