@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<!DOCTYPE html>
<html lang="en">
@include('cartTheme::partials.v10.head', ['v10Module' => 'mf_cloud'])

<body>
  <div class="template" v-cloak>
    <!-- 自己的东西 -->
    <div class="main-card mf-cloud" v-loading="loadingPrice && isInit">
      <el-tabs v-model="activeName" @tab-click="handleClick" class="top-tab">
@include('cartTheme::partials.v10.cloud-fast')
@include('cartTheme::partials.v10.cloud-custom')
      </el-tabs>
    </div>
@include('cartTheme::partials.v10.cloud-summary')
@include('cartTheme::partials.v10.cart-dialog')
  </div>

@include('cartTheme::partials.v10.scripts', ['v10Module' => 'mf_cloud'])
</body>
</html>
@endsection
