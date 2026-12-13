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
    o = (a("4160"), a("45fc"), a("b0c0"), a("d3b7"), a("25f0"), a("159b"), a("6770")),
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
        async dataInit(mode) {
          const operator = mode == "qhSure" ? this.formData.sms_operator : "";
          const { data } = await Object(o["i"])(operator, this.formData.range_type);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          const settings = data.sms_setting;
          if (data.range_type == 0) {
            this.formData.zkg = settings.shd_allow_sms_send == 1;
            const allowed = settings.allowedSmsOperator.some(item => item.label == settings.sms_operator);
            this.formData.sms_operator = allowed ? settings.sms_operator : undefined;
            this.oldGysVal = settings.sms_operator;
          } else {
            this.formData.zkg = settings.shd_allow_sms_send_global == 1;
            const allowed = settings.allowedSmsOperator.some(item => item.label == settings.sms_operator_global);
            this.formData.sms_operator = allowed ? settings.sms_operator_global : undefined;
            this.formData.sms_operator = settings.sms_operator_global;
            this.oldGysVal = settings.sms_operator_global;
          }
          this.gysTip = false;
          this.sms_operatorOptions = settings.allowedSmsOperator;
          this.gysShow = true;
          this.formData.range_type = data.range_type.toString();
          this.generated_invoiceOptions = data.templates;
          (data.select_temp || []).forEach(item => {
            this.formData[item.type] = item.sms_temp_id;
          });
          const lists = data.message_template_lists;
          for (const key in lists) {
            lists[key] = lists[key].reverse();
            (lists[key] || []).forEach(row => {
              (data.select_temp || []).forEach(item => {
                if (item.type === row.name) {
                  row.name_value = item.sms_temp_id;
                  row.is_use_value = item.is_use;
                }
              });
            });
          }
          this.pageDataArr = lists;        },
        async submitForm() {
          const operator = this.formData.sms_operator;
          const allow = this.formData.shd_allow_sms_send;
          if (this.$valIsNull(this.formData.sms_operator)) {
            this.$message.warning(this.$lang.select_suppliers);
            return;
          }
          for (const key in this.pageDataArr) {
            (this.pageDataArr[key] || []).forEach(row => {
              this.formData[row.name] = [row.name_value, row.is_use_value];
            });
          }
          if (this.formData.range_type == 0) {
            this.$set(this.formData, "shd_allow_sms_send", this.formData.zkg ? 1 : 0);
            this.$set(this.formData, "sms_operator", this.formData.sms_operator);
          } else {
            this.$set(this.formData, "shd_allow_sms_send_global", this.formData.zkg ? 1 : 0);
            this.$set(this.formData, "sms_operator_global", this.formData.sms_operator);
            this.$set(this.formData, "shd_allow_sms_send", allow);
            this.$set(this.formData, "sms_operator", operator);
          }
          this.btnLoading = true;
          const { data } = await Object(o["m"])(this.formData);
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.dataInit();
          } else {
            this.$message.error(data.msg);
          }
          this.btnLoading = false;        },
        resetForm: function () {
          this.dataInit();
        },
        async testSendPage() {
          const { data } = await Object(o["p"])({ sms_operator: this.testSendFrom.sms_operator });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.sms_countryOptions = data.sms;
          }        },
        async testSend() {
          this.testSendFrom.sms_operator = this.formData.sms_operator;
          this.submitLoading = true;
          const { data } = await Object(o["j"])(this.testSendFrom);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
          }
          this.submitLoading = false;        }
      },
      async created() {
        this.dataInit();      }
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
