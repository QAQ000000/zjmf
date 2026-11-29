<template>
<div class="sales">
  <h5 class="mt-0">&#32;{{ $lang.recommended_commission_relate_set }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/702.html" target="blank">{{ $lang.view_help_documentation }}</el-link></h5>
  <el-tabs v-model="activeName">
    <div>
      <el-row>
        <el-form ref="elForm" :model="formData" :rules="rules" size="medium" :label-width="labelWidth">
          <el-form-item :label="$lang.promotion_plan" prop="affiliate_enabled">
            <span slot="label">&#32;{{ $lang.promotion_plan }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.recommend_master }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-switch @change="PromotionChecked" v-model="isPromotionChecked"></el-switch>
          </el-form-item>
          <template v-if="isPromotionChecked">
            <el-form-item :label="$lang.activation_gift" prop="affiliate_bonusde_posit">
              <el-input-number :style='{   width: "260px" }' :controls="false" :precision="2" :min="0" :placeholder="$lang.enter_amount_of_referral_plan" clearable="" v-model="formData.affiliate_bonusde_posit"></el-input-number>
            </el-form-item>
            <el-form-item :label="$lang.promotion_rebate_type" prop="affiliate_type">
              <el-select :style='{   width: "260px" }' :placeholder="$lang.select_referral_plan_type" clearable="" v-model="formData.affiliate_type">
                <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item class="formItem_wrapper" :label="1 === formData.affiliate_type ? $lang.recommend_scheme_amount : $lang.referral_plan_proportion" prop="affiliate_bates">
              <span slot="label">&#32;{{ 1 === formData.affiliate_type ? $lang.recommend_scheme_amount : $lang.referral_plan_proportion }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">&#32;{{ $lang.enter_user_purchase }}{{ 1 === formData.affiliate_type ? $lang.sum : $lang.the_proportion }}。 </el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" :placeholder="1 === formData.affiliate_type ? $lang.enter_recommend_scheme_amount : $lang.enter_recommend_project_ratio" clearable="" v-model="formData.affiliate_bates"></el-input-number>
              <span class="unit">{{ 1 === formData.affiliate_type ? $lang.yuan : "%" }}</span>
            </el-form-item>
            <el-form-item :label="$lang.invited_rebate" prop="affiliate_invited">
              <span slot="label">&#32;{{ $lang.invited_rebate }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.invited_rebate_tip }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch active-value="1" inactive-value="0" v-model="formData.affiliate_invited"></el-switch>
            </el-form-item>
            <el-form-item v-if="1 == formData.affiliate_invited" :label="$lang.invited_rebate_type" prop="affiliate_invited_type">
              <span>{{ $lang.remain_sum }}</span>
            </el-form-item>
            <el-form-item v-if="1 == formData.affiliate_invited" :label="$lang.invited_rebate_amount" prop="affiliate_invited_money">
              <span slot="label">&#32;{{ $lang.invited_rebate_amount }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.invited_rebate_amount_tip }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" :placeholder="$lang.invited_rebate_amount_placeholder" clearable="" v-model="formData.affiliate_invited_money"></el-input-number>
            </el-form-item>
            <el-form-item class="formItem_wrapper" :controls="false" :precision="2" :label="$lang.enter_cookie" prop="affiliate_cookie">
              <span slot="label">&#32;{{ $lang.recommended_link_cookie_validity }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.customer_visit_referrer_link }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :placeholder="$lang.enter_cookie" clearable="" v-model="formData.affiliate_cookie"></el-input-number>
              <span class="unit">{{ $lang.day }}</span>
            </el-form-item>
            <el-form-item :label="$lang.minimum_withdrawal_amount" prop="affiliate_withdraw">
              <span slot="label">&#32;{{ $lang.minimum_withdrawal_amount }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.button_will_appear }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" :placeholder="$lang.enter_minimum_withdrawal_amount" clearable="" v-model="formData.affiliate_withdraw"></el-input-number>
            </el-form-item>
            <el-form-item :label="$lang.withdrawal_must_real_name" prop="affiliate_is_authentication">
              <span slot="label">&#32;{{ $lang.withdrawal_must_real_name }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.commission_withdrawn }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/authentication-setting" }' target="_blank"><el-link type="primary">{{ $lang.set_up_realname_authentication }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch @change="AuthenticationChecked" v-model="isAuthenticationChecked"></el-switch>
            </el-form-item>
            <el-form-item :label="$lang.referral_commission_delay_day" prop="affiliate_delay_commission">
              <span slot="label">&#32;{{ $lang.referral_commission_delay_day }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.will_not_receive_commission }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :placeholder="$lang.enter_number_day_deferred" clearable="" v-model="formData.affiliate_delay_commission"></el-input-number>
            </el-form-item>
            <el-form-item :label="$lang.whether_to_initiate_second_order" prop="affiliate_reorder_type">
              <span slot="label">&#32;{{ $lang.whether_to_initiate_second_order }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.recommender_customer_will_receive }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch @change="ReorderChecked" v-model="isReorderChecked"></el-switch>
            </el-form-item>
            <template v-if="isReorderChecked">
              <el-form-item :label="$lang.second_order_proportion_type" prop="affiliate_reorder_type">
                <el-select :style='{   width: "260px" }' :placeholder="$lang.select_second_order" clearable="" v-model="formData.affiliate_reorder_type">
                  <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item class="formItem_wrapper" :label="1 === formData.affiliate_reorder_type ? $lang.amount_second_order : $lang.proportion_of_second_order" prop="affiliate_reorder">
                <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" :placeholder="1 === formData.affiliate_reorder_type ? $lang.enter_amount_second_order : $lang.enter_proportion_of_second_order" clearable="" v-model="formData.affiliate_reorder"></el-input-number>
                <span class="unit">{{ 1 === formData.affiliate_reorder_type ? $lang.yuan : "%" }}</span>
              </el-form-item>
            </template>
            <el-form-item :label="$lang.whether_to_open_renewal" prop="affiliate_is_renew">
              <span slot="label">&#32;{{ $lang.whether_to_open_renewal }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.recommender_receive_commission }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch @change="RenewChecked" v-model="isRenewChecked"></el-switch>
            </el-form-item>
            <template v-if="isRenewChecked">
              <el-form-item :label="$lang.renewal_proportion_type" prop="affiliate_renew_type">
                <el-select :style='{   width: "260px" }' :placeholder="$lang.select_renewal_proportion_type" clearable="" v-model="formData.affiliate_renew_type">
                  <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item class="formItem_wrapper" :label="1 === formData.affiliate_renew_type ? $lang.renewal_amount : $lang.proportion_of_renewal" prop="affiliate_renew">
                <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" :placeholder="1 === formData.affiliate_renew_type ? $lang.enter_renewal_amount : $lang.enter_proportion_of_renewal" clearable="" v-model="formData.affiliate_renew"></el-input-number>
                <span class="unit">{{ 1 === formData.affiliate_renew_type ? $lang.yuan : "%" }}</span>
              </el-form-item>
            </template>
          </template>
          <el-form-item size="large">
            <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
            <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
          </el-form-item>
        </el-form>
      </el-row>
    </div>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 9902 in js/PromotionPlan~f71cff67.3709174e.js:1:1029
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    i = __adminStaticRenderFns0,
    n = (a("a9e3"), a("96cf"), a("1da1")),
    l = a("3d8d"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.referral_settings
      },
      data: function () {
        return {
          affiliateTypeSelectOptions: [{
            type: 1,
            name: this.$lang.fixed_amount
          }, {
            type: 2,
            name: this.$lang.percentage
          }],
          isPromotionChecked: !1,
          isAuthenticationChecked: !1,
          isReorderChecked: !1,
          isRenewChecked: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "185px" : null,
          activeName: "grouping",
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
          pageInfo: {
            total: 0,
            limit: Number(localStorage.getItem("limit")) || 50,
            currentPage: 1
          },
          pageInfo2: {
            total02: 0,
            limit02: 50,
            currentPage02: 1
          },
          formData: {
            affiliate_invited_type: 1
          },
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
            affiliate_invited_money: [{
              required: !0,
              message: "请输入应邀返利金额",
              trigger: "blur"
            }],
            affiliate_invited_type: [{
              required: !0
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
              message: this.$lang.select_referral_plan_type,
              trigger: "change"
            }],
            affiliate_reorder_type: [{
              required: !0,
              message: this.$lang.select_second_order,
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
        isStratUse: function (e) {
          return 1 === parseInt(e);
        },
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["f"])();
                case 2:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.formData = r.data.config_value, e.formData.affiliate_enabled = null === e.formData.affiliate_enabled ? 0 : e.formData.affiliate_enabled, e.formData.affiliate_is_authentication = null === e.formData.affiliate_is_authentication ? 0 : e.formData.affiliate_is_authentication, e.formData.affiliate_is_reorder = null === e.formData.affiliate_is_reorder ? 0 : e.formData.affiliate_is_reorder, e.formData.affiliate_is_renew = null === e.formData.affiliate_is_renew ? 0 : e.formData.affiliate_is_renew, e.isPromotionChecked = e.isStratUse(e.formData.affiliate_enabled), e.isAuthenticationChecked = e.isStratUse(e.formData.affiliate_is_authentication), e.isReorderChecked = e.isStratUse(e.formData.affiliate_is_reorder), e.isRenewChecked = e.isStratUse(e.formData.affiliate_is_renew), e.formData.affiliate_type = null === e.formData.affiliate_type ? 2 : parseInt(e.formData.affiliate_type), e.formData.affiliate_reorder_type = null === e.formData.affiliate_reorder_type ? 2 : parseInt(e.formData.affiliate_reorder_type), e.formData.affiliate_renew_type = null === e.formData.affiliate_renew_type ? 2 : parseInt(e.formData.affiliate_renew_type));
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["e"])(e.pageInfo2);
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
        handleSizeChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.pageInfo2.limit02 = e, a.next = 3, Object(l["e"])(t.pageInfo2.currentPage02, t.pageInfo2.limit02);
                case 3:
                  if (r = a.sent, i = r.data, 200 === i.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(i.msg), a.abrupt("return");
                case 8:
                  t.pageInfo2.total02 = i.total, t.tableData02 = i.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.pageInfo2.currentPage02 = e, a.next = 3, Object(l["e"])(t.pageInfo2.currentPage02, t.pageInfo2.limit02);
                case 3:
                  if (r = a.sent, i = r.data, 200 === i.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.pageInfo2.total02 = i.total, t.tableData02 = i.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editRow02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isLadderEdit = !0, t.isAdd = !1, t.ladderVis = !0, a.next = 5, Object(l["d"])(e.id);
                case 5:
                  r = a.sent, i = r.data, 200 !== i.status ? t.$message.error(i.msg) : t.ladderFormData = i.data.ladder;
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deleteRow02: function (e) {
          var t = this;
          this.$confirm(this.$lang.ladder_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(l["b"])(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        ReorderChecked: function (e) {
          this.isReorderChecked = e, this.formData.affiliate_is_reorder = e ? 1 : 0;
        },
        AuthenticationChecked: function (e) {
          this.isAuthenticationChecked = e, this.formData.affiliate_is_authentication = e ? 1 : 0;
        },
        PromotionChecked: function (e) {
          this.isPromotionChecked = e, this.formData.affiliate_enabled = e ? 1 : 0;
        },
        RenewChecked: function (e) {
          this.isRenewChecked = e, this.formData.affiliate_is_renew = e ? 1 : 0;
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(l["g"])(e.formData);
                  case 5:
                    r = t.sent, i = r.data, e.btnLoading = !1, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.getData());
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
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
          this.$refs.elLadderForm.resetFields(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.ladderFormData = {
                    turnover: void 0,
                    bates: void 0
                  }, e.isLadderAdd = !0, e.ladderVis = !0;
                case 3:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelLadderConfirm: function () {
          var e = this;
          this.isLadderAdd ? this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(l["a"])(e.ladderFormData);
                  case 6:
                    r = t.sent, i = r.data, e.btnLoading = !1, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isLadderEdit && this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(l["c"])(e.ladderFormData);
                  case 6:
                    r = t.sent, i = r.data, e.btnLoading = !1, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        }
      },
      created: function () {
        this.getData(), this.getLadder();
      }
    },
    o = s,
    f = (a("4415"), a("2877")),
    c = Object(f["a"])(o, r, i, !1, null, "2319d923", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-2319d923">
::v-deep .el-form-item {
  margin-bottom: 15px !important;
}
.sales::v-deep .el-form-item--medium .el-form-item__content {
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.formItem_wrapper {
  position: relative;
}
.unit {
  position: absolute;
  right: 10px;
  top: 18px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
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
