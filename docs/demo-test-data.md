# 可选测试数据包

测试数据独立于 `mysql-schema.sql` 和正式安装，不会在安装或升级时自动写入。

## 使用

在独立测试实例配置好 `APP_KEY`、MySQL 连接和 `APP_ENV=local`，完成正常安装及迁移后执行：

```bash
export APP_PHP=/www/server/php/84/bin/php
"$APP_PHP" artisan zjmf:seed-demo
```

命令会询问测试客户密码，三个测试客户使用该密码；管理员沿用安装时设置的账号和密码。自动化可传 `--password` 和 `--no-interaction`，加 `--json` 可获得创建记录的 ID，输出不包含密码或散列。

命令仅支持 `local`、`testing`、`e2e` 环境及完整安装的 MySQL 数据库。首次执行要求客户、商品、订单、账单、交易、工单和文章等业务表为空；保留安装创建的管理员、默认分组、币种及部门。不会清库或覆盖已有业务记录。

## 数据范围

- 三个客户：人民币、美元及停用客户；人民币客户余额为 30.66。
- 两级商品分组和四个商品：12.34、20.66 月付、88.66 一次性及免费；未开放周期使用 `-1.00`。
- 关联订单、主机、账单项目、交易和余额记录，包含待付款、部分付款、已结清、取消、零元空类型及美元账单。
- 两个工单及客户、管理员回复，新闻和帮助分类及正文。
- 离线支付通道记录 `UserCustom16`（标题“线下支付”）；该通道已随插件目录移除并标记为退役，不进入可用网关列表，演示账单仅用作历史支付方式展示。商品不配置供应商或自动开通。

已结清账单包含 3.34 余额与 17.32 现金，部分付款账单为 20.66，已收 12.34、剩余 8.32。余额记录按真实 `operation_type` 表达充值和扣除，不用金额简单求和代替余额校验。

数据包只写入合成数据及创建清单，不触发通知、履约、网关回调或队列任务，也不修改验证码、二次验证、站点或通知配置。日期相对生成时间计算，域名使用 `.invalid` / `.test`，IP 使用文档保留地址。

## 重复执行

成功后在 `configuration.demo_data_manifest` 保存版本和记录 ID。再次执行返回原清单，保留测试过程中的修改，不重复插入或重置密码。

部分基线表使用 MyISAM，整包不承诺事务回滚。中途失败时不会写成功清单，也不会自动删除已写入数据；修正原因后使用新建的独立测试库重新安装。恢复初始样本同样使用新库，不提供覆盖业务记录的 `--force` 或清空选项。

数据库种子代码位于 `database/seeders/`，后续场景应复用清单 ID 建立关联，不依赖固定主键或生产数据。

## 回归验证

```bash
APP_PHP=/www/server/php/84/bin/php bash scripts/test-mysql57.sh \
  tests/Feature/DemoDataSeederTest.php \
  --fail-on-warning --fail-on-deprecation --fail-on-skipped --fail-on-risky
APP_PHP=/www/server/php/84/bin/php node tests/E2E/demo-data-browser.cjs --candidate public/admin
```

浏览器验收从真实安装且无业务数据的隔离 MySQL 5.7 开始，调用同一数据命令，验证管理员和客户登录、账单金额、工单回复、购物车首屏与报价、新闻及帮助内容。原有 E2E 工厂默认仍加载原始账单夹具，新验收通过 `emptyBusiness` 选项测试独立空业务库。
