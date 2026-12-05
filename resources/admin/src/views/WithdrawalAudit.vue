<template>
<div class="sales">
  <el-tabs value="promotion">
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
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.withdrawal_review
      },
      data: function () {
        return {
          tableLoading: !1,
          promotionError: "",
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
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
          btnLoading: !1
        };
      },
      filters: {
        withdrawDepositDataFilter: function (t) {
          return 1 === t ? "提现的金额将添加到推介人的余额中。" : 2 === t ? "在此列表中记录，不会有任何的操作。" : 3 === t ? "审核后系统将添加一笔交易流水。" : void 0;
        }
      },
      methods: {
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
</style>
