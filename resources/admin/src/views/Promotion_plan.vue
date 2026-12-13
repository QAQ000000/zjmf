<template>
<div class="sales">
  <el-tabs @tab-click="changeTab" v-model="activeName">
    <!-- @include ./Promotion_plan/registration-records.html -->
    <!-- @include ./Promotion_plan/order-records.html -->
    <!-- @include ./Promotion_plan/withdrawal-records.html -->
    <!-- @include ./Promotion_plan/customer-settings.html -->
  </el-tabs>
</div>
</template>

<script>
// Baseline module 479b in js/promotionPlan~31ecd969.f103552d.js:1:2260
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("99af"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("3d8d"),
    l = a("2fd6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.promotion_plan
      },
      data: function () {
        return {
          tableLoading04: !1,
          tableLoading03: !1,
          tableLoading02: !1,
          showSearchArea2: !1,
          showSearchArea4: !1,
          id: this.$route.query.id,
          affiliateTypeSelectOptions: [{
            type: 1,
            name: this.$lang.fixed_amount
          }, {
            type: 2,
            name: this.$lang.percentage
          }],
          statusSelectOption: [{
            id: 1,
            name: this.$lang.to_audit
          }, {
            id: 2,
            name: this.$lang.pass
          }, {
            id: 3,
            name: this.$lang.refuse
          }],
          isEnabledChecked: !1,
          isEnabledCheckedOrder: !1,
          isAuthenticationChecked: !1,
          isReorderChecked: !1,
          isReorderCheckedOrder: !1,
          isRenewChecked: !1,
          isRenewCheckedOrder: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
          activeName: "ladder",
          toData: [],
          title: [this.$lang.our_product, this.$lang.product_of_choice],
          dialogVis: !1,
          ladderVis: !1,
          isEdit: !1,
          isAdd: !1,
          isLadderEdit: !1,
          isLadderAdd: !1,
          tableData: [],
          tableData02: [],
          tableData03: [],
          tableData04: [],
          pageInfo: {
            total: 0,
            limit: Number(localStorage.getItem("limit")) || 50,
            currentPage: 1
          },
          pageInfo2: {
            id: this.id,
            username: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          pageInfo3: {
            id: this.id,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          pageInfo4: {
            id: this.id,
            user_nickname: void 0,
            status: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          total02: 1,
          total03: 1,
          total04: 1,
          dataFormData: {},
          dataUserFormData: {},
          initdataFormData: {},
          initdataUserFormData: {},
          ladderFormData: {
            turnover: void 0,
            bates: void 0
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
            affiliate_renew: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_reorder: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_delay_commission: [{
              required: !0,
              message: this.$lang.enter_defer_payment_day,
              trigger: "blur"
            }],
            affiliate_withdraw: [{
              required: !0,
              message: this.$lang.enter_minimum_withdrawal_amount,
              trigger: "blur"
            }],
            affiliate_cookie: [{
              required: !0,
              message: this.$lang.enter_cookie,
              trigger: "blur"
            }],
            affiliate_bates: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_bonusde_posit: [{
              required: !0,
              message: this.$lang.fill_activation_gift,
              trigger: "blur"
            }],
            affiliate_renew_type: [{
              required: !0,
              message: this.$lang.select_second_type,
              trigger: "change"
            }],
            affiliate_type: [{
              required: !0,
              message: this.$lang.select_referral_plan,
              trigger: "change"
            }],
            affiliate_reorder_type: [{
              required: !0,
              message: this.$lang.select_second_order_proportion_type,
              trigger: "change"
            }]
          },
          addRules: {
            turnover: [{
              required: !0,
              message: this.$lang.enter_turnover,
              trigger: "blur"
            }],
            bates: [{
              required: !0,
              message: this.$lang.enter_commission,
              trigger: "blur"
            }]
          },
          pidsOptions: [],
          btnLoading: !1
        };
      },
      methods: {
        refoundMoney: function (e) {
          var t = e.refound.split(",");
          return "".concat(t[0]).concat(e.suffix, " , ").concat(t[1]).concat(e.suffix);
        },
        companyNameAndUserName: function (e) {
          return e.companyname ? "".concat(e.username, "(").concat(e.companyname, ")") : e.username;
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          }), this.$route.query.id = e;
        },
        statusText: function (e) {
          switch (e) {
            case 1:
              return this.$lang.to_audit;
            case 2:
              return this.$lang.pass;
            case 3:
              return this.$lang.refuse;
            default:
              return "";
          }
        },
        statusTextOrder: function (e) {
          switch (e) {
            case "Pending":
              return this.$lang.period_of_delay;
            default:
              return "";
          }
        },
        typeFormatter: function (e) {
          var t = parseInt(e.type);
          switch (t) {
            case 1:
              return this.$lang.remain_sum;
            case 2:
              return this.$lang.only_record;
            case 3:
              return this.$lang.water_support;
            default:
              return "";
          }
        },
        clearSearchHandleClick2: function () {
          this.pageInfo2.page = 1, this.pageInfo2.limit = 50, this.pageInfo2.username = void 0, this.pageInfo2.sort = "desc", this.getUserSettingList();
        },
        clearSearchHandleClick4: function () {
          this.pageInfo4.page = 1, this.pageInfo4.limit = 50, this.pageInfo4.status = void 0, this.pageInfo4.user_nickname = void 0, this.pageInfo4.sort = "desc", this.getUserGetMoneyRecordList();
        },
        searchHandeClick2: function () {
          this.showSearchArea2 = !1, this.getUserSettingList();
        },
        searchHandeClick4: function () {
          this.showSearchArea4 = !1, this.getUserGetMoneyRecordList();
        },
        changeTab: function (e) {
          "ladder" === e.paneName ? this.getUserSettingList() : "record" === e.paneName ? this.getUserBuyRecordList() : "tixian" === e.paneName ? this.getUserGetMoneyRecordList() : "grouping" === e.paneName && this.getData();
        },
        getUserGetMoneyRecordList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading04 = !0, e.pageInfo4.id = e.id, t.next = 4, Object(l["f"])(e.pageInfo4);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData04 = r.data, e.total04 = r.total), e.tableLoading04 = !0;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getUserSettingList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.pageInfo2, location.href, e.$route.query), e.tableLoading02 = !0, e.pageInfo2.id = e.id, t.next = 5, Object(l["e"])(e.pageInfo2);
                case 5:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData02 = r.data, e.total02 = r.total), e.tableLoading02 = !1;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getUserBuyRecordList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading03 = !0, e.pageInfo3.id = e.id, t.next = 4, Object(l["g"])(e.pageInfo3);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData03 = r.data, e.total03 = r.total), e.tableLoading03 = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLadder: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["e"])(e.pageInfo2);
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.tableData02 = r.list, e.pageInfo2.total02 = r.total;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        ReorderChecked: function (e) {
          this.isReorderChecked = e, e ? (this.isReorderCheckedOrder = !1, this.dataFormData.affiliate_reorder_type = 0) : (this.isReorderCheckedOrder = !0, this.dataFormData.affiliate_reorder_type = 1);
        },
        ReorderCheckedOrder: function (e) {
          this.isReorderCheckedOrder = e, e ? (this.isReorderChecked = !1, this.dataFormData.affiliate_reorder_type = 1) : (this.isReorderChecked = !0, this.dataFormData.affiliate_reorder_type = 0);
        },
        EnabledChecked: function (e) {
          this.isEnabledChecked = e, e ? (this.isEnabledCheckedOrder = !1, this.dataFormData.affiliate_enabled = 0) : (this.isEnabledCheckedOrder = !0, this.dataFormData.affiliate_enabled = 1);
        },
        EnabledCheckedOrder: function (e) {
          this.isEnabledCheckedOrder = e, e ? (this.isEnabledChecked = !1, this.dataFormData.affiliate_enabled = 1) : (this.isEnabledChecked = !0, this.dataFormData.affiliate_enabled = 0);
        },
        RenewChecked: function (e) {
          this.isRenewChecked = e, e ? (this.isRenewCheckedOrder = !1, this.dataFormData.affiliate_is_renew = 0) : (this.isRenewCheckedOrder = !0, this.dataFormData.affiliate_is_renew = 1);
        },
        RenewCheckedOrder: function (e) {
          this.isRenewCheckedOrder = e, e ? (this.isRenewChecked = !1, this.dataFormData.affiliate_is_renew = 1) : (this.isRenewChecked = !0, this.dataFormData.isRenewChecked = 0);
        },
        isStratUse: function (e) {
          return 0 === parseInt(e);
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, t.next = 3, Object(l["d"])(a);
                case 3:
                  r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (null !== n.data && (e.dataFormData = n.data, e.initdataFormData = n.data, e.initdataUserFormData = n.datauser, e.isEnabledChecked = e.isStratUse(e.dataFormData.affiliate_enabled), e.isEnabledCheckedOrder = !e.isEnabledChecked, e.isAuthenticationChecked = e.isStratUse(e.dataFormData.affiliate_is_authentication), e.isReorderChecked = e.isStratUse(e.dataFormData.affiliate_is_reorder), e.isReorderCheckedOrder = !e.isStratUse(e.dataFormData.affiliate_is_reorder), e.isRenewChecked = e.isStratUse(e.dataFormData.affiliate_is_renew), e.isRenewCheckedOrder = !e.isRenewChecked, 0 === e.dataFormData.affiliate_type || "" === e.dataFormData.affiliate_type || void 0 === e.dataFormData.affiliate_type ? e.dataFormData.affiliate_type = void 0 : e.dataFormData.affiliate_type = parseInt(e.dataFormData.affiliate_type), 0 === e.dataFormData.affiliate_reorder_type || "" === e.dataFormData.affiliate_reorder_type || void 0 === e.dataFormData.affiliate_reorder_type ? e.dataFormData.affiliate_reorder_type = void 0 : e.dataFormData.affiliate_reorder_type = parseInt(e.dataFormData.affiliate_reorder_type), 0 === e.dataFormData.affiliate_renew_type || "" === e.dataFormData.affiliate_renew_type || void 0 === e.dataFormData.affiliate_renew_type ? e.dataFormData.affiliate_renew_type = void 0 : e.dataFormData.affiliate_renew_type = parseInt(e.dataFormData.affiliate_renew_type)), null !== n.datauser && (e.dataUserFormData = n.datauser));
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo2.limit = e, t.getUserSettingList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.page = e, t.getUserSettingList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange03: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo3.limit = e, t.getUserBuyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange03: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo3.page = e, t.getUserBuyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange04: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.limit = e, t.getUserGetMoneyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange04: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.page = e, t.getUserGetMoneyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        // @include ./Promotion_plan/customer-settings.js
        submitForm: function () {
          this.submitUseraffi();
        },
        submitForm2: function () {
          this.editMoney();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        // @include ./Promotion_plan/commission-ladders.js
        resetForm: function () {
          this.$refs.tab1elForm.resetFields();
        },
        resetForm2: function () {
          this.dataUserFormData.balance = void 0, this.dataUserFormData.withdrawn = void 0;
        },
        sortChange4: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData(this.search);
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.pageInfo2[t] = JSON.parse(e)[t];
        this.getUserSettingList();
      }
    },
    c = o,
    d = (a("6a6c"), a("2877")),
    u = Object(d["a"])(c, r, n, !1, null, "00272f56", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-00272f56" src="./Promotion_plan/promotion-plan.css"></style>
