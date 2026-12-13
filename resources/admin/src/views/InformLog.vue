<template>
<div>
  <h2>{{ $lang.notificate_log }}</h2>
  <el-divider></el-divider>
  <el-form ref="searchFrom" label-width="120px" :model="search">
    <el-row :gutter="15">
      <el-col :span="6">
        <el-form-item :label="$lang.time" prop="search_time">
          <el-date-picker style="width: 100%" size="small" value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
        </el-form-item>
      </el-col>
      <el-col :span="6">
        <el-form-item :label="$lang.message" prop="message">
          <el-input class="w-100" size="small" clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.message"></el-input>
        </el-form-item>
      </el-col>
      <el-col :span="3" :offset="3">
        <el-button size="small" type="primary" @click="getData">{{ $lang.search }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-col>
    </el-row>
  </el-form>
  <el-row>
    <el-col :span="24">
      <el-table :data="tableData" @sort-change="sortChange">
        <el-table-column prop="id" label="ID" sortable="" width="80"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.time" sortable="" width="200">
          <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="to" :label="$lang.send_to" sortable="" width="200"></el-table-column>
        <el-table-column prop="message" :label="$lang.message" sortable=""></el-table-column>
        <el-table-column prop="type" :label="$lang.type" sortable="" width="100"></el-table-column>
        <el-table-column prop="subject" :label="$lang.theme" sortable="" width="100"></el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-row class="mt-10">
    <el-col :span="24">
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="totalCount" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 16be in js/InformLog~31ecd969.01a0d3c2.js:1:189
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a9e3"), a("ac1f"), a("841c")),
    s = a("90ba"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.notificate_log
      },
      data: function () {
        return {
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc",
            search_time: void 0,
            message: void 0,
            type: void 0
          },
          totalCount: 0,
          tableData: []
        };
      },
      methods: {
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        getData: async function () {
          var a = await Object(s["i"])(this.search),
            r = a.data;
          200 === r.status ? (this.totalCount = r.count, this.tableData = r.data) : this.$message.error(r.msg);
        },
        resetForm: function () {
          this.$refs.searchFrom.resetFields(), this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {}
    },
    c = l,
    i = a("2877"),
    u = Object(i["a"])(c, r, n, !1, null, "3493e977", null);
  t["default"] = u.exports;
}
</script>
