@extends($themeLayout ?? 'theme::layouts.fragment')
@section('content')
<!DOCTYPE html>
<html lang="en">
@include('cartTheme::partials.v10.head', ['v10Module' => 'mf_dcim'])

<body>
  <div class="template" v-cloak>
    <!-- 自己的东西 -->
    <div class="main-card mf-dcim" v-loading="loadingPrice && isInit" :class="{'no-login': !isLogin}">
      <div class="con">
        <p class="com-tit">@{{lang.basic_config}}</p>
        <el-form :model="params" :rules="rules" ref="orderForm" label-position="left" label-width="100px"
          hide-required-asterisk>
@include('cartTheme::partials.v10.dcim-hardware')
@include('cartTheme::partials.v10.dcim-network')
@include('cartTheme::partials.v10.dcim-system')
        </el-form>
@include('cartTheme::partials.v10.custom-fields', ['leftAlignedFields' => true])
      </div>

    </div>
@include('cartTheme::partials.v10.dcim-summary')
@include('cartTheme::partials.v10.cart-dialog')
  </div>
@include('cartTheme::partials.v10.scripts', ['v10Module' => 'mf_dcim'])
</body>
</html>
@endsection
