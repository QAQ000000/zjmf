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
    r = __adminStaticRenderFns0;
  a("4160"), a("159b");
  var s = __adminRender1,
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
        getSmListInfo: async function () {
          try {
            const {data} = await Object(S["a"])("automatic");
            this.plugInList = {
              isQQopen: false,
              isWXopen: false
            };
            if (data.data) data.data.forEach(plugin => {
              if (plugin.title === "Qq") this.plugInList.isQQopen = true;
              if (plugin.title === "Wx") this.plugInList.isWXopen = true;
            });
          } catch {}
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
