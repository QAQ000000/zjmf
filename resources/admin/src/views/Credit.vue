<template>
<div>
  <div v-if="!creditLimitData &amp;&amp; pageloding" style="text-align: center; line-height: 500px" slot="empty">
    <span><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
  </div>
  <div v-if="!(creditLimitData || pageloding)" style="text-align: center; line-height: 500px" slot="empty">
    <span>&#32;{{ $lang.no_data }}&#32;</span>
  </div>
  <div v-if="0 == creditLimitData.is_open_credit_limit" class="creadit_main">
    <div class="creadit_content_wrapper">
      <section class="creadit_main_info">
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.real_name }}</span>
          <span class="main_info_certification">{{ creditLimitData.certify ? $lang.individual_certified : $lang.unverified }}</span>
        </div>
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.mobile_bind }}</span>
          <span class="fz-12 color-333">{{ creditLimitData.phonenumber ? creditLimitData.phonenumber : $lang.no_bind }}</span>
        </div>
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.email_address }}</span>
          <span class="fz-12 color-333">{{ creditLimitData.email ? creditLimitData.email : $lang.no_bind }}</span>
        </div>
        <div class="main_info_btn">
          <el-button type="primary w-100 h-100" :loading="enableLoading" @click="enableCredit">{{ $lang.enable_credit }}</el-button>
        </div>
      </section>
      <section class="creadit_img">
        <img src="img/credit.70f14354.png" alt="">
      </section>
    </div>
  </div>
  <el-dialog title="启用信用额" :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event">
    <div style="padding-bottom: 10px">{{ $lang.enter_credit_date }}</div>
    <div style="padding-bottom: 15px">{{ $lang.line_credit }}<el-input style="width: 180px" value="" placeholder="" v-model="form.credit_line"></el-input></div>
    <div style="padding-bottom: 15px">{{ $lang.month_bill_date }}&#32;<el-select style="width: 90px" placeholder="" v-model="form.days"><el-option v-for="(e, t) in days" :key="t" :label="e.label" :value="e.value"></el-option></el-select></div>
    <div>{{ $lang.bill_repayment_period }}&#32;<el-input style="width: 60px" value="5" placeholder="" v-model="form.term"></el-input>{{ $lang.day }}</div>
    <div class="dialog-footer" slot="footer">
      <el-button type="primary" @click="showdialogFormVisible">{{ $lang.submit }}</el-button>
      <el-button @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <customerUserCredit v-if="1 == creditLimitData.is_open_credit_limit" :creditLimitData="creditLimitData" :certifiInfo="certifiInfo" @childClik="childClik"></customerUserCredit>
</div>
</template>

<legacy-template index="1">
<!-- @include ./Credit/credit-dialogs-and-bills.html -->
</legacy-template>

<script>
// Baseline module 6334 in js/CustomerCredit~31ecd969.d065358f.js:1:817
export default function (e, t, i) {
  "use strict";

  i.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    r = (i("a9e3"), i("96cf"), i("1da1")),
    l = i("c600"),
    s = __adminRender1,
    o = __adminStaticRenderFns1,
    c = (i("4160"), i("d81d"), i("b0c0"), i("b680"), i("ac1f"), i("5319"), i("841c"), i("4c53"), i("159b"), i("dd77")),
    d = i("af9c"),
    u = i("8879"),
    m = {
      metaInfo: {
        title: window.zjmf_cw_lang.bill_management
      },
      props: ["creditLimitData", "certifiInfo"],
      data: function () {
        return {
          chuyidue_time: [],
          chuyicreate_time: [],
          invoice_status: [{
            value: "Cancelled",
            label: this.$lang.be_cancelled
          }, {
            value: "Paid",
            label: this.$lang.pay_have
          }, {
            value: "Unpaid",
            label: this.$lang.pay_not
          }],
          orderDetail: [],
          logType: [{
            value: "Change Credit Limit",
            label: this.$lang.quota_adjustment
          }, {
            value: "Change Bill Time",
            label: this.$lang.bill_time_adjustment
          }],
          logSearch: {
            type: "",
            keywords: "",
            selectTime: "",
            end_time: "",
            start_time: ""
          },
          orderpage: 1,
          ordersize: 10,
          logpage: 1,
          logsize: 10,
          limitLogData: "",
          creditForm: {
            uid: this.$parent.uid,
            credit_limit: 2e3,
            bill_generation_date: 7,
            bill_repayment_period: 15
          },
          dialogOrderVisible: !1,
          dialogTime: !1,
          dialogTableVisible: !1,
          orderDetailLoading: !1,
          dialogFormVisible: !1,
          tableLoading: !1,
          limitLogLoading: !1,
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
          paymentOptions: [],
          search: {
            page: 1,
            uid: this.$parent.uid,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            payment: void 0,
            status: void 0,
            total_small: void 0,
            total_big: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            subtotal_small: void 0,
            subtotal_big: void 0
          },
          total: 0,
          billTableData: [],
          selectedTableDataIds: [],
          incomeArr: [],
          btnLoading: !1,
          price: 0,
          totalPrice: 0,
          selectedPrice: 0,
          invoicedetail: {
            invoice_id: "",
            sort: "desc",
            payment: void 0,
            order: "",
            status: "",
            create_time: [],
            due_time: [],
            subtotal_small: "",
            subtotal_big: ""
          },
          days: []
        };
      },
      filters: {},
      methods: {
        init: function () {
          var e = new Date(),
            t = e.getDate();
          this.initSelectYear(t);
        },
        initSelectYear: function (e) {
          this.days = [];
          for (var t = new Date(), i = t.getFullYear(), a = t.getMonth() + 1, n = new Date(i, a, 0), r = n.getDate(), l = 0; l < r; l++) this.days.push({
            value: l + 1,
            label: l + 1 + "日"
          });
        },
        orderSortChange: function (e, t, i) {
          this.invoicedetail.order = e.prop, "ascending" === e.order ? this.invoicedetail.sort = "asc" : this.invoicedetail.sort = "desc", this.showDialogOrderVisible(this.invoicedetail.invoice_id);
        },
        searchinvoicedetailClick: function () {
          this.invoicedetail.sort = "desc", this.invoicedetail.payment = void 0, this.invoicedetail.order = void 0, this.invoicedetail.status = void 0, this.invoicedetail.create_time = [], this.invoicedetail.due_time = [], this.invoicedetail.subtotal_small = void 0, this.invoicedetail.subtotal_big = void 0, this.showDialogOrderVisible(this.invoicedetail.invoice_id);
        },
        // @include ./Credit/credit-account-actions.js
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
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r, l;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return a = {}, Object.assign(a, t.$route.query), a.page = e, a.table = t.$route.query.type, a.limit = Number(localStorage.getItem("limit")) || 50, i.next = 7, Object(c["a"])(a);
                case 7:
                  n = i.sent, r = n.data, t.billTableData = r.data, t.vuexTotal = r.count, t.btnLoading = !1, l = JSON.parse(JSON.stringify(t.$route.query)), l.page = e, delete l.request_time, t.$router.replace({
                    query: l
                  });
                case 16:
                case "end":
                  return i.stop();
              }
            }, i);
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
          var i = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var n, r, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(d["f"])(e);
                case 2:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return i.$message.error(r.msg), a.abrupt("return");
                case 7:
                  r.data.length ? t(r.data) : (l = [{
                    username: i.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(l));
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        searchPage: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a, n, r, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["x"])();
                case 2:
                  if (i = t.sent, a = i.data, 200 === a.status) {
                    for (r in n = [], a.type_arr) l = {}, l.name = a.type_arr[r], l.value = r, n.push(l);
                    e.typeOptions = n, e.usernameOptions = a.user, e.saleOptions = a.salelist, e.paymentOptions = a.gateway, e.pay_statusOptions = a.invoice_payment_status;
                  }
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        searchLog: function () {
          this.limitLogData = "", this.limitLogLoading = !0, this.logSearch.start_time = this.logSearch.selectTime[0] / 1e3, this.logSearch.end_time = this.logSearch.selectTime[1] / 1e3, this.showSearchArea = !1, this.creditLimitLog();
        },
        clearLog: function () {
          this.limitLogData = "", this.limitLogLoading = !0, this.logSearch.type = "", this.logSearch.keywords = "", this.logSearch.start_time = "", this.logSearch.end_time = "", this.logSearch.selectTime = "", this.showSearchArea = !1, this.creditLimitLog();
        },
        formatDate: function (e) {
          if ("undefined" === typeof e) return "";
          var t = new Date(parseInt(e)),
            i = t.getFullYear(),
            a = t.getMonth() + 1;
          a = a < 10 ? "0" + a : a;
          var n = t.getDate();
          return n = n < 10 ? "0" + n : n, i + "-" + a + "-" + n;
        },
        searchHandeClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.search.due_time = [], this.search.create_time = [], this.chuyicreate_time && (this.search.create_time = this.chuyicreate_time.map(function (e) {
            return e / 1e3;
          })), this.chuyidue_time && (this.search.due_time = this.chuyidue_time.map(function (e) {
            return e / 1e3;
          })), this.showSearchArea = !1, this.getData();
        },
        cleardeilsSearchClick: function () {},
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.uid = this.$parent.uid, this.search.limit = 50, this.search.order = "id", this.search.sort = "desc", this.search.payment = void 0, this.search.status = void 0, this.search.total_small = void 0, this.search.total_big = void 0, this.search.create_time = void 0, this.chuyicreate_time = [], this.chuyidue_time = [], this.search.due_time = void 0, this.search.paid_time = void 0, this.search.subtotal_small = void 0, this.search.subtotal_big = void 0, this.getData();
        },
        getData: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.billTableData = [], e.tableLoading = !0, e.search.payment = e.search.payment || void 0, e.search.status = e.search.status || void 0, e.search.total_small = e.search.total_small || void 0, e.search.total_big = e.search.total_big || void 0, e.search.create_time = e.search.create_time || void 0, e.search.due_time = e.search.due_time || void 0, e.search.paid_time = e.search.paid_time || void 0, t.next = 11, Object(l["g"])(e.search);
                case 11:
                  i = t.sent, a = i.data, 200 === a.status && (e.total = a.count, e.billTableData = a.invoices, e.incomeArr = a.income, e.price = a.price ? Number(a.price).toFixed(2) : 0, e.totalPrice = a.totalprice ? Number(a.totalprice).toFixed(2) : 0), e.btnLoading = !1, e.tableLoading = !1;
                case 16:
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
        // @include ./Credit/bill-actions.js
        handleSizeChange: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.search.limit = e, t.getData();
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleSizeChangeAr: function (e) {
          this.logsize = e, this.creditLimitLog();
        },
        handleCurrentChangeAr: function (e) {
          this.logpage = e, this.creditLimitLog();
        },
        handleSizeChange1: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.ordersize = e, t.showDialogOrderVisible(t.invoicedetail.invoice_id);
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.search.page = e, t.getData();
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleCurrentChange1: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.orderpage = e, t.showDialogOrderVisible(t.invoicedetail.invoice_id);
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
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
        this.searchPage(), this.getData(), this.creditLimitLog(this.logpage, this.logsize), this.init();
      }
    },
    g = m,
    _ = (i("2c2e"), i("2877")),
    p = Object(_["a"])(g, s, o, !1, null, "0236ef30", null),
    h = p.exports,
    f = {
      components: {
        customerUserCredit: h
      },
      data: function () {
        return {
          pageloding: !1,
          uid: this.$route.query.id,
          creditLimitData: "",
          certifiInfo: "",
          dialogFormVisible: !1,
          enableLoading: !1,
          form: {
            credit_line: "",
            term: "",
            days: ""
          },
          days: [],
          credit_limit_config: {}
        };
      },
      created: function () {
        this.getPersonDetail(), this.creditLimit(), this.init();
      },
      mounted: function () {},
      methods: {
        enableCredit: function () {
          "1" == this.credit_limit_config.shd_credit_limit ? this.dialogFormVisible = !0 : this.$message.error(this.$lang.xye_switch_credit);
        },
        init: function () {
          var e = new Date(),
            t = e.getDate();
          this.initSelectYear(t);
        },
        initSelectYear: function (e) {
          this.days = [];
          for (var t = new Date(), i = t.getFullYear(), a = t.getMonth() + 1, n = new Date(i, a, 0), r = n.getDate(), l = 0; l < r; l++) this.days.push({
            value: l + 1,
            label: l + 1 + this.$lang.day
          });
        },
        childClik: function () {
          this.creditLimit();
        },
        creditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.pageloding = !0, t.next = 3, Object(l["c"])(Number(e.$route.query.id));
                case 3:
                  if (i = t.sent, a = i.data, 200 === a.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message({
                    type: "error",
                    message: a.msg
                  }), e.pageloding = !1, t.abrupt("return");
                case 9:
                  a.user.this_month_bill && (a.user.this_month_bill.due_time = e.formatDate(1e3 * a.user.this_month_bill.due_time), a.user.this_month_bill.create_time = e.formatDate(1e3 * a.user.this_month_bill.create_time)), a.user && (e.pageloding = !1), e.creditLimitData = a.user, e.credit_limit_config = a.credit_limit_config, e.form.credit_line = a.credit_limit_config.shd_credit_limit_amount, e.form.term = a.credit_limit_config.shd_credit_limit_bill_repayment_period, e.form.days = Number(a.credit_limit_config.shd_credit_limit_bill_generation_date);
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getPersonDetail: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["b"])(Number(e.$route.query.id));
                case 2:
                  i = t.sent, a = i.data, 400 === a.status && e.$message({
                    type: "error",
                    message: a.msg
                  }), e.certifiInfo = a.certifi_message;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        showdialogFormVisible: function () {
          this.dialogFormVisible = !1, this.open();
        },
        MsgCreditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return i = e, a = {
                    id: e.$route.query.id
                  }, t.next = 4, Object(l["a"])({
                    uid: a.id,
                    credit_limit: e.form.credit_line,
                    bill_generation_date: e.form.days,
                    bill_repayment_period: e.form.term
                  });
                case 4:
                  n = t.sent, r = n.data, 200 === r.status ? e.$message({
                    type: "success",
                    message: e.$lang.credit_enable_success
                  }) : e.$message({
                    type: "error",
                    message: r.msg
                  }), i.creditLimit();
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        open: function () {
          var e = this;
          this.$confirm(this.$lang.click_enable_credit, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            e.MsgCreditLimit();
          }).catch(function () {});
        },
        formatDate: function (e) {
          if ("undefined" === typeof e) return "";
          var t = new Date(parseInt(e)),
            i = t.getFullYear(),
            a = t.getMonth() + 1;
          a = a < 10 ? "0" + a : a;
          var n = t.getDate();
          return n = n < 10 ? "0" + n : n, i + "-" + a + "-" + n;
        }
      },
      computed: {},
      watch: {}
    },
    b = f,
    v = (i("8e94"), Object(_["a"])(b, a, n, !1, null, "46bdf582", null));
  t["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-0236ef30" src="./Credit/credit-bills.css"></style>

<style scoped data-scope="data-v-46bdf582" src="./Credit/credit-overview.css"></style>
