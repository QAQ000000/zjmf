# 冻结的迁移回归夹具

这些 TPL 文件来自原生多主题迁移前的 QRuser/qrccart，用于测试旧 HTML、脚本、表单和 XSS 边界；它们不是可安装主题，不应复制回 public 或作为生产发布资源。

生产真相源为 `resources/views/themes/`。`Tests\Support\LegacyTheme` 仅在测试中把这些夹具交给保留的兼容引擎，真实请求不读取本目录。对等测试渲染的是仓库中实际交付的 Blade，不会重新生成临时 Blade 来替代交付视图。
