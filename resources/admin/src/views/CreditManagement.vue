<template>
<div class="creditManagement">
  <h2>{{ $lang.credit_management }}</h2>
  <el-tabs @tab-click="handleClick" v-model="activeName">
    <el-tab-pane :label="$lang.records_of_consumption" name="payment">
      <div class="search-box">
        <div>
          <el-button size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </div>
        <div>
          <span class="search-label">{{ $lang.state }}：</span>
          <el-select class="w-150" size="small" :placeholder="$lang.please_choose" @change="changePaymentStatus" v-model="paymentSearch.status">
            <el-option v-for="(e, t, n) in paymentStatusOpt" :key="n" :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
          </el-select>
        </div>
      </div>
      <transition name="el-zoom-in-top">
        <el-form v-show="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="paymentSearch" label-width="85px" size="small">
          <el-form-item :label="$lang.bill_id" prop="invoice_id">
            <el-input :placeholder="$lang.bill_id_tip" v-model="paymentSearch.invoice_id"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.client" prop="">
            <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="paymentSearch.username">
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
          <el-form-item :label="$lang.bills_day" prop="">
            <el-date-picker :style='{   width: "230px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="paymentSearch.paid_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.bill_type">
            <el-select :style='{   width: "200px" }' :placeholder="$lang.select_bill_type" v-model="paymentSearch.type">
              <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.name" :value="e.value" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label=" ">
            <el-button size="mini" type="primary" :loading="btnLoading" @click="paymentSearchHandeClick">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="clearPaymentSearchHandleClick">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </transition>
      <el-table style="width: 100%" :data="tableData" border="" @sort-change="changePaymentSort">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" :label="$lang.bill_num" sortable="custom">
          <template slot-scope="{ row: n }">
            <el-link @click="function (t) {   editBillHandleClick(n.id, n.uid); }">{{ n.id }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.client_name">
          <template slot-scope="{ row: n }">
            <el-link @click="goToView(n.uid)">{{ n.username }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="name" :label="$lang.product">
          <template slot-scope="{ row: n }">
            <el-popover placement="top-start" width="200" trigger="hover">
              <div class="link-primary" @click="function (t) {   editBillHandleClick(n.id, n.uid); }">{{ n.name }}</div>
              <p class="link-primary text-overflow" slot="reference" @click="function (t) {   editBillHandleClick(n.id, n.uid); }">{{ n.name }}</p>
            </el-popover>
          </template>
        </el-table-column>
        <el-table-column prop="subtotal" :label="$lang.sum" sortable="custom"></el-table-column>
        <el-table-column prop="paid_time" :label="$lang.payment_time" sortable="custom">
          <template slot-scope="{ row: a }">&#32;{{ a.paid_time ? $moment(1e3 * a.paid_time).format("YYYY-MM-DD HH:mm:ss") : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="120" sortable="custom">
          <template slot-scope="{ row: n }">
            <div :style='{   color: paymentStatusOpt[n.status] ? paymentStatusOpt[n.status].color : "" }'>{{ paymentStatusOpt[n.status] ? paymentStatusOpt[n.status].name : "" }}</div>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handlePaymentSizeChange" @current-change="handlePaymentCurrentChange"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.payment_history" name="repayment">
      <div class="search-box">
        <div>
          <el-button size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </div>
        <div>
          <span class="search-label">{{ $lang.state }}：</span>
          <el-select class="w-150" size="small" :placeholder="$lang.please_choose" @change="changeRepaymentStatus" v-model="repaymentSearch.payment_status">
            <el-option v-for="(e, t, n) in repaymentStatusOpt" :key="n" :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
          </el-select>
          <span class="search-label">{{ $lang.choose_date }}：</span>
          <el-date-picker size="small" type="month" value-format="yyyy-MM" :placeholder="$lang.choose_date" @change="getRepayment" v-model="repaymentSearch.date"></el-date-picker>
        </div>
      </div>
      <transition name="el-zoom-in-top">
        <el-form v-show="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="repaymentSearch" label-width="85px" size="small">
          <el-form-item :label="$lang.bill_id" prop="invoice_id">
            <el-input :placeholder="$lang.bill_id_tip" v-model="repaymentSearch.invoice_id"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.client" prop="">
            <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearRepaymentUid" @select="handleRepaymentSelect" v-model="repaymentSearch.username">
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
          <el-form-item :label="$lang.bills_day" prop="paid_time">
            <el-date-picker :style='{   width: "230px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="repaymentSearch.paid_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.repayment_date" prop="due_time">
            <el-date-picker :style='{   width: "230px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="repaymentSearch.due_time"></el-date-picker>
          </el-form-item>
          <el-form-item label=" ">
            <el-button size="mini" type="primary" :loading="btnLoading" @click="repaymentSearchHandeClick">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="clearRepaymentSearchHandleClick">{{ $lang.reset }}</el-button>
          </el-form-item>
        </el-form>
      </transition>
      <el-table style="width: 100%" :data="tableData" border="" @sort-change="changeRepaymentSort">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="username" :label="$lang.client_name">
          <template slot-scope="{ row: n }">
            <el-link @click="goToView(n.uid)">{{ n.username }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="id" :label="$lang.order_no" sortable="custom">
          <template slot-scope="{ row: n }">
            <el-link @click="function (t) {   editBillHandleClick(n.id, n.uid); }">{{ n.id }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="subtotal" :label="$lang.amount_due" sortable="custom"></el-table-column>
        <el-table-column prop="paid_amount" :label="$lang.amount_paid" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>&#32;{{ n.prefix }}{{ n.paid_amount }}{{ n.suffix }}&#32;</div>
          </template>
        </el-table-column>
        <el-table-column prop="due_time" :label="$lang.repayment_date" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>
              <p class="mp0">{{ n.due_time ? $moment(1e3 * n.due_time).format("YYYY-MM-DD") : "-" }}</p>
              <p v-if="n.due_days &gt; 0" class="mp0 over-tip">{{ $lang.be_overdue }}{{ n.due_days }}{{ $lang.day }}</p>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="paid_time" :label="$lang.payment_time" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>
              <p>{{ n.paid_time ? $moment(1e3 * n.paid_time).format("YYYY-MM-DD HH:mm:ss") : "-" }}</p>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="120" sortable="custom">
          <template slot-scope="{ row: n }">
            <div :style='{   color: repaymentStatusOpt[n.payment_status] ? repaymentStatusOpt[n.payment_status].color : "" }'>{{ repaymentStatusOpt[n.payment_status] ? repaymentStatusOpt[n.payment_status].name : "" }}</div>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handleRepaymentSizeChange" @current-change="handleRepaymentCurrentChange"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.customer_list" name="customer">
      <div class="search-box">
        <div>
          <el-input class="w-150" size="small" :placeholder="$lang.input_key_words" clearable="" v-model="cumstorSearch.keywords"></el-input>
          <el-button class="ml-5" size="small" icon="el-icon-search" type="primary" :loading="btnLoading" @click="getCustomer">{{ $lang.search }}</el-button>
        </div>
        <div>
          <span class="search-label">{{ $lang.repayment_status_of_the_current_month }}：</span>
          <el-select class="w-150" size="small" :placeholder="$lang.please_choose" @change="changeCustomerStatus" v-model="cumstorSearch.payment_status">
            <el-option v-for="(e, t, n) in cumstorStatusOpt" :key="n" :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
          </el-select>
        </div>
      </div>
      <el-table style="width: 100%" :data="tableData" border="" @sort-change="changeCustomerSort">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="custom">
          <template slot-scope="{ row: n }">
            <el-link @click="goToView(n.id)">{{ n.id }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="username" :label="$lang.client_name">
          <template slot-scope="{ row: n }">
            <el-link @click="goToView(n.id)">{{ n.username }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="phonenumber" :label="$lang.phone_email">
          <template slot-scope="{ row: n }">
            <div>{{ n.phonenumber }}</div>
            <div class="second-row">{{ n.email }}</div>
          </template>
        </el-table-column>
        <el-table-column prop="credit_limit_balance" :label="$lang.current_balance" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>&#32;{{ n.prefix }}{{ n.credit_limit_balance }}{{ n.suffix }}&#32;</div>
          </template>
        </el-table-column>
        <el-table-column prop="credit_limit_unpaid" :label="$lang.amount_to_be_returned" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>&#32;{{ n.prefix }}{{ n.credit_limit_unpaid }}{{ n.suffix }}&#32;</div>
          </template>
        </el-table-column>
        <el-table-column prop="amount_to_be_settled" :label="$lang.outstanding_amount" sortable="custom">
          <template slot-scope="{ row: n }">
            <div>&#32;{{ n.prefix }}{{ n.amount_to_be_settled }}{{ n.suffix }}&#32;</div>
          </template>
        </el-table-column>
        <el-table-column prop="payment_status" :label="$lang.repayment_status_of_the_current_month" width="140" sortable="custom">
          <template slot-scope="{ row: n }">
            <div :style='{   color: cumstorStatusOpt[n.payment_status] ? cumstorStatusOpt[n.payment_status].color : "" }'>{{ cumstorStatusOpt[n.payment_status] ? cumstorStatusOpt[n.payment_status].name : "" }}</div>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handleCustmorSizeChange" @current-change="handleCustmorCurrentChange"></el-pagination>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module f825 in js/CreditManagement~31ecd969.3cad3f33.js:1:7727
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("4de4"), a("d81d"), a("b0c0"), a("ac1f"), a("1276"), a("5530")),
    s = (a("96cf"), a("1da1")),
    o = a("af9c"),
    c = a("48e5"),
    l = a("8879"),
    u = {
      data: function () {
        return {
          typeOptions: [],
          saleOptions: [],
          showSearchArea: !1,
          activeName: "payment",
          tableData: [],
          tableLoading: !1,
          btnLoading: !1,
          pageInfo: {
            page: 1,
            limit: 10,
            total: 0
          },
          paymentSearch: {
            order: "paid_time",
            sort: "desc",
            status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            type: "",
            invoice_id: ""
          },
          paymentStatusOpt: {},
          repaymentSearch: {
            order: "due_time",
            sort: "desc",
            payment_status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            due_time: [],
            date: "",
            invoice_id: ""
          },
          repaymentStatusOpt: {},
          cumstorSearch: {
            order: "id",
            sort: "desc",
            keywords: "",
            payment_status: "ALL"
          },
          cumstorStatusOpt: {}
        };
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) "page" == t && (this.pageInfo.page = JSON.parse(e)["page"]), "limit" == t ? this.pageInfo.page = JSON.parse(e)["limit"] : this.paymentSearch[t] = JSON.parse(e)[t];
      },
      mounted: function () {
        this.searchPage(), this.handleClick();
      },
      methods: {
        changeRepaymentSort: function (e) {
          e.order ? (this.repaymentSearch.order = e.prop, this.repaymentSearch.sort = "descending" == e.order ? "desc" : "asc") : (this.repaymentSearch.order = "due_time", this.repaymentSearch.sort = "desc"), this.getRepayment();
        },
        changeCustomerSort: function (e) {
          e.order ? (this.cumstorSearch.order = e.prop, this.cumstorSearch.sort = "descending" == e.order ? "desc" : "asc") : (this.cumstorSearch.order = "id", this.cumstorSearch.sort = "desc"), this.getCustomer();
        },
        changePaymentSort: function (e) {
          e.order ? (this.paymentSearch.order = e.prop, this.paymentSearch.sort = "descending" == e.order ? "desc" : "asc") : (this.paymentSearch.order = "paid_time", this.paymentSearch.sort = "desc"), this.getPayment();
        },
        searchPage: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["x"])();
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    for (i in r = [], n.type_arr) s = {}, s.name = n.type_arr[i], s.value = i, r.push(s);
                    e.typeOptions = r.filter(function (e) {
                      return "recharge" != e.value && "down" != e.value;
                    }), e.saleOptions = n.salelist;
                  }
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.paymentSearch.username = e.username, this.paymentSearch.uid = e.id);
        },
        handleRepaymentSelect: function (e) {
          "notFound" !== e.type && (this.repaymentSearch.username = e.username, this.repaymentSearch.uid = e.id);
        },
        clearUid: function () {
          this.paymentSearch.uid = "";
        },
        clearRepaymentUid: function () {
          this.paymentSearch.uid = "";
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var r, i, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(o["f"])(e);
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
        handleClick: function () {
          switch (this.tableData = [], this.pageInfo = {
            page: 1,
            limit: 10,
            total: 0
          }, this.paymentSearch = {
            order: "paid_time",
            sort: "desc",
            status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            type: "",
            invoice_id: ""
          }, this.repaymentSearch = {
            order: "due_time",
            sort: "desc",
            payment_status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            due_time: [],
            date: "",
            invoice_id: ""
          }, this.cumstorSearch = {
            order: "id",
            sort: "desc",
            keywords: "",
            payment_status: "ALL"
          }, this.showSearchArea = !1, this.activeName) {
            case "payment":
              this.getPayment();
              break;
            case "repayment":
              this.getRepayment();
              break;
            case "customer":
              this.getCustomer();
              break;
            default:
              break;
          }
        },
        paymentSearchHandeClick: function () {
          this.pageInfo.page = 1, this.getPayment();
        },
        repaymentSearchHandeClick: function () {
          this.pageInfo.page = 1, this.getRepayment();
        },
        clearRepaymentSearchHandleClick: function () {
          this.repaymentSearch = {
            order: "due_time",
            sort: "desc",
            payment_status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            due_time: [],
            date: "",
            invoice_id: ""
          }, this.getRepayment();
        },
        clearPaymentSearchHandleClick: function () {
          this.paymentSearch = {
            order: "paid_time",
            sort: "desc",
            status: "ALL",
            username: "",
            uid: "",
            paid_time: [],
            type: "",
            invoice_id: ""
          };
        },
        changePaymentStatus: function () {
          this.pageInfo.page = 1, this.getPayment();
        },
        changeRepaymentStatus: function () {
          this.pageInfo.page = 1, this.getRepayment();
        },
        getPayment: function () {
          var e = this;
          this.paymentSearch.invoice_id = this.paymentSearch.invoice_id || void 0, this.paymentSearch.username = this.paymentSearch.username || void 0, this.paymentSearch.uid = this.paymentSearch.uid || void 0, this.paymentSearch.type = this.paymentSearch.type || void 0, this.paymentSearch.paid_time = this.paymentSearch.paid_time.map(function (e) {
            return e / 1e3;
          });
          var t = Object(i["a"])({
            page: this.pageInfo.page,
            limit: this.pageInfo.limit
          }, this.paymentSearch);
          "ALL" === t.status && delete t.status, this.tableLoading = !0, this.btnLoading = !0, this.$urlUpdate(t, location.href, this.$route.query), Object(c["c"])(t).then(function (t) {
            e.paymentSearch.paid_time = e.paymentSearch.paid_time.map(function (e) {
              return 1e3 * e;
            }), 200 === t.data.status ? (e.paymentStatusOpt["ALL"] = {
              name: "全部",
              color: "#808080"
            }, Object.assign(e.paymentStatusOpt, t.data.invoice_status), e.tableData = t.data.invoices, e.pageInfo.total = t.data.count) : e.$message.error(t.data.msg), e.tableLoading = !1, e.btnLoading = !1;
          });
        },
        handlePaymentSizeChange: function (e) {
          this.pageInfo.limit = e, this.pageInfo.page = 1, this.getPayment();
        },
        handlePaymentCurrentChange: function (e) {
          this.pageInfo.page = e, this.getPayment();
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
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        getRepayment: function () {
          var e = this;
          this.repaymentSearch.invoice_id = this.repaymentSearch.invoice_id || void 0, this.repaymentSearch.date = this.repaymentSearch.date || void 0, this.repaymentSearch.username = this.repaymentSearch.username || void 0, this.repaymentSearch.uid = this.repaymentSearch.uid || void 0, this.repaymentSearch.paid_time = this.repaymentSearch.paid_time.map(function (e) {
            return e / 1e3;
          }), this.repaymentSearch.due_time = this.repaymentSearch.due_time.map(function (e) {
            return e / 1e3;
          });
          var t = Object(i["a"])({
            page: this.pageInfo.page,
            limit: this.pageInfo.limit
          }, this.repaymentSearch);
          "ALL" === t.payment_status && delete t.payment_status, this.tableLoading = !0, this.btnLoading = !0, Object(c["d"])(t).then(function (t) {
            e.repaymentSearch.paid_time = e.repaymentSearch.paid_time.map(function (e) {
              return 1e3 * e;
            }), e.repaymentSearch.due_time = e.repaymentSearch.due_time.map(function (e) {
              return 1e3 * e;
            }), 200 === t.data.status ? (e.repaymentStatusOpt["ALL"] = {
              name: "全部",
              color: "#808080"
            }, Object.assign(e.repaymentStatusOpt, t.data.credit_limit_invoice_status), e.tableData = t.data.invoices, e.pageInfo.total = t.data.count) : e.$message.error(t.data.msg), e.tableLoading = !1, e.btnLoading = !1;
          });
        },
        handleRepaymentSizeChange: function (e) {
          this.pageInfo.limit = e, this.pageInfo.page = 1, this.getRepayment();
        },
        handleRepaymentCurrentChange: function (e) {
          this.pageInfo.page = e, this.getRepayment();
        },
        getCustomer: function () {
          var e = this,
            t = Object(i["a"])({
              page: this.pageInfo.page,
              limit: this.pageInfo.limit
            }, this.cumstorSearch);
          "ALL" === t.payment_status && delete t.payment_status, this.tableLoading = !0, Object(c["a"])(t).then(function (t) {
            200 === t.data.status ? (e.cumstorStatusOpt["ALL"] = {
              name: "全部",
              color: "#808080"
            }, Object.assign(e.cumstorStatusOpt, t.data.credit_limit_invoice_status), e.tableData = t.data.list, e.pageInfo.total = t.data.total) : e.$message.error(t.data.msg), e.tableLoading = !1;
          });
        },
        handleCustmorSizeChange: function (e) {
          this.pageInfo.limit = e, this.pageInfo.page = 1, this.getCustomer();
        },
        handleCustmorCurrentChange: function (e) {
          this.pageInfo.page = e, this.getCustomer();
        },
        changeCustomerStatus: function () {
          this.pageInfo.page = 1, this.getCustomer();
        }
      },
      computed: {},
      watch: {}
    },
    p = u,
    d = (a("90ec"), a("2877")),
    m = Object(d["a"])(p, n, r, !1, null, "72a4f0bf", null);
  t["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-72a4f0bf">
.mp0 {
  margin: 0;
  padding: 0;
}
.ml-5 {
  margin-left: 5px;
}
.w-150 {
  width: 150px;
}
.search-box {
  margin-bottom: 10px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.search-label {
  display: inline-block;
  width: 100px;
  text-align: right;
  font-size: 14px;
  color: #333;
}
.over-tip {
  font-size: 12px;
  color: #d9001b;
}
.second-row {
  color: #999;
}
.text-overflow {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.link-primary {
  color: #2f54ea;
  cursor: pointer;
}
.link-primary:hover {
  -webkit-text-decoration: c;
  text-decoration: c;
}
</style>
