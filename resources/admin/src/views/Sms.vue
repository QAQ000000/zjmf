<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <template>
        <smsSettingsTable></smsSettingsTable>
      </template>
    </el-form>
  </el-row>
  <el-dialog :title="$lang.test_send" :visible="testDialog" width="600px" @update:visible="testDialog = $event" @open="testSendPage" @close='testSendFrom.phone = ""'>
    <el-form ref="suspendRef" :model="testSendFrom" label-width="auto">
      <el-form-item :label="$lang.cellphone" prop="phone">
        <el-input size="small" :placeholder="$lang.enter_cellphone" v-model="testSendFrom.phone">
          <el-select slot="prepend" size="small" filterable="" v-model="testSendFrom.code">
            <el-option v-for="t in sms_countryOptions" :key="t.id" :label="t.link" :value="t.phone_code"></el-option>
          </el-select>
        </el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="testDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="testSend">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<!-- @include ./Sms/sms-drivers.html -->
</legacy-template>

<script>
// Baseline module 0671 in js/SmsTemplateI~31ecd969.fd1928d8.js:1:93
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = a("6770"),
    o = __adminRender1,
    l = __adminStaticRenderFns1,
    c = (a("a15b"), a("d81d"), a("b0c0"), a("5530")),
    u = a("8180"),
    d = a("dc57"),
    p = a("aa47"),
    m = a("6a8e"),
    g = {
      metaInfo: {
        title: window.zjmf_cw_lang.interface_settings
      },
      data: function () {
        return {
          jyFlag: !1,
          azDisabled: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "sms",
          tableData: [],
          dialogVisible: !1,
          plInfo: {},
          btnLoading: !1,
          toggleparam: {},
          plName: "",
          plId: 0,
          pltitle: "",
          uninstallDialogVisible: !1,
          plModel: {
            newGatewayId: void 0
          },
          gateway: [],
          dialogVisibleAz: !1,
          mrRadio: "1",
          azName: "",
          xzMrApi: void 0,
          delRadio: "1",
          apiList: []
        };
      },
      filters: {
        statusFilter: function (t) {
          return 0 === t ? "禁用" : 1 === t ? "启用" : 3 === t ? "未安装" : void 0;
        },
        smsType: function (t) {
          var e = [];
          return t.map(function (t) {
            e.push(t.name_zh);
          }), e.join("/");
        }
      },
      methods: {
        async getData() {
          this.tableLoading = true;
          const { data } = await Object(u["b"])(this.moduleName);
          if (data.status === 200) {
            this.tableData = data.data;
            this.apiList = [];
            data.data.map(item => {
              if (item.status != 3) this.apiList.push(item);
            });
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading = false;
        },
        plAzClick: function (t) {
          1 == t.sms_type.length && "cnpro" == t.sms_type[0].name ? (this.azDisabled = !0, this.mrRadio = "0") : (this.azDisabled = !1, this.mrRadio = "1"), this.azName = t.name, this.dialogVisibleAz = !0;
        },
        plInstallHandleClick: Object(d["a"])(async function () {
          const { data } = await Object(u["e"])({
            name: this.azName,
            module: "sms",
            sms_default_send: this.mrRadio
          });
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.dialogVisibleAz = false;
          } else {
            this.$message.warning(data.msg);
          }
        }),
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.jyFlag = !1, this.uninstallDialogVisible = !0, this.plName = t.name, this.plId = t.id, this.pltitle = this.$lang.uninstall;
        },
        async plUnInstallApi() {
          this.btnLoading = true;
          const { data } = await Object(u["j"])({
            id: this.plId,
            module: "sms",
            sms_default_send_name: this.xzMrApi,
            sms_delete_template: this.delRadio
          });
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
            this.xzMrApi = undefined;
            this.delRadio = "1";
          } else {
            this.$message.warning(data.msg);
          }
          this.btnLoading = false;
        },
        async plToggleHandleClick(id, action) {
          this.toggleparam.id = id;
          this.toggleparam.disable = undefined;
          this.toggleparam.enable = undefined;
          this.toggleparam[action] = action;
          if (action == "enable") {
            const { data } = await Object(u["i"])(this.toggleparam);
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
              this.uninstallDialogVisible = false;
            } else {
              this.$message.warning(data.msg);
            }
          }
          if (action == "disable") {
            this.jyFlag = true;
            this.pltitle = this.$lang.forbidden;
            this.plId = id;
            this.uninstallDialogVisible = true;
          }
        },
        async plToggleApi() {
          this.btnLoading = true;
          this.toggleparam.default = this.plModel.newGatewayId;
          const { data } = await Object(u["i"])(this.toggleparam);
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
          } else {
            this.$message.warning(data.msg);
          }
          this.btnLoading = false;
        },
        async plSettingHandleClick(id) {
          const { data } = await Object(u["g"])(id);
          if (data.status === 200) {
            this.plInfo = data.data.data;
          } else {
            this.$message.error(data.msg);
          }
          this.dialogVisible = true;
        },
        async plCopyHandleClick(plugin) {
          const { data } = await Object(u["d"])({ name: plugin.name });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.getData();
          }
        },
        async saveHandleClick() {
          const payload = { id: this.plInfo.id, module: "sms", config: [] };
          for (const key in this.plInfo.config) {
            payload.config[key] = this.plInfo.config[key].value;
          }
          this.btnLoading = true;
          const { data } = await Object(u["f"])(this.$qs.stringify(payload));
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
            this.dialogVisible = false;
            this.getData();
          }
          this.btnLoading = false;
        },
        async getGetways() {
          const { data } = await Object(m["d"])();
          if (data.status !== 200) return false;
          this.gateway = data.gateway;
        },
        sure: function () {
          var t = this;
          if (this.jyFlag) {
            var e = Object(c["a"])({}, this.toggleparam);
            e.default = this.xzMrApi, Object(u["i"])(e).then(function (e) {
              200 === e.data.status ? (t.getData(), t.$message.success(e.data.msg), t.uninstallDialogVisible = !1) : t.$message.warning(e.data.msg);
            });
          } else this.plUnInstallApi();
        },
        plDialogClose: function () {
          this.jyFlag = !1, this.uninstallDialogVisible = !1, this.xzMrApi = void 0, this.delRadio = "1";
        },
        rowDrag() {
          const body = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(() => {
            p["a"].create(body, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: async ({ oldIndex, newIndex }) => {
                const moved = this.tableData[oldIndex];
                let previous = this.tableData[newIndex];
                if (newIndex === oldIndex) return false;
                if (newIndex > oldIndex) previous = this.tableData[newIndex];
                if (newIndex < oldIndex) {
                  previous = newIndex === 0 ? { id: 0 } : this.tableData[newIndex - 1];
                }
                const { data } = await Object(u["h"])({
                  id: moved.id,
                  moduleName: moved.module,
                  pre_id: previous.id
                });
                if (data.status !== 200) {
                  this.$message.error(data.msg);
                } else {
                  this.$message.success(data.msg);
                  this.getData();
                }
              }
            });
          }, 500);
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {
        this.rowDrag();
      }
    },
    f = g,
    b = (a("a5f4"), a("2877")),
    _ = Object(b["a"])(f, o, l, !1, null, "f322ba9a", null),
    h = _.exports,
    v = {
      components: {
        smsSettingsTable: h
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          formData: {
            shd_allow_sms_send: 0,
            sms_operator: void 0
          },
          rules: {
            smg_operator: [{
              required: !1,
              message: this.$lang.select_sms_provider,
              trigger: "change"
            }],
            sms_operator: [{
              required: !1,
              message: this.$lang.select_sms_provider,
              trigger: "change"
            }],
            sms_international: [],
            accesskeyid: [],
            accesskeysecret: [],
            signature: [],
            interaccesskeyid: [],
            interaccesskeysecret: [],
            intersignature: [],
            submail_appid: [],
            submail_appkey: [],
            submail_signname: [],
            submail_interappid: [],
            submail_interappkey: [],
            submail_intersignname: []
          },
          typeOptions: [],
          btnLoading: !1,
          submitLoading: !1,
          testDialog: !1,
          testSendFrom: {
            sms_operator: "aliyun",
            code: "+86",
            phone: ""
          },
          sms_countryOptions: []
        };
      },
      methods: {
        goApplication: function () {
          "aliyun" === this.formData.smg_operator ? open("https://www.aliyun.com/product/sms?spm=5176.10695662.1128094.1.2a6b4beeoQkcCw") : "submail" === this.formData.smg_operator ? open("https://www.mysubmail.com/chs/store") : "smsbao" === this.formData.smg_operator && open("http://www.smsbao.com/");
        },
        async smsInit() {
          const { data } = await Object(i["k"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.typeOptions = data.msg_config.sms_operator_list;
          this.formData = data.msg_config;
        },
        submitForm() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) {
              this.$message.error(this.$lang.complete_required_information);
              return;
            }
            this.btnLoading = true;
            this.$delete(this.formData, "sms_operator_list");
            const { data } = await Object(i["l"])(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              this.btnLoading = false;
              return;
            }
            this.smsInit();
            this.btnLoading = false;
            this.$message.success(data.msg);
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        async testSendPage() {
          const { data } = await Object(i["p"])({ sms_operator: this.testSendFrom.sms_operator });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.sms_countryOptions = data.sms;
          }
        },
        async testSend() {
          this.testSendFrom.sms_operator = this.formData.smg_operator;
          this.submitLoading = true;
          const { data } = await Object(i["j"])(this.testSendFrom);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
          }
          this.submitLoading = false;
        }
      },
      created: function () {}
    },
    w = v,
    y = (a("b53d6"), Object(b["a"])(w, n, r, !1, null, "10ff196c", null));
  e["default"] = y.exports;
}
</script>

<style scoped data-scope="data-v-f322ba9a">
.ml-10 {
  margin-left: 10px;
}
</style>

<style scoped data-scope="data-v-10ff196c">
.box::v-deep .el-input-group__prepend .el-select {
  width: 200px;
}
.box .applicationForm {
  position: relative;
}
.box .applicationForm .application {
  display: inline-block;
}
</style>
