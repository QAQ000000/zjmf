<template>
<div class="resource-pool">
  <iframe v-if="show" :src="src"></iframe>
</div>
</template>

<script>
// Baseline module c369 in js/resourcePoolShop~f71cff67.161d2dc1.js:1:967
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var n = __adminRender0,
    u = __adminStaticRenderFns0,
    a = (r("96cf"), r("1da1")),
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
        return Object(a["a"])(regeneratorRuntime.mark(function e() {
          var r, n, u;
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                return r = new Date().getTime(), e.next = 3, Object(c["d"])();
              case 3:
                n = e.sent, u = n.data, 200 == u.status ? (t.src = "https://www.doopcloud.com/#/home-page?time=" + r + "&market_url=" + encodeURIComponent(u.resource_url), t.show = !0) : t.$message.error(u.msg);
              case 6:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      }
    },
    s = o,
    i = (r("29d5"), r("2877")),
    p = Object(i["a"])(s, n, u, !1, null, "3cad4e2e", null);
  e["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-3cad4e2e">
iframe {
  border: 0;
  width: 100vw;
  min-height: 100vh;
}
</style>
