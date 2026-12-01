# 统一前台构建、发布与回退

用户中心与购物车共用一个静态 Vue 3 应用，入口为 `/client/`，同源 JSON 接口为 `/v1/client/*`。运行时只需要现有 PHP / MySQL / Redis / Queue Worker；Node 仅用于依赖安装、测试和构建。

## 构建与发布

从仓库根目录执行，使用 Node 22.12 或更新版本：

先完成本轮源码与测试的验证并创建源码提交，再构建和发布静态包。发布脚本会拒绝 `resources/client/` 内未提交或未追踪的源码变更，确保 `release.json` 的 `revision` 对应实际交付的源码；忽略的 `dist/`、`node_modules/` 及目录外的部署配置、静态产物不参与该检查。

```sh
npm --prefix resources/client ci
npm --prefix resources/client test
npm --prefix resources/client run build
npm --prefix resources/client run publish
```

依赖和精确版本记录在 `resources/client/package-lock.json`。构建目录 `resources/client/dist/` 不纳入 Git；交付的静态入口、哈希资源与 `.vite/manifest.json` 位于 `public/client/`，`release.json` 记录源码提交及每个文件的 SHA-256。前端不使用独立 API 域名或构建时密钥，JWT 不得写入环境变量、静态文件或 URL。

发布脚本先检查入口引用的资源，复制哈希资源，最后原子替换 `index.html`，保留旧哈希以兼容已打开的标签页。后续发布会先将原静态版本备份到 `storage/backups/client-spa/`。构建失败时不要手工清空正在使用的 `public/client/`。

首版静态包依赖已纳入仓库的 `public/themes/clientarea/QRuser/` 图片，不加载旧主题的 jQuery / Vue 2 页面脚本。部署时保留该资产目录，不需要恢复已移除的 default / area / province 主题。

## 路由和 Web Server

Laravel 注册 `/client/{path?}` 的 history fallback，缺失的 `/client/assets/*` 和文件后缀请求返回 404。`index.html` 使用 `no-cache`，API 返回私有不可缓存响应。Web Server 可以对哈希资源设置长缓存，但不能长期缓存入口。

使用现有 Laravel `try_files` 配置即可；如额外配置静态 history fallback，仅限 `/client/*`。不要覆盖 `/v1/*`、`/openapi/*`、旧 SSR、后台、支付/OAuth 回调、文件下载或 noVNC。

本轮新增独立入口，未将根级 `/clientarea`、`/cart` 等生产旧链接自动切流。旧路由的动作与中间件由回归测试逐条对照，不通过根级 catch-all 抢占现有入口。

## 验证

```sh
npm --prefix resources/client run test:browser
su -s /bin/bash www -c 'php artisan test'
php artisan route:list --except-vendor
```

浏览器测试使用 Chromium；首次安装可在前端目录执行 `npx playwright install chromium`。测试启动临时本机静态服务，使用隔离 API 夹具及实际主题图片，不操作业务数据库。真实 Laravel 控制器、权限、归属、下单及队列契约由 PHP Feature 测试覆盖，供应商外部操作使用替身。

`test:browser` 同时检查 320、390、768、992、1440px 下的仪表盘普通及长金额：字号至少16px，完整金额不截断、不越出所属列；窄侧栏为金额提供独立一行。

如果本机 CLI 开启 OPcache/JIT，需复制 CLI INI 到临时文件，在文件末尾设置 `opcache.enable_cli=0`、`opcache.jit=0` 和 `memory_limit=512M`，以 `PHPRC` 指向该文件再运行 www 测试，确保隔离子进程继承相同设置；不要修改线上 FPM 配置。子进程测试还需要 CLI 允许 `proc_open`。

运行后确认 `storage/`、`bootstrap/cache/`、`.phpunit.result.cache` 仍为 `www:www` 可写，源码与静态资源对 www 可读。最终验证计数和环境跳过项目见 [验收记录](verification.md)。

## 回退与供应商验收

```sh
npm --prefix resources/client run rollback
```

此命令恢复最近一次静态包备份，不回滚业务数据库，也不删除已发布的哈希资源。首次发布没有上一版 SPA 备份；原根级 SSR 入口继续可用。

在正式切流前，运维应在站点实际安装的支付、OAuth、实名、证书和主机模块上完成真实回调与供应商验收。仓库没有交付的 V10 包装 API、收费扩展或任意插件脚本不由通用假接口代替。具体能力与上游版本要求见 [就绪核对](readiness.md) 和 [模块边界](module-boundaries.md)。
