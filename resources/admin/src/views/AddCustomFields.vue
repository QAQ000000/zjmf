<template>
<div>
  <h2>{{ fieldId ? $lang.modify_field : $lang.add_field }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="addSupportTicketForm" :model="addFieldsData" :label-width="labelWidth">
      <el-form-item :label="$lang.field_name" prop="fieldname">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_a_field_name" clearable="" v-model="addFieldsData.fieldname"></el-input>
        <span class="ml-20">{{ $lang.use_display_submit }}</span>
      </el-form-item>
      <el-form-item :label="$lang.filed_type" prop="fieldtype">
        <el-select :style='{   width: "260px" }' :placeholder="$lang.select_filed_type" v-model="addFieldsData.fieldtype">
          <el-option v-for="e in fieldOptions" :key="e.key" :label="e.value" :value="e.key"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="description">
        <el-input :style='{   width: "260px" }' type="textarea" :placeholder="$lang.enter_describe" :maxlength="200" :autosize="{   minRows: 5,   maxRows: 5 }" show-word-limit="" v-model="addFieldsData.description"></el-input>
        <span class="ml-20">{{ $lang.use_to_display }}</span>
      </el-form-item>
      <el-form-item :label="$lang.option" prop="fieldoptions">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_option" clearable="" :disabled='"dropdown" !== addFieldsData.fieldtype' v-model="addFieldsData.fieldoptions"></el-input>
        <span class="ml-20">{{ $lang.only_valid_dropdown }}</span>
      </el-form-item>
      <el-form-item :label="$lang.must_fill_in" prop="required">
        <el-checkbox v-model="addFieldsData.required"></el-checkbox>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" :loading="btnLoading" type="primary" @click="saveFields">{{ $lang.save }}</el-button>
    <el-button size="small" @click="cancel">{{ $lang.cancel }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module d0fe in js/AddCustomFields~f71cff67.5c5ebf62.js:1:1881
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var i = __adminRender0,
    n = __adminStaticRenderFns0,
    d = (a("a4d3"), a("e01a")),
    r = a("22fc"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_work_order
      },
      data: function () {
        return {
          btnLoading: !1,
          fieldId: this.$route.query.fieldId ? this.$route.query.fieldId : "",
          labelWidth: window.document.body.clientWidth > 768 ? "100px" : null,
          addFieldsData: {
            fieldname: "",
            fieldtype: "",
            description: "",
            fieldoptions: "",
            required: !0
          },
          fieldOptions: [],
          value: ""
        };
      },
      mounted: function () {
        this.getFieldsList(), this.fieldId && this.getDetail();
      },
      methods: {
        async getDetail() {
          const response = await Object(r["j"])({fieldId: this.fieldId});
          const {data} = response;
          200 === data.status ? (this.addFieldsData.fieldname = data.data.fieldname, this.addFieldsData.fieldtype = data.data.fieldtype, this.addFieldsData.description = data.data.description, this.addFieldsData.fieldoptions = data.data.fieldoptions, this.addFieldsData.required = Boolean(data.data.required)) : this.$message({
            message: data.msg,
            type: "error"
          });
        },
        async saveFields() {
          this.btnLoading = !0;
          const {fieldname, fieldtype, description, fieldoptions} = this.addFieldsData;
          let payload = {};
          if (this.fieldId) {
            payload = {ticketId: this.$route.query.ticketId, fieldId: this.fieldId, fieldname, fieldtype, description, fieldoptions, required: this.addFieldsData.required ? "1" : "0"};
            const response = await Object(r["e"])(payload);
            const {data} = response;
            200 === data.status ? (this.$message({message: data.msg, type: "success"}), this.$router.back()) : this.$message({message: data.msg, type: "error"});
            this.btnLoading = !1;
          } else {
            payload = {ticketId: this.$route.query.ticketId, fieldname, fieldtype, description, fieldoptions, required: this.addFieldsData.required ? "1" : "0"};
            const response = await Object(r["a"])(payload);
            const {data} = response;
            200 === data.status ? (this.$message({message: data.msg, type: "success"}), this.$router.back()) : this.$message({message: data.msg, type: "error"});
            this.btnLoading = !1;
          }
        },
        async getFieldsList() {
          const response = await Object(r["h"])();
          const {data} = response;
          200 === data.status ? this.fieldOptions = this.objToArr(data.data) : this.$message({
            message: data.msg,
            type: "error"
          });
        },
        cancel: function () {
          this.$router.back();
        },
        objToArr: function (e) {
          var t = [];
          for (var a in e) {
            var i = {};
            i.key = a, i.value = e[a], t.push(i);
          }
          return t;
        }
      }
    },
    l = s,
    o = (a("adee"), a("2877")),
    c = Object(o["a"])(l, i, n, !1, null, "0207a097", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-0207a097">
::v-deep .el-textarea .el-input__count {
  background: transparent;
}
</style>
