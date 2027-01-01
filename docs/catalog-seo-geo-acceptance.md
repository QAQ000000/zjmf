# 商品目录 SEO / GEO：功能与验收

本次新增可独立浏览的商品介绍目录，使用服务端 HTML、动态 Markdown 和 JSON-LD 共同表达同一份商品事实。后台复用现有商品与分组编辑流程，购买仍进入原购物车；没有增加第三方依赖、独立运行服务或文档构建任务。

## 功能入口与发布规则

后台“商品管理”中的分组编辑、新建分组页提供“公开介绍与搜索展示”；商品编辑页新增“公开介绍”页签。可以配置搜索标题、搜索描述、关键词、Markdown 补充介绍，以及分组内商品的标题和描述模板。

商品列表的“批量操作”也提供“公开介绍（SEO/GEO）”：开启时同时开启所选商品所属的二级分组，并将所选商品设为跟随分组；关闭时仅关闭所选商品。同组其他跟随分组的商品会随分组开启而公开，未选且明确关闭的商品继续关闭。该项默认不勾选，且不会覆盖原 SEO、补充文案和价格；开启操作同时要求商品与分组编辑权限。

| 入口 | 用途 |
| --- | --- |
| `/catalog` | 已公开分组目录，每页 20 个分组 |
| `/catalog/groups/{id}` | 分组介绍与商品，每页 20 个商品 |
| `/catalog/products/{id}` | 商品说明、默认配置、各有效周期报价和订购链接 |
| `/catalog/index.md` | 分页的公开分组 Markdown 索引 |
| `/catalog/groups/{id}.md` | 分组 Markdown，支持 `?page=N` |
| `/catalog/products/{id}.md` | 商品 Markdown |
| `/sitemap.xml` | 公开目录的 sitemap 索引 |
| `/catalog/sitemap/{groups\|products}-{page}.xml` | 每片最多 1,000 条公开 URL |
| `/robots.txt` | 目录抓取声明与 sitemap 地址 |

QRuser 公共页头保持原有 Logo 与导航布局，不固定插入“商品介绍”按钮。公开目录仍可通过 `/catalog` 访问；后台各编辑入口也有当前分组或商品公开页链接，未公开的记录访问该链接会返回 404。

发布采用以下继承关系：

| 配置 | 默认值与效果 |
| --- | --- |
| 分组 `publish_mode` | 默认 `off`，管理员明确设为 `on` 后才公开 |
| 商品 `publish_mode` | 默认 `inherit`，跟随分组；可设为 `off` 单独关闭 |
| 商品单独公开 | 不提供；分组关闭时，商品也关闭 |
| 商品标题、描述 | 非空值覆盖；保存空字符串恢复使用分组模板 |
| 商品关键词 | 追加到分组公共关键词后，按原顺序去重 |
| 补充介绍 | 分组与商品分别保存，在商品页依次显示；不替代原商品说明 |

模板只支持 `{product_name}`、`{group_name}`、`{site_name}`、`{group_description}`。默认商品标题为 `{product_name} - {group_name} | {site_name}`，描述为 `{product_name}：{group_description}`。分组描述依次取公开搜索描述、副标题和标题，忽略空白和单独的句点。默认模板缺少有效分组描述时，商品页用商品名和原说明前 160 字的纯文本生成搜索摘要，原说明也为空时回退到分组名与配置报价提示。单独填写的商品搜索描述和自定义模板优先。

分组页优先使用后台设置的搜索标题，留空或只有占位标点时用分组名、配置与报价及站点名生成标题。搜索描述、副标题和标题均无有效内容时，分组页从当页公开商品中取最多 3 个不同的名称组成摘要。未列出公开商品时沿用分组名回退。该摘要不写回商品或分组设置。

从第 2 页起，网页标题带页码，规范网址、结构化数据和 Markdown 来源均指向当前分页。页面最多列出 4 个同一一级分类下的其他公开分组，按目录顺序展示，仅选择含公开商品的分组。首页选购卡片的标题也可直达公开分组，原选购链接继续进入购物车。

配置以嵌套 `publication` 对象保存到 `shd_catalog_publications`，不复制商品和价格数据。旧调用未提交该对象时保持原保存行为；部分更新只改明确提交的字段。缺表时旧编辑读取默认值、旧业务保存仍可用，尝试保存非空发布配置则提示先升级，不在 HTTP 请求中建表。

## “游客公开原价”的精确定义

这里的原价是**本站默认币种、游客身份、商品默认配置下的销售报价**，不是上游进价，也不是当前登录客户的实际结算价。

- 固定使用默认币种和游客身份 `uid=0`，忽略登录客户、会话币种、客户折扣、优惠码，以及 URL 中的客户、币种和选配参数。
- 复用现有购物车目录批量取价与默认配置算法；默认子项、数量下限、数量阶梯等仍按现有业务规则计算。选择器参数不会改变公开报价。
- 首期合计包括商品周期费用、商品开通费、默认配置费用及其开通费。单独列出一次性开通费，并以首期合计减开通费得到周期费用；免费与一次性商品使用相应费用文案。
- 上游百分比销售定价与资源池游客倍率仍生效；保持现有加法、倍率和 BC Math 两位精度处理阶段，不能将其替换为客户专属优惠。
- 按每个有效周期分别报价。分组页展示按现有周期配置顺序取得的首个正式报价，不计算“全周期最低价”。试用独立列出期限、金额和资格条件，不替代正式周期报价，也不加入正式 `Offer` 列表。
- 缺少有效币种、周期价格或必需默认配置价格时，不捏造免费报价；不展示负数首期总额。历史负开通费可以按原逻辑抵扣，只要最后首期合计有效且非负。
- 选配变化、税费和最终应付金额以提交订单时的报价为准。公开页不执行客户资格校验、资源商同步或开通操作。

库存为零时商品仍可介绍，显示“暂时缺货”，JSON-LD 使用 `OutOfStock`；恢复库存后的下一次请求自动恢复状态。没有正式报价时显示无可确定的正式周期报价，并保留订购入口，不显示虚假的零元售价。

## 动态 HTML、Markdown 与 JSON-LD

页面主体由 Blade 在服务端渲染，关闭 JavaScript 也能读取标题、说明、报价和订购链接。HTML、Markdown、结构化数据共用同一套查询和公开取价，不维护一份独立静态价格快照。商品价格、说明、库存、公开配置变化在后续请求读取，无需重建文档。

商品 HTML 提供 `Product`、正式周期 `Offer` 与 `BreadcrumbList`；分组页提供 `CollectionPage`、`ItemList` 与面包屑。JSON-LD 中的币种、金额、库存和链接与正文一致。Markdown 提供 `text/markdown; charset=UTF-8`、指向 HTML 的 `Link: rel="canonical"` 和 `X-Robots-Tag: noindex, follow`。响应使用 `Cache-Control: no-store`，框架可附加 `private`。

canonical 与 sitemap 使用后台配置的站点域名，回退为应用 URL，不信任请求 Host；开放目录前必须配置合法 HTTP(S) 域名。分组分页使用对应页的 canonical。原购物车分组入口在符合公开条件时增加指向介绍页的 canonical 响应头；配置、搜索和提交等动作入口标记 `noindex, follow`，原购买路由和表单继续工作。

`/llms.txt` 以纯文本提供与 `/catalog/index.md` 首页相同的公开文档索引，链接到分组 Markdown 和后续分页。

后台「编辑商品 → 详情 → 商品描述」直接编辑 `products.description` 的 Markdown 源文。打开编辑页时，系统将旧 HTML 和实体编码的 HTML 转成 Markdown 供核对，读取不写库。保存整份商品表单时会写回转换后的内容，即使只改了其他选项。首次保存前请核对旧表格、链接和换行，内联样式不会保留。上游同步仍按原规则更新说明，后续同步回来的 HTML 也能显示和编辑。

购物车商品列表、选配页和公开商品页都能显示原生 Markdown、普通文本和旧 HTML，支持列表、加粗、链接和表格。公开页将未闭合的代码块限制在商品说明内，说明为空时省略该小节。商品和分组的「补充介绍」继续独立展示，「商品搜索描述」仍填写纯文本。直接读取商品原字段的集成需兼容 Markdown 源文。

默认配置中的机房和操作系统显示名称不带图标代码，机房的区域信息保留。报价计算和配置原值不变。

Markdown 渲染复用已有 `league/commonmark` 与 `ThemeOutput`，移除原始 HTML、阻止危险链接，并按输出上下文转义元数据与 JSON-LD。原商品业务说明保留在业务表中；公开正文只使用经过处理的内容。Composer 和后台 npm 依赖清单、锁文件均无新增。

## 隐藏、停用与维护边界

公开商品必须同时满足：分组已开启发布；一级、二级分组均未隐藏；分组不是 `uuid` 下单模板；商品未关闭发布、未隐藏、未停用（`retired=0`）、非指定客户私有商品（`p_uid=0`），且不属于已退役的开发者应用商品类型。

关闭分组、关闭单个商品、隐藏任一级分组、隐藏/停用/删除商品后，对应 HTML 与 Markdown 返回 404，并从目录、分组列表及商品 sitemap 中消失。公开开关只控制介绍目录；原有购买资格、上下游协议与本地业务驱动生命周期仍由原业务负责。

站点 `main_tenance_mode=1` 时，目录 HTML、Markdown 与 sitemap 返回 503。`robots.txt` 仍提供抓取规则。未升级或空发布表不会自动公开已有库存：目录可以为空，商品详情为 404。

## 原库升级与前端发布

本次沿用原库直接升级，不更换库名、不导入初始化 SQL、不要求执行 Laravel migration。升级版本为 `catalog-publication-20261208`，创建发布表及主体唯一键、可见性索引；之前已完成 `database-refactor-20261206` 也会识别本次新版本。重复执行保留发布内容，结构核对后返回 `already_current`。新安装也调用同一份结构实现。

下列命令在项目根目录执行；先按实际部署方式暂停并排空当前项目的队列、Cron 及其他写入者，再声明 `--writers-paused`。升级脚本会完整备份、核对原业务指纹和升级结构，保留原库客户、订单、账单、流水与 ID。完整备份、恢复和失败维护规则见 [原库升级说明](database-upgrade-script.md)。

```bash
APP_PHP=/www/server/php/84/bin/php

runuser -u www -- "$APP_PHP" -d opcache.enable_cli=0 -d opcache.jit=0 \
  scripts/upgrade-database.php --check

runuser -u www -- "$APP_PHP" -d opcache.enable_cli=0 -d opcache.jit=0 \
  scripts/upgrade-database.php --apply --writers-paused
```

升级脚本成功时恢复进入前的维护状态；核对业务数据及公开默认关闭状态后，再恢复队列与调度。代码部署仍需按运行方式刷新 PHP OPcache/常驻进程。CLI 使用 Web 用户，避免改变 `storage/`、`bootstrap/cache/` 的 Web 可写权限。

后台源码必须编译发布后才会出现配置表单。可以复用已经验收且仍保留的候选；重新构建则应再次核对相应验收结果。通过现有发布脚本保存 Web 根目录之外的回滚快照并校验 HTTP 资源：

```bash
catalog_build_dir=$(mktemp -d /tmp/zjmf-catalog-release.XXXXXX)
npm --prefix resources/admin run build -- --output "$catalog_build_dir/admin"

mkdir -p storage/backups/admin-releases
catalog_release_dir=$(mktemp -d "$PWD/storage/backups/admin-releases/catalog.XXXXXX")
catalog_admin_url=http://127.0.0.1/admin/

npm --prefix resources/admin run deploy -- \
  --candidate "$catalog_build_dir/admin" --release "$catalog_release_dir" \
  --url "$catalog_admin_url" --web-user www
npm --prefix resources/admin run deploy:verify -- \
  --url "$catalog_admin_url" --web-user www
```

将 URL 替换为实际后台入口，保留末尾斜杠。发布脚本先安装不可变哈希资源、校验清单/权限/HTTP，再原子切换入口，保留旧资源供已打开页面使用；对应快照可用于 `deploy:rollback`。更多规则见 [后台发布说明](../resources/admin/README.md#发布清理与回滚)。

## 实际验收账本

总验收入口：

```bash
APP_PHP=/www/server/php/84/bin/php node scripts/test-catalog-fullstack.cjs \
  --output output/playwright/catalog-acceptance-verified
```

最终记录为 `output/playwright/catalog-acceptance-verified/ledger.json`：**Pass 6 / Fail 0 / Skip 0 / Not Run 0**，此计数只涵盖入口要求的六个阶段。

| 阶段 | 结果 | 实际验收 | 耗时 |
| --- | --- | --- | --- |
| `app-size` | Pass | 820 个 PHP 文件；41 个既有超 600 行文件无增长 | 0.052 秒 |
| `build` | Pass | 真实后台候选构建成功 | 12.695 秒 |
| `frontend` | Pass | 169 项通过，0 失败/跳过/取消 | 66.260 秒 |
| `mysql` | Pass | 12 个必选类，185 项、20,749 条断言，0 错误/失败/跳过 | 224.953 秒 |
| `browser-guard` | Pass | 1 项监听器故障拦截与精确预期校验通过 | 1.699 秒 |
| `catalog-browser` | Pass | 真实登录、PHP、隔离 MySQL 的完整浏览器流程通过 | 76.208 秒 |

MySQL 使用隔离 Docker MySQL 5.7 与 PHP 8.4.21，启用 warning、deprecation、PHPUnit deprecation、skipped、risky 的失败门禁，并逐类确认必选类确实执行。最终浏览器 `browser/result.json` 为 `Pass`，`browser/database-cleanup.json` 确认测试库已删除。

公开列表有界专项还实测 1 / 20 / 1,000 个候选时均为 8 条 SELECT，SQL 总时间分别为 8.24 / 8.15 / 10.63 毫秒，整次请求分别为 21.23 / 20.60 / 23.25 毫秒；检查未写业务数据、未读取客户/折扣/实例表。这是本次隔离样本的测量结果，不替代真实部署的容量验收。

浏览器验收真实编译后的后台，执行真实管理员登录、实际 DOM 表单输入/失焦/保存，连接真实 PHP 和隔离 Docker MySQL 5.7；不注入登录 Token、不替换业务接口、不写业务库。游客使用独立、禁用 JavaScript 的浏览器上下文。流程覆盖分组发布与读回、商品覆盖、清空后继承、逐层关闭/恢复、隐藏后的 HTML/Markdown 拒绝、JSON-LD/元数据与价格同步。特意使用 `12.34`、`23.45` 验证非整数金额，保存补充文案前后核对整行价格数据不变。

后台与游客监听器检查未捕获异常、控制台错误、HTTP/业务失败、外网请求及长任务；有意请求的 404 只允许精确路径与状态，浏览器对应的同 URL 404 控制台镜像单独记账。测试结束确认隔离库清理。

PHP 专项还覆盖游客身份与请求参数隔离、数量阶梯/免费/试用/百分比与资源倍率、缺价及负数合计边界、转义、分页/站点域名边界、查询有界且不写业务数据、旧调用兼容、发布失败事务回滚、原库升级保留数据与幂等重跑。

本轮未运行：全项目 PHP 套件、真实外部供应商交付、生产业务库升级、前端正式发布。隔离验收通过不计作已完成这些发布或业务操作。

## 2026-12-08 本地环境升级记录

在用户授权升级后，已将当前 `idc` / `shd_` 业务库升级到 `catalog-publication-20261208`，沿用 MySQL 5.7.43 和原库连接。执行前暂停本项目队列及连接同库的旧项目队列，持有定时任务启动锁并进入维护模式。

原生备份为 53,398,859 字节，SQL 的 SHA256 与备份清单一致；备份目录权限为 `0700`、文件为 `0600`。升级脚本核对了 20 张保护表，另行核对客户、实例、订单、账单、流水、余额、价格及队列记录条数和金额汇总，均保持一致。新增发布表为空，已有商品未自动公开；再次执行返回 `already_current`。

后台已从当前源码重新构建，并通过现有发布脚本原子发布到 `public/admin/`；清单与 HTTP 校验通过，包含 475 个构建资源和 54 个引用静态文件。回滚快照保存在 `storage/backups/admin-releases/catalog-20261208/`，数据库备份清单为 `storage/app/private/database-upgrades/database-refactor-20261208105007-6558ce010586/manifest.json`，均未纳入 Git。

公开目录、Markdown 索引、sitemap、robots 和后台入口均返回 HTTP 200，未公开商品返回 404。本项目原有 6 个队列 worker 和同库旧项目 worker 已恢复，定时任务启动锁已释放，维护模式关闭。操作账本位于 `output/catalog-upgrade-20261208/result.json`；本次仅部署当前本地环境，未推送远端。

## 批量公开介绍增量验收

批量选项复用现有请求验证、事务和发布设置服务，不新增数据库结构。商品与分组发布模式、混合业务修改及操作日志同事务保存；任何目标无效、权限不足或后续写入失败时整批不保存。只修改发布模式时保留商品业务行及版本，重复操作不改发布时间或重复写日志。

本次前端全量 **170 项通过**；MySQL 5.7 相关回归 **262 项、24,307 条断言通过**。对最终批量源码另行复验 **77 项、3,558 条断言通过**，包含普通与编译路由权限、缺表、上游限制、联动开启、仅关闭所选商品、失败回滚和固定旧时间戳下的幂等断言。

首轮真实浏览器在批量开启后的未选继承商品中发现说明字段为 `NULL` 会触发详情 500。已在公开查询结果中将可空说明转为空字符串，不写回数据库；增加 `NULL` 和空串在 HTML、Markdown、分组描述继承及无描述回退中的覆盖。受影响页面与批量专项最终 **39 项、1,490 条断言通过**。这些复验与前面的回归存在重叠，不相加作为独立用例总数。

修复后的真实浏览器再次通过：实际 DOM 勾选与保存，核对同组未选继承商品公开、明确关闭商品仍为 404、未选分组不变、批量关闭保留分组和其他商品公开，以及业务行、价格、SEO 和补充文案不变。管理员和游客监听器均零异常，隔离库已删除。首轮失败账本保留在 `output/playwright/catalog-batch-acceptance-20261208/ledger.json`，最终复验汇总为同目录的 `verification.json`，成功浏览器证据为 `output/playwright/catalog-batch-browser-final-20261208/result.json`。

已将通过浏览器验收的同一份后台候选原子发布到当前本地站点，回滚快照为 `storage/backups/admin-releases/catalog-batch-20261208/`，发布资源与 HTTP 校验通过。此操作没有替管理员开启业务库中的商品或分组，也没有推送远端。
