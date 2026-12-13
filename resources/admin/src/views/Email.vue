<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <template>
        <mailSettingsTable1></mailSettingsTable1>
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
<div>
  <el-row>
    <el-col :span="24">
      <el-table :data="tableData" border="" row-key="id">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80">
          <template slot-scope="{ row: a }">
            <i class="el-icon-rank cursor-grabbing mr-20"></i>
            <span>{{ a.id }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="title" :label="$lang.interface_name"></el-table-column>
        <el-table-column prop="author" :label="$lang.developer"></el-table-column>
        <el-table-column prop="version" :label="$lang.current_version"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="80" align="center">
          <template slot-scope="e">
            <i v-if="0 == e.row.status" class="el-icon-circle-close no-icon"></i>
            <i v-else-if="1 == e.row.status" class="el-icon-circle-check yes-icon"></i>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="240">
          <template slot-scope="{ row: a }">
            <el-button v-if="3 !== a.status" class="span-warning" size="small" type="text" @click="applyApi(a)">&#32;{{ $lang.interface_apply }}&#32;</el-button>
            <el-button v-if="0 === a.status" class="span-primary" size="small" type="text" @click='plToggleHandleClick(a.id, "enable")'>{{ $lang.start_using }}</el-button>
            <el-button v-if="1 === a.status" class="span-danger" size="small" type="text" @click='plToggleHandleClick(a.id, "disable")'>{{ $lang.forbidden }}</el-button>
            <el-button v-if="3 !== a.status" class="span-info" size="small" type="text" @click="plSettingHandleClick(a.id)">{{ $lang.configuration }}&#32;</el-button>
            <el-button v-if="3 === a.status" class="span-success" size="small" type="text" @click="plAzClick(a.name)">{{ $lang.install }}&#32;</el-button>
            <el-button v-if="3 !== a.status" class="span-warning" size="small" type="text" @click="plUnInstallHandleClick(a)">{{ $lang.uninstall }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="plInfo.title" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <span v-if='"支付宝网页支付" === plInfo.title || "支付宝扫码支付" === plInfo.title || "支付宝当面付" === plInfo.title' slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=68&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <span v-else-if='"微信支付" === plInfo.title' slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=169&amp;page=1&amp;extra=#pid306" target="blank">&#32;{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <el-form ref="configForm" :label-width="labelWidth">
      <el-form-item v-for="(item, a) in plInfo.config" :key="a" :label="item.title" prop="">
        <el-input v-if='"text" === item.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter + item.title" :disabled="item.attribute" clearable="" v-model="item.value"></el-input>
        <el-select v-if='"select" === item.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose + item.title" :disabled="item.attribute" clearable="" v-model="item.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <template v-if='"radio" === item.type'>
          <el-radio v-for="(a, r) in item.options" :key="r" :disabled="item.attribute" :label="r.toString()" v-model="item.value">{{ a }}</el-radio>
        </template>
        <el-checkbox v-if='"checkbox" === item.type' :disabled="item.attribute" v-model="item.value">{{ $lang.alternative_option }}</el-checkbox>
        <label v-if="!$valIsNull(item.tip)">{{ item.tip }}</label>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="saveHandleClick">{{ $lang.save_the_changes }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="pltitle" :visible="uninstallDialogVisible" width="30%" @update:visible="uninstallDialogVisible = $event" @open="getGetways" @close="plDialogClose">
    <p>
      <label>{{ $lang.default_interface }}</label>
      <el-select clearable="" v-model="xzMrApi">
        <el-option v-for="e in apiList" :key="e.id" :disabled="e.id == plId" :value="e.name" :label="e.title">{{ e.title }}&#32;</el-option>
      </el-select>
    </p>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click='(uninstallDialogVisible = false, xzMrApi = "")'>{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="sure">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.hint" :visible="dialogVisibleAz" width="30%" @update:visible="dialogVisibleAz = $event">
    <span>{{ $lang.install_hint }}</span>
    <template>
      <el-radio label="1" v-model="mrRadio">{{ $lang.yes }}</el-radio>
      <el-radio label="0" v-model="mrRadio">{{ $lang.fou }}</el-radio>
    </template>
    <span class="dialog-footer" slot="footer">
      <el-button @click="dialogVisibleAz = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="plInstallHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module 123b in js/Email~31ecd969.9fb1d5cd.js:1:86
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    i = n("6770"),
    o = __adminRender1,
    l = __adminStaticRenderFns1,
    c = (n("d81d"), n("b0c0"), n("5530")),
    u = n("8180"),
    d = n("aa47"),
    p = n("6a8e"),
    m = {
      metaInfo: {
        title: window.zjmf_cw_lang.interface_settings
      },
      data: function () {
        return {
          jyFlag: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "mail",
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
          xzMrApi: "",
          apiList: []
        };
      },
      filters: {
        statusFilter: function (t) {
          return 0 === t ? "禁用" : 1 === t ? "启用" : 3 === t ? "未安装" : void 0;
        }
      },
      methods: {
        async getData() {
          this.tableLoading = true;
          const { data } = await Object(u["a"])();
          if (data.status == 200) {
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
          this.azName = t, this.dialogVisibleAz = !0;
        },
        async plInstallHandleClick() {
          const { data } = await Object(u["e"])({
            name: this.azName,
            module: "mail",
            mail_default_send: this.mrRadio
          });
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.dialogVisibleAz = false;
          } else {
            this.$message.warning(data.msg);
          }
        },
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
            module: "mail",
            mail_default_send_name: this.xzMrApi
          });
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
            this.xzMrApi = "";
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
          const { data } = await Object(u["c"])(id);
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
          const payload = { id: this.plInfo.id, module: "mail", config: [] };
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
          const { data } = await Object(p["d"])();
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
          this.jyFlag = !1, this.uninstallDialogVisible = !1, this.xzMrApi = "";
        },
        rowDrag() {
          const body = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(() => {
            d["a"].create(body, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: async ({ oldIndex, newIndex }) => {
                const moved = this.tableData[oldIndex];
                let previous = this.tableData[newIndex];
                if (newIndex === oldIndex) return false;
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
    g = m,
    f = (n("18c04"), n("2877")),
    b = Object(f["a"])(g, o, l, !1, null, "4c65f430", null),
    _ = b.exports,
    h = {
      components: {
        mailSettingsTable1: _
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
    v = h,
    w = (n("d1a6"), Object(f["a"])(v, a, r, !1, null, "66d3fb31", null));
  e["default"] = w.exports;
}
</script>

<style scoped data-scope="data-v-4c65f430">
.ml-10 {
  margin-left: 10px;
}
</style>

<style scoped data-scope="data-v-66d3fb31">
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
