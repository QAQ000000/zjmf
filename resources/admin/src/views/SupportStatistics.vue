<template>
<div>
  <h5 class="mt-0">{{ $lang.work_order_info_hint }}</h5>
  <div class="search_box mt-10 mb-20">
    <el-date-picker :style='{   width: "300px" }' size="small" type="daterange" :range-separator="$lang.go" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" @clear="resetSearch" v-model="dateSelect"></el-date-picker>
    <el-button type="primary" size="small" :loading="searchLoading" @click="searchHandle">{{ $lang.demand }}</el-button>
    <el-button size="small" :loading="resetLoading" @click="resetSearch">{{ $lang.reset }}</el-button>
  </div>
  <el-table style="width: 100%" :data="tableData" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="user_login" :label="$lang.handler"></el-table-column>
    <el-table-column prop="ticket_count" :label="$lang.processing_number">
      <template slot-scope="{ row: a }">&#32;{{ a.ticket_close }}/{{ a.ticket_count }}&#32;</template>
    </el-table-column>
    <el-table-column prop="ticket_star_sum" :label="$lang.total_points" sortable=""></el-table-column>
    <el-table-column prop="ticket_star_1" :label="$lang.one_grade" align="center" width="75"></el-table-column>
    <el-table-column prop="ticket_star_2" :label="$lang.two_grade" align="center" width="75"></el-table-column>
    <el-table-column prop="ticket_star_3" :label="$lang.three_grade" align="center" width="75"></el-table-column>
    <el-table-column prop="ticket_star_4" :label="$lang.four_grade" align="center" width="75"></el-table-column>
    <el-table-column prop="ticket_star_5" :label="$lang.five_grade" align="center" width="75"></el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getTicketStatistics" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module e859 in js/SupportStatistics~31ecd969.c78f2fe3.js:1:2747
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("d81d"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    s = a("2909"),
    c = a("a27e");
  function o(t) {
    return Object(c["a"])({
      url: "ticket_statistics",
      params: t
    });
  }
  var l = {
      metaInfo: {
        title: window.zjmf_cw_lang.work_order_statistics
      },
      data: function () {
        return {
          tableLoading: !1,
          resetLoading: !1,
          searchLoading: !1,
          tableData: [],
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            start: 0,
            end: 0
          },
          total: 0,
          dateSelect: []
        };
      },
      created: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        t && (this.dateSelect = JSON.parse(t)["dateSelect"]), this.searchHandle(), this.getTicketStatistics();
      },
      mounted: function () {},
      methods: {
        searchHandle: function () {
          var t,
            e,
            a = (this.dateSelect || []).map(function (t) {
              return t / 1e3;
            });
          a.length ? (t = Object(s["a"])(a), this.search.start = t[0], this.search.end = t[1]) : (e = [0, 0], this.search.start = e[0], this.search.end = e[1]), this.getTicketStatistics();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getTicketStatistics();
        },
        sortChange: function (t, e, a) {
          this.search.order = t.prop, this.search.sort = "ascending" === t.order ? "asc" : "desc", this.getTicketStatistics();
        },
        resetSearch: function () {
          this.resetLoading = !0, Object.assign(this.search, this.$options.data().search), this.dateSelect = this.$options.data().dateSelect, this.getTicketStatistics();
        },
        getTicketStatistics: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.$urlUpdate({
                    dateSelect: t.dateSelect
                  }, location.href, t.$route.query), t.tableLoading = !0, t.searchLoading = !0, e.next = 5, o(t.search);
                case 5:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 13;
                    break;
                  }
                  return t.$message.error(r.msg), t.searchLoading = !1, t.resetLoading = !1, t.tableLoading = !1, e.abrupt("return");
                case 13:
                  t.tableData = r.data.list, t.searchLoading = !1, t.resetLoading = !1, t.tableLoading = !1;
                case 17:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    d = l,
    u = (a("b5f6"), a("2877")),
    g = Object(u["a"])(d, r, n, !1, null, "a80c8236", null);
  e["default"] = g.exports;
}
</script>

<style scoped data-scope="data-v-a80c8236">
::v-deep {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.search_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
  width: 100%;
}
</style>
