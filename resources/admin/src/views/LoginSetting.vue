<template>
<div>
  <el-row class="topform_wrap">
    <el-tabs class="custom-tabs" v-model="activeName">
      <el-tab-pane :label="$lang.basic" name="base">
        <el-form ref="loginSettingForm" :model="loginSettingFormData" label-width="auto" label-position="top">
          <el-form-item :label="$lang.customer_registration" prop="">
            <el-checkbox :true-label="1" :false-label="0" v-model="loginSettingFormData.allow_register_phone">{{ $lang.cellphone }}&#32;</el-checkbox>
            <el-checkbox :true-label="1" :false-label="0" v-model="loginSettingFormData.allow_register_email">{{ $lang.email }}&#32;</el-checkbox>
          </el-form-item>
          <el-form-item :label="$lang.customer_login" prop="">
            <el-checkbox :true-label="1" :false-label="0" v-model="loginSettingFormData.allow_login_phone">{{ $lang.cellphone }}&#32;</el-checkbox>
            <el-checkbox :true-label="1" :false-label="0" v-model="loginSettingFormData.allow_login_email">{{ $lang.email }}&#32;</el-checkbox>
            <el-checkbox :true-label="1" :false-label="0" v-model="loginSettingFormData.allow_id">ID</el-checkbox>
          </el-form-item>
          <el-form-item :label="$lang.mailbox_registration_needs_validated" prop="allow_email_register_code">
            <el-switch :active-value="1" :inactive-value="0" v-model="loginSettingFormData.allow_email_register_code"></el-switch>
          </el-form-item>
          <el-form-item label="注册邮箱白名单" prop="register_email_allowlist_enabled">
            <el-switch :active-value="1" :inactive-value="0" :disabled="!settingsLoaded" v-model="loginSettingFormData.register_email_allowlist_enabled" data-testid="register-email-allowlist-enabled"></el-switch>
          </el-form-item>
          <el-form-item label="允许的邮箱域名" prop="register_email_allowlist">
            <el-input type="textarea" :rows="6" :disabled="!settingsLoaded" placeholder="每行一个域名" style="max-width: 360px" v-model="loginSettingFormData.register_email_allowlist" data-testid="register-email-allowlist"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.optional_fields_for_registration" prop="clients_profoptional">
            <template v-for="(item, n) in regOptions">
              <span :key="n" class="mr-20 regOptionsWrapper">
                <el-checkbox v-model="item.check">{{ item.label }}</el-checkbox>
                <el-checkbox true-label="1" false-label="0" :disabled="!item.check" v-model="item.require">{{ $lang.must_fill_in }}&#32;</el-checkbox>
              </span>
            </template>
          </el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane :label="$lang.third_party_login" name="oauth">
        <div class="oauth_msg pl-10">&#32;{{ "all" === radio ? $lang.select_third_party_login : $lang.please_operate_separately_login_mode }}&#32;<el-link class="ml-10" type="primary" href="https://www.idcsmart.com/wiki_list/653.html" target="blank">{{ $lang.help_document }}&#32;</el-link></div>
        <template>
          <el-radio-group class="customRadio ml-20" v-model="radio">
            <el-radio label="all">{{ $lang.all }}</el-radio>
            <el-radio label="active">{{ $lang.activated }}</el-radio>
          </el-radio-group>
        </template>
        <template v-if='"all" === radio'>
          <div class="all_oauth">
            <div v-if="setItemLoading" class="loading-box">
              <Loading></Loading>
            </div>
            <template v-else>
              <div v-for="(t, n) in allOauthList" :key="n" class="oauth_item" :class="{   item_active: t.check }" @click="t.builtin ? radio = 'active' : setItem(t.dirName)">
                <span class="mr-20">
                  <i v-if="t.check" class="iconfont icon-xuanzhong color_primary"></i>
                  <i v-else class="iconfont icon-duoxuanweixuanzhong color_gray"></i>
                </span>
                <div v-if="!t.builtin" class="oauth_img_box" v-html="$safeIconHtml(t.img)"></div>
                <span class="oauth_item_name">{{ t.name }}</span>
              </div>
            </template>
          </div>
        </template>
        <template v-if='"active" === radio'>
          <div class="active_wrapper">
            <div v-for="(item, n) in activeList" :key="n" class="wrapper__from__ori active_item" :data-title="item.name">
              <span v-if="!item.builtin" class="ori__switch">
                <el-switch :active-value="1" :inactive-value="0" :disabled='!professionalFunc.includes("Oauth")' @change="suspend(item)" v-model="item.status"></el-switch>
              </span>
              <span class="product_btnGroup" style="top: 6px">
                <el-button style="margin-left: 10px" @click="submit(item)">{{ $lang.save }}</el-button>
              </span>
              <el-form ref="elForm" style="padding-left: 20px" inline="" size="small" label-width="auto" label-position="top">
                <el-form-item v-for="(subItem, r) in item.config" :key="r" :label="r" prop="">
                  <el-switch v-if='"switch" === subItem.type' v-model="subItem.value" :active-value="1" :inactive-value="0" />
                  <el-input v-if='"text" === subItem.type' :style='{   width: "180px" }' size="small" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
                  <el-input v-if='"textarea" === subItem.type' :style='{   width: "180px" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter" clearable="" v-model="subItem.value"></el-input>
                  <el-select v-if='"select" === subItem.type' :style='{   width: "180px" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="subItem.value">
                    <el-option v-for="(e, t) in subItem.options" :key="t" :label="e" :value="t"></el-option>
                  </el-select>
                  <el-radio v-if='"radio" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-radio>
                  <el-checkbox v-if='"checkbox" === subItem.type' v-model="subItem.value">{{ $lang.alternative_option }}</el-checkbox>
                </el-form-item>
                <el-form-item v-if="item.admin_supported" label="允许管理员登录">
                  <el-switch v-model="item.admin_login_enabled" :active-value="1" :inactive-value="0" />
                </el-form-item>
              </el-form>
              <div v-if="item.callback_url" class="item_url">{{ item.callback_url }}</div>
            </div>
          </div>
        </template>
      </el-tab-pane>
    </el-tabs>
  </el-row>
  <div v-if='"base" === activeName' class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" :disabled="!settingsLoaded" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="loading_wrapper">
  <svg style="margin: auto; background: #fff; display: block" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200px" height="200px" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid">
    <g transform="translate(20 50)">
      <circle cx="0" cy="0" r="6" fill="#e15b64">
        <animateTransform attributeName="transform" type="scale" begin="-0.375s" calcMode="spline" keySplines="0.3 0 0.7 1;0.3 0 0.7 1" values="0;1;0" keyTimes="0;0.5;1" dur="1s" repeatCount="indefinite"></animateTransform>
      </circle>
    </g>
    <g transform="translate(40 50)">
      <circle cx="0" cy="0" r="6" fill="#f8b26a">
        <animateTransform attributeName="transform" type="scale" begin="-0.25s" calcMode="spline" keySplines="0.3 0 0.7 1;0.3 0 0.7 1" values="0;1;0" keyTimes="0;0.5;1" dur="1s" repeatCount="indefinite"></animateTransform>
      </circle>
    </g>
    <g transform="translate(60 50)">
      <circle cx="0" cy="0" r="6" fill="#abbd81">
        <animateTransform attributeName="transform" type="scale" begin="-0.125s" calcMode="spline" keySplines="0.3 0 0.7 1;0.3 0 0.7 1" values="0;1;0" keyTimes="0;0.5;1" dur="1s" repeatCount="indefinite"></animateTransform>
      </circle>
    </g>
    <g transform="translate(80 50)">
      <circle cx="0" cy="0" r="6" fill="#81a3bd">
        <animateTransform attributeName="transform" type="scale" begin="0s" calcMode="spline" keySplines="0.3 0 0.7 1;0.3 0 0.7 1" values="0;1;0" keyTimes="0;0.5;1" dur="1s" repeatCount="indefinite"></animateTransform>
      </circle>
    </g>
  </svg>
  <span>正在加载...</span>
</div>
</legacy-template>

<script>
// Baseline module 202eb in js/LoginPage~31ecd969.571e15f0.js:1:116
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0;
  a("4de4");
  a("caad");
  a("b0c0");
  a("2532");
  var o = __adminRender1,
    l = __adminStaticRenderFns1,
    s = {
      data: function () {
        return {};
      }
    },
    c = s,
    u = (a("4e11"), a("2877")),
    g = Object(u["a"])(c, o, l, !0, null, "7d2bac02", null),
    f = g.exports,
    _ = a("e1b8"),
    d = a("a494"),
    m = a("7ded"),
    p = {
      components: {
        Loading: f
      },
      data: function () {
        return {
          radioA: void 0,
          setItemLoading: !1,
          activeList: [],
          allOauthList: [],
          oauthList: [],
          radio: "all",
          activeName: "base",
          loginSettingFormData: {
            login_register_custom_require: [],
            allow_phone: 0,
            allow_email: 0,
            allow_wechat: 0,
            allow_email_register_code: 0,
            register_email_allowlist_enabled: 0,
            register_email_allowlist: "",
            wechat_login_appid: "",
            wechat_login_secret: "",
            clients_profoptional: [],
            allow_register_phone: 0,
            allow_register_email: 0,
            allow_login_phone: 0,
            allow_login_email: 0,
            allow_id: 0
          },
          regOptions: [],
          btnLoading: !1,
          settingsLoaded: false,
          clients_profoptionalOptions: [],
          professionalFunc: ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"]
        };
      },
      methods: {
        async getData() {
          this.settingsLoaded = false;
          const {data} = await Object(d["i"])();
          if (data.status !== 200) return false;
          const config = data.data;
          for (const field of [
            "register_email_allowlist_enabled", "register_email_allowlist", "allow_phone", "allow_email",
            "allow_wechat", "allow_email_register_code", "wechat_login_appid", "wechat_login_secret"
          ]) {
            this.loginSettingFormData[field] = config[field];
          }
          this.loginSettingFormData.clients_profoptional = config.clients_profoptional_checked;
          for (const field of ["allow_register_phone", "allow_register_email", "allow_login_phone", "allow_login_email", "allow_id"]) {
            this.loginSettingFormData[field] = config[field];
          }
          this.clients_profoptionalOptions = config.clients_profoptional_list;
          const options = [];
          for (const value in config.clients_profoptional_list) {
            options.push({label: config.clients_profoptional_list[value], value});
          }
          for (const option of options) {
            option.check = config.clients_profoptional_checked.includes(option.value);
          }
          for (let index = 0; index < config.login_register_custom_require.length; index++) {
            const field = config.login_register_custom_require[index];
            for (const option of options) {
              if (field.name === option.value) option.require = field.require;
            }
          }
          this.regOptions = options;
          this.settingsLoaded = true;
        },
        submitForm: function () {
          if (!this.settingsLoaded) return;
          this.$refs.loginSettingForm.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const form = this.loginSettingFormData;
            for (let index = 0; index < this.regOptions.length; index++) {
              const option = this.regOptions[index];
              form.login_register_custom_require[index] = {};
              this.$set(form.login_register_custom_require[index], "name", option.value);
              this.$set(form.login_register_custom_require[index], "require", option.require);
            }
            form.clients_profoptional = [];
            for (let index = 0; index < this.regOptions.length; index++) {
              const option = this.regOptions[index];
              if (option.check) form.clients_profoptional.push(option.value);
            }
            form.login_register_custom_require = form.login_register_custom_require.filter(field =>
              form.clients_profoptional.includes(field.name)
            );
            const {data} = await Object(d["u"])(this.$qs.stringify(form));
            if (data.status !== 200) {
              this.$message({message: data.msg, type: "error"});
            } else {
              this.$message({message: data.msg, type: "success"});
              this.getData();
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.loginSettingForm.resetFields(), this.getData();
        },
        async getOauth() {
          const {data} = await Object(_["b"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          for (let index = 0; index < data.data.length; index++) {
            const plugin = data.data[index];
            plugin.check = plugin.status === 1 || plugin.status === 0;
          }
          this.allOauthList = data.data;
        },
        async getOauthConfig() {
          const {data} = await Object(_["a"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.activeList = data.data;
        },
        async setItem(dirName) {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          this.setItemLoading = true;
          const {data} = await Object(_["c"])({dirName});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.setItemLoading = false;
            return;
          }
          this.$message.success(data.msg);
          this.setItemLoading = false;
          this.getOauth();
          this.getOauthConfig();
        },
        async submit(plugin) {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          const payload = {dirName: plugin.dirName};
          const app = {};
          for (const key in plugin.config) {
            const field = plugin.config[key];
            app[field.name] = field.value;
          }
          if (plugin.admin_supported) payload.admin_login_enabled = plugin.admin_login_enabled;
          payload.app = app;
          const {data} = await Object(_["d"])(this.$qs.stringify(payload));
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOauth();
          this.getOauthConfig();
        },
        async suspend(plugin) {
          if (!this.professionalFunc.includes("Oauth")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          const {data} = await Object(_["e"])({dirName: plugin.dirName});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOauth();
          this.getOauthConfig();
        },
        async getCommon() {
          const {data} = await Object(m["b"])();
          if (data.status !== 200) this.$message.error(data.msg);
        }
      },
      created: function () {
        this.getData(), this.getOauth(), this.getOauthConfig(), this.getCommon();
      }
    },
    b = p,
    h = (a("4ef5"), Object(u["a"])(b, n, r, !1, null, "5e3ec2d6", null));
  t["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-7d2bac02">
.loading_wrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
</style>

<style scoped data-scope="data-v-5e3ec2d6">
.oauth_img_box {
  width: 30px;
  height: 30px;
  overflow: hidden;
}
.ori__switch {
  position: absolute;
  left: 5px;
  top: 8px;
  z-index: 11;
}
.wrapper__from__ori {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  position: relative;
  -webkit-box-shadow: 0 4px 8px 1px rgba(6,75,179,.04);
  box-shadow: 0 4px 8px 1px rgba(6,75,179,.04);
  border-radius: 4px;
  border: 1px solid #f3f3f3;
  padding-top: 45px;
  width: 100%;
}
.wrapper__from__ori:after {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  content: attr(data-title);
  color: #333;
  font-weight: 700;
  border-radius: 4px 4px 0 0;
  padding-left: 53px;
  height: 40px;
  position: absolute;
  top: 0;
  background-color: #eef2fd;
  z-index: 0;
}
.oauth_msg,.wrapper__from__ori:after {
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
}
.oauth_msg {
  margin-left: 10px;
  margin-bottom: 20px;
  background-color: rgba(255,160,0,.1);
  color: #798494;
  border-left: 4px solid #ffa000;
  height: 20px;
}
.active_wrapper,.all_oauth {
  margin-top: 18px;
  margin-left: 10px;
}
.active_item {
  min-width: 450px;
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
  min-height: 130px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 8px 1px rgba(6,75,179,.04);
  box-shadow: 0 4px 8px 1px rgba(6,75,179,.04);
  border-radius: 4px;
  border: 1px solid #eef2fd;
  margin-right: 20px;
  margin-bottom: 20px;
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  padding-bottom: 10px;
}
.active_item .item_url {
  padding-left: 20px;
  font-size: 12px;
  color: #999;
}
.oauth_item {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  width: 180px;
  height: 60px;
  background-color: #fdfdfd;
  border-radius: 4px;
  border: 1px solid #f0f2f5;
  margin-right: 20px;
  margin-bottom: 20px;
  cursor: pointer;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding-left: 17px;
}
.oauth_item_name {
  font-size: 12px;
  color: #333;
  margin-left: 10px;
}
.item_active {
  background-color: #fff;
  -webkit-box-shadow: 0 4px 9px 1px rgba(45,70,161,.1);
  box-shadow: 0 4px 9px 1px rgba(45,70,161,.1);
  border: 1px solid #2f54ea;
}
.regOptionsWrapper {
  display: grid;
  grid-template-columns: repeat(2,1fr);
  max-width: 200px;
}
</style>
