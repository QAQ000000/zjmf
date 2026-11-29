<template>
<div class="sales">
  <el-tabs v-model="activeName"><el-tab-pane :label="$lang.promotion_plan" name="grouping"><span slot="label">&#32;{{ $lang.promotion_plan }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.record_user_info }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span><div><el-row><el-col :span="24"><el-button size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button></el-col></el-row><transition name="el-zoom-in-top"><el-form v-if="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="search" label-width="82px"><el-form-item :label="$lang.client_name" prop="id"><el-input :style='{   width: "220px" }' size="small" :placeholder="$lang.enter_client_name" clearable="" @keyup.enter.native="searchHandeClick" v-model="search.username"></el-input></el-form-item><el-form-item :label="$lang.withdrawable_commission" prop="balance"><el-input :style='{   width: "220px" }' :controls="false" :precision="2" size="small" type="number" :placeholder="$lang.enter_withdrawable_commission" clearable="" @keyup.enter.native="searchHandeClick" v-model.number="search.balance"><el-select :style='{   width: "70px" }' slot="prepend" size="small" :placeholder="$lang.enter_type" v-model="search.balance_type"><el-option v-for="(e, t) in typeSelectOption" :key="t" :label="e.name" :value="e.id"></el-option></el-select></el-input></el-form-item><el-form-item :label="$lang.traffic" prop="visitors"><el-input :style='{   width: "220px" }' size="small" :placeholder="$lang.enter_traffic" type="number" clearable="" @keyup.enter.native="searchHandeClick" v-model.number="search.visitors"><el-select :style='{   width: "70px" }' slot="prepend" size="small" :placeholder="$lang.enter_type" v-model="search.visitors_type"><el-option v-for="(e, t) in typeSelectOption" :key="t" :label="e.name" :value="e.id"></el-option></el-select></el-input></el-form-item><el-form-item :label="$lang.have_withdrawal_commission" prop="withdrawn"><el-input :style='{   width: "220px" }' :controls="false" :precision="2" size="small" type="number" :placeholder="$lang.enter_withdrawable_commission" clearable="" @keyup.enter.native="searchHandeClick" v-model.number="search.withdrawn"><el-select :style='{   width: "70px" }' slot="prepend" size="small" :placeholder="$lang.enter_type" v-model="search.withdrawn_type"><el-option v-for="(e, t) in typeSelectOption" :key="t" :label="e.name" :value="e.id"></el-option></el-select></el-input></el-form-item><el-form-item :label="$lang.register_num" prop="registcount"><el-input :style='{   width: "220px" }' size="small" :placeholder="$lang.enter_register_num" clearable="" type="number" @keyup.enter.native="searchHandeClick" v-model.number="search.registcount"><el-select :style='{   width: "70px" }' slot="prepend" size="small" :placeholder="$lang.enter_type" v-model="search.registcount_type"><el-option v-for="(e, t) in typeSelectOption" :key="t" :label="e.name" :value="e.id"></el-option></el-select></el-input></el-form-item><el-form-item label=" "><el-button size="mini" type="primary" @click="searchHandeClick">{{ $lang.search }}</el-button><el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button></el-form-item></el-form></transition><el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange"><div slot="empty"><span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span><span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span></div><el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column><el-table-column prop="username" :label="$lang.name_company" width="300"><template slot-scope="{ row: r }"><el-link @click="goUserInner(r.uid)">{{ r.username }}{{ r.companyname ? "(" + r.companyname + ")" : "" }}&#32;</el-link></template></el-table-column><el-table-column prop="visitors" :label="$lang.access_number" sortable="" min-width="100"></el-table-column><el-table-column prop="registcount" :label="$lang.register_num" sortable="" min-width="100"></el-table-column><el-table-column prop="payamount" :label="$lang.ordere_number" sortable="" min-width="100"></el-table-column><el-table-column prop="sum" :label="$lang.total_commission" sortable="custom" min-width="100"></el-table-column><el-table-column prop="withdrawn" :label="$lang.have_withdrawal_commission" sortable="" min-width="120"></el-table-column></el-table><el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="pageInfo.total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination></div></el-tab-pane><!----></el-tabs>
</div>
</template>

<script>
// Baseline module 07e9 in js/CustomerPromotionplan~31ecd969.966a964a.js:1:102
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("99af"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("2fd6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.promotion_plan
      },
      data: function () {
        return {
          tableLoading: !1,
          tableLoading02: !1,
          paymentOptions: [],
          typeSelectOption: [{
            id: 1,
            name: this.$lang.greater_than
          }, {
            id: 2,
            name: this.$lang.less_than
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
          accessTypeSelectOptions: [{
            id: 1,
            name: this.$lang.remain_sum
          }, {
            id: 2,
            name: this.$lang.only_record
          }, {
            id: 3,
            name: this.$lang.water_support
          }],
          showSearchArea: !1,
          showSearchArea2: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            username: void 0,
            visitors: void 0,
            visitors_type: 1,
            balance: void 0,
            balance_type: 1,
            withdrawn: void 0,
            withdrawn_type: 1,
            registcount: void 0,
            registcount_type: 1
          },
          search2: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            id: void 0,
            user_nickname: void 0,
            status: void 0
          },
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
          activeName: "grouping",
          toData: [],
          dialogVis: !1,
          withdrawDepositVis: !1,
          isEdit: !1,
          isAdd: !1,
          isReject: !1,
          isPass: !1,
          tableData: [],
          tableData02: [],
          pageInfo: {
            total: 0
          },
          pageInfo2: {
            total: 0
          },
          formData: {},
          withdrawDepositData: {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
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
              message: this.$lang.select_second_order,
              trigger: "change"
            }]
          },
          accessOrRjectRules: {
            type: [{
              required: !0,
              message: this.$lang.select_pass_type,
              trigger: "change"
            }],
            payment: [{
              required: !0,
              message: this.$lang.select_payment,
              trigger: "change"
            }],
            trans_id: [{
              required: !0,
              message: this.$lang.fill_payment_number,
              trigger: "blur"
            }],
            reason: [{
              required: !0,
              message: this.$lang.fill_reject_reason,
              trigger: "blur"
            }]
          },
          pidsOptions: [],
          btnLoading: !1
        };
      },
      filters: {
        withdrawDepositDataFilter: function (e) {
          return 1 === e ? "提现的金额将添加到推介人的余额中。" : 2 === e ? "在此列表中记录，不会有任何的操作。" : 3 === e ? "审核后系统将添加一笔交易流水。" : void 0;
        }
      },
      methods: {
        goUserInner: function (e) {
          this.$router.push({
            name: "promotion_plan",
            query: {
              id: e
            }
          });
        },
        companyNameAndUserName: function (e) {
          return e.companyname ? "".concat(e.username, "(").concat(e.companyname, ")") : e.username;
        },
        getpayType: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["b"])();
                case 2:
                  a = t.sent, r = a.data, 200 === r.status ? e.paymentOptions = r.gateway : e.$message.error(r.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        changeTypeOption: function (e) {
          3 === e && (this.paymentOptions = [], this.getpayType());
        },
        searchHandeClick: function () {
          this.getData(this.search);
        },
        searchHandeClick2: function () {
          this.showSearchArea2 = !1, this.getLadder(this.search2);
        },
        statusText: function (e) {
          switch (e) {
            case 1:
              return this.$lang.to_audit;
            case 2:
              return this.$lang.audit_success;
            case 3:
              return this.$lang.refuse;
            default:
              return "";
          }
        },
        operating: function (e, t) {
          this.withdrawDepositData.id = e.id, 1 === t ? (this.withdrawDepositData.type = 1, this.isPass = !0, this.isReject = !1) : 2 === t && (this.isReject = !0, this.isPass = !1), this.withdrawDepositVis = !0;
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 50, this.search.username = void 0, this.search.visitors = void 0, this.search.visitors_type = 1, this.search.balance = void 0, this.search.balance_type = 1, this.search.withdrawn = void 0, this.search.withdrawn_type = 1, this.search.registcount = void 0, this.search.registcount_type = 1;
        },
        clearSearchHandleClick2: function () {
          this.search2.page = 1, this.search2.limit = 50, this.search2.id = void 0, this.search2.user_nickname = void 0, this.search2.status = void 0, this.search2.sort = "desc", this.search2.order = "id", this.getLadder();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/promotion_plan",
            query: {
              id: e
            }
          });
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.tableLoading = !0, t.next = 4, Object(i["c"])(e.search);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData = r.data, e.pageInfo.total = r.total), e.tableLoading = !1;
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
                  return e.tableLoading02 = !0, t.next = 3, Object(i["a"])(e.search2);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 8;
                    break;
                  }
                  return r.msg && e.$message.error(r.msg), t.abrupt("return");
                case 8:
                  e.tableData02 = r.data, e.pageInfo2.total02 = r.total, e.tableLoading02 = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.search.page = 1, t.search.limit = e, t.getData();
                case 3:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.search2.limit = e, t.getLadder();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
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
        },
        currentChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.search2.page = e, t.getLadder();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.withdrawDepositVis = !1, this.withdrawDepositData = {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          };
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.withdrawDepositVis = !1, this.isReject = !1, this.isPass = !1;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elLadderForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, e.isPass ? e.withdrawDepositData.status = 2 : e.isReject && (e.withdrawDepositData.status = 3), t.next = 7, Object(i["h"])(e.withdrawDepositData);
                  case 7:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getLadder(), e.onLadderClose()), t.next = 16;
                    break;
                  case 13:
                    t.prev = 13, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 16:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 13]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData(this.search);
        },
        sortChange2: function (e, t, a) {
          this.search2.order = e.prop, "ascending" === e.order ? this.search2.sort = "asc" : this.search2.sort = "desc", this.getLadder(this.search2);
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.activeName = this.$route.query.activeName || "grouping", this.getData(this.search);
      }
    },
    c = o,
    l = (a("f8eb"), a("2877")),
    u = Object(l["a"])(c, r, n, !1, null, "058aae8e", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-058aae8e">
.sales::v-deep .el-form-item__content {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  height: 40px;
}
.unit {
  display: inline-block;
  height: 36px;
  line-height: 36px;
}
.title {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  margin-bottom: 30px;
}
.limit {
  position: relative;
}
.limit .percentage {
  position: absolute;
  right: 15px;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  cursor: text;
}
</style>
