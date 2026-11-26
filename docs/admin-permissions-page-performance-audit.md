# 管理员分组页面卡顿排查（2026-11-27）

## 现象与旧版核对

页面为 `admin/#/permissions-edit?id=2`，读取 `GET /admin/rbac/2`；新增读取
`GET /admin/rbac/role_page`；编辑与新增分别提交 `/admin/rbac/edit`、`/admin/rbac`。
旧版对照目录为 `/www/wwwroot/zjmf`，本次未修改旧版。

当前原始 `PermissionsEdit~31ecd969.663ca023.js` 与旧版对应 chunk 逐字相同。
RbacController 的读取与树结构构造逻辑也沿用旧版：包括隐藏接口权限，返回
`auths/sublevel`、`auth_select`、`role`、`user`。不能只保留菜单或丢弃隐藏规则。

## 根因及现场证据

现场只读调用编辑 action 约 **58 ms**，SQL 约 **30 ms**，含语言配置读取共 7 条
SELECT、0 次写尝试。业务表访问通过 `beforeExecuting` 拒绝非 SELECT；未执行
实际角色保存或权限扫描写入接口。

接口响应约 **1,568,849 bytes**：

| 项目 | 数量 |
| --- | ---: |
| 真实权限节点 / 唯一 ID | 13,586 / 13,586 |
| 根节点 | 12,634 |
| 无标题根节点 | 12,567 |
| 最大深度 | 8 |
| 全表不区分大小写的唯一规则名 | 1,177 |

ElementUI 默认折叠只延迟创建子行；全部根节点仍会立即创建行组件和复选框。
因此大量无标题平铺根节点导致浏览器卡顿，不能用接口耗时解释页面表现。

重复记录来源已定位至 `EmailTemplateController::sendEmail()` 的权限扫描：它以
原始 SQL 拼接 `lower(name)="app\admin\controller\..."` 判断规则是否存在。
当前 MySQL 会消费字符串中的反斜杠，导致判断失效，每次扫描均可能重复插入。
新记录只设置 name/status/app/type，title、pid、is_display 使用默认值，形成无标题根。
通过自造规则字符串的 SELECT 验证：原写法匹配为 0，参数绑定匹配为 1。
该扫描逻辑和原始查重形式也存在于旧版；未据此推断旧版数据库的实际规模。

## 修复

1. 扫描查重改为 `whereRaw('lower(name) = ?', [strtolower($rule_name)])`，保留反斜杠并防止
   再次插入已有规则；保留已有 ID、标题、父节点、状态和菜单属性。
2. 前端将无标题的根叶节点每 100 项放进默认折叠的展示分组，并为无标题节点补上
   控制器/方法名称。真实节点、ID 和原有子树均保留，不合并或删除存量重复记录。
   虚拟分组 ID 使用 `zjmf-permission-group:` 前缀，仅用于展示，提交时排除。
3. 恢复已选叶节点改用 Vue `nextTick`，跳过失效 ID，移除 500ms 固定等待。
   搜索使用 200ms 防抖，匹配后保持接口批次折叠，避免一次展开数千行。
4. 保存时在请求副本采集真实全选及半选 ID；不将半选父 ID 写回
   `default-checked-keys`，避免失败重试时 ElementUI 把其兄弟权限自动勾上。
   禁用开关仅在请求副本转换为 `0/1`，二次验证取消、校验失败或重复提交不会翻转开关。
   重复加载页面同时清除旧分组用户，并忽略已经过期的异步返回。

保存时仍使用真实的数值权限 ID，展示树中的虚拟 ID 不参与授权。没有清理生产权限记录或
变更实际角色分配。后续补查将同样的分组和标签处理加入了读取响应，详见下一节。

## 后续反馈：仍卡顿、空白节点和 ID_ERROR

用户确认访问入口为 `http://127.0.0.1/admin/#/permissions-edit?id=2`。
上一轮组件及模拟保存验证没有覆盖后端参数提取，不能据此认定真实保存已通过。
本次补充检查完整 SPA 的实际资源加载、真实 HTTP 路由的保存和回读，以及旧前端兼容。

### 保存失败的根因与修复

RbacController 使用旧 TP5 的 `$request->only('id,name,remark,status,auth')`。
兼容 Request 没有实现 only，透传 Laravel 后整段逗号字符串被当成一个字段名，返回空数组，
使编辑取不到 ID，新增也会缺少字段。前端提交的 `id:"2"` 实际存在，并非此次错误来源。

`app/Compat/Think/Request.php` 现已补齐 TP5 only：支持逗号字段列表、数组、关联默认值及
param/get/post 来源，保留 false、0、空串和空数组。post 同时兼容原生表单与 JSON 请求体。
该根修也覆盖客户分组、知识库、账单明细等使用逗号字段列表的旧调用；没有改变认证属性来源。

新增 `AdminRoleSaveCompatibilityTest`，SQLite 内存数据库中通过真实 admin.check 路由、
真实控制器动作和数据库写入验证 JSON/form 的新增、修改、清空权限、保存后 GET 回读，以及
未登录时不能通过请求 uid/admin_id 绕过认证。省略旧控制器构造中无关的业务钩子，不触及业务库。

### 空白节点与旧前端兼容

此前仅在新前端组件处理无标题节点，后端原始响应仍含 12,567 个无标题根节点。
现在 RbacController 与 RbacPageController 的新增/编辑读取，均通过
`app/Support/PermissionTree.php` 返回带名称、已分组的展示树；新增页增加读取 name 字段。
这使保留旧 chunk 的页面也能收到已分组且有名称的树。所有 13,586 个真实 ID、隐藏接口和
已选 ID 保留，虚拟分组仍由保存动作的数值 ID 过滤剔除，不写入权限表。

现场 SELECT-only 再测：action 约 70ms，7 条 SELECT、0 写尝试，返回 68 个根节点、
13,586 个真实节点及 127 个展示分组，所有标签非空。

完整后台 HTML、原始 vendor、两套真实 webpack runtime 在隔离 Chrome 中加载，业务 API
全部拦截，角色读取回放脱敏的现场响应：确认实际请求 b2153a36 chunk，首屏 68 行、空白标签 0，
从页面开始至两帧渲染完成约 820ms。该值包含本机静态资源和 mock 接口，不能等同用户网络耗时。
另将权限 chunk 替换为保留的原始版本，验证旧组件收到新后端响应后也是 68 行；展开底部
接口分组及首批 100 项后，每行仍有名称，真实权限节点数量不变。

最终回归：PHP **379 passed / 3,545 assertions**，其中新增角色保存回归
**11 tests / 190 assertions**；前端 **10/10**；route:list 1,683 条；语法及 diff 检查通过。
浏览器里的写请求均拦截，实际写入验证只在 SQLite 内存数据库执行，没有修改用户的角色 2。

## 前端产物维护

仓库没有此管理页的 Vue 源码和构建项目。可读适配源码为
`public/admin/js/permissions-tree-compat.js`，重建命令：

```bash
node scripts/build-permissions-tree-compat.cjs
```

脚本以保留的原 chunk 为输入，注入适配模块，生成内容哈希版本的 chunk，并更新
webpack 的 JavaScript chunk 映射及 index 的 runtime 版本参数；CSS 映射不变。
本次产物是 `PermissionsEdit~31ecd969.b2153a36.js`。更新适配源码后需重新运行脚本，
并只移除本地本次重建产生的过时文件，保留原 chunk 以兼容已有缓存。

## 首轮验证及边界（后续结果见上文）

浏览器使用当前真实 Vue、ElementUI、PermissionsEdit chunk 和现场树结构；角色名称和
用户已脱敏，API 全部 mock，未向真实角色提交保存。测量从挂载开始至树数据完成渲染后
两个动画帧，属于同机隔离复现，不包含实际登录、网络及其他后台并行请求耗时。

| 浏览器指标 | 修复前 | 修复后 |
| --- | ---: | ---: |
| 首次树渲染 | 8,062 ms | 422 ms |
| 初始树行 DOM | 12,634 | 68 |
| 真实权限节点 | 13,586 | 13,586 |

补充交互验证：全选保留 13,586 个真实 ID，清空后全选和半选均为零；一次全选和清空的
点击到状态稳定分别约 153/128 ms。宽泛搜索 `controller` 后仅挂载 194 行，接口批次
仍折叠。模拟已有部分权限并包含一个失效 ID，连续两次保存返回校验失败，权限提交集合、
勾选范围和状态开关均保持一致，且请求中没有虚拟 ID。

- 首轮 PHP 全量隔离回归：**368 passed / 3,355 assertions**。新增
  `AdminPermissionRuleDiscoveryTest` 验证两次真实 HTTP 扫描的幂等性、元数据保留和 SQL 绑定。
- `node tests/Frontend/permissions-tree.cjs`：**10/10**，使用当前打包的真实 ElementUI
  TreeStore/Node，包含默认选中 watcher、全选/半选、失效 ID、重复保存与二次验证场景。
- 隔离 `route:list --except-vendor`：1,683 条路由，Rbac 路由正常。
- PHP/JS 语法与 `git diff --check` 通过。HTTP 静态文件实测与磁盘产物一致，index 含新缓存版本。
- 存量重复规则仍保留；本次没有执行权限重建、生产清理或带业务副作用的 cron。

另对照了 RbacPageController 和管理员菜单模型：同样沿用旧版树构造；普通管理员冷鉴权时
菜单模型存在逐项 COUNT 查询，但它与此次 12,634 行的同步渲染是不同开销，本次未扩改鉴权逻辑。
