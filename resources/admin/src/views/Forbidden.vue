<template>
<div class="box tac">
  <div>
    <img src="img/no-permissions.1fb938fd.png" alt="404">
    <h4>抱歉，您没有权限进行访问</h4>
    <div class="mb-20">请求的操作: <span class="opt_name">{{ optName }}</span></div>
    <el-button size="small" @click="goBack">返回上一页</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 1227 in js/Forbidden~f71cff67.7d0f8c75.js:1:88
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var o = __adminRender0,
    s = __adminStaticRenderFns0,
    i = (a("b0c0"), {
      metaInfo: {
        title: window.zjmf_cw_lang.no_auth
      },
      data: function () {
        return {
          id: 0,
          optName: this.$route.params.name || localStorage.getItem("noPowerName"),
          method: this.$route.params.method,
          prePath: ""
        };
      },
      methods: {
        goBack: function () {
          "delete" !== this.method ? "/customer-view/product-list" === this.prePath ? this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: this.id
            }
          }) : this.$router.go(-1) : this.$router.push(this.prePath);
        }
      },
      beforeRouteEnter: function (t, e, a) {
        a(function (t) {
          t.prePath = e.path, t.id = e.query.id;
        });
      }
    }),
    n = i,
    r = (a("aad7"), a("2877")),
    c = Object(r["a"])(n, o, s, !1, null, "2e694802", null);
  e["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-2e694802">
.box {
  height: 100vh;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: space-evenly;
  -ms-flex-pack: space-evenly;
  justify-content: space-evenly;
}
.box .el-icon-warning {
  color: red;
  font-size: 70px;
}
.box .opt_name {
  font-weight: 600;
}
</style>
