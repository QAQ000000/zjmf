<template>
<div>
  <el-tabs v-model="tabActiveName">
    <el-tab-pane :label="$lang.recharge" name="1">
      <recharge v-if='"1" === tabActiveName'></recharge>
    </el-tab-pane>
    <el-tab-pane :label="$lang.finance" name="2">
      <finance v-if='"2" === tabActiveName'></finance>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div class="generalrecharge">
  <el-row class="topform_wrap" style="margin-bottom: 60px" :gutter="15">
    <el-form ref="generalRechargeForm" :model="generalRechargeFormData" :rules="generalRechargeFormRules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.enable_recharge" prop="addfunds_enabled">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.enable_recharge_active" v-model="generalRechargeFormData.addfunds_enabled"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.minimum_amount" prop="addfunds_minimum">
        <el-input-number :style='{   width: "260px" }' size="small" :controls="false" :precision="2" :min="0" v-model="generalRechargeFormData.addfunds_minimum"></el-input-number>
        <span class="ml-20">{{ $lang.minimum_amount_tips }}</span>
      </el-form-item>
      <el-form-item :label="$lang.maximum_amount" prop="addfunds_maximum">
        <el-input-number :style='{   width: "260px" }' size="small" :controls="false" :precision="2" :min="0" v-model="generalRechargeFormData.addfunds_maximum"></el-input-number>
        <span class="ml-20">{{ $lang.maximum_amount_tips }}</span>
      </el-form-item>
      <el-form-item :label="$lang.maximum_balance" prop="addfunds_maximum_balance">
        <el-input-number :style='{   width: "260px" }' size="small" :controls="false" :precision="2" :min="0" v-model="generalRechargeFormData.addfunds_maximum_balance"></el-input-number>
        <span class="ml-20">{{ $lang.maximum_balance_tips }}</span>
      </el-form-item>
      <el-form-item :label="$lang.activated_order_required" prop="addfunds_require_order">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.activated_order_required_active" v-model="generalRechargeFormData.addfunds_require_order"></el-switch>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</legacy-template>

<legacy-template index="2">
<div>
  <el-row class="topform_wrap" style="margin-bottom: 60px">
    <el-form ref="financeForm" :model="formData" label-width="150px" label-position="top">
      <el-form-item :label="$lang.downgrade_refund_to_balance" prop="upgrade_down_product_config">
        <el-switch active-value="1" inactive-value="0" v-model="formData.upgrade_down_product_config"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.start_bill_number_customization" prop="allow_custom_invoice_id">
        <el-switch active-value="1" inactive-value="0" v-model="formData.allow_custom_invoice_id"></el-switch>
      </el-form-item>
      <el-form-item v-if='"1" === formData.allow_custom_invoice_id' :label="$lang.next_bill_id_start_number" prop="custom_invoice_id_start">
        <el-input-number size="small" :controls="false" :precision="0" v-model="formData.custom_invoice_id_start"></el-input-number>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</legacy-template>

<script>
// Baseline module 3f5b in js/Finance~f71cff67.290c07b4.js:1:270
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = __adminRender1,
    i = __adminStaticRenderFns1,
    u = a("a494"),
    l = {
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "170px" : null,
          generalRechargeFormData: {
            addfunds_enabled: "0",
            addfunds_minimum: void 0,
            addfunds_maximum: void 0,
            addfunds_maximum_balance: void 0,
            addfunds_require_order: "0",
            no_auto_apply_credit: "0",
            credit_on_downgrade: "0"
          },
          generalRechargeFormRules: {},
          btnLoading: !1
        };
      },
      methods: {
        async getData() {
          const { data } = await Object(u["l"])();
          if (data.status !== 200) return false;
          this.generalRechargeFormData = data.data.config_value;
        },
        submitForm: function () {
          this.$refs.generalRechargeForm.validate(async (valid) => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await Object(u["x"])(this.generalRechargeFormData);
            if (data.status !== 200) {
              this.$message({ message: data.msg, type: "error" });
            } else {
              this.$message({ message: data.msg, type: "success" });
              this.getData();
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.generalRechargeForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    s = l,
    d = (a("0d21"), a("2877")),
    m = Object(d["a"])(s, o, i, !1, null, "b6b1be38", null),
    f = m.exports,
    g = __adminRender2,
    _ = __adminStaticRenderFns2,
    p = {
      data: function () {
        return {
          formData: {
            upgrade_down_product_config: "0",
            allow_custom_invoice_id: "0",
            custom_invoice_id_start: 0
          },
          btnLoading: !1
        };
      },
      methods: {
        async getData() {
          const { data } = await Object(u["o"])();
          if (data.status !== 200) return false;
          this.formData = data.data;
        },
        async submitForm() {
          this.btnLoading = true;
          const { data } = await Object(u["p"])(this.formData);
          if (data.status !== 200) {
            this.$message({ message: data.msg, type: "error" });
          } else {
            this.$message({ message: data.msg, type: "success" });
            this.getData();
          }
          this.btnLoading = false;
        },
        resetForm: function () {
          this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    b = p,
    h = Object(d["a"])(b, g, _, !1, null, null, null),
    v = h.exports,
    w = {
      metaInfo: {
        title: window.zjmf_cw_lang.recharge_and_finance
      },
      components: {
        recharge: f,
        finance: v
      },
      data: function () {
        return {
          tabActiveName: "1"
        };
      },
      created: function () {},
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    x = w,
    j = (a("1bc1"), Object(d["a"])(x, n, r, !1, null, "33d4cde1", null));
  t["default"] = j.exports;
}
</script>

<style scoped data-scope="data-v-b6b1be38">
.generalrecharge::v-deep .el-checkbox__label {
  display: inline-grid;
  white-space: pre-line;
  word-wrap: break-word;
  overflow: hidden;
  line-height: 20px;
}
</style>

<style scoped data-scope="data-v-33d4cde1">
::v-deep .el-switch .el-switch__core {
  min-width: 40px;
}
</style>
