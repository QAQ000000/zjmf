<template>
<div class="productOrder custom-tabs">
  <h5 class="mt-0">{{ $lang.renew_order_list_hint }}&#32;</h5>
  <el-row>
    <el-col :span="24">
      <el-button class="ml-10" size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <el-form v-if="showSearchArea" ref="elForm" class="mt-20 unfold-search" inline="" :model="search" label-width="65px">
      <el-form-item :label="$lang.time" prop="time">
        <el-date-picker :style='{   width: "350px" }' size="small" type="datetimerange" value-format="timestamp" :start-placeholder="$lang.start_time" :end-placeholder="$lang.end_time" :range-separator="$lang.go" clearable="" @change="dateSelectChange" v-model="search.searchTime"></el-date-picker>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchHandeClick">{{ $lang.search }}&#32;</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table ref="dataTable" class="mt-10" :data="orderTableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!orderTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(orderTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="120" align="center">
      <template slot-scope="t">&#32;{{ t.row.id }}&#32;</template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.client_name">
      <template slot-scope="t">
        <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
        <div class="second-row">{{ t.row.companyname }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="hosts" :label="$lang.product">
      <template slot-scope="t">
        <router-link :to='{   name: "productInnerpage",   query: {     id: t.row.uid,     hid: t.row.hostid   } }'>
          <el-link>&#32;{{ t.row.name }}&#32;</el-link>
          <div class="second-row">{{ t.row.domain }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column label="IP" width="120">
      <template slot-scope="{ row: r }">
        <div>&#32;{{ r.dedicatedip }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.renewal_time" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.nextduedate ? $moment(1e3 * t.row.nextduedate).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="amount" :label="$lang.sum" width="120">
      <template slot-scope="t">
        <span>{{ t.row.amount }}{{ t.row.cycle ? " / " + t.row.cycle : "" }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.payment_term" width="150">
      <template slot-scope="{ row: r }">
        <div>&#32;{{ r.payment }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.cost" width="150">
      <template slot-scope="{ row: r }">
        <div>&#32;{{ r.cost }}&#32;</div>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 035f in js/RenewalOrder~31ecd969.f4ba66e5.js:1:93
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("5319"), a("841c"), a("1276"), a("5530")),
    i = (a("96cf"), a("1da1")),
    o = a("dd77"),
    c = a("af9c"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.renew_order
      },
      data: function () {
        return {
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          examLoading: !1,
          cancelLoading: !1,
          deleteLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "100px" : null,
          showSearchArea: !1,
          searchTime: [],
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "paid_time",
            sort: "desc",
            username: void 0,
            uid: void 0,
            payment: void 0,
            start_time: void 0,
            end_time: void 0,
            amount: void 0,
            id: void 0,
            searchTime: []
          },
          paymentOptions: [],
          total: 0,
          orderTableData: [],
          btnLoading: !1
        };
      },
      methods: {
        adSearch: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var r, n, s, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return r = {}, Object.assign(r, t.$route.query), r.page = e, r.limit = Number(localStorage.getItem("limit")) || 50, "" !== r.flag && delete r.flag, r.table = t.$route.query.type, a.next = 8, Object(o["a"])(r);
                case 8:
                  n = a.sent, s = n.data, t.orderTableData = s.list, t.vuexTotal = s.count, t.total = s.count, t.btnLoading = !1, i = JSON.parse(JSON.stringify(t.$route.query)), i.page = e, delete i.request_time, t.$router.replace({
                    query: i
                  });
                case 18:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        adSizeChange: function (e) {
          this.adSearch(e);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.search.username = e.username, this.search.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["f"])(e);
                case 2:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(s.msg), r.abrupt("return");
                case 7:
                  s.data.length ? t(s.data) : (i = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        orderSearchPage: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["n"])();
                case 2:
                  a = t.sent, r = a.data, 200 === r.status && (e.paymentOptions = r.gateway);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dateSelectChange: function (e) {
          this.search.start_time = e ? e[0] / 1e3 : void 0;
          this.search.end_time = e ? e[1] / 1e3 : void 0;
        },
        searchHandeClick: function () {
          this.adPageFlag = !1, this.search.uid = "" === this.search.uid ? void 0 : this.search.uid, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.getData();
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 10, this.search.uid = void 0, this.search.username = void 0, this.search.payment = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.search.searchTime = [], this.search.amount = void 0, this.search.id = void 0;
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.$urlUpdate(e.search, location.href, e.$route.query), !e.$store.state.adFlag || !e.first) {
                    t.next = 10;
                    break;
                  }
                  e.adPageFlag = e.$store.state.adFlag, e.orderTableData = e.$store.state.searchObj.list, e.vuexTotal = e.$store.state.searchObj.total, e.btnLoading = !1, e.first = !1, e.$store.commit("setAdFlag", !1), t.next = 21;
                  break;
                case 10:
                  return e.btnLoading = !0, e.tableLoading = !0, a = Object(s["a"])({}, e.search), delete a.searchTime, t.next = 16, Object(c["h"])(a);
                case 16:
                  r = t.sent, n = r.data, 200 === n.status && (e.orderTableData = n.data.lists, e.total = n.data.count), e.btnLoading = !1, e.tableLoading = !1;
                case 21:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        sortChange: function (e, t, a) {
          if ("hosts" === e.prop) return !1;
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.search.page = 1, t.orderTableData = [], t.getData();
                case 3:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.orderTableData = [], t.getData();
                case 2:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toDetailPage: function (e) {
          this.$router.push({
            path: "/order-detail",
            query: {
              id: e
            }
          });
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        "search.searchTime": function (e) {
          e || (this.search.start_time = void 0, this.search.end_time = void 0);
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.orderSearchPage(), this.getData();
      }
    },
    u = l,
    d = (a("c377"), a("2877")),
    h = Object(d["a"])(u, r, n, !1, null, "066aab56", null);
  t["default"] = h.exports;
}
</script>
