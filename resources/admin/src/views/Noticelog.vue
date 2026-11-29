<template>
<div class="custom-tabs fitwidth">
  <el-tabs v-model="activeName">
    <el-tab-pane :label="$lang.message_log" name="smslog">
      <smsLog v-if='"smslog" === activeName'></smsLog>
    </el-tab-pane>
    <el-tab-pane :label="$lang.mail_log" name="emaillog">
      <emailLog v-if='"emaillog" === activeName'></emailLog>
    </el-tab-pane>
    <el-tab-pane :label="$lang.intra_station_log" name="stationLetterlog">
      <stationLog v-if='"stationLetterlog" === activeName'></stationLog>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module b9e7 in js/CustomerNoticelog~31ecd969.f5cf6df3.js:1:18132
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = a("a951"),
    o = a("9965"),
    l = a("8b1d"),
    i = {
      components: {
        smsLog: s["default"],
        emailLog: o["default"],
        stationLog: l["default"]
      },
      data: function () {
        return {
          activeName: "smslog"
        };
      },
      created: function () {},
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    c = i,
    u = a("2877"),
    d = Object(u["a"])(c, r, n, !1, null, "081a5bdd", null);
  t["default"] = d.exports;
}
</script>
