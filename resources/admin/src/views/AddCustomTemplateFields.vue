<template>
<div class="addNew">
  <h2>{{ id ? $lang.edit_fields : $lang.add_fields }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-form-item :label="$lang.fields_name" prop="fieldname">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_fields_name" clearable="" v-model="formData.fieldname"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.fields_content" prop="value">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" :placeholder="$lang.enter_fields_content" clearable="" v-model="formData.value"></el-input>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module e2e3 in js/AddCustomTemplateFields~f71cff67.def287f0.js:1:768
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = a("a9e3"),
    i = a("113a"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_fields
      },
      data: function () {
        return {
          id: Number(this.$route.query.id),
          formData: {
            fieldname: "",
            value: ""
          },
          rules: {
            fieldname: [{
              required: !0,
              message: this.$lang.enter_fields_name,
              trigger: "blur"
            }],
            value: [{
              required: !0,
              message: this.$lang.enter_fields_content,
              trigger: "blur"
            }]
          },
          labelWidth: window.document.body.clientWidth > 768 ? "80px" : null,
          btnLoading: !1
        };
      },
      methods: {
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            if (this.id) this.formData.id = this.id;
            this.btnLoading = !0;
            const response = await Object(i[this.id ? "e" : "a"])(this.formData);
            const {data} = response;
            200 !== data.status ? this.$message.error(data.msg) : (this.$message.success(data.msg), this.$router.back());
            this.btnLoading = !1;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        async getData() {
          if (!this.id) return;
          const response = await Object(i["d"])({id: this.id});
          const {data} = response;
          200 !== data.status ? this.$message.error(data.msg) : (this.formData.fieldname = data.data.field, this.formData.value = data.data.value);
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = l,
    u = a("2877"),
    c = Object(u["a"])(o, r, n, !1, null, null, null);
  t["default"] = c.exports;
}
</script>
