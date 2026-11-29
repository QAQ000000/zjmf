<template>
<div class="create">
  <h2>{{ smsId ? $lang.edit_template : $lang.create_template }}</h2>
  <h5>{{ $lang.SMS_notification }}</h5>
  <el-divider></el-divider>
  <el-row :gutter="15">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="100px">
      <el-form-item :label="$lang.selection_region" prop="range_type">
        <el-radio-group @change="typeChange" v-model="formData.range_type">
          <el-radio v-for="(t, r) in range_typeOptions" :key="r" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item :label="$lang.sms_provider" prop="sms_operator">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_sms_provider" @change="smsSupplierChange" v-model="formData.sms_operator">
          <el-option v-for="(e, t) in sms_operatorOptions" :key="t" :label="e.value" :value="e.label"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item v-if="smsId" :label="$lang.template_id" prop="id">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_template_id" clearable="" v-model="formData.template_id"></el-input>
      </el-form-item>
      <el-form-item v-if="smsId" :label="$lang.template_status" prop="status">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_template_status" clearable="" v-model="formData.status">
          <el-option v-for="(e, t) in statusOptions" :key="t" :label="e.name" :value="e.id" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.title" prop="title">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_title" clearable="" v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.content" prop="content">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.enter_content" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="formData.content"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="describe">
        <span v-if="0 == formData.range_type">{{ descriptionTemplate["cn"] }}</span>
        <span v-if="1 == formData.range_type">{{ descriptionTemplate["global"] }}</span>
        <span v-if="2 == formData.range_type">{{ descriptionTemplate["cnpro"] }}</span>
      </el-form-item>
      <el-form-item :label="$lang.remark" prop="remark">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_remarks" clearable="" v-model="formData.remark"></el-input>
      </el-form-item>
      <el-form-item>
        <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
        <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-form-item>
    </el-form>
  </el-row>
  <h4 v-if='"" !== areaHtml'>{{ $lang.sms_explain }}</h4>
  <div v-if='"" !== areaHtml' class="emailedit_baseArgs" v-html="$safeHtml(areaHtml)"></div>
</div>
</template>

<script>
// Baseline module 342b in js/SmsCreateTemplate~31ecd969.83088f36.js:1:98
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("a4d3"), a("e01a"), a("99af"), a("4160"), a("d81d"), a("45fc"), a("b0c0"), a("ac1f"), a("5319"), a("159b"), a("96cf"), a("1da1")),
    o = a("6770"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.create_sms_template
      },
      data: function () {
        return {
          formData: {
            range_type: 0,
            sms_operator: "",
            title: void 0,
            content: void 0,
            remark: void 0,
            template_id: "",
            status: ""
          },
          rules: {
            range_type: [{
              required: !0,
              message: this.$lang.type_cannot_be_empty,
              trigger: "change"
            }],
            sms_operator: [{
              required: !0,
              message: this.$lang.select_sms_provider,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_title,
              trigger: "blur"
            }],
            content: [{
              required: !0,
              message: this.$lang.enter_content,
              trigger: "blur"
            }],
            remark: [{
              required: !0,
              message: this.$lang.enter_remarks,
              trigger: "blur"
            }],
            status: [{
              required: !0,
              message: this.$lang.select_template_status,
              trigger: "change"
            }]
          },
          range_typeOptions: [{
            label: this.$lang.domestic,
            value: 0
          }, {
            label: this.$lang.international,
            value: 1
          }, {
            label: this.$lang.marketing,
            value: 2
          }],
          descriptionTemplate: {},
          sms_operatorOptions: [],
          sms_operatorOptionsAll: [],
          templateTypeOptions: [],
          templateMsg: "",
          tempCode: void 0,
          base_args: [],
          btnLoading: !1,
          areaHtml: "",
          smsId: this.$route.query.id,
          statusOptions: []
        };
      },
      methods: {
        getEditTemplate: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["t"])(e.smsId);
                case 2:
                  for (s in a = t.sent, r = a.data, r.temp) e.formData[s] = r.temp[s];
                  e.sms_operatorOptions = [], e.sms_operatorOptionsAll.map(function (t) {
                    var a = t.sms_type.some(function (e) {
                      return 0 == r.temp.range_type && "cn" == e.name || 1 == r.temp.range_type && "global" == e.name || 2 == r.temp.range_type && "cnpro" == e.name || void 0;
                    });
                    a && e.sms_operatorOptions.push(t);
                  }), e.smsSupplierChange(r.temp.sms_operator), e.statusOptions = r.status;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        createTemplatePage: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["c"])();
                case 2:
                  a = t.sent, r = a.data, e.sms_operatorOptionsAll = r.allowedSmsOperator, e.smsId ? e.getEditTemplate() : (e.sms_operatorOptions = [], r.allowedSmsOperator.map(function (t) {
                    var a = t.sms_type.some(function (e) {
                      if ("cn" == e.name) return !0;
                    });
                    a && e.sms_operatorOptions.push(t);
                  }), e.sms_operatorOptions[0] && e.sms_operatorOptions[0].label && (e.formData.sms_operator = e.sms_operatorOptions[0].label, e.smsSupplierChange(e.sms_operatorOptions[0].label))), 200 !== r.status ? e.$message.error(r.msg) : function () {
                    e.templateTypeOptions = r.data;
                    var t = [];
                    for (var a in r.combine) (r.combine[a] || []).forEach(function (e) {
                      t.push(e);
                    });
                    e.base_args = (r.base_args || []).concat(t || []);
                  }();
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        tempSelectChange: function () {
          var e = this;
          (this.templateTypeOptions || []).forEach(function (t) {
            e.tempCode === t.id && ("aliyun" === e.formData.sms_operator ? e.templateMsg = t.var.replace(/@var/g, "$") : "submail" === e.formData.sms_operator ? e.templateMsg = t.var.replace(/\$/g, "@var") : "smsbao" === e.formData.sms_operator && (e.templateMsg = t.var.replace(/\$/g, "")));
          });
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s, n, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (e.btnLoading = !0, !e.smsId) {
                      t.next = 12;
                      break;
                    }
                    return t.next = 6, Object(o["s"])(e.formData);
                  case 6:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.$router.go(-1)), e.btnLoading = !1, t.next = 18;
                    break;
                  case 12:
                    return t.next = 14, Object(o["d"])(e.formData);
                  case 14:
                    n = t.sent, i = n.data, 200 !== i.status ? e.$message.error(i.msg) : (e.$message.success(i.msg), e.$router.go(-1)), e.btnLoading = !1;
                  case 18:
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
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        typeChange: function (e) {
          var t = this,
            a = "";
          0 == e && (a = "cn"), 1 == e && (a = "global"), 2 == e && (a = "cnpro"), this.sms_operatorOptions = [], this.sms_operatorOptionsAll.map(function (e, r) {
            var s = e.sms_type.some(function (e) {
              if (e.name == a) return !0;
            });
            s && t.sms_operatorOptions.push(e);
          }), this.sms_operatorOptions[0] && this.sms_operatorOptions[0].label && (this.formData.sms_operator = this.sms_operatorOptions[0].label, this.smsSupplierChange(this.sms_operatorOptions[0].label));
        },
        smsSupplierChange: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["f"])({
                    name: e
                  });
                case 2:
                  r = a.sent, s = r.data, 200 === s.status && (t.areaHtml = s.description, t.descriptionTemplate = s.descriptionTemplate);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      created: function () {
        this.createTemplatePage();
      }
    },
    l = i,
    m = (a("9c00"), a("2877")),
    c = Object(m["a"])(l, r, s, !1, null, null, null);
  t["default"] = c.exports;
}
</script>
