<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/topbar.css', '../')" />
@if(($CustomDepot['cartround'] ?? null) == '1')
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/round.qr.css', '../')" />
@endif
<!-- 字体引用已优化：移除重复的字体引用，继承用户中心侧边栏的字体设置 -->
@unless($usesQruserShell ?? false)
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/toastr.min.css', '../')" />
@endunless
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/css/custom.css', '../')" />
@if(($CustomDepot['GG'] ?? null))
<link rel="stylesheet" type="text/css" href="@themeAsset('assets/jconfirm/jquery-confirm.min.css', '../')" />
<script type="text/javascript" src="@themeAsset('assets/jconfirm/jquery-confirm.min.js', '../')"></script>
@endif
