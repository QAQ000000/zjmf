# VNC 页面迁移兼容排查（2026-11-27）

用户报告 `GET /dcim/novnc` 抛出 `View [..vendor.dcim.novnc.html] not found`。对照旧版 `/www/wwwroot/zjmf`，问题来自页面渲染入口和静态依赖迁移不完整。

## 确认的问题与修复

| 入口 | 迁移中的问题 | 修复 |
| --- | --- | --- |
| `/dcim/novnc` | ThinkPHP 风格 `view("./vendor/dcim/novnc.html")->assign()` 调用了 Laravel 的视图 helper，名称被当作 Laravel 逻辑视图 | 使用已有 Think View 渲染器及资源目录中的绝对模板路径 |
| `/admin/dcim/novnc` | 相对文件 `./vendor/dcim/novnc.html` 不存在，页面返回空内容 | 使用同一独立模板 |
| `/admin/upper/dcim_client/vnc` | 相对文件 `./themes/default/home/dcim/novnc.html` 不存在，页面返回空内容 | 使用同一独立模板 |

三处均渲染 `resources/views/home/dcim/novnc.html`，并显式设置 `autoinclude=false`，避免控制台嵌入客户区主题布局。不改动全局 `view()` helper。

旧版使用 `urlencode(base64_encode($websocketUrl))` 生成页面查询参数。HTTP 查询解析已经进行一次 URL 解码，控制器再次 `urldecode()` 会把 Base64 中的 `+` 变为空格，使最终 WebSocket 地址损坏。移除三处重复解码，保留 Base64 解码。例如合成地址 `wss://console.example.invalid/websockify?token=~` 的 Base64 结尾为 `bj1+`，可稳定复现该问题。

模板中 URL、VNC 密码、消息原先直接拼进单引号 JavaScript 字符串。改用带 `JSON_HEX_TAG/AMP/APOS/QUOT` 的 JSON 编码，保留引号、反斜线和特殊字符，防止脚本语法被参数破坏。删除一处注释中的实际 PHP `$port` 输出，避免读取未定义变量。

另外确认前台 DCIM 初始化直接读取 `$is_certifi[$action]`：实名认证限制配置非空但没有 `novncPage` 键时，会在 PHP 8.4 中报错。缺失键按未配置处理；配置值为 1 时仍执行实名认证检查。

## 浏览器资源

迁移仓库缺少整个 `public/vendor/noVNC/`。从旧版原样恢复页面实际依赖及 `core/rfb.js` 的递归模块依赖，共 **44 个文件、2,457,402 字节**，包含 noVNC core、pako、Promise、jQuery、Bootstrap、旧浏览器模块加载器及对应许可文件。逐文件 SHA-256 与旧版一致。

组合搜索 `novnc.html`、`vendor/dcim`、`view()/fetch()` 与 URL 生产者，确认本次三个入口共享上述问题。没有修改生成视图缓存或第三方 JS 源码。

## 验证

新增 `tests/Feature/VncPageCompatibilityTest.php` 和执行渲染后页面脚本的 Node fixture。测试使用 SQLite 内存库及 array 缓存、会话、邮件；页面渲染用例保留真实路由、中间件和 action，跳过与页面无关的上游控制初始化，另行测试实名认证配置读取。

- 修复前的三入口基线：前台抛出附件同款视图异常，两个后台页面返回空字符串。
- 隔离加载修复前的前台控制器，真实构造器回归复现 `Undefined array key "novncPage"`；修复后 VNC 专项 **14 项通过、210 个断言**。
- 检查普通 URL/密码、Base64 中的 `+`、引号及 `</script>` 参数、独立页面布局、后台登录限制、静态模块依赖完整性，以及实际 `open_basedir=项目根:/tmp` 下的模板渲染。
- 真实 nginx/PHP-FPM 与 Chrome 加载恢复后的 noVNC 模块，浏览器拦截合成 WebSocket，完成 RFB 3.8 握手，页面显示 `Connected to Synthetic VNC` 并生成一个画布。无脚本异常或资源加载失败；唯一浏览器警告为 Canvas 性能提示。
- 未向真实上游发送 VNC 控制请求或连接真实机器；浏览器验证覆盖页面、资源和协议启动流程。
- 完整测试套件 **963 项通过、12075 个断言**，耗时 148.63 秒。`storage/`、`bootstrap/cache/` 保持 `www:www 775`。

Laravel 命令使用 `www` 用户和 `/www/server/php/84/bin/php`。`route:list --except-vendor` 加载成功，共 1686 条路由；命令仍输出 API 文档生成器已有的可选参数顺序弃用提示。模板保留 CRLF，业务源码、模板、测试及文档的差异检查通过。原样恢复的第三方文件有 11 处旧有空白格式提示，以逐文件哈希核对原样性，未调整第三方格式。

## 后续：恢复剪切板和粘贴密码

连接恢复后用户确认工具栏缺少两个按钮。旧版实际模板 `public/vendor/dcim/novnc.html` 常驻显示“剪切板”，有主机密码时显示“粘贴密码”；迁移的资源模板把二者注释掉，粘贴密码处理器还误读旧的 `pass` 查询参数。

恢复剪切板，并按解密后的 `host_token` 是否非空显示粘贴密码。点击时使用控制器已有的主机密码数据，经过 JSON HEX 编码后交给现有逐字符 `sendKey()`，不会拿 VNC 握手密码替代主机登录密码。剪切板输入框取消或确认空字符串时直接退出。

沿实际入口还确认：DCIM 通用控制台和 DCIM 云 URL 已有主机密码令牌，但直接租用 DCIM 的接口只返回连接地址/连接密码，前后台又自行拼装页面 URL，因而缺少令牌。这是旧版同样存在的遗漏。本次在成功的直接接口响应中补上当前主机的 `host_token`，并让前后台以 `encodeURIComponent` 传给页面；继续使用已有接口鉴权和服务中已加载的主机密码。

上游资源管理控制台没有本地主机密码数据，保持仅显示剪切板；缺少主机密码的页面不显示无效的粘贴密码按钮。

验证：新增按钮用例在修复前 6 项全部失败，直接接口用例有 2 项因缺令牌失败，前后台启动脚本有 2 项因丢失令牌失败。修复后页面专项 20 项/283 断言、直接接口 7 项/66 断言、启动脚本 4 项/16 断言全部通过。覆盖解密后的主机密码、特殊字符、原 VNC 参数、旧响应兼容、空输入，以及伪造 POST `uid` 不能取得其他用户的控制台/密码令牌。

另使用真实浏览器和恢复的 noVNC 资源连接合成 RFB 服务，实际点击两个按钮，核对服务收到的按键文本与合成主机密码一致，取消/空输入不产生按键；页面无脚本异常。没有连接真实上游或操作真实机器。

本轮完整测试套件 **980 项通过、12230 个断言**，耗时 150.64 秒。PHP/Node 语法、1686 条路由加载和暂存差异检查通过，`storage/`、`bootstrap/cache/` 保持 `www:www 775`。
