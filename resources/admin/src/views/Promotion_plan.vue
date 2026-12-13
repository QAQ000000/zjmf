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
    n = __adminStaticRenderFns0;
  a("99af"), a("a9e3"), a("ac1f"), a("841c"), a("1276");
  var i = a("3d8d"),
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
        getUserGetMoneyRecordList: async function () {
          this.tableLoading04 = true;
          this.pageInfo4.id = this.id;
          const {data} = await (0, l.f)(this.pageInfo4);
          if (data.status === 200) {
            this.tableData04 = data.data;
            this.total04 = data.total;
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading04 = true;
        },
        getUserSettingList: async function () {
          this.$urlUpdate(this.pageInfo2, location.href, this.$route.query);
          this.tableLoading02 = true;
          this.pageInfo2.id = this.id;
          const {data} = await (0, l.e)(this.pageInfo2);
          if (data.status === 200) {
            this.tableData02 = data.data;
            this.total02 = data.total;
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading02 = false;
        },
        getUserBuyRecordList: async function () {
          this.tableLoading03 = true;
          this.pageInfo3.id = this.id;
          const {data} = await (0, l.g)(this.pageInfo3);
          if (data.status === 200) {
            this.tableData03 = data.data;
            this.total03 = data.total;
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading03 = false;
        },
        getLadder: async function () {
          const {data} = await (0, i.e)(this.pageInfo2);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData02 = data.list;
          this.pageInfo2.total02 = data.total;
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
        getData: async function () {
          const {data: result} = await (0, l.d)({id: this.id});
          if (result.status !== 200) {
            this.$message.error(result.msg);
            return;
          }
          if (result.data !== null) {
            this.dataFormData = result.data;
            this.initdataFormData = result.data;
            this.initdataUserFormData = result.datauser;
            this.isEnabledChecked = this.isStratUse(this.dataFormData.affiliate_enabled);
            this.isEnabledCheckedOrder = !this.isEnabledChecked;
            this.isAuthenticationChecked = this.isStratUse(this.dataFormData.affiliate_is_authentication);
            this.isReorderChecked = this.isStratUse(this.dataFormData.affiliate_is_reorder);
            this.isReorderCheckedOrder = !this.isStratUse(this.dataFormData.affiliate_is_reorder);
            this.isRenewChecked = this.isStratUse(this.dataFormData.affiliate_is_renew);
            this.isRenewCheckedOrder = !this.isRenewChecked;
            for (const field of ["affiliate_type", "affiliate_reorder_type", "affiliate_renew_type"]) {
              const value = this.dataFormData[field];
              this.dataFormData[field] = value === 0 || value === "" || value === undefined ? undefined : parseInt(value);
            }
          }
          if (result.datauser !== null) {
            this.dataUserFormData = result.datauser;
          }
        },
        handleSizeChange02: async function (limit) {
          this.pageInfo2.limit = limit;
          this.getUserSettingList();
        },
        currentChange02: async function (page) {
          this.pageInfo4.page = page;
          this.getUserSettingList();
        },
        handleSizeChange03: async function (limit) {
          this.pageInfo3.limit = limit;
          this.getUserBuyRecordList();
        },
        currentChange03: async function (page) {
          this.pageInfo3.page = page;
          this.getUserBuyRecordList();
        },
        handleSizeChange04: async function (limit) {
          this.pageInfo4.limit = limit;
          this.getUserGetMoneyRecordList();
        },
        currentChange04: async function (page) {
          this.pageInfo4.page = page;
          this.getUserGetMoneyRecordList();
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
