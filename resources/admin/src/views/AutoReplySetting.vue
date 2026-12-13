<template>
<div>
  <h2>自动回复设置</h2>
  <br>
  <el-tabs v-model="activeName">
    <el-tab-pane label="接受设置" name="first">
      <accept-the-set v-if='"first" === activeName' :plugInList="plugInList"></accept-the-set>
    </el-tab-pane>
    <el-tab-pane label="通知设置" name="second">
      <notice-setting v-if='"second" === activeName' :plugInList="plugInList"></notice-setting>
    </el-tab-pane>
    <el-tab-pane label="接口设置" name="third">
      <plug-in-management v-if='"third" === activeName'></plug-in-management>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<!-- @include ./AutoReplySetting/bot-management.html -->
</legacy-template>

<legacy-template index="2">
<!-- @include ./AutoReplySetting/renewal-notices.html -->
</legacy-template>

<legacy-template index="3">
<!-- @include ./AutoReplySetting/event-notices.html -->
</legacy-template>

<script>
// Baseline module d11d in js/ResourceRool~31ecd969.2b01a3b4.js:1:47303
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("4160"), a("159b"), a("96cf"), a("1da1")),
    s = __adminRender1,
    i = __adminStaticRenderFns1,
    l = (a("b0c0"), a("5530")),
    c = a("26476"),
    u = {
      // @include ./AutoReplySetting/bot-management.js
    // @include ./AutoReplySetting/renewal-notices.js
    // @include ./AutoReplySetting/event-notices.js
    S = a("ba28"),
    D = {
      components: {
        plugInManagement: m,
        noticeSetting: w,
        acceptTheSet: q
      },
      data: function () {
        return {
          activeName: "first",
          plugInList: {
            isQQopen: !1,
            isWXopen: !1
          }
        };
      },
      created: function () {
        this.getSmListInfo();
      },
      mounted: function () {},
      methods: {
        getSmListInfo: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, Object(S["a"])("automatic");
                case 3:
                  a = t.sent, n = a.data, e.plugInList = {
                    isQQopen: !1,
                    isWXopen: !1
                  }, n.data && n.data.forEach(function (t) {
                    "Qq" === t.title && (e.plugInList.isQQopen = !0), "Wx" === t.title && (e.plugInList.isWXopen = !0);
                  }), t.next = 11;
                  break;
                case 9:
                  t.prev = 9, t.t0 = t["catch"](0);
                case 11:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 9]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    R = D,
    j = Object(f["a"])(R, n, r, !1, null, "43f6087c", null);
  t["default"] = j.exports;
}
</script>
