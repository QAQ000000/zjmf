<template>
<div class="content custom-tabs">
  <el-tabs @tab-click="tabsSearch" v-model="typeTabActive">
    <el-tab-pane v-for="(e, t) in pay_statusCustomOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
  </el-tabs>
  <el-row>
    <el-col :span="24">
      <el-button size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <el-form v-show="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="search" label-width="85px" size="small">
      <el-form-item :label="$lang.client" prop="">
        <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
          <template slot-scope="{ item: n }">
            <el-row>
              <el-col :span="24">
                <span style="font-size: 14px">{{ n.username }}</span>
                <span>{{ n.companyname ? " (" + n.companyname + ")" : "" }}</span>
                <span>{{ n.id ? " - #" + n.id : "" }}</span>
              </el-col>
              <el-col style="margin-top: -10px" :span="24">
                <span style="font-size: 12px; color: #999">{{ n.email }}</span>
              </el-col>
            </el-row>
          </template>
        </el-autocomplete>
      </el-form-item>
      <el-form-item :label="$lang.bill_generation_day" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.create_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.bill_overdue_date" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.due_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.payment_term" prop="">
        <el-select :style='{   width: "230px" }' :placeholder="$lang.select_payment_term" v-model="search.payment">
          <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.bills_day" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.paid_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.bill_type">
        <el-select :style='{   width: "200px" }' :placeholder="$lang.select_bill_type" v-model="search.type">
          <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.name" :value="e.value" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.sell">
        <el-select :style='{   width: "160px" }' :placeholder="$lang.select_sell" v-model="search.sale_id">
          <el-option v-for="(e, t) in saleOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.order_no" prop="">
        <el-input :style='{   width: "210px" }' size="small" :placeholder="$lang.enter_bill_no" clearable="" v-model="search.invoice_id"></el-input>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchHandeClick">{{ $lang.search }}</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table ref="dataTable" class="mt-10" style="width: 100%" :data="billTableData" border="" @selection-change="handleSelectionChange" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!billTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(billTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="55"></el-table-column>
    <el-table-column prop="id" :label='$lang.bill + "#"' width="105" align="center">
      <template slot-scope="t">
        <router-link :to='{   path: "/bill-detail",   query: {     id: t.row.id,     uid: t.row.uid   } }'>
          <el-link @click="function (a) {   editBillHandleClick(t.row.id, t.row.uid); }">{{ t.row.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.client_name">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          <div :style='{   color: "#798494" }'>{{ t.row.companyname }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.bill_generation_day" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="paid_time" :label="$lang.bills_day" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.paid_time ? $moment(1e3 * t.row.paid_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="due_time" :label="$lang.bill_overdue_date" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.due_time ? $moment(1e3 * t.row.due_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="subtotal" :label="$lang.total" sortable=""></el-table-column>
    <el-table-column prop="payment" :label="$lang.payment_term">
      <template slot-scope="{ row: n }">
        <span>{{ parseFloat(n.sub) &gt; 0 ? n.payment : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="sale_id" :label="$lang.sell" width="120"></el-table-column>
    <el-table-column prop="status" :label="$lang.state" sortable="" width="80" align="center">
      <template slot-scope="t">
        <span :style="{   color: t.row.status.color }">{{ t.row.status.name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="type" :label="$lang.bill_type" width="90" align="center"></el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="80" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="function (a) {   editBillHandleClick(t.row.id, t.row.uid); }">{{ $lang.edit }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :sm="12" :xs="24">&#32;{{ $lang.selected_item }}: <div class="mulBtns"><el-button size="small" type="success" :loading="paidLoading" @click="markPaidHandleClick">{{ $lang.mark_paid }}</el-button><el-button size="small" :loading="cancelLoading" @click="markCancelledHandleClick">{{ $lang.marked_cancell }}</el-button><el-button size="small" :loading="copyLoading" @click="copyBillHandleClick">{{ $lang.copy_bill }}</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteOrderHandleClick">{{ $lang.delete }}</el-button></div></el-col>
    <el-col class="tar" :sm="12" :xs="24">
      <span class="mr-20">
        <span class="total-label">{{ $lang.total }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ totalPrice }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span class="mr-20">
        <span class="total-label">{{ $lang.this_page_in_total }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ price }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span>
        <span class="total-label">{{ $lang.total_is_checked }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ selectedPrice }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
    </el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 6dec in js/BillManagement~31ecd969.d37d8269.js:1:753
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("4160"), a("b0c0"), a("a9e3"), a("b680"), a("ac1f"), a("5319"), a("841c"), a("1276"), a("4c53"), a("159b"), a("96cf"), a("1da1")),
    s = a("dd77"),
    c = a("af9c"),
    l = a("8879"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.bill_management
      },
      data: function () {
        return {
          typeTabActive: "",
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          paidLoading: !1,
          cancelLoading: !1,
          copyLoading: !1,
          deleteLoading: !1,
          showSearchArea: !1,
          usernameOptions: [],
          typeOptions: [],
          saleOptions: [],
          pay_statusOptions: {},
          pay_statusCustomOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.recharge,
            value: "recharge"
          }, {
            label: this.$lang.product,
            value: "product"
          }, {
            label: this.$lang.renew,
            value: "renew"
          }, {
            label: this.$lang.line_of_credit,
            value: "credit_limit"
          }],
          paymentOptions: [],
          search: {
            page: 1,
            sale_id: "",
            type: "",
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            username: void 0,
            payment: void 0,
            status: void 0,
            total_small: void 0,
            total_big: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            invoice_id: void 0,
            create_time_bak: [],
            due_time_bak: [],
            paid_time_bak: []
          },
          total: 0,
          billTableData: [],
          selectedTableDataIds: [],
          incomeArr: [],
          btnLoading: !1,
          price: 0,
          totalPrice: 0,
          selectedPrice: 0
        };
      },
      filters: {},
      methods: {
        tabsSearch: function (e) {
          window.cancel(), this.search.type = e.name, this.getData();
        },
        goProduct: function (e) {
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: e.uid,
              hid: e.hostid
            }
          });
        },
        adSearch: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, r, i, c;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {}, Object.assign(n, t.$route.query), n.page = e, n.table = t.$route.query.type, n.limit = Number(localStorage.getItem("limit")) || 50, a.next = 7, Object(s["a"])(n);
                case 7:
                  r = a.sent, i = r.data, t.billTableData = i.data, t.vuexTotal = i.count, t.btnLoading = !1, c = JSON.parse(JSON.stringify(t.$route.query)), c.page = e, delete c.request_time, t.$router.replace({
                    query: c
                  });
                case 16:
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
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r, i, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(c["f"])(e);
                case 2:
                  if (r = n.sent, i = r.data, 200 === i.status) {
                    n.next = 7;
                    break;
                  }
                  return a.$message.error(i.msg), n.abrupt("return");
                case 7:
                  i.data.length ? t(i.data) : (s = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(s));
                case 8:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        searchPage: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["x"])();
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    for (i in r = [], n.type_arr) s = {}, s.name = n.type_arr[i], s.value = i, r.push(s);
                    e.typeOptions = r, e.usernameOptions = n.user, e.saleOptions = n.salelist, e.paymentOptions = n.gateway, e.pay_statusOptions = n.invoice_payment_status;
                  }
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        searchHandeClick: function () {
          var e = this;
          this.adPageFlag = !1, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.search.create_time = [], this.search.due_time = [], this.search.paid_time = [], this.search.create_time_bak.forEach(function (t) {
            t /= 1e3, e.search.create_time.push(t);
          }), this.search.due_time_bak.forEach(function (t) {
            t /= 1e3, e.search.due_time.push(t);
          }), this.search.paid_time_bak.forEach(function (t) {
            t /= 1e3, e.search.paid_time.push(t);
          }), this.getData();
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 50, this.search.order = "id", this.search.sort = "desc", this.search.username = void 0, this.search.payment = void 0, this.search.status = void 0, this.search.total_small = void 0, this.search.total_big = void 0, this.search.create_time = [], this.search.due_time = [], this.search.paid_time = [], this.search.create_time_bak = [], this.search.due_time_bak = [], this.search.paid_time_bak = [], this.search.type = void 0, this.search.uid = void 0, this.search.sale_id = void 0, this.search.invoice_id = void 0;
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, i, c;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.$urlUpdate(e.search, location.href, e.$route.query), !e.$route.query.type || e.OriginalSearch) {
                    t.next = 22;
                    break;
                  }
                  return e.tableLoading = !0, e.adPageFlag = !0, a = {}, Object.assign(a, e.$route.query), a.table = e.$route.query.type, a.limit = Number(localStorage.getItem("limit")) || 50, e.search.page = e.$route.query.page || 1, delete a.type, t.next = 12, Object(s["a"])(a);
                case 12:
                  n = t.sent, r = n.data, e.vuexTotal = r.count, e.billTableData = r.data, e.incomeArr = r.income, e.price = r.price ? Number(r.price).toFixed(2) : 0, e.totalPrice = r.totalprice ? Number(r.totalprice).toFixed(2) : 0, e.tableLoading = !1, t.next = 51;
                  break;
                case 22:
                  if (!e.$store.state.adFlag || !e.first) {
                    t.next = 33;
                    break;
                  }
                  e.adPageFlag = e.$store.state.adFlag, e.vuexTotal = e.$store.state.searchObj.count, e.billTableData = e.$store.state.searchObj.data, e.incomeArr = e.$store.state.searchObj.income, e.price = e.$store.state.searchObj.price ? Number(e.$store.state.searchObj.price).toFixed(2) : 0, e.totalPrice = e.$store.state.searchObj.totalprice ? Number(e.$store.state.searchObj.totalprice).toFixed(2) : 0, e.first = !1, e.$store.commit("setAdFlag", !1), t.next = 51;
                  break;
                case 33:
                  return e.billTableData = [], e.tableLoading = !0, e.search.username = e.search.username || void 0, e.search.payment = e.search.payment || void 0, e.search.status = e.search.status || void 0, e.search.total_small = e.search.total_small || void 0, e.search.total_big = e.search.total_big || void 0, e.search.create_time = e.search.create_time || void 0, e.search.due_time = e.search.due_time || void 0, e.search.paid_time = e.search.paid_time || void 0, e.search.invoice_id = e.search.invoice_id || void 0, t.next = 46, Object(l["f"])(e.search);
                case 46:
                  i = t.sent, c = i.data, 200 === c.status && (e.total = c.page.total, e.billTableData = c.data, e.incomeArr = c.income, e.price = c.price ? Number(c.price).toFixed(2) : 0, e.totalPrice = c.totalprice ? Number(c.totalprice).toFixed(2) : 0), e.btnLoading = !1, e.tableLoading = !1;
                case 51:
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
        editBillHandleClick: function (e, t) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: e,
              uid: t
            }
          });
        },
        handleSelectionChange: function (e) {
          var t = this;
          this.selectedPrice = 0, this.selectedTableDataIds = [], (e || []).forEach(function (e) {
            t.selectedTableDataIds.push(e.id), t.selectedPrice += Number(e.sub);
          }), this.selectedPrice = this.selectedPrice.toFixed(2);
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        markPaidHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_paid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.paidLoading = !0, t.next = 3, Object(l["p"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, n = a.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg), e.paidLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        markUnpaidHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_unpaid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["q"])({
                    ids: e.selectedTableDataIds
                  });
                case 2:
                  a = t.sent, n = a.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        markCancelledHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_cancelled, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.cancelLoading = !0, t.next = 3, Object(l["o"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, n = a.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg), e.cancelLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        copyBillHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_copy, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.copyLoading = !0, t.next = 3, Object(l["l"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, n = a.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg), e.copyLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        deleteOrderHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.deleteLoading = !0, t.next = 3, Object(l["j"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  a = t.sent, n = a.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg), e.deleteLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        sendMessageHandleClick: function () {},
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.search.limit = e, t.getData();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.search.page = e, t.getData();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        vuexData: function (e) {
          this.adPageFlag = !0, this.vuexTotal = e.count, this.billTableData = e.data, this.incomeArr = e.income, this.price = e.price ? Number(e.price).toFixed(2) : 0, this.totalPrice = e.totalprice ? Number(e.totalprice).toFixed(2) : 0, this.$store.commit("setAdFlag", !1), this.first = !1;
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
        this.searchPage(), this.getData();
      }
    },
    u = o,
    d = (a("af3c"), a("2877")),
    h = Object(d["a"])(u, n, r, !1, null, "615a6870", null);
  t["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-615a6870">
.content::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.content::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.content::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.income::v-deep .el-card__body {
  padding: 10px;
  line-height: 20px;
}
.Paid {
  color: green;
}
.Unpaid {
  color: red;
}
.Overdue {
  color: #000;
}
.font-600 {
  font-weight: 600;
}
.mulBtns {
  display: inline-block;
}
.mulBtns .el-button {
  margin-left: 5px;
}
.total-label {
  font-size: 12px;
}
@media screen and (max-width:768px) {
  .mulBtns {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
  }
  .mulBtns .el-button {
    margin-left: 0;
    margin-top: 8px;
  }
}
</style>
