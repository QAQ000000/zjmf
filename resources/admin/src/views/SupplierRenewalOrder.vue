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
    n = __adminStaticRenderFns0;
  a("a9e3");
  a("ac1f");
  a("5319");
  a("841c");
  a("1276");
  var o = a("dd77"),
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
        async adSearch(page) {
          const params = Object.assign({}, this.$route.query);
          params.page = page;
          params.limit = Number(localStorage.getItem("limit")) || 50;
          if (params.flag !== "") delete params.flag;
          params.table = this.$route.query.type;
          const { data } = await (0, o.a)(params);
          this.orderTableData = data.list;
          this.vuexTotal = data.count;
          this.total = data.count;
          this.btnLoading = false;
          const query = JSON.parse(JSON.stringify(this.$route.query));
          query.page = page;
          delete query.request_time;
          this.$router.replace({ query });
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
        async querySearchAsync(query, callback) {
          const { data } = await (0, c.f)(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        async orderSearchPage() {
          const { data } = await (0, c.n)();
          if (data.status === 200) this.paymentOptions = data.gateway;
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
        async getData() {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          if (this.$store.state.adFlag && this.first) {
            this.adPageFlag = this.$store.state.adFlag;
            this.orderTableData = this.$store.state.searchObj.list;
            this.vuexTotal = this.$store.state.searchObj.total;
            this.btnLoading = false;
            this.first = false;
            this.$store.commit("setAdFlag", false);
            return;
          }
          this.btnLoading = true;
          this.tableLoading = true;
          const params = { ...this.search };
          delete params.searchTime;
          const { data } = await (0, c.h)(params);
          if (data.status === 200) {
            this.orderTableData = data.data.lists;
            this.total = data.data.count;
          }
          this.btnLoading = false;
          this.tableLoading = false;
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
        async handleSizeChange(limit) {
          this.search.page = 1;
          this.orderTableData = [];
          this.getData();
        },
        async handleCurrentChange(page) {
          this.orderTableData = [];
          this.getData();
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
