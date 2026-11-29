<template>
<div class="box">
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="search_time">
      <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.recipient" prop="username">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.username"></el-input>
    </el-form-item>
    <el-form-item :label="$lang.theme" prop="subject">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.subject"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
      <el-button size="mini" @click="resetForm">{{ $lang.empty }}</el-button>
    </el-form-item>
  </el-form>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" stripe="" border="" :data="tableData" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80" sortable="" align="center"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.time" width="135" align="center" sortable="">
          <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="subject" :label="$lang.theme">
          <template slot-scope="t">
            <el-link @click="subjectHandleClick(t.row.id)">{{ t.row.subject }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.recipient" width="150"></el-table-column>
        <el-table-column prop="status" :label="$lang.is_success" width="120" align="center">
          <template slot-scope="t">
            <i v-if="1 == t.row.status" class="el-icon-circle-check yes-icon"></i>
            <i v-if="0 == t.row.status" class="el-icon-circle-close no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column prop="fail_reason" :label="$lang.fail_reason"></el-table-column>
        <el-table-column prop="ip" label="IP" width="120"></el-table-column>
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
// Baseline module d45d in js/EmailLog~31ecd969.e87940bf.js:1:2004
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("90ba"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.mail_log
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : "70px",
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc",
            search_time: void 0,
            subject: void 0,
            username: void 0
          },
          totalCount: 0,
          tableData: [],
          preWindow: null,
          btnLoading: !1
        };
      },
      methods: {
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        getData: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return "loading" === e && (t.btnLoading = !0), t.tableLoading = !0, t.search.search_time = t.search.search_time || void 0, t.$urlUpdate(t.search, location.href, t.$route.query), a.next = 6, Object(i["g"])(t.search);
                case 6:
                  r = a.sent, n = r.data, 200 === n.status ? (t.totalCount = n.count, t.tableData = n.data) : t.$message.error(n.msg), t.search.search_time = t.search.search_time || void 0, t.btnLoading = !1, t.tableLoading = !1;
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.search.search_time = "", this.search.username = "", this.search.subject = "";
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        subjectHandleClick: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  r = t.$baseUrl + "/#/email-log-detail1?id=" + e, t.preWindow && t.preWindow.close(), t.preWindow = window.open(r, "newwindow", "height=900,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
                case 3:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        sendEmailHandleClick: function (e) {}
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      mounted: function () {}
    },
    s = l,
    c = (a("5d39"), a("2877")),
    u = Object(c["a"])(s, r, n, !1, null, "9d8f0cfa", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-9d8f0cfa">
.box::v-deep .el-dialog__body {
  overflow: auto;
}
</style>
