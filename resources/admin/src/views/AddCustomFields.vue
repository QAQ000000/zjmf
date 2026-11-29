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
    d = (a("a4d3"), a("e01a"), a("96cf"), a("1da1")),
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
        getDetail: function () {
          var e = this;
          return Object(d["a"])(regeneratorRuntime.mark(function t() {
            var a, i;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(r["j"])({
                    fieldId: e.fieldId
                  });
                case 2:
                  a = t.sent, i = a.data, 200 === i.status ? (e.addFieldsData.fieldname = i.data.fieldname, e.addFieldsData.fieldtype = i.data.fieldtype, e.addFieldsData.description = i.data.description, e.addFieldsData.fieldoptions = i.data.fieldoptions, e.addFieldsData.required = Boolean(i.data.required)) : e.$message({
                    message: i.msg,
                    type: "error"
                  });
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveFields: function () {
          var e = this;
          return Object(d["a"])(regeneratorRuntime.mark(function t() {
            var a, i, n, d, s, l, o, c, u, p;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.btnLoading = !0, a = e.addFieldsData, i = a.fieldname, n = a.fieldtype, d = a.description, s = a.fieldoptions, l = {}, !e.fieldId) {
                    t.next = 13;
                    break;
                  }
                  return l = {
                    ticketId: e.$route.query.ticketId,
                    fieldId: e.fieldId,
                    fieldname: i,
                    fieldtype: n,
                    description: d,
                    fieldoptions: s,
                    required: e.addFieldsData.required ? "1" : "0"
                  }, t.next = 7, Object(r["e"])(l);
                case 7:
                  o = t.sent, c = o.data, 200 === c.status ? (e.$message({
                    message: c.msg,
                    type: "success"
                  }), e.$router.back()) : e.$message({
                    message: c.msg,
                    type: "error"
                  }), e.btnLoading = !1, t.next = 20;
                  break;
                case 13:
                  return l = {
                    ticketId: e.$route.query.ticketId,
                    fieldname: i,
                    fieldtype: n,
                    description: d,
                    fieldoptions: s,
                    required: e.addFieldsData.required ? "1" : "0"
                  }, t.next = 16, Object(r["a"])(l);
                case 16:
                  u = t.sent, p = u.data, 200 === p.status ? (e.$message({
                    message: p.msg,
                    type: "success"
                  }), e.$router.back()) : e.$message({
                    message: p.msg,
                    type: "error"
                  }), e.btnLoading = !1;
                case 20:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getFieldsList: function () {
          var e = this;
          return Object(d["a"])(regeneratorRuntime.mark(function t() {
            var a, i;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(r["h"])();
                case 2:
                  a = t.sent, i = a.data, 200 === i.status ? e.fieldOptions = e.objToArr(i.data) : e.$message({
                    message: i.msg,
                    type: "error"
                  });
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
