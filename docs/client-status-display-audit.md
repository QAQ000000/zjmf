# 后台客户状态显示核查

核查日期：2026-11-27。旧版参照：`/www/wwwroot/zjmf`。

## 已确认的故障链

1. `app/Support/legacy_common.php::app_lang()` 沿用了 TP5 安装探测，要求
   `data/install.lock` 和 `app/config/database.php` 同时存在。
2. 迁移项目使用 Laravel 的数据库配置，旧 `app/config/database.php` 不存在，
   因而该函数直接返回 `false`。
3. `resources/legacy_config/zjmf_app.php` 用该结果生成状态等文案，
   `config('client_status')[0/1]['status']` 实际均为 `null`。
4. `UserManageController::summary()` 将客户原始状态映射为该文案，
   返回 `other_info.status`。
5. 摘要组件严格比较 `other_info.status === $lang.normal`；
   简体中文的 `$lang.normal` 是“正常”，所以空文案使启用客户显示为关闭。

指定旧版与迁移版的摘要、客户列表、编辑、新增页面 bundle 相同，
简体中文字典也相同。数据库中现有 6 个客户的状态均为数值 1。
这次问题无需调整数据库状态或 PDO 的数值返回类型。

## 公共入口修复

- 从 Laravel 的 `zjmf.admin_prefix` 识别后台路径，读取当前请求的 `languagesys`；
  保留旧版 US → English、HK → 繁体中文、默认简体中文的映射。
- 继续从 `public/language/` 原字典取得整份数组或指定词条，移除旧安装文件和
  `ThinkDbBridge::init()` 依赖。
- 配置加载发生在路由匹配前，此阶段只取语言 cookie 或默认中文，避免启动时访问业务表。
  已匹配路由的前台请求继续使用原 `load_lang()` 读取偏好。

共享配置恢复后，客户摘要、列表、编辑、新增、首页客户状态和营销筛选的状态文案
均可从原配置取得。该配置文件还用同一入口生成账单、产品、主机状态和计费周期等标签；
25 组配置引用的 132 个独立翻译键均已确认可返回非空字符串。
上述为源码覆盖核查，不代表每个业务页面都已逐项进行浏览器验收。

## 验证

- 语言与启动兼容回归：修复前 8 项失败，修复后 8 项、30 个断言通过。
  包含三种后台语言、未知语言回退、自定义后台路径、无业务数据库启动、语言 cookie
  和前台已保存的语言偏好。
- 真实后台路由回归：4 项、126 个断言通过，覆盖摘要与客户资料接口的启用、停用状态。
  SQLite 隔离库内确认状态标签正确、客户行不变，接口执行的 SQL 全部为 SELECT。
- 现网只读运行摘要方法：6 个启用客户均返回“正常”，零异常；查询全部为 SELECT。
  检查过程只输出状态计数，没有输出客户资料或修改客户状态。
- 以 `www` 执行完整测试集：301 项通过、1,764 个断言。语法及 diff 检查通过；
  测试中仍有原有 PHP 8.4 弃用提示。
