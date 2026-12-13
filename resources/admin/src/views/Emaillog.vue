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
// Baseline module 9965 in js/CustomerEmailLog~31ecd969.fc47f199.js:1:1946
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("a9e3");
  a("ac1f");
  a("841c");
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = a("90ba"),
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
        async getData(mode) {
          this.tableLoading = true;
          this.search.search_time = this.search.search_time || undefined;
          if (mode === "loading") this.btnLoading = true;
          const { data } = await Object(i["g"])(this.search);
          if (data.status === 200) {
            this.totalCount = data.count;
            this.tableData = data.data;
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading = false;
          this.search.search_time = this.search.search_time || undefined;
          this.btnLoading = false;
        },
        resetForm: function () {
          this.$refs.searchFrom.resetFields(), this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.orderby = e.prop, "ascending" === e.order ? this.search.sorting = "asc" : this.search.sorting = "desc", this.getData();
        },
        async subjectHandleClick(id) {
          const url = this.$baseUrl + "/#/email-log-detail1?id=" + id;
          if (this.preWindow) this.preWindow.close();
          this.preWindow = window.open(url, "newwindow", "height=900,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
        },
        sendEmailHandleClick: function (e) {}
      },
      created: function () {
        this.getData();
      },
      mounted: function () {}
    },
    s = l,
    c = (a("b657"), a("2877")),
    u = Object(c["a"])(s, r, n, !1, null, "4be5aa6f", null);
  t["default"] = u.exports;
}
</script>
