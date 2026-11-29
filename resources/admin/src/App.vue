<template>
<div id="app" @mousemove="mouseMove">
  <router-view v-if="isRouterAlive"></router-view>
</div>
</template>

<script>
// Baseline module 3dfd in js/app~d0ae3f07.ff058131.js:1:214
export default function (module, exports, requireModule) {
  "use strict";

  var e = __adminRender0,
    c = __adminStaticRenderFns0,
    h = (requireModule("d81d"), requireModule("96cf"), requireModule("1da1")),
    n = requireModule("7ded"),
    o = (requireModule("4aaa"), {
      metaInfo: function () {
        return {
          title: "",
          titleTemplate: "%s - " + (this.common ? this.common.company_name : "财务系统"),
          htmlAttrs: {
            lang: "zh-CN",
            amp: !0
          }
        };
      },
      name: "app",
      provide: function () {
        return {
          reload: this.reload
        };
      },
      computed: {
        tempCommon: function () {
          return this.$store.state.common;
        }
      },
      watch: {
        tempCommon: function (a) {
          this.common = a;
        }
      },
      data: function () {
        return {
          isRouterAlive: !0,
          lastOptTime: null,
          common: null
        };
      },
      methods: {
        reload: function () {
          this.isRouterAlive = !1, this.$nextTick(function () {
            this.isRouterAlive = !0;
          });
        },
        mouseMove: function () {
          this.lastOptTime = new Date().getTime();
        },
        logout: function () {
          var a = this;
          return Object(h["a"])(regeneratorRuntime.mark(function l() {
            var t, e;
            return regeneratorRuntime.wrap(function (l) {
              while (1) switch (l.prev = l.next) {
                case 0:
                  return localStorage.removeItem("menuList"), localStorage.removeItem("userInfo"), l.next = 4, Object(n["h"])();
                case 4:
                  t = l.sent, e = t.data, 200 === e.status && a.$router.push("/login");
                case 7:
                case "end":
                  return l.stop();
              }
            }, l);
          }))();
        }
      },
      created: function () {
        var a = this;
        return Object(h["a"])(regeneratorRuntime.mark(function l() {
          var t, e, c, h, o, i;
          return regeneratorRuntime.wrap(function (l) {
            while (1) switch (l.prev = l.next) {
              case 0:
                return setTimeout(function () {
                  var l = localStorage.getItem("common");
                  "undefined" !== l && (a.common = JSON.parse(l));
                }, 1e3), a.isRouterAlive = !1, a.$valIsNull(localStorage.getItem("prePath")) || (a.$router.push(localStorage.getItem("prePath")), localStorage.removeItem("prePath")), l.next = 5, Object(n["c"])();
              case 5:
                if (e = l.sent, c = e.data, 200 == c.status ? (localStorage.setItem("zjmf_cw_lang_obj", JSON.stringify(c.data)), t = c.data) : a.$message.error(c.msg), !a.$valIsNull(localStorage.getItem("zjmf_lang_type"))) {
                  l.next = 26;
                  break;
                }
                if (localStorage.setItem("lang_first", !0), !a.$valIsNull(t)) {
                  l.next = 14;
                  break;
                }
                return a.$message.error("请至少引入一个语言包"), a.isRouterAlive = !0, l.abrupt("return");
              case 14:
                return h = !1, l.next = 17, Object(n["e"])();
              case 17:
                o = l.sent, i = o.data, t.map(function (a) {
                  a.display_flag == i.data.languageSystem && (localStorage.setItem("zjmf_lang_country_imgUrl", a.country_imgUrl), localStorage.setItem("zjmf_lang_type", a.display_flag), localStorage.setItem("zjmf_lang_file_name", a.file_name), h = !0);
                }), h || t.map(function (a) {
                  "US" == a.display_flag && (localStorage.setItem("zjmf_lang_country_imgUrl", a.country_imgUrl), localStorage.setItem("zjmf_lang_type", a.display_flag), localStorage.setItem("zjmf_lang_file_name", a.file_name), h = !0);
                }), h || t.map(function (a) {
                  "CN" == a.display_flag && (localStorage.setItem("zjmf_lang_country_imgUrl", a.country_imgUrl), localStorage.setItem("zjmf_lang_type", a.display_flag), localStorage.setItem("zjmf_lang_file_name", a.file_name), h = !0);
                }), h || t.map(function (a) {
                  "HK" == a.display_flag && (localStorage.setItem("zjmf_lang_country_imgUrl", a.country_imgUrl), localStorage.setItem("zjmf_lang_type", a.display_flag), localStorage.setItem("zjmf_lang_file_name", a.file_name), h = !0);
                }), location.reload(), l.next = 28;
                break;
              case 26:
                "false" == localStorage.getItem("lang_first") ? localStorage.removeItem("lang_first") : localStorage.setItem("lang_first", !1), a.isRouterAlive = !0;
              case 28:
              case "end":
                return l.stop();
            }
          }, l);
        }))();
      },
      mounted: function () {}
    }),
    i = o,
    s = (requireModule("034f"), requireModule("2877")),
    m = Object(s["a"])(i, e, c, !1, null, null, null);
  exports["a"] = m.exports;
}
</script>
