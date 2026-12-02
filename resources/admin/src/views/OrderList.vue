<template>
<div class="productOrder custom-tabs">
  <el-tabs @tab-click="tabsSearch" v-model="typeTabActive">
    <el-tab-pane v-for="(e, t) in typeOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
    <h5 class="mt-0">{{ $lang.order_list_hint }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  </el-tabs>
  <el-row>
    <el-col :span="24">
      <el-button size="small" type="success" icon="el-icon-plus" @click="creatOrderHandleClick">&#32;{{ $lang.add_new_order }}</el-button>
      <el-button class="ml-10" size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <el-form v-if="showSearchArea" ref="elForm" class="mt-20 unfold-search" inline="" :model="search" label-width="65px">
      <el-form-item :label="$lang.order_id" prop="id">
        <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_order_id" clearable="" @keyup.enter.native="searchHandeClick" v-model="search.id"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.client" prop="username">
        <el-autocomplete :style='{   width: "200px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
          <template slot-scope="{ item: a }">
            <el-row>
              <el-col :span="24">
                <span style="font-size: 14px">{{ a.username }}</span>
                <span>{{ a.companyname ? " (" + a.companyname + ")" : "" }}</span>
                <span>{{ a.id ? " - #" + a.id : "" }}</span>
              </el-col>
              <el-col style="margin-top: -10px" :span="24">
                <span style="font-size: 12px; color: #999">{{ a.email }}</span>
              </el-col>
            </el-row>
          </template>
        </el-autocomplete>
      </el-form-item>
      <el-form-item :label="$lang.sell" prop="sale_id">
        <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_sell" clearable="" v-model="search.sale_id">
          <el-option v-for="(e, t) in sale_idOptions" :key="t" :label="e.user_nickname" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.payment_status" prop="pay_status">
        <el-select :style='{   width: "220px" }' size="small" :placeholder="$lang.select_payment_status" clearable="" v-model="search.pay_status">
          <el-option v-for="(e, t) in pay_statusOptions" :key="t" :label='"0" === t ? e : e.name' :value="t"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.time" prop="time">
        <el-date-picker :style='{   width: "350px" }' size="small" popper-class="order-date-picker" type="datetimerange" value-format="timestamp" :start-placeholder="$lang.start_time" :end-placeholder="$lang.end_time" :range-separator="$lang.go" clearable="" @change="dateSelectChange" v-model="searchTime"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.state" prop="status">
        <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_state" clearable="" v-model="search.status">
          <el-option v-for="(e, t) in statusOptions" :key="t" :label="e" :value="t"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.sum" prop="amount">
        <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.please_enter_sum" clearable="" @keyup.enter.native="searchHandeClick" v-model="search.amount"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.payment_term" prop="payment">
        <el-select :style='{   width: "230px" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="search.payment">
          <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchHandeClick">{{ $lang.search }}</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table ref="dataTable" class="mt-10" :data="orderTableData" border="" @selection-change="handleSelectionChange" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!orderTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(orderTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="55"></el-table-column>
    <el-table-column prop="id" label="ID" sortable="" width="60" align="center">
      <template slot-scope="t">
        <router-link :to='{   path: "/order-detail",   query: {     id: t.row.id   } }'>
          <el-link @click="toDetailPage(t.row.id)">{{ t.row.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.client_name">
      <template slot-scope="t">
        <el-popover v-if="t.row.notes" placement="top-start" :title="$lang.important_note" trigger="hover" :content="t.row.notes">
          <router-link slot="reference" :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
            <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
            <div class="second-row">{{ t.row.companyname }}</div>
          </router-link>
        </el-popover>
        <router-link v-else slot="reference" :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          <div class="second-row">{{ t.row.companyname }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="hosts" :label="$lang.product">
      <template slot-scope="{ row }">
        <div v-if="row.hosts[0]" class="name-wrapper">
          <el-tooltip v-if="row.hosts[0].invoice_type === 'upgrade'" effect="light" :content="$lang.demotioneing_run_product" placement="top">
            <img style="float: left; margin: 3px 5px 0 0" src="img/upgrade.4d4bbae5.svg" alt="" width="13">
          </el-tooltip>
          <router-link v-if="row.hosts[0].hostid > 0" :to='{ name: "productInnerpage", query: { id: row.hosts[0].uid || row.uid, hid: row.hosts[0].hostid, fa: "productList" } }'>
            <el-link>{{ row.hosts[0].name }}</el-link>
          </router-link>
          <span v-else>{{ row.hosts[0].name }}</span>
          <div v-if="row.hosts[0].domain" class="second-row">{{ row.hosts[0].domain }}</div>
        </div>
        <el-button v-if="row.hosts_count > 1" size="mini" type="text" data-order-hosts-trigger @click="showOrderHosts(row)">
          {{ $lang.detail }} ({{ row.hosts_count }})
        </el-button>
      </template>
    </el-table-column>
    <el-table-column label="IP" width="120">
      <template slot-scope="{ row: a }">
        <div>&#32;{{ a.hosts[0] ? a.hosts[0].dedicatedip : "-" }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.place_order_time" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="amount" :label="$lang.sum" width="120">
      <template slot-scope="t">
        <span>{{ t.row.amount }}{{ t.row.cycle ? " / " + t.row.cycle : "" }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.payment_status_method" width="150">
      <template slot-scope="{ row: a }">
        <div>
          <span v-if="a.pay_status.name &amp;&amp; a.pay_status.color" :style="{   color: a.pay_status.color }">{{ a.pay_status.name }}</span>
          <span v-else>{{ a.pay_status }}</span>
        </div>
        <div class="second-row">{{ a.payment }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="status" :label="$lang.state" sortable="" width="80">
      <template slot-scope="t">
        <span :style="{   color: t.row.order_status.color }">{{ t.row.order_status.name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="order_notes" :label="$lang.customer_remarks"></el-table-column>
    <el-table-column prop="sum" :label="$lang.commission_sales" width="150">
      <template slot-scope="{ row: a }">
        <div>
          <span v-if="a.loading">
            <i class="el-icon-loading"></i>
          </span>
          <span v-if="!a.loading">
            <el-popover v-if="a.flag" placement="top" title="" width="" trigger="hover">
              <div>{{ $lang.commission }}: {{ a.sum2 }}</div>
              <div v-if="a.sum1">{{ $lang.ladder }}{{ a.ladder.turnover.bates }} % : {{ a.sum1 }}</div>
              <span slot="reference">{{ a.sum }}</span>
            </el-popover>
            <span v-else>{{ a.sum }}</span>
          </span>
        </div>
        <div class="second-row">{{ a.user_nickname }}</div>
      </template>
    </el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :sm="12" :xs="24">&#32;{{ $lang.selected_item }}: <el-button size="small" type="success" :loading="examLoading" @click="examPassHandleClick">{{ $lang.check_by }}&#32;</el-button><el-button size="small" :loading="cancelLoading" @click="cancelOrderHandleClick">{{ $lang.cancellation_order }}&#32;</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteOrderHandleClick">&#32;{{ $lang.delete_order }}&#32;</el-button></el-col>
    <el-col class="tar" :sm="12" :xs="24">
      <span class="mr-20">
        <span class="total-label">{{ $lang.total }}: </span>
        <span>{{ orderTableData.length ? orderTableData[0].prefix : "¥" }}{{ totalPrice }}{{ orderTableData.length ? orderTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span class="mr-20">
        <span class="total-label">{{ $lang.this_page_in_total }}: </span>
        <span>{{ orderTableData.length ? orderTableData[0].prefix : "¥" }}{{ price }}{{ orderTableData.length ? orderTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span>
        <span class="total-label">{{ $lang.total_is_checked }}: </span>
        <span>{{ orderTableData.length ? orderTableData[0].prefix : "¥" }}{{ selectedPrice }}{{ orderTableData.length ? orderTableData[0].suffix : $lang.yuan }}</span>
      </span>
    </el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <admin-order-hosts v-if="hostDetails !== null" :key="hostDetails" :order-id="hostDetails" @close="closeOrderHosts"></admin-order-hosts>
</div>
</template>

<script>
// Baseline module 4707 in js/OrderList~31ecd969.4dc09408.js:1:603
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4160"), a("b0c0"), a("a9e3"), a("b680"), a("ac1f"), a("5319"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    i = a("dd77"),
    o = a("af9c"),
    orderHosts = a("admin-order-hosts"),
    l = {
      components: { AdminOrderHosts: orderHosts.default },
      mixins: [orderHosts.orderList],
      metaInfo: {
        title: window.zjmf_cw_lang.product_order
      },
      data: function () {
        return {
          typeTabActive: "",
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
            order: "id",
            sort: "desc",
            ordernum: void 0,
            username: void 0,
            uid: void 0,
            pay_status: void 0,
            start_time: void 0,
            end_time: void 0,
            status: void 0,
            amount: void 0,
            payment: void 0,
            id: void 0,
            sale_id: void 0,
            product_name: void 0
          },
          usernameOptions: [],
          pay_statusOptions: [],
          statusOptions: [],
          paymentOptions: [],
          total: 0,
          orderTableData: [],
          selectedTableDataIds: [],
          sale_idOptions: [],
          btnLoading: !1,
          price: 0,
          totalPrice: 0,
          selectedPrice: 0,
          typeOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.to_check,
            value: "Pending"
          }, {
            label: this.$lang.activated,
            value: "Active"
          }, {
            label: this.$lang.canceled,
            value: "Cancel"
          }]
        };
      },
      methods: {
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/654.html");
        },
        tabsSearch: function (e) {
          this.search.status = e.name;
          this.getData();
        },
        async adSearch(page) {
          const requestId = ++this.orderListRequest;
          const { type, ...query } = this.$route.query;
          const params = type ? { ...query, table: type } : { ...this.$store.state.searchQuery };
          delete params.flag;
          params.page = page;
          params.limit = Number(localStorage.getItem("limit")) || 50;
          this.search.page = page;
          this.tableLoading = true;
          try {
            await this.loadAdvancedOrderList(params, requestId);
            if (requestId === this.orderListRequest && type) {
              query.page = page;
              delete query.request_time;
              this.$router.replace({ query: { ...query, type } }).catch(() => {});
            }
          } finally {
            if (requestId === this.orderListRequest) this.tableLoading = this.btnLoading = false;
          }
        },
        async loadAdvancedOrderList(params, requestId) {
          try {
            const { data } = await i.a(params);
            if (requestId !== this.orderListRequest) return;
            if (data.status === 200) {
              this.setOrderRows(data);
              this.vuexTotal = data.count;
              this.getAdSum(params, requestId);
            } else {
              this.$message.error(data.msg || this.$lang.request_failed);
            }
          } catch (error) {
            if (requestId === this.orderListRequest && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          }
        },
        adSizeChange: function (page) {
          this.adSearch(page);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.search.username = e.username, this.search.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(n["a"])(regeneratorRuntime.mark(function r() {
            var s, n, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(o["f"])(e);
                case 2:
                  if (s = r.sent, n = s.data, 200 === n.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(n.msg), r.abrupt("return");
                case 7:
                  n.data.length ? t(n.data) : (i = [{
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
        getSum(params, requestId) {
          return this.loadOrderCommission(o.i, { ...params }, requestId);
        },
        getAdSum(params, requestId) {
          return this.loadOrderCommission(i.a, { ...params, flag: 1 }, requestId);
        },
        creatOrderHandleClick: function () {
          this.$router.push("/add-order");
        },
        orderSearchPage: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["n"])();
                case 2:
                  a = t.sent, r = a.data, 200 === r.status && (e.sale_idOptions = r.list, e.usernameOptions = r.user, e.pay_statusOptions = r.pay_status, e.statusOptions = r.type, e.paymentOptions = r.gateway);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dateSelectChange: function (e) {
          this.search.start_time = e[0] / 1e3, this.search.end_time = e[1] / 1e3;
        },
        searchHandeClick: function () {
          this.adPageFlag = !1, this.search.uid = "" === this.search.uid ? void 0 : this.search.uid, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.getData();
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 10, this.search.uid = void 0, this.search.ordernum = void 0, this.search.username = void 0, this.search.pay_status = void 0, this.search.start_time = void 0, this.search.end_time = void 0, this.searchTime = [], this.search.status = void 0, this.search.amount = void 0, this.search.payment = void 0, this.search.id = void 0, this.search.sale_id = void 0, this.search.product_name = void 0;
        },
        async getData() {
          const requestId = ++this.orderListRequest;
          const { type, ...query } = this.$route.query;
          this.$urlUpdate(this.search, location.href, this.$route.query);
          this.tableLoading = true;
          try {
            if (type && !this.OriginalSearch) {
              this.adPageFlag = true;
              this.search.page = Number(query.page) || 1;
              await this.loadAdvancedOrderList({ ...query, table: type, page: this.search.page,
                limit: Number(localStorage.getItem("limit")) || 50 }, requestId);
              return;
            }
            const { adFlag, searchObj, searchQuery } = this.$store.state;
            if (adFlag && this.first) {
              this.first = false;
              this.adPageFlag = true;
              this.vuexTotal = searchObj.count ?? searchObj.total;
              this.setOrderRows(searchObj);
              this.$store.commit("setAdFlag", false);
              this.getAdSum(searchQuery, requestId);
              return;
            }
            this.orderTableData = [];
            const params = { ...this.search };
            const { data } = await o.m({ ...params, hosts_mode: "summary", hosts_preview_limit: 1 });
            if (requestId !== this.orderListRequest) return;
            if (data.status === 200) {
              this.total = data.count;
              this.setOrderRows(data);
              this.getSum(params, requestId);
            } else {
              this.$message.error(data.msg || this.$lang.request_failed);
            }
          } catch (error) {
            if (requestId === this.orderListRequest && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          } finally {
            if (requestId === this.orderListRequest) this.tableLoading = this.btnLoading = false;
          }
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        handleSelectionChange: function (e) {
          var t = this;
          this.selectedPrice = 0, this.selectedTableDataIds = [], (e || []).forEach(function (e) {
            t.selectedTableDataIds.push(e.id), t.selectedPrice += parseFloat(e.am);
          }), this.selectedPrice = this.selectedPrice.toFixed(2);
        },
        sortChange: function (e, t, a) {
          if ("hosts" === e.prop) return !1;
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        examPassHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.verification_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.examLoading = !0, t.next = 3, Object(o["j"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, r = a.data, 200 === r.status ? (e.getData(), e.$message.success(r.msg)) : e.$message.warning(r.msg), e.examLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        cancelOrderHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.determine_cancel_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.cancelLoading = !0, t.next = 3, Object(o["a"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, r = a.data, 200 === r.status ? (e.getData(), e.$message.success(r.msg)) : e.$message.warning(r.msg), e.cancelLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        deleteOrderHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.delete_order_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.deleteLoading = !0, t.next = 3, Object(o["e"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, r = a.data, 200 === r.status ? (e.getData(), e.$message.success(r.msg)) : e.$message.warning(r.msg), e.deleteLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        sendMessageHandleClick: function () {},
        handleSizeChange(limit) {
          this.search.limit = limit;
          this.search.page = 1;
          this.getData();
        },
        handleCurrentChange(page) {
          this.search.page = page;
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
        vuexData: function (data) {
          if (!Array.isArray(data.list) || this.$store.state.searchQuery.table !== "Orders") return;
          const requestId = ++this.orderListRequest;
          this.adPageFlag = true;
          this.vuexTotal = data.count;
          this.setOrderRows(data);
          this.OriginalSearch = false;
          this.first = false;
          this.$store.commit("setAdFlag", false);
          this.tableLoading = this.btnLoading = false;
          this.getAdSum(this.$store.state.searchQuery, requestId);
        },
        searchTime: function (e) {
          e || (this.search.start_time = void 0, this.search.end_time = void 0);
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.$route.query.uid && (this.showSearchArea = !0, this.search.uid = this.$route.query.uid, this.search.username = this.$route.query.username), this.search.pay_status = this.$route.query.pay_status, this.search.status = this.$route.query.status, this.search.start_time = this.$route.query.st, this.getData(), this.orderSearchPage();
      }
    },
    c = l,
    u = (a("9ef1"), a("f382"), a("2877")),
    d = Object(u["a"])(c, r, s, !1, null, "bff68e4a", null);
  t["default"] = d.exports;
}
</script>

<style>
.order-date-picker.el-date-range-picker {
  left: 1200px !important;
}
</style>

<style scoped data-scope="data-v-bff68e4a">
.productOrder::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.productOrder::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.productOrder::v-deep .el-popover {
  overflow: auto;
}
.popover_table_th1 {
  width: 550px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_th2 {
  width: 170px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_th3 {
  width: 105px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
  white-space: nowrap;
}
.popover_table_th4,.popover_table_th5,.popover_table_th6 {
  width: 300px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 4px;
}
.popover_table_tr:hover {
  background-color: #f5f7fa !important;
}
.total-label {
  font-size: 12px;
}
</style>
