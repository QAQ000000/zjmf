<template>
<div class="box">
  <el-form ref="searchFrom" inline="" label-width="auto" :model="search" size="small">
    <el-form-item :label="$lang.time" prop="search_time">
      <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" clearable="" v-model="search.search_time"></el-date-picker>
    </el-form-item>
    <el-form-item :label="$lang.theme" prop="subject">
      <el-input :style='{   width: "160px" }' clearable="" autocomplete="off" @keyup.enter.native="getData" v-model="search.subject"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button size="mini" type="primary" :loading="btnLoading" @click='getData("loading")'>{{ $lang.search }}</el-button>
      <el-button size="mini" @click="resetForm">{{ $lang.reset }}</el-button>
    </el-form-item>
  </el-form>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" border="" stripe="" :data="tableData" :height="$height - 370" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80" sortable="" align="center"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.time" width="135" align="center" sortable="">
          <template slot-scope="t">&#32;{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="subject" :label="$lang.theme" sortable="" :show-overflow-tooltip="true">
          <template slot-scope="t">
            <el-link @click="subjectHandleClick(t.row.id)">{{ t.row.subject }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.recipient" sortable="" width="200"></el-table-column>
        <el-table-column prop="status" :label="$lang.is_success" sortable="" width="110" align="center">
          <template slot-scope="t">
            <i v-if="1 == t.row.status" class="el-icon-circle-check yes-icon"></i>
            <i v-if="0 == t.row.status" class="el-icon-circle-close no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column prop="fail_reason" :label="$lang.fail_reason" sortable="" :show-overflow-tooltip="true"></el-table-column>
        <el-table-column prop="ip" label="IP" sortable="" width="120"></el-table-column>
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
// Baseline module 9965 in js/CustomerNoticelog~31ecd969.f5cf6df3.js:1:7213
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    o = a("90ba"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.mail_log
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 992 ? "120px" : "50px",
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc",
            search_time: void 0,
            subject: void 0,
            username: void 0,
            uid: Number(this.$route.query.id)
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
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.tableLoading = !0, t.search.search_time = t.search.search_time || void 0, "loading" === e && (t.btnLoading = !0), a.next = 5, Object(o["g"])(t.search);
                case 5:
                  r = a.sent, n = r.data, 200 === n.status ? (t.totalCount = n.count, t.tableData = n.data) : t.$message.error(n.msg), t.tableLoading = !1, t.search.search_time = t.search.search_time || void 0, t.btnLoading = !1;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.$refs.searchFrom.resetFields(), this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        subjectHandleClick: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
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
        this.getData();
      },
      mounted: function () {}
    },
    i = l,
    c = (a("b657"), a("2877")),
    u = Object(c["a"])(i, r, n, !1, null, "4be5aa6f", null);
  t["default"] = u.exports;
}
</script>
