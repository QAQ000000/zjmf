<template>
<div>
  <h2>特殊回复</h2>
  <br>
  <el-row>
    <el-button size="small" type="primary" @click='$router.push({   name: "AddKeywords",   query: {     type: "special"   } })'>创建关键字</el-button>
  </el-row>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID" width="180"></el-table-column>
    <el-table-column prop="title" label="标题"></el-table-column>
    <el-table-column prop="matching_text" label="匹配文本"></el-table-column>
    <el-table-column prop="type" label="类型"></el-table-column>
    <el-table-column prop="matching_text_preg" label="匹配正则"></el-table-column>
    <el-table-column prop="matching_reply" label="回复(匹配到)"></el-table-column>
    <el-table-column prop="matching_reply" label="管理" align="center">
      <template slot-scope="{ row: n }">
        <el-row type="flex">
          <el-col>
            <a style="color: rgb(44, 103, 238)" href="javascript:void(0);" @click='$router.push({   name: "AddKeywords",   query: {     id: n.id,     isEdit: true,     type: "special"   } })'>编辑</a>
          </el-col>
          <el-col>
            <a style="color: rgb(238, 81, 134)" href="javascript:void(0);" @click="delBtn(n)">删除</a>
          </el-col>
        </el-row>
      </template>
    </el-table-column>
  </el-table>
  <br>
  <el-pagination :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="getTableData" @current-change="getTableData"></el-pagination>
</div>
</template>

<script>
// Baseline module 52a8 in js/ResourceRool~31ecd969.2b01a3b4.js:1:10696
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("96cf"), a("1da1")),
    s = a("26476"),
    i = {
      data: function () {
        return {
          tableData: [],
          pageInfo: {
            page: 1,
            limit: 20,
            total: 0,
            type: "communicate"
          }
        };
      },
      created: function () {
        this.getTableData();
      },
      mounted: function () {},
      methods: {
        delBtn: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, s["c"].delKeyWordsReq({
                    id: e.id
                  });
                case 2:
                  n = a.sent, 200 === n.data.status ? (t.$message.success(n.data.msg), t.getTableData()) : t.$message.error(n.data.msg);
                case 4:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        getTableData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, s["c"].getKeyWordsListReq(e.pageInfo);
                case 2:
                  a = t.sent, 200 === a.data.status ? (e.tableData = a.data.data.list, e.pageInfo.total = a.data.data.total, e.pageInfo.limit = parseInt(a.data.per_page_limit)) : e.tableData = [];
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
    l = i,
    c = a("2877"),
    u = Object(c["a"])(l, n, r, !1, null, "57e5d3f6", null);
  t["default"] = u.exports;
}
</script>
