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
    c = r("0b91"),
    o = {
      data: function () {
        return {
          show: !1,
          src: ""
        };
      },
      created: async function () {
        const time = new Date().getTime();
        const {data} = await Object(c["d"])();
        if (200 == data.status) {
          this.src = "https://www.doopcloud.com/#/home-page?time=" + time + "&market_url=" + encodeURIComponent(data.resource_url);
          this.show = true;
        } else {
          this.$message.error(data.msg);
        }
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
