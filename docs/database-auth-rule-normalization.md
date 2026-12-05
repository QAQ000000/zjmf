# 权限重复记录维护

`auth_rule` 同时保存接口身份、菜单和权限树节点。后台菜单继续保留现有 `id/pid/title/url/is_display/order/language_map`，本批没有将所有同名记录迁入另一套菜单系统，也不会按 `lower(name)` 把它们压缩成某个历史审计数字。

`zjmf:normalize-auth-rules` 只归并扫描产生的匿名 action 根叶子：没有子节点、父级、展示标记、标题、URL、参数、条件和语言元数据，名称符合现有控制器 action 格式。除 ID 和名称大小写外的全部字段必须一致，状态、app、type 或其他元数据不同的记录保留。带额外反斜杠的历史名字也保留，避免改变按原名称关联的页面权限。

归并时选择最小 ID，保存 `auth_rule_aliases.old_rule_id → canonical_rule_id` 和原始行 JSON，在同一事务内重写 `auth_access.rule_id/rule_name`、`role.auth_role`，以及存在时 `auth_role_middle` 的四个规则 ID 列表。`authpage_access` 按名称关联，`admin_menu` 是独立菜单表，两者保持原样。预演比较每角色拟变更前后的有效权限集合，执行再次比较实际集合，并核对保留节点、页面权限和旧菜单元数据；不等价会回滚。

后台角色和页面角色保存会识别维护前页面提交的旧规则 ID，再执行现有权限范围校验。正常 ID 不读取映射表。权限表删除触发现有公共字典失效，登录态和 Redis 队列不会被清空。

## 上线步骤

先对目标库完成备份并在其副本验收。迁移仅创建归档映射表，不执行任何权限清理。所有命令使用应用配置的 PHP，按 Web 用户运行。

```bash
"$APP_PHP" artisan migrate --path=database/migrations/2026_12_05_000002_create_auth_rule_aliases.php --force
"$APP_PHP" artisan zjmf:normalize-auth-rules --json
```

默认命令只读，输出完整 ID 映射、前后规则数量和数据指纹，不写映射表。检查预演后，在 Laravel 维护模式下停止其他权限写入任务，再执行；以预演输出的 fingerprint 替换下面的值。

```bash
"$APP_PHP" artisan down
"$APP_PHP" artisan zjmf:normalize-auth-rules --apply --expect=PREVIEW_FINGERPRINT --json
"$APP_PHP" artisan up
```

执行要求所有相关表使用 InnoDB，事务内锁定权限及关联记录。指纹变化时退出并要求重新预演。重复执行无新的候选即不写入。命令异常退出后仍处于维护模式，应检查失败原因并回滚或重新验收，再恢复服务。

维护后的历史 ID 映射和原始行需要保留，migration 的 `down()` 不删除它们。数据恢复使用维护前完整备份，不能只把旧 `auth_rule` 行插回去而忽略关联表。没有对真实业务库执行本命令或清理存量记录。

## 验证

使用 Docker MySQL 5.7 隔离库运行 `AdminRuleNormalizationTest`、`AdminRoleSaveCompatibilityTest`、`AdminPermissionRuleDiscoveryTest`。测试覆盖只读预演、维护模式及指纹拒绝、展示/父子/状态保护、原行归档、CSV 引用重写、每角色有效集合、故障注入回滚、重复执行、`shd_` 前缀、旧角色和页面表单 ID 的保存及分配边界。维护模式用测试进程内存驱动，不创建本机站点的维护标记。
