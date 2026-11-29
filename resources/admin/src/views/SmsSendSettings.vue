<template>
<div class="send">
  <h5 class="mt-0">{{ $lang.send_settings_hint }}&#32;</h5>
  <el-row :gutter="15">
    <el-row class="topform_wrap">
      <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto">
        <el-row>
          <el-col :span="24">
            <el-col :span="6" :xs="24" :sm="10" :md="24">
              <el-form-item label="" prop="range_type" label-width="0px">
                <el-tabs @tab-click="dataInit" v-model="formData.range_type">
                  <el-tab-pane v-for="(e, t) in range_typeOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
                </el-tabs>
              </el-form-item>
            </el-col>
            <el-col :span="6" :xs="24" :sm="10" :md="24">
              <el-form-item :label="$lang.sms_switch" label-width="74px">
                <el-switch v-model="formData.zkg"></el-switch>
              </el-form-item>
            </el-col>
            <template v-if="formData.zkg">
              <el-col :span="6" :xs="24" :sm="10" :md="24">
                <el-form-item :label="$lang.switching_suppliers" prop="sms_operator" label-width="80px">
                  <el-select v-if="gysShow" size="small" @change="gysChange" v-model="formData.sms_operator">
                    <el-option v-for="(e, t) in sms_operatorOptions" :key="t" :value="e.label" :label="e.value"></el-option>
                  </el-select>
                </el-form-item>
              </el-col>
            </template>
          </el-col>
          <template v-if="formData.zkg">
            <el-col v-for="(t, s) in pageDataArr" :key="t.id" :span="24">
              <div class="wrapper__from mb-20" :data-title="s">
                <el-row class=" ml-23">
                  <el-col v-for="(innerItem, s) in t" :key='"innerItem" + s' :xs="24" :sm="18" :md="12" :xl="8">
                    <el-form-item :label="innerItem.type" :prop="innerItem.name">
                      <el-select class="mr-10" :style='{   width: "260px" }' size="small" :placeholder="$lang.please_choose + innerItem.type" clearable="" v-model="innerItem.name_value">
                        <el-option v-for="(e, t) in generated_invoiceOptions" :key="t" :label="e.temp" :value="e.id" :disabled="e.disabled"></el-option>
                      </el-select>
                      <el-switch :active-value="1" :inactive-value="0" v-model="innerItem.is_use_value"></el-switch>
                    </el-form-item>
                  </el-col>
                </el-row>
              </div>
            </el-col>
          </template>
        </el-row>
      </el-form>
    </el-row>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
    <el-button size="small" type="success" @click="testDialog = true">{{ $lang.test_send }}</el-button>
  </div>
  <el-dialog :title="$lang.test_send" :visible="testDialog" width="600px" @update:visible="testDialog = $event" @open="testSendPage" @close='testSendFrom.phone = ""'>
    <el-form ref="suspendRef" :model="testSendFrom" label-width="auto">
      <el-form-item :label="$lang.cellphone" prop="phone">
        <el-input size="small" :placeholder="$lang.enter_cellphone" v-model="testSendFrom.phone">
          <el-select slot="prepend" size="small" filterable="" v-model="testSendFrom.code">
            <el-option v-for="e in sms_countryOptions" :key="e.id" :label="e.link" :value="e.phone_code"></el-option>
          </el-select>
        </el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="testDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="testSend">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.hint" :visible="gysTip" width="30%" @update:visible="gysTip = $event">
    <span>{{ $lang.switching_suppliers_hint }}</span>
    <span class="dialog-footer" slot="footer">
      <el-button @click="(gysTip = false, formData.sms_operator = oldGysVal)">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click='dataInit("qhSure")'>{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 4cc7 in js/SmsSendSettings~31ecd969.ccd16295.js:1:333
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var s = __adminRender0,
    r = __adminStaticRenderFns0,
    n = (a("4160"), a("45fc"), a("b0c0"), a("d3b7"), a("25f0"), a("159b"), a("96cf"), a("1da1")),
    o = a("6770"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.send_setting
      },
      data: function () {
        return {
          formData: {
            range_type: "0",
            sms_operator: "submail",
            zkg: !0
          },
          rules: {
            range_type: [{
              required: !1,
              message: this.$lang.type_cannot_be_empty,
              trigger: "change"
            }],
            sms_operator: [{
              required: !1,
              message: this.$lang.type_cannot_be_empty,
              trigger: "change"
            }],
            undefault: []
          },
          range_typeOptions: [{
            label: this.$lang.domestic,
            value: "0"
          }, {
            label: this.$lang.international,
            value: "1"
          }],
          sms_operatorOptions: [],
          sms_operatorOptionsAll: [],
          generated_invoiceOptions: [],
          pageDataArr: [],
          btnLoading: !1,
          gysShow: !1,
          testDialog: !1,
          submitLoading: !1,
          testSendFrom: {
            sms_operator: "aliyun",
            code: "+86",
            phone: ""
          },
          sms_countryOptions: [],
          oldGysVal: "",
          gysTip: !1
        };
      },
      methods: {
        gysChange: function () {
          this.gysTip = !0;
        },
        dataInit: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var s, r, n, l, i, m;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["i"])("qhSure" == e ? t.formData.sms_operator : "", t.formData.range_type);
                case 2:
                  if (s = a.sent, r = s.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), a.abrupt("return", !1);
                case 7:
                  for (m in 0 == r.range_type ? (t.formData.zkg = 1 == r.sms_setting.shd_allow_sms_send, n = r.sms_setting.allowedSmsOperator.some(function (e) {
                    return e.label == r.sms_setting.sms_operator;
                  }), t.formData.sms_operator = n ? r.sms_setting.sms_operator : void 0, t.oldGysVal = r.sms_setting.sms_operator) : (t.formData.zkg = 1 == r.sms_setting.shd_allow_sms_send_global, l = r.sms_setting.allowedSmsOperator.some(function (e) {
                    return e.label == r.sms_setting.sms_operator_global;
                  }), t.formData.sms_operator = l ? r.sms_setting.sms_operator_global : void 0, t.formData.sms_operator = r.sms_setting.sms_operator_global, t.oldGysVal = r.sms_setting.sms_operator_global), t.gysTip = !1, t.sms_operatorOptions = r.sms_setting.allowedSmsOperator, t.gysShow = !0, t.formData.range_type = r.range_type.toString(), t.generated_invoiceOptions = r.templates, (r.select_temp || []).forEach(function (e) {
                    t.formData[e.type] = e.sms_temp_id;
                  }), i = r.message_template_lists, i) i[m] = i[m].reverse(), (i[m] || []).forEach(function (e) {
                    (r.select_temp || []).forEach(function (t) {
                      t.type === e.name && (e.name_value = t.sms_temp_id, e.is_use_value = t.is_use);
                    });
                  });
                  t.pageDataArr = i;
                case 17:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        submitForm: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, s, r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (a = e.formData.sms_operator, s = e.formData.shd_allow_sms_send, !e.$valIsNull(e.formData.sms_operator)) {
                    t.next = 5;
                    break;
                  }
                  return e.$message.warning(e.$lang.select_suppliers), t.abrupt("return");
                case 5:
                  for (r in e.pageDataArr) (e.pageDataArr[r] || []).forEach(function (t) {
                    e.formData[t.name] = [t.name_value, t.is_use_value];
                  });
                  return 0 == e.formData.range_type ? (e.$set(e.formData, "shd_allow_sms_send", e.formData.zkg ? 1 : 0), e.$set(e.formData, "sms_operator", e.formData.sms_operator)) : (e.$set(e.formData, "shd_allow_sms_send_global", e.formData.zkg ? 1 : 0), e.$set(e.formData, "sms_operator_global", e.formData.sms_operator), e.$set(e.formData, "shd_allow_sms_send", s), e.$set(e.formData, "sms_operator", a)), e.btnLoading = !0, t.next = 10, Object(o["m"])(e.formData);
                case 10:
                  n = t.sent, 200 === n.data.status ? (e.$message.success(n.data.msg), e.dataInit()) : e.$message.error(n.data.msg), e.btnLoading = !1;
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        resetForm: function () {
          this.dataInit();
        },
        testSendPage: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, s, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = {
                    sms_operator: e.testSendFrom.sms_operator
                  }, t.next = 3, Object(o["p"])(a);
                case 3:
                  s = t.sent, r = s.data, 200 !== r.status ? e.$message.error(r.msg) : e.sms_countryOptions = r.sms;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        testSend: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.testSendFrom.sms_operator = e.formData.sms_operator, e.submitLoading = !0, t.next = 4, Object(o["j"])(e.testSendFrom);
                case 4:
                  a = t.sent, s = a.data, 200 !== s.status ? e.$message.error(s.msg) : e.$message.success(s.msg), e.submitLoading = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        var e = this;
        return Object(n["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.dataInit();
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      }
    },
    i = l,
    m = (a("f4b4"), a("2877")),
    c = Object(m["a"])(i, s, r, !1, null, "8f1d6b62", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-8f1d6b62">
.el-radio-button__inner,.el-tabs__nav {
  width: 100%;
}
.el-tabs__item {
  width: 8%;
  text-align: center;
}
.el-tabs__active-bar {
  width: 8%;
}
.el-input-group__prepend .el-select {
  width: 200px;
}
.el-form {
  overflow: auto;
}
</style>
