<template>
<div class="theme-template">
  <h2>{{ $lang.commodity_order_settings }}</h2>
  <el-row class="topform_wrap" :gutter="15">
    <el-form ref="orderForm" class="mt-20" :model="orderForm" label-width="100px" label-position="top">
      <el-form-item :label="$lang.phone_binding" prop="custom_invoice_id_start">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.phone_binding_active" v-model="orderForm.buy_product_must_bind_phone"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.compulsory_real_name_authentication" prop="certifi_isrealname">
        <el-switch active-value="1" inactive-value="0" :active-text="$lang.compulsory_real_name_authentication_active" v-model="orderForm.certifi_isrealname"></el-switch>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 68d0 in js/OrderProduct~f71cff67.677ac9b9.js:1:118
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = n("ce3c"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.commodity_order_settings
      },
      data: function () {
        return {
          btnLoading: !1,
          orderForm: {
            buy_product_must_bind_phone: "",
            certifi_isrealname: ""
          },
          themes_templates: []
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        submitForm: function () {
          var t = this;
          this.btnLoading = !0, Object(o["f"])(this.orderForm).then(function (e) {
            200 !== e.data.status ? (t.$message({
              message: e.data.msg,
              type: "error"
            }), t.btnLoading = !1) : (t.$message({
              message: e.data.msg,
              type: "success"
            }), t.getData(), t.btnLoading = !1);
          });
        },
        resetForm: function () {
          this.$refs.orderForm.resetFields(), this.getData();
        },
        getData: function () {
          var t = this,
            e = [];
          for (var n in this.orderForm) e.push(n);
          Object(o["a"])({
            param: e
          }).then(function (e) {
            200 !== e.data.status ? t.$message({
              message: e.data.msg,
              type: "error"
            }) : t.orderForm = e.data.data;
          });
        }
      }
    },
    c = i,
    s = (n("ac7a"), n("2877")),
    u = Object(s["a"])(c, r, a, !1, null, "241daf87", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-241daf87">
::v-deep .el-form-item__label {
  line-height: 20px;
}
</style>
