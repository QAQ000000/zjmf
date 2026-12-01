示例子主题继承 QRuser。可在用户中心主题配置中选择 child-theme-example。
原生 Blade 视图：resources/views/themes/clientarea/child-theme-example/。
本主题只覆盖 clientarea.blade.php 和 404.blade.php，其他页面、布局与局部片段按 config-parent-theme 链从 QRuser 加载。
public 目录只提供静态资源、theme.config 和 language/，不需要也不再发现 .tpl 文件。
custom.css 优先于父主题资源，language/ 中的同名翻译键可覆盖父主题翻译。
新增局部片段使用 @include('theme::includes.name')，布局使用 @extends($themeLayout ?? 'theme::layouts.fragment')。
