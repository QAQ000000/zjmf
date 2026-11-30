# 统一 Vue 用户中心与购物车

技术方案、135 个模板映射与 API 契约见 [实施方案](../../docs/frontend-spa/README.md)。只有一个应用和一份路由表，根路径为 `/client/`，接口为同源 `/v1/client/`。

```sh
cd resources/client
npm ci
npm test
npm run build
npm run publish
```

`dist/` 不纳入 Git，`publish` 将哈希资源复制到 `public/client/`，最后原子替换入口；保留旧资源供已经打开的标签页使用。已有发布会备份到 `storage/backups/client-spa/`，可用 `npm run rollback` 恢复上一版。备份及构建依赖不纳入仓库，部署后保持 `storage/`、`bootstrap/cache/` 为 `www:www` 可写。Node 不参与生产请求。

`npm run dev` 的 API 代理指向本机 `127.0.0.1:8081`。仅在隔离测试 Laravel 环境上联调，不连接业务数据库执行测试写入。生产入口由 Laravel `/client/{path?}` 返回静态文件；Nginx 若自行设置 history fallback，只覆盖 `/client/*`，不要吞掉 `/v1/*`、支付回调、OAuth、下载或 noVNC。

JWT 仅存当前标签页 sessionStorage 和内存，通过 Bearer 头发送；Cookie 保留游客购物车与验证码兼容上下文。子账号导航按 bootstrap permissions 隐藏，服务端仍执行完整权限与所有权校验。富文本仅由 RichText 白名单组件渲染，支付插件文档放在没有 allow-same-origin 的 sandbox iframe 内，禁止将它插入主应用 DOM。

浅色 Token 集中于 `src/styles/tokens.css`。业务组件使用语义变量，不添加暗色值或直接操作旧主题 DOM。现有 QRuser / qrccart 图片仍从原目录读取，不依赖已删除主题。
