<template>
<div class="generalset">
  <h2 v-if='"finance" !== $route.name'>&#32;{{ title }}&#32;<el-popover v-if='"class" === $route.name' placement="top-start" title="" width="200" trigger="hover"><span>{{ $lang.general_settings_tips }}</span><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></h2>
  <router-view></router-view>
</div>
</template>

<script>
// Baseline module ba24 in js/generalSettings~1afc0759.e5dab2b1.js:1:160
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var s = __adminRender0,
    a = __adminStaticRenderFns0,
    i = (n("b0c0"), {
      metaInfo: function () {
        return {
          title: this.title
        };
      },
      data: function () {
        return {
          isXscreen: window.document.body.clientWidth > 768,
          activeIndex: "common",
          route: {
            common: "/general-settings/general",
            local: "/general-settings/local",
            recharge: "/general-settings/recharge",
            login: "/general-settings/login-setting",
            finance: "/general-settings/finance",
            class: "/general-settings/class",
            api: "/general-settings/source-api",
            captcha: "/general-settings/captcha"
          }
        };
      },
      methods: {
        handleClick: function (e) {
          this.activeIndex = e.name, sessionStorage.setItem("navIndex", e.name), this.$router.push({
            path: this.route[e.name]
          });
        }
      },
      created: function () {
        this.activeIndex = sessionStorage.getItem("navIndex") ? sessionStorage.getItem("navIndex") : "common";
      },
      computed: {
        title: function () {
          return "general" === this.$route.name ? this.$lang.general_settings : "local" === this.$route.name ? this.$lang.localization : "recharge" === this.$route.name ? this.$lang.recharge : "login" === this.$route.name ? this.$lang.register_and_login : "finance" === this.$route.name ? this.$lang.finance : "sourceApi" === this.$route.name ? "API" : "class" === this.$route.name ? this.$lang.product_classification : "captcha" === this.$route.name ? this.$lang.verification_code_setting : "OrderGoods" === this.$route.name ? this.$lang.order_goods : this.$lang.general_settings;
        }
      }
    }),
    r = i,
    o = (n("650d"), n("2877")),
    c = Object(o["a"])(r, s, a, !1, null, "5b9c07d0", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-5b9c07d0">
.generalset .el-menu {
  margin-bottom: 20px;
}
::v-deep .el-form--label-top .el-form-item__label {
  line-height: 20px !important;
}
</style>
