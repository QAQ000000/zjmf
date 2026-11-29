<template>
<div class="sms">
  <h5 class="mt-0">&#32;{{ $lang.sms_emial_hine }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/672.html" target="blank">&#32;{{ $lang.help_document }}</el-link></h5>
  <el-row type="flex" justify="end">
    <el-button style="position: absolute; right: 0; top: 14px; z-index: 999" type="primary" size="small" @click="jumpUrl">&#32;{{ "sms" === $route.name ? $lang.moreInterface4 : $lang.moreInterface5 }}</el-button>
  </el-row>
  <el-menu :default-active="$route.path" mode="horizontal" router="">
    <el-menu-item index="/sms-template/sms">{{ $lang.sms_set }}</el-menu-item>
    <el-menu-item index="/sms-template/email">{{ $lang.emial_set }}</el-menu-item>
  </el-menu>
  <router-view></router-view>
</div>
</template>

<script>
// Baseline module b459 in js/SmsTemplate~50ce0b08.6f613ef7.js:1:90
export default function (t, e, s) {
  "use strict";

  s.r(e);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (s("b0c0"), {
      metaInfo: {
        title: window.zjmf_cw_lang.interface_settings
      },
      methods: {
        jumpUrl: function () {
          "sms" === this.$route.name ? window.open("https://market.idcsmart.com/shop/#/app-store?type=sms") : window.open("https://market.idcsmart.com/shop/#/app-store?type=mail");
        }
      }
    }),
    m = i,
    r = (s("b7ba"), s("2877")),
    l = Object(r["a"])(m, a, n, !1, null, "6e4af7b9", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-6e4af7b9">
::v-deep .el-form-item__label {
  line-height: 20px;
}
.el-menu {
  margin-bottom: 20px;
}
</style>
