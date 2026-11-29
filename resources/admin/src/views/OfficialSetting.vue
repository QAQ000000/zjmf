<template>
<div>
  <h2>{{ $lang.official_website_set }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="generalForm" :model="generalFormData" :rules="generalFormRules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.cellphone" prop="main_phone">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_phone" clearable="" v-model="generalFormData.main_phone"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.address" prop="main_address">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_address" clearable="" v-model="generalFormData.main_address"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.internet_content_provider" prop="record_no">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_internet_content_provider" clearable="" v-model="generalFormData.record_no"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.coordinate" prop="map">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_coordinate" clearable="" v-model="generalFormData.map"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.official_website_logo" prop="www_logo">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter" clearable="" v-model="generalFormData.www_logo"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.keyword" prop="seo_keywords">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_keyword" clearable="" v-model="generalFormData.seo_keywords"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="seo_desc">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="generalFormData.seo_desc"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.company_profile_us" prop="company_profile">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.enter_company_profile_us" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.company_profile"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.head" prop="header">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.header"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.bottom" prop="footer">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.footer"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.whether_open_head_bottom" prop="login_header_footer">
        <el-switch active-value="1" inactive-value="0" v-model="generalFormData.login_header_footer"></el-switch>
      </el-form-item>
      <el-form-item v-if='"1" === generalFormData.login_header_footer' :label="$lang.Login_page_header" prop="login_header">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.login_header"></el-input>
      </el-form-item>
      <el-form-item v-if='"1" === generalFormData.login_header_footer' :label="$lang.Login_page_bottom" prop="login_footer">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.login_footer"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.pendant" prop="web_widgets">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="generalFormData.web_widgets"></el-input>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 79c1 in js/OfficialSetting~f71cff67.97c5fd0b.js:1:96
export default function (e, a, t) {
  "use strict";

  t.r(a);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (t("96cf"), t("1da1")),
    l = t("a494"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.official_website_set
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "190px" : null,
          generalFormData: {
            company_profile: void 0,
            company_name: void 0,
            company_email: "company@yourcompany.com",
            domain: void 0,
            logo_url: void 0,
            logo_url_home: void 0,
            invoice_payto: void 0,
            system_url: void 0,
            activity_limit: void 0,
            per_page_limit: 50,
            main_tenance_mode: "0",
            main_tenance_mode_message: void 0,
            main_tenance_mode_url: void 0,
            home_ip_check: "0",
            admin_ip_check: "0",
            server_clause_url: "http://",
            privacy_clause_url: "http://",
            main_phone: "",
            main_address: "",
            record_no: "",
            map: "",
            www_logo: "",
            seo_keywords: "",
            seo_desc: "",
            header: "",
            footer: "",
            login_header_footer: 0,
            login_header: "",
            login_footer: "",
            web_widgets: ""
          },
          generalFormRules: {
            home_ip_check: [],
            admin_ip_check: [],
            company_name: [{
              required: !0,
              message: this.$lang.please_enter_brand_name,
              trigger: "blur"
            }, {
              pattern: /^.{1,8}$/,
              message: this.$lang.please_enter_brand_name_8,
              trigger: "blur"
            }],
            company_email: [{
              required: !1,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            server_clause_url: [{
              required: !1,
              pattern: /^(((ht|f)tps?):\/\/)?[\w-]+(\.[\w-]+)+([\w.,@?^=%&:/~+#-]*[\w@?^=%&/~+#-])?$/,
              message: this.$lang.please_enter_link,
              trigger: "blur"
            }],
            privacy_clause_url: [{
              required: !1,
              pattern: /^(((ht|f)tps?):\/\/)?[\w-]+(\.[\w-]+)+([\w.,@?^=%&:/~+#-]*[\w@?^=%&/~+#-])?$/,
              message: this.$lang.please_enter_link,
              trigger: "blur"
            }],
            domain: [{
              required: !0,
              message: this.$lang.please_enter_your_installation_address,
              trigger: "blur"
            }],
            system_url: [{
              required: !0,
              message: this.$lang.please_enter_webhome_page_link,
              trigger: "blur"
            }]
          },
          num_recordsOptions: [10, 15, 20, 25, 50, 100],
          btnLoading: !1
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var t, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(l["f"])();
                case 2:
                  if (t = a.sent, r = t.data, 200 === r.status) {
                    a.next = 6;
                    break;
                  }
                  return a.abrupt("return", !1);
                case 6:
                  e.generalFormData = r.data.config_value, localStorage.setItem("common", JSON.stringify(r.data.config_value)), localStorage.setItem("limit", r.data.config_value.per_page_limit);
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.generalForm.validate(function () {
            var a = Object(o["a"])(regeneratorRuntime.mark(function a(t) {
              var r, n;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (!t) {
                      a.next = 11;
                      break;
                    }
                    return e.generalFormData.main_tenance_mode || (e.generalFormData.main_tenance_mode = "0", e.generalFormData.main_tenance_mode_message = void 0, e.generalFormData.main_tenance_mode_url = void 0), e.btnLoading = !0, a.next = 5, Object(l["r"])(e.generalFormData);
                  case 5:
                    r = a.sent, n = r.data, 200 !== n.status ? e.$message({
                      message: n.msg,
                      type: "error"
                    }) : (e.$message({
                      message: n.msg,
                      type: "success"
                    }), e.getData(), e.$store.dispatch("addCommon", e.generalFormData)), e.btnLoading = !1, a.next = 12;
                    break;
                  case 11:
                    return a.abrupt("return", !1);
                  case 12:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.generalForm.resetFields(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    s = i,
    c = (t("7f37"), t("2877")),
    u = Object(c["a"])(s, r, n, !1, null, "3db794f7", null);
  a["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-3db794f7">
::v-deep .el-form-item__label {
  line-height: 20px;
}
</style>
