<template>
<div class="cont">
  <div class="tips">
    <img src="img/500.bb982cc3.png" alt="500">
    <h4>内部服务器错误</h4>
    <el-button size="small" @click="goBack">返回上一页</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 7af1 in js/serverError~f71cff67.5a303edc.js:1:92
export default function (t, n, e) {
  "use strict";

  e.r(n);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = {
      data: function () {
        return {
          prePath: ""
        };
      },
      methods: {
        goBack: function () {
          this.$router.push(this.prePath);
        }
      },
      beforeRouteEnter: function (t, n, e) {
        e(function (t) {
          t.prePath = n.path;
        });
      }
    },
    c = s,
    i = (e("b03e"), e("2877")),
    o = Object(i["a"])(c, a, r, !1, null, "e60eb4a6", null);
  n["default"] = o.exports;
}
</script>

<style scoped data-scope="data-v-e60eb4a6">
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
