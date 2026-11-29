<template>
<div>
  <div v-html="$safeHtml(phpMsg)"></div>
</div>
</template>

<script>
// Baseline module 3b7d in js/PhpMessage~f71cff67.d97bbf54.js:1:91
export default function (t, n, e) {
  "use strict";

  e.r(n);
  var r = __adminRender0,
    u = __adminStaticRenderFns0,
    c = (e("96cf"), e("1da1")),
    o = e("51bf"),
    a = {
      metaInfo: {
        title: window.zjmf_cw_lang.php_info
      },
      data: function () {
        return {
          phpMsg: ""
        };
      },
      methods: {
        getList: function () {
          var t = this;
          return Object(c["a"])(regeneratorRuntime.mark(function n() {
            var e;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(o["j"])();
                case 2:
                  if (e = n.sent, 200 === e.status) {
                    n.next = 5;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 5:
                  t.phpMsg = e.data;
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      mounted: function () {
        this.getList();
      }
    },
    i = a,
    s = (e("7153"), e("2877")),
    f = Object(s["a"])(i, r, u, !1, null, null, null);
  n["default"] = f.exports;
}
</script>
