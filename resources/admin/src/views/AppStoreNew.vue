<template>
<div class="app-store">
  <iframe v-if="show" :src="src"></iframe>
</div>
</template>

<script>
// Baseline module ca5f in js/appStore~f71cff67.af6d5ce8.js:1:936
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    u = (r("96cf"), r("1da1")),
    c = r("0b91"),
    o = {
      data: function () {
        return {
          show: !1,
          src: ""
        };
      },
      created: function () {
        var t = this;
        return Object(u["a"])(regeneratorRuntime.mark(function e() {
          var r, n, a;
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                return r = new Date().getTime(), e.next = 3, Object(c["e"])();
              case 3:
                n = e.sent, a = n.data, 200 == a.status ? (t.src = "https://market.idcsmart.com/shop/#/home-page?time=" + r + "&market_url=" + encodeURIComponent(a.market_url), t.show = !0) : t.$message.error(a.msg);
              case 6:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      }
    },
    s = o,
    i = (r("165a"), r("2877")),
    f = Object(i["a"])(s, n, a, !1, null, "7b93895b", null);
  e["default"] = f.exports;
}
</script>

<style scoped data-scope="data-v-7b93895b">
iframe {
  border: 0;
  width: 100vw;
  min-height: 100vh;
}
</style>
