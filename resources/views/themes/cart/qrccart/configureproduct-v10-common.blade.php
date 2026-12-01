@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<!DOCTYPE html>
<html lang="en">
@include('cartTheme::partials.v10.head', ['v10Module' => 'common_product'])

<body>
  <div class="template" v-cloak>
    <!-- 自己的东西 -->
    <div class="main-card common-config">
      <!-- <div class="pro-tit">@{{basicInfo.name}}</div> -->
      <div class="common-box">
@include('cartTheme::partials.v10.common-options')
@include('cartTheme::partials.v10.common-summary')
      </div>
    </div>

  </div>
@include('cartTheme::partials.v10.scripts', ['v10Module' => 'common_product'])
</body>
</html>
@endsection
