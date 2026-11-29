<template>
<div>
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="time">
      <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.time"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.user_name" prop="username">
      <el-select :style='{   width: "160px" }' :placeholder="$lang.please_choose" clearable="" filterable="" v-model="search.uid">
        <el-option v-for="(e, t) in userArray" :key="t" :label="e.username" :value="e.id"></el-option>
      </el-select>
    </el-form-item>
    <el-form-item :label="$lang.keyword" prop="keywords">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" :placeholder="$lang.enter_keyword" @keyup.enter.native="getData" v-model="search.keywords"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
      <el-button size="mini" @click="resetForm">{{ $lang.empty }}</el-button>
    </el-form-item>
  </el-form>
  <el-table class="mt-10" stripe="" border="" :data="tableData" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="80" align="center"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.time" sortable="" width="135" align="center">
      <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="new_desc" :label="$lang.describe">
      <template slot-scope="{ row: r }">
        <log-description :parts="r.description_parts" :text="r.description"></log-description>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.user_name" width="120">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.uid   } }'>
          <el-link>{{ r.username }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="ip" label="IP" width="120"></el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :span="24">
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module fdc9 in js/ApiLog~31ecd969.0d71d5a7.js:1:1911
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("90ba"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.api_log
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : "70px",
          total: 0,
          search: {
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc",
            time: void 0,
            uid: void 0
          },
          userArray: [],
          tableData: [],
          btnLoading: !1
        };
      },
      methods: {
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function (e) {
          this.getData();
        },
        getData: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return "loading" === e && (t.btnLoading = !0), t.tableData = [], t.tableLoading = !0, t.search.time = t.search.time ? t.search.time : void 0, t.$urlUpdate(t.search, location.href, t.$route.query), a.next = 7, Object(i["b"])(t.search);
                case 7:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.userArray = n.data.user, t.tableData = n.data.list, t.total = n.data.count), t.search.time = t.search.time ? t.search.time : void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 13:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.search.time = "", this.search.keywords = "", this.search.uid = "";
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      mounted: function () {}
    },
    s = l,
    c = a("2877"),
    u = Object(c["a"])(s, r, n, !1, null, "3d5d1c25", null);
  t["default"] = u.exports;
}
</script>
