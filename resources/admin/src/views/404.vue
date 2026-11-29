<template>
<div class="cont">
  <div class="tips">
    <img src="img/404.8225c75c.png" alt="404">
    <h4>{{ $lang.page_missing }}</h4>
    <el-button size="small" @click="goBack">{{ $lang.return_previous_page }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 75b4 in js/notFound~f71cff67.614e9a44.js:1:155
export default function (t, n, e) {
  "use strict";

  e.r(n);
  var s = __adminRender0,
    a = __adminStaticRenderFns0,
    c = {
      data: function () {
        return {
          prePath: ""
        };
      },
      methods: {
        goBack: function () {
          this.$router.go(-1);
        }
      },
      beforeRouteEnter: function (t, n, e) {
        e(function (t) {
          t.prePath = n.path;
        });
      }
    },
    o = c,
    i = (e("430d"), e("2877")),
    r = Object(i["a"])(o, s, a, !1, null, "9cbea866", null);
  n["default"] = r.exports;
}
</script>

<style scoped data-scope="data-v-9cbea866">
.cont {
  width: 100%;
  height: 100%;
}
.cont,.tips {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.content img {
  height: 261px;
  width: 314px;
}
.content p {
  margin-top: 30px;
  font-size: 20px;
}
</style>
