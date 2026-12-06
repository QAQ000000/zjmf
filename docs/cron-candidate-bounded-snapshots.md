# F4：Cron 候选字段与有界快照

本批处理 `HostRestrictions::unCertifi()` 以及 `HostInventory::hostInfo()` 的重推、Pending 两个候选集合。没有引入中间件、表结构或依赖，没有改动其他 Cron 任务。

## 行为与成员边界

`CandidateSnapshot` 使用 PHP `tmpfile()`、PDO unbuffered cursor 和现有 Think/Laravel 查询。每阶段在原 SELECT 所在位置执行一次完整查询，将候选的原始字段值和返回顺序写入临时文件；完整冻结成功以后才开始业务动作。默认连接在冻结期间暂时关闭 PDO 结果缓冲，完整消费后恢复原设置，再执行现有逐项查询和动作；没有新增连接、跨连接快照或包住整轮任务的大事务。

回放每批最多 256 行，累计序列化内容达到 1 MiB 时提前结束该批。单条超宽记录仍需单独读取和反序列化，1 MiB 是批次停止条件，并非单行硬上限。快照用长度前缀和 PHP serialize 保存值，保留 NULL、整数、字符串、小数字符串、二进制和换行；不经过 JSON 类型转换。临时文件权限为 0600，正常退出和异常展开时关闭删除。完整冻结失败即抛错，不执行本阶段任何候选动作；写入支持部分成功后的续写。

- 重推：固定原 `status=0 AND num<5` 查询的成员、num、url、post_data。处理中新增的队列行不进入当前轮；即使后来不再合格，仍使用原快照值进入现有逐项 claim，由实时 status/num 决定能否执行。原 endpoint/token/downstream_id 校验、签名刷新和 ack 条件不变。
- Pending：仍在重推全部处理完以后查询。因此重推期间新增的 Pending 被纳入；Pending 外呼期间新增或刚变得符合条件的行不纳入。保留原 dcimid/productid 值、顺序、逐项当前绑定及产品兼容检查、熔断，以及外呼后的 `id/dcimid/Pending` 条件更新。
- 无 dcimid：只标记存在待创建任务，不保存全量嵌套任务数组。全部探测结束后、原授权检查通过后，再读同一快照，按原零值判断和顺序每 256 项提交 `asyncCurlMulti`。探测或提交期间更改的 dcimid 不改变已冻结的创建成员。传输从一个大批次变为多个小批次；子任务数量、参数及调用顺序保留，不承诺不同异步工作进程的完成顺序。
- unCertifi：候选只保留 id/uid；移除未被读取的 hids 累积数组。认证检查、暂停、日志仍使用初始候选值。邮件之后原样重读 host/product，SMS 使用当时的通知对象，未提前缓存这些数据。

## 字段缩减与原生顺序

字段缩减不能简单改成 `field('id,uid')`：新增覆盖索引的实测样本中，旧查询按表顺序返回，窄投影改按 regdate 索引顺序返回。

因此缩减前以原绑定类型 EXPLAIN 原查询和窄投影。如果访问类型和 key 发生变化，窄查询沿用原 key，或在原全表扫描时排除索引，再核对类型和 key。无法一致、index_merge 或使用 MRR 的计划保留原 SQL，通过流式读取后仅将 id/uid 写入快照。重推和 Pending 的 SQL/参数、投影原样保留，无新增排序、ID 最大值水位或重新筛选分页。只有 unCertifi 有上述额外计划查询。

已用 InnoDB、MyISAM 及两种引擎的覆盖索引布局，核对实际返回顺序和初始值；未将“不带 ORDER BY 的 SQL”宣传成所有未来执行计划下的固定排序保证。执行计划采样与实际 SELECT 之间也不锁住 DDL/统计信息。

## 验收方法

PHP8.4.21、512M、www 用户，Docker MySQL5.7.44 随机隔离库；不用 SQLite，不执行真实完整 Cron 命令，不访问业务库或供应商，不发送真实通知。

候选样本为 1k/10k/50k，分别在原生次级索引及调用当前 lookup 升级流程的布局运行；本路径使用的 host/重推表未因此新增索引，两组不是两种不同候选执行计划。合成主机包含 1024 字节 notes、160 字节 assignedips、128 字节 suspendreason、64 字节 password 和绑定快照；重推有完整签名载荷。

字段缩减单独对照宽查询与 id/uid 查询的值字节和内存。分批单独对照相同重推/Pending SQL 的旧完整数组与快照，逐行序列化哈希校验返回值及顺序；unCertifi 比较完整 id/uid 序列与实际认证调用数。50k 旧宽 SELECT/fetchAll 已在闭环审计的 512M 下 OOM，本次没有重复已知 OOM；50k 以相同宽 SQL 的 unbuffered 快照校验字段序列，不声称旧版 50k 完整方法通过。

功能测试对照冻结修改前的方法，同时跨 256 行边界验证候选值与成员冻结，覆盖 status/num 竞争、过期 ack、当前 endpoint/token/id、产品兼容变更、外呼期间 dcimid/status 变化、两个阶段的后插成员、通知后重读、创建任务分批、读写异常清理以及数据类型保真。

## 测量结果

测量产物位于 `output/f4-cron-candidates-20261206/`，包含逐项 SQL 计数/事件时间、PDO execute/fetch 时间、返回行/字段值字节、Handler、临时表计数和 EXPLAIN。字段值字节不包含协议和对象开销，不能当网络字节。峰值为重置 PHP 峰值后的 used 增量，非 RSS；种子和应用 bootstrap 不计入计时。没有仅以 query_count 验收。

六组候选测量分别对照旧数组、仅缩字段和快照分批；完整流程另行执行，不以候选微基准替代。

| 候选数 | 旧重推数组峰值 | 新重推快照峰值 | 旧 Pending 数组峰值 | 新 Pending 快照峰值 | 仅 id/uid 完整数组峰值 | 实际新 unCertifi 峰值 |
|---:|---:|---:|---:|---:|---:|---:|
| 1,000 | 1.81 MiB | 0.32 MiB | 0.50 MiB | 0.12 MiB | 0.50 MiB | 0.18–0.19 MiB |
| 10,000 | 17.53 MiB | 0.32 MiB | 5.00 MiB | 0.12 MiB | 4.99 MiB | 0.18 MiB |
| 50,000 | 86.99 MiB | 0.32 MiB | 23.87 MiB | 0.12 MiB | 23.86 MiB | 0.18 MiB |

10k 原宽数组峰值约 118.26 MiB，字段值 16,304,776 字节；id/uid 值为 58,094 字节。50k 宽 SQL 返回值约 81.70 MB，id/uid 约 334,894 字节。两种大小只缩减字段仍然 O(N) 常驻；与磁盘快照结合才能达到新增候选集合峰值 <=16 MiB 的目标。50k 无 dcimid 的完整创建调度路径也只增加约 0.34 MiB，不再以全量 job 数组替代全量 host 数组。

时间与空间交换：50k 重推快照冻结加完整回放约 0.98–1.08 秒，旧数组约 0.20–0.36 秒；Pending 快照约 0.66–0.67 秒，旧数组约 0.15–0.17 秒；新 unCertifi 已实名分支约 0.59–0.61 秒。候选仍需 O(N) 扫描和 O(N) 临时磁盘内容，不宣称数据库扫描变成常数。50k 候选采样的磁盘临时表计数为 0；PHP 快照文件是另一个独立的磁盘成本：50k 重推 35,755,576 字节、Pending 3,377,788 字节、未实名 id/uid 2,084,894 字节。重推文件在进入 Pending 查询前关闭删除，两个阶段不会一直并存。

本批建议同机目标：50k 单个候选冻结并完整回放 <5 秒、新增候选集合峰值 <=16 MiB；完整任务时间另外按必要逐项 SQL 和外呼统计，不以候选耗时替代。真实供应商响应时间未测；合成 0ms 替身和可控等待时间分别记录，不作为生产 SLO。

完整 50k `hostInfo()` 也已执行通过：50,000 个签名重推均完成真实 claim/ack，50,000 个 Pending 均完成当前绑定／产品兼容查询和资源池替身探测。该样本运行期间还有少量隔离功能测试访问同一 Docker 实例，并非无竞争耗时基准。任务本身约 **613.91 秒**，PHP 峰值增量 **462,968 字节（0.442 MiB）**；250,002 条 SQL 中包括 150,000 次必要当前绑定／产品读取，以及 100,000 次 claim/ack。没有把这些写入合并或绕开。

该完整样本 SQL 事件累计约 **563.74 秒**、PDO execute 累计约 **444.22 秒**；后者不包括 prepare 和结果读取，前者也不是 MySQL 纯服务器 CPU 时间。Handler_read_key=250,008、Handler_read_next=50,000、Handler_read_rnd_next=50,013；原始会话临时表增量 1、落盘 0。会话计数包含 SHOW STATUS 等固定观察开销，不能把原始差值全部归于候选业务 SQL。Bytes_sent 约 2.02 GB 反映逐项查询及协议元数据成本，本批并未消除这部分 O(N) 工作。

最终验证共 **31 项、1,118 次断言**：22 项功能／相关回归、6 项候选规模测试、3 项完整流程（50k/0ms、1k/0ms、1k/每次 1ms 替身等待）。1k/0ms 任务约 11.65 秒；1k/1ms 任务约 13.19 秒，其中替身 wait 累计约 2.18 秒。这两次是独立样本，不把墙钟差值当作精确网络增量。真实供应商时间未测；完整 50k 未加入模拟延迟。

`functional-verified.log`、`scale-final.log`、`inventory-50000.log`、`inventory-1000.log`、`inventory-1000-latency.log` 分别保存通过记录。早期诊断失败日志也保留：覆盖索引确实触发了顺序变化；旧版／新版运行间随机签名不同、PHPUnit 自有临时文件干扰权限测试等夹具问题已修正。原有 queue_domain 动态属性设置在 PHPUnit 下会报告 PHP8.4 deprecation，本批保持该设置，调度测试使用 Request 替身。各最终日志分别来自完整通过的命令。

`behavior-proof.json` 对照冻结旧版证明重推 claim／绑定／传输／ack、Pending 当前绑定／兼容／外呼／条件更新，以及 unCertifi 动作正文（仅排除未使用 hids）token 一致。已核对 9 个记录了库名的测量随机库全部删除，其他功能用例沿用测试框架 teardown。路由加载 1,532 项，语法及 app 文件长度检查通过；新增一个复用的快照类，app 共 812 个 PHP 文件，现存超限文件没有增长。未运行全项目测试集或真实完整 `artisan zjmf:cron`；部分原有 Cron 测试硬编码 SQLite，本批用上述 MySQL 功能测试覆盖修改路径，没有修改那些无关测试。

## 复测

```bash
export APP_PHP=/www/server/php/84/bin/php
export PHP_INI_SCAN_DIR=:/tmp/zjmf-prelaunch-20261204/cli-ini
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/CronCandidateSnapshotTest.php tests/Feature/HostRestrictionsClientSnapshotTest.php
runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/CronCandidateScaleTest.php --filter field_reduction
F4_INVENTORY_SIZE=50000 runuser -u www --preserve-environment -- bash scripts/test-mysql57.sh tests/Feature/CronCandidateScaleTest.php --filter full_inventory
```

完整 hostInfo 的每个成功签名重推仍执行 claim、实时绑定、ack；每个资源探测仍执行实时 host 绑定与产品兼容读取。3N 当前绑定/产品读取和 2N claim/ack 是保留的语义成本，本批不将其称为可直接删除的 N+1。
