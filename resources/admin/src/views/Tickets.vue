<template>
<div class="box">
  <el-row class="mb-10" :gutter="15">
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac">
        <div class="count">{{ opened_this_month }}</div>
        <div>{{ $lang.open_order_month }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtxs-20">
        <div class="count">{{ opened_last_month }}</div>
        <div>{{ $lang.open_order_last_month }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="count">{{ opened_this_year }}</div>
        <div>{{ $lang.open_order_year }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="count">{{ opened_last_year }}</div>
        <div>{{ $lang.open_order_last_year }}</div>
      </el-card>
    </el-col>
  </el-row>
  <el-button class="mt-20" size="small" type="success" icon="el-icon-plus" @click="newTicketsHandleClick">{{ $lang.new_work_order }}</el-button>
  <el-table class="mt-20" style="width: 100%" :data="tableData" border="" @sort-change="changeSort">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="80" sortable="" align="center"></el-table-column>
    <el-table-column prop="title" :label="$lang.theme" min-width="200px">
      <template slot-scope="e">
        <router-link :to='{   path: "/support-ticket-detail",   query: {     id: e.row.id,     tid: e.row.tid   } }'>
          <el-link @click="toDetail(e.row.id, e.row.tid)">#{{ e.row.tid }}-{{ e.row.title }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="status.title" :label="$lang.state" width="100">
      <template slot-scope="{ row: a }">
        <span :style='{   color: a.status ? a.status.color : "" }'>{{ a.status ? a.status.title : "" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="depart_name" :label="$lang.department" width="150"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.submit_time" sortable="" width="135" align="center">
      <template slot-scope="{ row: n }">&#32;{{ 0 === n.create_time ? "-" : $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
    </el-table-column>
    <el-table-column prop="last_replay" :label="$lang.last_reply" sortable="" width="120" align="center"></el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getTableData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module fd26 in js/CustomerTickets~31ecd969.02ae6a96.js:1:4111
export default function (t, e, n) {
  "use strict";

  n.r(e);
  n("a9e3");
  n("ac1f");
  n("841c");
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = n("f6b0"),
    i = {
      data: function () {
        return {
          tableLoading: !1,
          id: this.$route.query.id,
          opened_this_month: 0,
          opened_last_month: 0,
          opened_this_year: 0,
          opened_last_year: 0,
          tableData: [],
          total: 0,
          search: {
            uid: Number(this.$route.query.id),
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            hostid: this.$route.query.hostid || this.$route.query.hid || undefined
          }
        };
      },
      methods: {
        getTableData: async function () {
          if (JSON.stringify(this.$store.state.workList) !== "{}") {
            this.tableData = this.$store.state.workList.ticket_data;
            this.total = this.$store.state.workList.meta.total;
            this.opened_this_month = this.$store.state.workList.opened_this_month;
            this.opened_last_month = this.$store.state.workList.opened_last_month;
            this.opened_this_year = this.$store.state.workList.opened_this_year;
            this.opened_last_year = this.$store.state.workList.opened_last_year;
            return;
          }
          this.tableLoading = true;
          const { data } = await Object(o["g"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          this.tableData = data.data.ticket_data;
          this.total = data.data.meta.total;
          this.opened_this_month = data.data.opened_this_month;
          this.opened_last_month = data.data.opened_last_month;
          this.opened_this_year = data.data.opened_this_year;
          this.opened_last_year = data.data.opened_last_year;
          this.tableLoading = false;
        },
        changeSort: function (t) {
          "descending" === t.order ? (this.search.order = t.prop, this.search.sort = "desc") : (this.search.order = t.prop, this.search.sort = "asc"), this.getTableData();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getTableData();
        },
        newTicketsHandleClick: function () {
          this.$router.push({
            path: "/add-support-ticket",
            query: {
              uid: this.id
            }
          });
        },
        toDetail: function (t, e) {
          this.$router.push({
            path: "/support-ticket-detail",
            query: {
              id: t,
              tid: e
            }
          });
        }
      },
      created: function () {
        this.getTableData(), this.$store.commit("setWorkOrder", {});
      }
    },
    c = i,
    u = (n("d2d9"), n("2877")),
    l = Object(u["a"])(c, a, r, !1, null, "5f5ced86", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-5f5ced86">
.count {
  font-size: 2rem;
}
</style>
