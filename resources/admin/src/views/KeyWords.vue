<template>
<div>
  <h2>关键字管理</h2>
  <br>
  <el-row></el-row>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID" width="180"></el-table-column>
    <el-table-column prop="title" label="标题"></el-table-column>
    <el-table-column prop="keyword" label="功能名称" width="180"></el-table-column>
    <el-table-column prop="matching_text" label="匹配文本"></el-table-column>
    <el-table-column prop="type_zh" label="类型"></el-table-column>
    <el-table-column prop="matching_text_preg" label="匹配正则"></el-table-column>
    <el-table-column prop="status" label="状态">
      <template slot-scope="{ row: row }">
        <div v-if='"general_execute" === row.type'>
          <el-switch active-value="on" inactive-value="off" @change="changeStatus(row)" v-model="row.status"></el-switch>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="matching_reply" label="管理" align="center">
      <template slot-scope="{ row: n }">
        <el-row type="flex">
          <el-col>
            <a style="color: rgb(44, 103, 238)" href="javascript:void(0);" @click='$router.push({   name: "AddKeywords",   query: {     id: n.id,     isEdit: true   } })'>编辑</a>
          </el-col>
          <el-col></el-col>
        </el-row>
      </template>
    </el-table-column>
  </el-table>
  <br>
  <el-pagination :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="getTableData" @current-change="getTableData"></el-pagination>
</div>
</template>

<script>
// Baseline module 9c2b in js/ResourceRool~31ecd969.2b01a3b4.js:1:42275
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = a("26476"),
    i = {
      data: function () {
        return {
          tableData: [],
          pageInfo: {
            page: 1,
            limit: 20,
            total: 0,
            type: "execute"
          }
        };
      },
      created: function () {
        this.getTableData();
      },
      mounted: function () {},
      methods: {
        changeStatus: function (e) {
          var t = this,
            a = {
              id: e.id,
              status: e.status
            },
            n = "启用";
          "off" === a.status && (n = "禁用"), this.$confirm("确定" + n + "该关键字吗？", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async function () {
            var n = await s["c"].changeKeywordsReq(a);
            200 === n.data.status ? t.$message.success(n.data.msg) : t.$message.error(n.data.msg);
          }).catch();
        },
        delBtn: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async function () {
            var n = await s["c"].delKeyWordsReq({
              id: e.id
            });
            200 === n.data.status ? (t.$message.success(n.data.msg), t.getTableData()) : t.$message.error(n.data.msg);
          }).catch(function () {});
        },
        getTableData: function () {
          var e = this;
          return (async function () {
            var a = await s["c"].getKeyWordsListReq(e.pageInfo);
            200 === a.data.status ? (e.tableData = a.data.data.list, e.pageInfo.total = a.data.data.total, e.pageInfo.limit = parseInt(a.data.per_page_limit)) : e.tableData = [];
          })();
        }
      },
      computed: {},
      watch: {}
    },
    l = i,
    c = a("2877"),
    u = Object(c["a"])(l, n, r, !1, null, "2d9c5220", null);
  t["default"] = u.exports;
}
</script>
