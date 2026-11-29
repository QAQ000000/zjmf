<template>
<div>
  <h2>功能模块</h2>
  <br>
  <el-tabs @tab-click="changeActive" v-model="activeName">
    <el-tab-pane label="系统默认" name="system">
      <el-row>
        <el-input class="mr-10 ml-10" style="width: 150px" size="small" v-model="pageInfo.keywords"></el-input>
        <el-button type="primary" size="small" @click="changeActive">{{ $lang.search }}</el-button>
      </el-row>
      <br>
      <el-table style="width: 100%" :data="systemTableData">
        <el-table-column prop="id" label="ID"></el-table-column>
        <el-table-column prop="title" label="功能模块"></el-table-column>
        <el-table-column prop="kerword_name" label="唤起关键字"></el-table-column>
        <el-table-column prop="match_count" label="命中次数"></el-table-column>
      </el-table>
    </el-tab-pane>
    <el-tab-pane label="自定义" name="custom">
      <el-row>
        <el-button type="primary" size="small" @click='$router.push("add_functional_module")'>创建功能</el-button>
        <el-input class="mr-10 ml-10" style="width: 150px" size="small" v-model="pageInfo.keywords"></el-input>
        <el-button type="primary" size="small" @click="changeActive">{{ $lang.search }}</el-button>
      </el-row>
      <br>
      <el-table style="width: 100%" :data="customTableData">
        <el-table-column prop="id" label="ID"></el-table-column>
        <el-table-column prop="title" label="功能模块"></el-table-column>
        <el-table-column prop="kerword_name" label="唤起关键字"></el-table-column>
        <el-table-column prop="match_count" label="命中次数"></el-table-column>
      </el-table>
    </el-tab-pane>
  </el-tabs>
  <br>
  <el-pagination :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="changeActive" @current-change="changeActive"></el-pagination>
</div>
</template>

<script>
// Baseline module f3fd in js/ResourceRool~31ecd969.2b01a3b4.js:1:87088
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = a("5530"),
    s = (a("96cf"), a("1da1")),
    i = a("26476"),
    l = {
      data: function () {
        return {
          activeName: "system",
          systemTableData: [],
          customTableData: [],
          pageInfo: {
            page: 1,
            limit: 20,
            total: 0,
            keywords: ""
          }
        };
      },
      created: function () {
        this.changeActive();
      },
      mounted: function () {},
      methods: {
        changeActive: function () {
          "system" === this.activeName ? this.getSystemTableData() : this.getCustomTableData();
        },
        getSystemTableData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, i["c"].getModListReq(Object(o["a"])({
                    type: "system"
                  }, e.pageInfo));
                case 2:
                  a = t.sent, 200 === a.data.status ? (e.systemTableData = a.data.data.list, e.pageInfo.total = a.data.data.total, e.pageInfo.limit = parseInt(a.data.per_page_limit)) : (e.systemTableData = [], e.pageInfo = {
                    page: 1,
                    limit: 20,
                    total: 0
                  });
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getCustomTableData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, i["c"].getModListReq(Object(o["a"])({
                    type: "developer"
                  }, e.pageInfo));
                case 2:
                  a = t.sent, 200 === a.data.status ? (e.customTableData = a.data.data.list, e.pageInfo.total = a.data.data.total, e.pageInfo.limit = parseInt(a.data.per_page_limit)) : (e.customTableData = [], e.pageInfo = {
                    page: 1,
                    limit: 20,
                    total: 0
                  });
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    c = l,
    u = (a("93aa"), a("2877")),
    p = Object(u["a"])(c, n, r, !1, null, "722beca8", null);
  t["default"] = p.exports;
}
</script>
