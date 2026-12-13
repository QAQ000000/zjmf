<template>
<div>
  <el-row class="topform_wrap">
    <el-form ref="financeForm" :model="formData" label-width="150px" label-position="top">
      <el-form-item :label="$lang.open_resource_API" prop="allow_resource_api">
        <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api"></el-switch>
      </el-form-item>
      <template v-if="1 == formData.allow_resource_api">
        <el-form-item><h2 class="dis-inline">{{ $lang.api_secret_key_acquisition_conditions }}</h2>&#32;<span class="gray">{{ $lang.api_secret_key_acquisition_conditions_text }}</span></el-form-item>
        <el-row>
          <el-col :span="4">
            <el-form-item :label="$lang.real_name_authentication" prop="allow_resource_api_realname">
              <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api_realname"></el-switch>
            </el-form-item>
          </el-col>
          <el-col :span="4">
            <el-form-item :label="$lang.binding_mobile_phone" prop="allow_resource_api_phone">
              <el-switch active-value="1" inactive-value="0" v-model="formData.allow_resource_api_phone"></el-switch>
            </el-form-item>
          </el-col>
        </el-row>
      </template>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module e485 in js/SourceApi~f71cff67.edcb76f8.js:1:3799
export default function (e, n, t) {
  "use strict";

  t.r(n);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    c = t("a494"),
    u = {
      data: function () {
        return {
          formData: {
            allow_resource_api: "0",
            allow_resource_api_realname: void 0,
            allow_resource_api_phone: void 0
          },
          btnLoading: !1
        };
      },
      methods: {
        async getData() {
          const response = await Object(c["a"])();
          const {data} = response;
          if (200 !== data.status) return !1;
          this.formData = data.data;
        },
        async submitForm() {
          this.btnLoading = !0;
          const response = await Object(c["b"])(this.formData);
          const {data} = response;
          200 !== data.status ? this.$message.error(data.msg) : (this.$message.success(data.msg), this.getData());
          this.btnLoading = !1;
        },
        resetForm: function () {
          this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    i = u,
    l = (t("bc81"), t("2877")),
    s = Object(l["a"])(i, r, a, !1, null, null, null);
  n["default"] = s.exports;
}
</script>
