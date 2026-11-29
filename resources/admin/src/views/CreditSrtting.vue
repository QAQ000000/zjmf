<template>
<div class="customeradd">
  <h2>{{ $lang.credit_limit_setting1 }}</h2>
  <el-form :model="formData" :rules="rules" label-position="top" :label-width="labelWidth">
    <el-form-item :label="$lang.total_credit_switch" prop="shd_credit_limit">
      <span slot="label">&#32;{{ $lang.total_credit_switch }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.total_credit_switch_tip }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <el-switch :active-value="1" :inactive-value="0" v-model="formData.shd_credit_limit"></el-switch>
    </el-form-item>
    <el-form-item v-if="1 == formData.shd_credit_limit" :label="$lang.credit_limit_setting" prop="shd_credit_limit_amount">
      <el-input-number style="width: 250px" size="small" :placeholder="$lang.credit_limit_setting_tip" :precision="2" :min="0" :controls="false" v-model="formData.shd_credit_limit_amount"></el-input-number>
    </el-form-item>
    <el-form-item v-if="1 == formData.shd_credit_limit" :label="$lang.billing_date" prop="shd_credit_limit_bill_generation_date">&#32;{{ $lang.a_month }}&#32;<el-select style="width: 220px" size="small" :placeholder="$lang.please_choose" v-model="formData.shd_credit_limit_bill_generation_date"><el-option v-for="t in options" :key="t" :label="t" :value="t"></el-option></el-select>&#32;{{ $lang.a_day }}&#32;</el-form-item>
    <el-form-item v-if="1 == formData.shd_credit_limit" :label="$lang.final_repayment_date" prop="shd_credit_limit_bill_repayment_period">&#32;{{ $lang.after_payment }}&#32;<el-input-number style="width: 205px" size="small" :placeholder="$lang.please_enter_integer0_30" :min="0" :max="30" :controls="false" v-model="formData.shd_credit_limit_bill_repayment_period"></el-input-number>&#32;{{ $lang.day }}&#32;</el-form-item>
    <el-form-item v-if="1 == formData.shd_credit_limit" :label="$lang.penalty_master_switch" prop="shd_credit_limit_liquidated_damages">
      <span slot="label">&#32;{{ $lang.penalty_master_switch }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.penalty_master_switch_tip }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <el-switch :active-value="1" :inactive-value="0" v-model="formData.shd_credit_limit_liquidated_damages"></el-switch>
    </el-form-item>
    <el-form-item v-if="1 == formData.shd_credit_limit &amp;&amp; 1 == formData.shd_credit_limit_liquidated_damages" :label="$lang.percentage_setting_of_one_day_liquidated_damages" prop="shd_credit_limit_liquidated_damages_percent"><span slot="label">&#32;{{ $lang.percentage_setting_of_one_day_liquidated_damages }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.percentage_setting_of_one_day_liquidated_damages_tip }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span><el-input-number style="width: 250px" size="small" :placeholder="$lang.percentage_setting_of_one_day_liquidated_damages_placeholder" :precision="2" :min="0" :controls="false" v-model="formData.shd_credit_limit_liquidated_damages_percent"></el-input-number> % </el-form-item>
  </el-form>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="save">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="getData">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 08cc in js/CreditSetting~f71cff67.1bc7d0a6.js:1:94
export default function (t, e, i) {
  "use strict";

  i.r(e);
  var a = __adminRender0,
    l = __adminStaticRenderFns0,
    _ = (i("a9e3"), i("48e5")),
    r = {
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          btnLoading: !1,
          rules: {},
          formData: {
            shd_credit_limit: "",
            shd_credit_limit_amount: "",
            shd_credit_limit_bill_generation_date: "",
            shd_credit_limit_bill_repayment_period: "",
            shd_credit_limit_liquidated_damages: "",
            shd_credit_limit_liquidated_damages_percent: ""
          },
          options: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31]
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        getData: function () {
          var t = this;
          Object(_["b"])().then(function (e) {
            200 === e.data.status && (t.formData.shd_credit_limit = Number(e.data.shd_credit_limit), t.formData.shd_credit_limit_amount = e.data.shd_credit_limit_amount, t.formData.shd_credit_limit_bill_generation_date = e.data.shd_credit_limit_bill_generation_date, t.formData.shd_credit_limit_bill_repayment_period = e.data.shd_credit_limit_bill_repayment_period, t.formData.shd_credit_limit_liquidated_damages = Number(e.data.shd_credit_limit_liquidated_damages), t.formData.shd_credit_limit_liquidated_damages_percent = e.data.shd_credit_limit_liquidated_damages_percent);
          });
        },
        save: function () {
          var t = this;
          this.btnLoading = !0, Object(_["e"])(this.formData).then(function (e) {
            200 === e.data.status ? (t.$message.success(e.data.msg), t.btnLoading = !1, t.getData()) : t.btnLoading = !1;
          }).catch(function (e) {
            t.btnLoading = !1;
          });
        }
      }
    },
    d = r,
    s = (i("88d1"), i("2877")),
    n = Object(s["a"])(d, a, l, !1, null, "ce6977ea", null);
  e["default"] = n.exports;
}
</script>

<style scoped data-scope="data-v-ce6977ea">
.customeradd {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  padding-bottom: 30px;
}
.wrapper__add {
  height: calc(100vh - 260px) !important;
  overflow-y: auto;
  overflow-x: hidden;
}
::v-deep .el-form-item__label {
  line-height: 20px;
}
</style>
