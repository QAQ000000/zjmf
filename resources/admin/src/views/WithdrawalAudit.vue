<template>
<div class="sales">
  <el-tabs @tab-click="tabChange" v-model="activeName">
    <el-tab-pane :label="$lang.introduction_withdrawal" name="promotion">
      <span slot="label">&#32;{{ $lang.introduction_withdrawal }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.submit_application_review }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <el-row>
        <el-col :span="24">
          <el-button size="small" @click="showSearchArea1 = !showSearchArea1">&#32;{{ showSearchArea1 ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </el-col>
      </el-row>
      <transition name="el-zoom-in-top">
        <el-form v-show="showSearchArea1" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="promotionSearch" label-width="60px" size="small">
          <el-form-item :label="$lang.user_name" prop="id">
            <el-input :style='{   width: "210px" }' :placeholder="$lang.please_enter_user_name" clearable="" @keyup.enter.native="promotionSearchHandleClick" v-model="promotionSearch.user_nickname"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.state" prop="status">
            <el-select :style='{   width: "200px" }' :placeholder="$lang.enter_type" clearable="" v-model="promotionSearch.status">
              <el-option v-for="(t, e) in statusSelectOption" :key="e" :label="t.name" :value="t.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label=" ">
            <el-button size="mini" type="primary" @click="promotionSearchHandleClick">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="clearPromotionSearch">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </transition>
      <el-table class="mt-10" :data="promotionTableData" border="" @sort-change="promotionSortChange">
        <div slot="empty">
          <span v-if="!promotionTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(promotionTableData.length || tableLoading)">{{ promotionError || $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
        <el-table-column prop="username" :label="$lang.name_company" width="300">
          <template slot-scope="{ row: r }">
            <router-link v-if="r.username_label" class="el-link el-link--primary is-underline" :to="r.username_label.to">{{ r.username_label.text }}</router-link>
            <span v-else>{{ r.username }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="num" :label="$lang.sum" sortable="" width="100"></el-table-column>
        <el-table-column prop="type" :label="$lang.type" width="110">
          <template slot-scope="{ row: r }">
            <span v-if="1 === r.type">{{ $lang.remain_sum }}</span>
            <span v-else-if="2 === r.type">{{ $lang.only_record }}</span>
            <span v-else-if="3 === r.type">{{ $lang.water_support }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="user_nickname" :label="$lang.operator" min-width="110"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="100" sortable="">
          <template slot-scope="{ row: r }">
            <el-tag v-if="1 === r.status" size="small" type="warning">{{ statusText(r.status) }}</el-tag>
            <el-tag v-else-if="2 === r.status" size="small" type="success">{{ statusText(r.status) }}</el-tag>
            <el-tag v-else-if="3 === r.status" size="small" type="danger">{{ statusText(r.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="reason" :label="$lang.refuse_reason" min-width="110"></el-table-column>
        <el-table-column prop="create_time" :label="$lang.time" sortable="" width="135">
          <template slot-scope="e">
            <span>{{ e.row.create_time ? $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operate" width="135">
          <template slot-scope="e" v-if="1 === e.row.status">
            <el-button class="ml-8 span-success" size="small" type="text" icon="el-icon-check" @click="promotionOperating(e.row, 1)">&#32;{{ $lang.pass }}&#32;</el-button>
            <el-button class="ml-8 span-danger" size="small" type="text" icon="el-icon-close" @click="promotionOperating(e.row, 2)">&#32;{{ $lang.reject }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class=" mt-10" :current-page="promotionSearch.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="promotionSearch.limit" layout="total, sizes, prev, pager, next, jumper" :total="promotionTotal" @size-change="promotionSizeChange" @current-change="getPromotionList" @update:currentPage='$set(promotionSearch, "page", $event)' @update:current-page='$set(promotionSearch, "page", $event)' @update:pageSize='$set(promotionSearch, "limit", $event)' @update:page-size='$set(promotionSearch, "limit", $event)'></el-pagination>
      <el-dialog v-on="$listeners" v-bind="$attrs" :visible="withdrawDepositVis" :title="isPass ? $lang.pass : $lang.reject" @close="promotionDialogClose">
        <el-row :gutter="15">
          <el-form ref="elLadderForm" :model="withdrawDepositData" :rules="withdrawRules" size="medium" label-width="107px">
            <el-col :span="22">
              <el-row>
                <el-col v-if="isPass" :span="24">
                  <el-form-item :label="$lang.pass_type" prop="type">
                    <span slot="label">&#32;{{ $lang.pass_type }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ _f("withdrawDepositDataFilter")(withdrawDepositData.type) }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                    <el-select style="width: 95%" :placeholder="$lang.select_pass_type" clearable="" @change="changeTypeOption" v-model="withdrawDepositData.type">
                      <el-option v-for="(t, e) in accessTypeSelectOptions" :key="e" :label="t.name" :value="t.id" :disabled="t.disabled"></el-option>
                    </el-select>
                  </el-form-item>
                </el-col>
                <el-col v-if="isPass &amp;&amp; 3 === withdrawDepositData.type" :span="24">
                  <el-form-item :label="$lang.payment_mode" prop="payment">
                    <el-select style="width: 95%" :placeholder="$lang.select_payment" clearable="" @change="changeTypeOption" v-model="withdrawDepositData.payment">
                      <el-option v-for="(t, e) in paymentOptions" :key="e" :label="t.title" :value="t.title" :disabled="t.disabled"></el-option>
                    </el-select>
                  </el-form-item>
                </el-col>
                <el-col v-if="3 === withdrawDepositData.type" :span="24">
                  <el-form-item :label="$lang.payment_account_number" prop="trans_id">
                    <el-input :style='{   width: "95%" }' :placeholder="$lang.enter_pay_account_number" clearable="" v-model="withdrawDepositData.trans_id"></el-input>
                  </el-form-item>
                </el-col>
                <el-col v-if="isReject" :span="24">
                  <el-form-item :label="$lang.refuse_reason" prop="reason">
                    <el-input :style='{   width: "95%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.enter_refuse_reson" v-model="withdrawDepositData.reason"></el-input>
                  </el-form-item>
                </el-col>
              </el-row>
            </el-col>
          </el-form>
        </el-row>
        <div slot="footer">
          <el-button @click="cancel">{{ $lang.cancel }}</el-button>
          <el-button type="primary" :loading="btnLoading" @click="promotionSubmit">{{ $lang.confirm }}</el-button>
        </div>
      </el-dialog>
    </el-tab-pane>
    <el-tab-pane :label="$lang.income_withdrawal" name="profit">
      <el-row>
        <el-col :span="24">
          <el-select class="mr-10" size="small" clearable="" :placeholder="$lang.please_choose" v-model="profitSearch.status">
            <el-option v-for="(t, e) in statusOptions" :key="e" :value="e" :label="t"></el-option>
          </el-select>
          <el-select class="mr-10" size="small" clearable="" :placeholder="$lang.please_choose" v-model="profitSearch.type">
            <el-option v-for="(t, e) in typeOptions" :key="e" :value="t.name" :label="t.name_zh"></el-option>
          </el-select>
          <el-button size="small" type="primary" @click="getProfitList">{{ $lang.demand }}</el-button>
          <el-button size="small" @click="reset">{{ $lang.empty }}</el-button>
        </el-col>
      </el-row>
      <el-table class="mt-10" :data="profitTableData" border="" @sort-change="profitSortChange">
        <div slot="empty">
          <span v-if="!profitTableData.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(profitTableData.length || tableLoading02)">{{ profitError || $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" width="70"></el-table-column>
        <el-table-column prop="person" :label="$lang.nickname">
          <template slot-scope="{ row: r }">
            <el-link @click="goUser(r.uid)">{{ r.person }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="amount" :label="$lang.sum" sortable="" width="100">
          <template slot-scope="{ row: r }">
            <span>{{ r.currency.prefix }}{{ r.amount }}{{ r.currency.suffix }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="type_zh" :label="$lang.payment_method" width="110">
          <template slot-scope="{ row: a }">&#32;{{ a.account_bank_zh || a.type_zh }}&#32;</template>
        </el-table-column>
        <el-table-column prop="person" :label="$lang.payee" sortable="" width="110"></el-table-column>
        <el-table-column prop="account_num" :label="$lang.payment_account" width="200">
          <template slot-scope="{ row: r }">
            <span v-if='"bank" === r.type'>{{ r.account_num }}</span>
            <span v-if='"alipay" === r.type'>{{ r.alipay }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.submit_time" sortable="" width="135" align="center">
          <template slot-scope="{ row: r }">
            <span>{{ r.create_time ? $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="100" sortable="" align="center">
          <template slot-scope="{ row: r }">
            <el-tag v-if='"Pending" == r.status' size="small" type="warning">{{ statusText(r.status_zh) }}</el-tag>
            <el-tag v-if='"Active" == r.status' size="small" type="success">{{ statusText(r.status_zh) }}</el-tag>
            <el-tag v-if='"Cancelled" == r.status' size="small" type="danger">{{ r.status_zh }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="user_login" :label="$lang.operator" min-width="110"></el-table-column>
        <el-table-column prop="cancelled_reason" :label="$lang.refuse_reason" min-width="110"></el-table-column>
        <el-table-column :label="$lang.operate" width="140">
          <template slot-scope="{ row: r }" v-if='"Pending" === r.status'>
            <el-button class="ml-8 span-success" size="small" type="text" icon="el-icon-check" @click="profitOperating(r, 1)">&#32;{{ $lang.pass }}&#32;</el-button>
            <el-button class="ml-8 span-danger" size="small" type="text" icon="el-icon-close" @click="profitOperating(r, 2)">&#32;{{ $lang.reject }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class=" mt-10" :current-page="profitSearch.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="profitSearch.limit" layout="total, sizes, prev, pager, next, jumper" :total="profitTotal" @size-change="profitSizeChange" @current-change="getProfitList" @update:currentPage='$set(profitSearch, "page", $event)' @update:current-page='$set(profitSearch, "page", $event)' @update:pageSize='$set(profitSearch, "limit", $event)' @update:page-size='$set(profitSearch, "limit", $event)'></el-pagination>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 4d11 in js/WithdrawalAudit~f71cff67.ca7b0a1f.js:1:1315
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (requireModule("b0c0"), requireModule("a9e3"), requireModule("ac1f"), requireModule("1276"), requireModule("96cf"), requireModule("1da1")),
    s = requireModule("2fd6"),
    i = requireModule("8bd6"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.withdrawal_review
      },
      data: function () {
        return {
          tableLoading02: !1,
          tableLoading: !1,
          promotionError: "",
          profitError: "",
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
          activeName: "promotion",
          paymentOptions: [],
          statusSelectOption: [{
            id: 1,
            name: this.$lang.to_audit
          }, {
            id: 2,
            name: this.$lang.pass
          }, {
            id: 3,
            name: this.$lang.reject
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
          showSearchArea1: !1,
          promotionSearch: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            id: void 0,
            user_nickname: void 0,
            status: void 0
          },
          promotionTableData: [],
          promotionTotal: 0,
          withdrawDepositVis: !1,
          isReject: !1,
          isPass: !1,
          withdrawDepositData: {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          },
          withdrawRules: {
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
          btnLoading: !1,
          profitSearch: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            status: void 0,
            type: void 0
          },
          profitTableData: [],
          profitTotal: 0,
          statusOptions: [],
          typeOptions: []
        };
      },
      filters: {
        withdrawDepositDataFilter: function (t) {
          return 1 === t ? "提现的金额将添加到推介人的余额中。" : 2 === t ? "在此列表中记录，不会有任何的操作。" : 3 === t ? "审核后系统将添加一笔交易流水。" : void 0;
        }
      },
      methods: {
        goUser: function (t) {
          this.$router.push({
            name: "abstract",
            query: {
              id: t
            }
          });
        },
        tabChange: function (t) {
          "promotion" === t.name ? this.getPromotionList() : "profit" === t.name && this.getProfitList();
        },
        getPromotionList: function () {
          var page = this;
          page.tableLoading = true;
          page.promotionError = '';
          return Promise.resolve().then(function () {
            page.$urlUpdate(page.promotionSearch, location.href, page.$route.query);
            return Object(s['a'])(page.promotionSearch);
          }).then(function (response) {
            var payload = response && response.data;
            if (!payload || payload.status !== 200 || !Array.isArray(payload.data) || payload.total == null) {
              throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.promotionTableData = payload.data;
            page.promotionTotal = payload.total;
          }).catch(function (error) {
            page.promotionError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.promotionTableData = [];
            page.promotionTotal = 0;
            page.$message.error(page.promotionError);
          }).finally(function () {
            page.tableLoading = false;
          });
        },
        promotionSizeChange: function (limit) {
          this.promotionSearch.page = 1;
          this.promotionSearch.limit = limit;
          return this.getPromotionList();
        },
        promotionSortChange: function (t, e, a) {
          this.promotionSearch.order = t.prop, "ascending" === t.order ? this.promotionSearch.sort = "asc" : this.promotionSearch.sort = "desc", this.getPromotionList();
        },
        getpayType: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["b"])();
                case 2:
                  a = e.sent, r = a.data, 200 === r.status ? t.paymentOptions = r.gateway : t.$message.error(r.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        changeTypeOption: function (t) {
          3 === t && (this.paymentOptions = [], this.getpayType());
        },
        promotionSearchHandleClick: function () {
          this.getPromotionList(this.promotionSearch);
        },
        clearPromotionSearch: function () {
          this.promotionSearch.page = 1, this.promotionSearch.limit = 50, this.promotionSearch.id = void 0, this.promotionSearch.user_nickname = void 0, this.promotionSearch.status = void 0, this.promotionSearch.sort = "desc", this.promotionSearch.order = "id";
        },
        statusText: function (t) {
          switch (t) {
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
        promotionOperating: function (t, e) {
          this.withdrawDepositData.id = t.id, 1 === e ? (this.withdrawDepositData.type = 1, this.isPass = !0, this.isReject = !1) : 2 === e && (this.isReject = !0, this.isPass = !1), this.withdrawDepositVis = !0;
        },
        goToView: function (t) {
          this.$router.push({
            path: "/customer-view/promotion_plan",
            query: {
              id: t
            }
          });
        },
        close: function () {
          this.$emit("update:visible", !1);
        },
        promotionDialogClose: function () {
          this.$refs.elLadderForm.resetFields(), this.withdrawDepositVis = !1, this.withdrawDepositData = {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          };
        },
        cancel: function () {
          this.$emit("update:visible", !1), this.withdrawDepositVis = !1, this.isReject = !1, this.isPass = !1;
        },
        promotionSubmit: function () {
          var t = this;
          this.$refs.elLadderForm.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.btnLoading = !0, e.prev = 3, t.isPass ? t.withdrawDepositData.status = 2 : t.isReject && (t.withdrawDepositData.status = 3), e.next = 7, Object(s["h"])(t.withdrawDepositData);
                  case 7:
                    r = e.sent, n = r.data, t.btnLoading = !1, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getPromotionList(), t.promotionDialogClose()), e.next = 16;
                    break;
                  case 13:
                    e.prev = 13, e.t0 = e["catch"](3), t.btnLoading = !1;
                  case 16:
                  case "end":
                    return e.stop();
                }
              }, e, null, [[3, 13]]);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        getProfitList: function () {
          var page = this;
          page.tableLoading02 = true;
          page.profitError = '';
          return Promise.resolve().then(function () {
            return Object(i['u'])(page.profitSearch);
          }).then(function (response) {
            var payload = response && response.data;
            if (!payload || payload.status !== 200 || !payload.data || !Array.isArray(payload.data.logs) || payload.data.count == null) {
              throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.profitTableData = payload.data.logs;
            page.profitTotal = payload.data.count;
            page.statusOptions = payload.data.withdraw_status;
            page.typeOptions = payload.data.withdraw_method;
          }).catch(function (error) {
            page.profitError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.profitTableData = [];
            page.profitTotal = 0;
            page.$message.error(page.profitError);
          }).finally(function () {
            page.tableLoading02 = false;
          });
        },
        profitSizeChange: function (limit) {
          this.profitSearch.page = 1;
          this.profitSearch.limit = limit;
          return this.getProfitList();
        },
        profitSortChange: function (t, e, a) {
          this.profitSearch.order = t.prop, "ascending" === t.order ? this.profitSearch.sort = "asc" : this.profitSearch.sort = "desc", this.getProfitList();
        },
        reset: function () {
          this.profitSearch = {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            status: void 0,
            type: void 0
          };
        },
        profitOperating: function (t, e) {
          var a = this;
          1 === e ? this.$confirm(this.$lang.is_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel
          }).then(Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["t"])({
                    id: t.id,
                    status: "Active"
                  });
                case 2:
                  r = e.sent, n = r.data, 200 !== n.status ? a.$message.error(n.msg) : (a.$message.success(n.msg), a.getProfitList());
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            a.$message.info(a.$lang.cancel_input);
          }) : 2 === e && this.$prompt(this.$lang.enter_reject, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            inputPattern: /^[\s\S]*.*[^\s][\s\S]*$/,
            inputErrorMessage: this.$lang.enter_reason
          }).then(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(r) {
              var n, o;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    return e.next = 2, Object(i["t"])({
                      id: t.id,
                      status: "Cancelled",
                      cancelled_reason: r.value
                    });
                  case 2:
                    n = e.sent, o = n.data, 200 !== o.status ? a.$message.error(o.msg) : (a.$message.success(o.msg), a.getProfitList());
                  case 5:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }()).catch(function () {
            a.$message.info(a.$lang.cancel_input);
          });
        }
      },
      created: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (t) for (var e in JSON.parse(t)) this.promotionSearch[e] = JSON.parse(t)[e];
        this.getPromotionList(this.promotionSearch);
      }
    },
    c = l,
    u = (requireModule("8f67"), requireModule("2877")),
    p = Object(u["a"])(c, r, n, !1, null, "0934b223", null);
  exports["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-0934b223">
::v-deep .el-form-item {
  margin-bottom: 15px !important;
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
