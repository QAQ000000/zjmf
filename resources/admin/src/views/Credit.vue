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
    l = (i("a9e3"), i("c600")),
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
        adSearch: async function (page) {
          const params = Object.assign({}, this.$route.query);
          params.page = page;
          params.table = this.$route.query.type;
          params.limit = Number(localStorage.getItem("limit")) || 50;
          const {data} = await Object(c["a"])(params);
          this.billTableData = data.data;
          this.vuexTotal = data.count;
          this.btnLoading = false;
          const query = JSON.parse(JSON.stringify(this.$route.query));
          query.page = page;
          delete query.request_time;
          this.$router.replace({query});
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
        querySearchAsync: async function (query, callback) {
          const {data} = await Object(d["f"])(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        searchPage: async function () {
          const {data} = await Object(u["x"])();
          if (data.status === 200) {
            const types = [];
            for (const value in data.type_arr) {
              types.push({name: data.type_arr[value], value});
            }
            this.typeOptions = types;
            this.usernameOptions = data.user;
            this.saleOptions = data.salelist;
            this.paymentOptions = data.gateway;
            this.pay_statusOptions = data.invoice_payment_status;
          }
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
        getData: async function () {
          this.billTableData = [];
          this.tableLoading = true;
          for (const field of ["payment", "status", "total_small", "total_big", "create_time", "due_time", "paid_time"]) {
            this.search[field] = this.search[field] || undefined;
          }
          const {data} = await Object(l["g"])(this.search);
          if (data.status === 200) {
            this.total = data.count;
            this.billTableData = data.invoices;
            this.incomeArr = data.income;
            this.price = data.price ? Number(data.price).toFixed(2) : 0;
            this.totalPrice = data.totalprice ? Number(data.totalprice).toFixed(2) : 0;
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
        // @include ./Credit/bill-actions.js
        handleSizeChange: async function (limit) {
          this.search.limit = limit;
          this.getData();
        },
        handleSizeChangeAr: function (e) {
          this.logsize = e, this.creditLimitLog();
        },
        handleCurrentChangeAr: function (e) {
          this.logpage = e, this.creditLimitLog();
        },
        handleSizeChange1: async function (limit) {
          this.ordersize = limit;
          this.showDialogOrderVisible(this.invoicedetail.invoice_id);
        },
        handleCurrentChange: async function (page) {
          this.search.page = page;
          this.getData();
        },
        handleCurrentChange1: async function (page) {
          this.orderpage = page;
          this.showDialogOrderVisible(this.invoicedetail.invoice_id);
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
        creditLimit: async function () {
          this.pageloding = true;
          const {data} = await Object(l["c"])(Number(this.$route.query.id));
          if (data.status !== 200) {
            this.$message({type: "error", message: data.msg});
            this.pageloding = false;
            return;
          }
          if (data.user.this_month_bill) {
            data.user.this_month_bill.due_time = this.formatDate(1e3 * data.user.this_month_bill.due_time);
            data.user.this_month_bill.create_time = this.formatDate(1e3 * data.user.this_month_bill.create_time);
          }
          if (data.user) this.pageloding = false;
          this.creditLimitData = data.user;
          this.credit_limit_config = data.credit_limit_config;
          this.form.credit_line = data.credit_limit_config.shd_credit_limit_amount;
          this.form.term = data.credit_limit_config.shd_credit_limit_bill_repayment_period;
          this.form.days = Number(data.credit_limit_config.shd_credit_limit_bill_generation_date);
        },
        getPersonDetail: async function () {
          const {data} = await Object(l["b"])(Number(this.$route.query.id));
          if (data.status === 400) this.$message({type: "error", message: data.msg});
          this.certifiInfo = data.certifi_message;
        },
        showdialogFormVisible: function () {
          this.dialogFormVisible = !1, this.open();
        },
        MsgCreditLimit: async function () {
          const {data} = await Object(l["a"])({
            uid: this.$route.query.id,
            credit_limit: this.form.credit_line,
            bill_generation_date: this.form.days,
            bill_repayment_period: this.form.term
          });
          if (data.status === 200) {
            this.$message({type: "success", message: this.$lang.credit_enable_success});
          } else {
            this.$message({type: "error", message: data.msg});
          }
          this.creditLimit();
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
