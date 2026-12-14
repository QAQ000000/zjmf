<template>
<div class="theme-template">
  <h2>{{ $lang.third_party_login }}</h2>
  <el-row class="topform_wrap" :gutter="15">
    <div class="oauth_msg pl-10">&#32;{{ $lang.select_third_party_login }}&#32;<el-link class="ml-10" type="primary" href="https://www.idcsmart.com/wiki_list/653.html" target="blank">{{ $lang.help_document }}&#32;</el-link></div>
    <el-alert v-if="0 == license_type" style="margin-bottom: 10px" title="" :closable="false" type="warning">
      <span>{{ $lang.zyb_tips_pay_text }}<el-link class="ml-10" type="primary" href="https://www.idcsmart.com/finance_business.html" target="blank">{{ $lang.mfcw_zyb }}&#32;</el-link></span>
    </el-alert>
    <el-table :data="tableData">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column label="ID" prop="id" width="160" align="center"></el-table-column>
      <el-table-column :label="$lang.name_designation" prop="name" align="center"></el-table-column>
      <el-table-column :label="$lang.developer" prop="author" align="center"></el-table-column>
      <el-table-column prop="version" :label="$lang.current_version"></el-table-column>
      <el-table-column :label="$lang.state" prop="status" align="center">
        <template slot-scope="{ row: n }">
          <template v-if="n.builtin && n.status">
            <span v-if="n.client_passkey_login">客户</span><span v-if="n.client_passkey_login && n.admin_passkey_login">、</span><span v-if="n.admin_passkey_login">管理员</span>
          </template>
          <i v-else-if="0 == n.status" class="el-icon-circle-close no-icon"></i>
          <i v-else-if="1 == n.status" class="el-icon-circle-check yes-icon"></i>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="200" align="center">
        <template slot-scope="{ row: n }">
          <el-button v-if="!n.builtin && 3 == n.status" style="color: #3B9113" size="small" type="text" :disabled="0 == license_type" @click="setItem(n)">{{ $lang.install }}</el-button>
          <el-button v-if="!n.builtin && 0 == n.status" style="color: #2E53E9" size="small" type="text" :disabled="0 == license_type" @click="suspend(n)">{{ $lang.start_using }}</el-button>
          <el-button v-if="!n.builtin && 1 == n.status" style="color: #D9001B" size="small" type="text" :disabled="0 == license_type" @click="suspend(n)">{{ $lang.forbidden }}</el-button>
          <el-button v-if="!n.builtin && 3 != n.status" style="color: #F59A23" size="small" type="text" :disabled="0 == license_type" @click="setItem(n)">{{ $lang.uninstall }}</el-button>
          <el-button v-if="n.builtin || 1 == n.status" style="color: #aaaaaa" size="small" type="text" :disabled="!n.builtin && 0 == license_type" @click="config(n)">{{ $lang.configuration }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </el-row>
  <el-dialog :before-close="handleClose" :title="$lang.configuration" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <el-form ref="elForm" style="padding-left: 20px" :label-width="labelWidth" size="small">
      <el-form-item v-for="(subItem, n) in configs" :key="n" :label="n" prop="">
        <el-switch v-if='"switch" === subItem.type' v-model="subItem.value" :active-value="1" :inactive-value="0" />
        <el-input v-if='"text" === subItem.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
        <el-input v-if='"textarea" === subItem.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
        <el-select v-if='"select" === subItem.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="subItem.value">
          <el-option v-for="(t, e) in subItem.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <el-radio v-if='"radio" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-radio>
        <el-checkbox v-if='"checkbox" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-checkbox>
      </el-form-item>
      <el-form-item v-if="adminSupported" label="允许管理员登录">
        <el-switch v-model="adminEnabled" :active-value="1" :inactive-value="0" />
      </el-form-item>
    </el-form>
    <div v-if="callbackUrl">{{ callbackUrl }}</div>
    <span class="dialog-footer" slot="footer">
      <el-button @click="cancel">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="submit">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module f957 in js/ThirdLogin~31ecd969.935a2acd.js:1:3080
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0;
  a("4de4");
  a("caad");
  a("b0c0");
  a("2532");
  var i = a("e1b8"),
    l = a("8180"),
    o = a("7ded"),
    u = {
      metaInfo: {
        title: window.zjmf_cw_lang.third_party_login
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          row: {},
          dialogVisible: !1,
          tableLoading: !1,
          tableData: [],
          professionalFunc: ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"],
          configForm: {},
          oauthConfigList: [],
          configs: [],
          adminSupported: false,
          adminEnabled: 0,
          callbackUrl: "",
          license_type: 1
        };
      },
      mounted: function () {
        this.getCommon(), this.getOauthConfig(), this.getOauth(), this.license_type = sessionStorage.getItem("zjmf_cw_license_type");
      },
      methods: {
        async setItem(plugin) {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          const {data} = await Object(i["c"])({dirName: plugin.dirName});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOauth();
          this.getOauthConfig();
        },
        async submit() {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          const payload = {dirName: this.row.dirName};
          const app = {};
          for (const key in this.configs) {
            const field = this.configs[key];
            app[field.name] = field.value;
          }
          if (this.adminSupported) payload.admin_login_enabled = this.adminEnabled;
          payload.app = app;
          const {data} = await Object(i["d"])(this.$qs.stringify(payload));
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOauth();
          this.getOauthConfig();
          this.dialogVisible = false;
        },
        async getOauthConfig() {
          const {data} = await Object(i["a"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.oauthConfigList = data.data;
        },
        config: function (t) {
          const settings = this.oauthConfigList.find(plugin => plugin.dirName === t.dirName);
          if (!settings) return;
          this.row = t;
          this.configs = Object.fromEntries(Object.entries(settings.config).map(([label, field]) => [label, {...field}]));
          this.adminSupported = settings.admin_supported;
          this.adminEnabled = settings.admin_login_enabled || 0;
          this.callbackUrl = settings.callback_url || "";
          this.dialogVisible = true;
        },
        cancel: function () {
          this.dialogVisible = !1;
        },
        handleClose: function (t) {
          this.dialogVisible = false;
          t();
        },
        async suspend(plugin) {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          const {data} = await Object(i["e"])({dirName: plugin.dirName});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOauth();
        },
        async getCommon() {
          const {data} = await Object(o["b"])();
          if (data.status !== 200) this.$message.error(data.msg);
        },
        async getOauth() {
          const {data} = await Object(i["b"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData = data.data;
        }
      }
    },
    c = u,
    d = (a("5a70"), a("2877")),
    p = Object(d["a"])(c, n, r, !1, null, "495b0d15", null);
  e["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-495b0d15">
.oauth_msg {
  margin-left: 10px;
  margin-bottom: 5px;
  background-color: rgba(255,160,0,.1);
  color: #798494;
  border-left: 4px solid #ffa000;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
}
.ml-10 {
  margin-left: 10px;
}
</style>
