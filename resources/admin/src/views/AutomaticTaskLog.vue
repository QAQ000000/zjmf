<template>
<div>
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="search_time">
      <el-date-picker style="width: 100%" value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.user_name" prop="search_name">
      <el-select class="w-100" :placeholder="$lang.please_choose" clearable="" filterable="" v-model="search.search_name">
        <el-option v-for="(e, t) in userArray" :key="t" :label="e" :value="e"></el-option>
      </el-select>
    </el-form-item>
    <el-form-item :label="$lang.describe" prop="search_desc">
      <el-input class="w-100" clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_desc"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.ip_address" prop="search_ip">
      <el-input class="w-100" clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.search_ip"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
      <el-button size="mini" @click="resetForm">{{ $lang.empty }}</el-button>
    </el-form-item>
  </el-form>
  <el-table class="mt-10" stripe="" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.time" sortable="" width="135" align="center">
      <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="new_desc" :label="$lang.describe">
      <template slot-scope="{ row: r }">
        <log-description :parts="r.description_parts" :text="r.new_desc"></log-description>
      </template>
    </el-table-column>
    <el-table-column prop="user" :label="$lang.user_name" width="180"></el-table-column>
    <el-table-column :label="$lang.ip_address" prop="ipaddr" width="150"></el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :span="24">
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 5b02 in js/automaticTaskLog~31ecd969.ac7382f4.js:1:285
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    c = a("90ba"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.scheduled_task_log
      },
      data: function () {
        return {
          tableLoading: !1,
          total: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            search_time: void 0,
            search_name: void 0,
            search_desc: void 0,
            search_ip: void 0,
            orderby: "id",
            sorting: "desc"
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
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return "loading" === e && (t.btnLoading = !0), t.tableLoading = !0, t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.$urlUpdate(t.search, location.href, t.$route.query), a.next = 6, Object(c["h"])(t.search);
                case 6:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.userArray = n.data.user_list, t.tableData = n.data.log_list, t.total = n.data.count), t.search.search_time = t.search.search_time ? t.search.search_time : void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.search.search_time = "", this.search.search_name = "", this.search.search_desc = "", this.search.search_ip = "";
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
    l = i,
    o = (a("3750"), a("2877")),
    u = Object(o["a"])(l, r, n, !1, null, "4ffa071a", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-4ffa071a">
@media screen and (max-width:600px) {
  .el-link.el-link--primary {
    margin-bottom: 45px;
  }
  .tac {
    text-align: right;
  }
}
</style>
