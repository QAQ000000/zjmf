<head>@if(empty($themeLayout))@include('theme::includes.csrf')@endif
  <meta charset="UTF-8">
  <meta name="viewport"
    content="width=device-width, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0, user-scalable=no">
  <title></title>
  <link rel="stylesheet" href="@themeAsset('v10/resource/element.css')">
  <link rel="stylesheet" href="@themeAsset('v10/css/'.$v10Module.'.css')">
  @if($v10Module !== 'common_product')
    @include('cartTheme::partials.v10.compact-summary')
  @endif
  <script src="@themeAsset('v10/lang/'.($LanguageCheck['display_flag'] ?? '').'.js')"></script>

</head>
