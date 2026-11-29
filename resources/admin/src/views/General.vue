<template>
<div class="general">
  <el-tabs @tab-click="handleClick" v-model="activeName">
    <el-tab-pane :label="$lang.basic_information" name="1">
      <el-form ref="baseInfoForm" :model="baseInfoForm" :rules="baseInfoFormRules" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.brand_name" prop="company_name">
          <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_brand_name" clearable="" v-model="baseInfoForm.company_name"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.system_href" prop="domain">
          <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_your_installation_address" clearable="" v-model="baseInfoForm.domain"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.website_domain_name" prop="system_url">
          <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_webhome_page_link" clearable="" v-model="baseInfoForm.system_url"></el-input>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane :label="$lang.localization" name="2">
      <el-form ref="localForm" :model="localForm" :rules="localFormRules" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.default_language" prop="language">
          <span slot="label">&#32;{{ $lang.default_language }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.default_language_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.default_language_pla" v-model="localForm.language">
            <el-option v-for="(e, a) in languageOptions" :key="a" :label="e.display_name" :value="e.display_lang"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.enable_language_menu" prop="allow_user_language">
          <el-switch active-value="1" inactive-value="0" :active-text="$lang.enable_language_menu_active_text" v-model="localForm.allow_user_language"></el-switch>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane :label="$lang.show_setting" name="3">
      <el-form ref="showForm" :model="showForm" :rules="showFormRules" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.show_records_per_page" prop="per_page_limit">
          <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.show_records_per_page_pla" v-model="showForm.per_page_limit">
            <el-option v-for="(e, a) in num_recordsOptions" :key="a" :label="e" :value="e"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item v-if="1 == license_type" :label="$lang.front_desk_credit" prop="credit_limit">
          <el-switch active-value="1" inactive-value="0" v-model="showForm.credit_limit"></el-switch>
        </el-form-item>
        <el-form-item :label="$lang.custom_start_customer_id" prop="allow_custom_clients_id">
          <el-switch active-value="1" inactive-value="0" v-model="showForm.allow_custom_clients_id"></el-switch>
        </el-form-item>
        <el-form-item v-if="1 == showForm.allow_custom_clients_id" :label="$lang.custom_id_prefix" prop="custom_clients_id_start">
          <span slot="label">&#32;{{ $lang.custom_id_prefix_tips_text }}&#32;</span>
          <el-input :style='{   width: "260px" }' size="small" :maxlength="10" :placeholder="$lang.ten_interface" clearable="" v-model="showForm.custom_clients_id_start"></el-input>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane :label="$lang.basic_security" name="4">
      <el-form ref="baseSafeForm" :model="baseSafeForm" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.background_management_path" prop="">
          <el-link href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=120&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="_blank">{{ $lang.modify_tutorial }}</el-link>
        </el-form-item>
        <el-form-item :label="$lang.administrator_login_time" prop="cancellation_time">
          <el-input-number :style='{   width: "260px" }' size="small" :min="1" :controls="false" v-model="baseSafeForm.cancellation_time"></el-input-number>
        </el-form-item>
        <el-form-item :label="$lang.front_desk_login_ip_check" prop="home_ip_check">
          <span slot="label">&#32;{{ $lang.front_desk_login_ip_check }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.front_desk_login_ip_check_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-switch active-value="1" inactive-value="0" v-model="baseSafeForm.home_ip_check"></el-switch>
        </el-form-item>
        <el-form-item :label="$lang.last_desk_login_ip_check" prop="admin_ip_check">
          <el-switch active-value="1" inactive-value="0" v-model="baseSafeForm.admin_ip_check"></el-switch>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane :label="$lang.maintenance_mode" name="5">
      <el-form ref="modeForm" :model="modeForm" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.maintenance_mode" prop="main_tenance_mode">
          <span slot="label">&#32;{{ $lang.maintenance_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.maintenance_mode_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-switch active-value="1" inactive-value="0" :active-text="$lang.maintenance_mode_active_text" v-model="modeForm.main_tenance_mode"></el-switch>
        </el-form-item>
        <el-form-item :label="$lang.maintenance_mode_info" prop="main_tenance_mode_message">
          <el-input :style='{   width: "400px" }' size="small" type="textarea" :placeholder="$lang.maintenance_mode_info_pla" :autosize="{   minRows: 4,   maxRows: 5 }" v-model="modeForm.main_tenance_mode_message"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.maintenance_mode_href" prop="main_tenance_mode_url">
          <span slot="label">&#32;{{ $lang.maintenance_mode_href }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.maintenance_mode_href_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-input :style='{   width: "400px" }' size="small" :placeholder="$lang.maintenance_mode_href_pla" clearable="" v-model="modeForm.main_tenance_mode_url"></el-input>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane :label="$lang.debug_debugging" name="6">
      <el-form ref="debugForm" :model="debugForm" :label-width="labelWidth" label-position="top">
        <el-form-item :label="$lang.debug_debugging" prop="shd_debug_model">
          <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.debug_active_text" @change="submitForm" v-model="debugForm.shd_debug_model"></el-switch>
        </el-form-item>
        <el-form-item v-if="1 == debugForm.shd_debug_model">
          <div class="self-text-area">&#32;{{ debugForm.shd_debug_model_auth }}&#32;</div>
          <el-alert style="width: 490px; margin: 10px 0px" :title='"调试模式将于" + countDown + "小时后自动关闭"' :closable="false" type="warning"></el-alert>
          <el-button v-clipboard="debugForm.shd_debug_model_auth" v-clipboard:success="onCopy" type="primary" size="small">复制</el-button>
        </el-form-item>
      </el-form>
    </el-tab-pane>
  </el-tabs>
  <div v-if="6 != activeName" class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module ff7c in js/General~31ecd969.f719a54e.js:1:2058
export default function (e, a, t) {
  "use strict";

  t.r(a);
  var s = __adminRender0,
    l = __adminStaticRenderFns0,
    n = (t("a15b"), t("d81d"), t("fb6a"), t("b0c0"), t("ce3c")),
    o = {
      data: function () {
        var e = function (e, a, t) {
            var s = /^[0-9]*$/;
            if (s.test(a)) return t();
            t(new Error("请输入10位以内的整数"));
          },
          a = function (e, a, t) {
            var s = "网站域名";
            "domain" == e.field && (s = "系统链接");
            var l = /(http|https):\/\/([\w.]+\/?)\S*/;
            if (l.test(a) && "/" != a.substr(a.length - 1, 1)) return t();
            t(new Error("".concat(s, "必须以http://或https://开头，且不能以 / 结尾")));
          };
        return {
          now: this.$moment(),
          endDate: void 0,
          debugForm: {
            shd_debug_model: 0,
            shd_debug_model_auth: "func"
          },
          language: "",
          languageList: [],
          activeName: "1",
          languageOptions: [],
          labelWidth: window.document.body.clientWidth > 768 ? "190px" : null,
          baseInfoForm: {
            company_name: "",
            domain: "",
            system_url: ""
          },
          localForm: {
            language: "",
            allow_user_language: ""
          },
          showForm: {
            per_page_limit: "",
            credit_limit: "",
            allow_custom_clients_id: "",
            custom_clients_id_start: ""
          },
          baseSafeForm: {
            cancellation_time: "",
            home_ip_check: "",
            admin_ip_check: ""
          },
          modeForm: {
            main_tenance_mode: "",
            main_tenance_mode_message: "",
            main_tenance_mode_url: ""
          },
          baseInfoFormRules: {
            company_name: [{
              required: !0,
              message: this.$lang.please_enter_brand_name,
              trigger: "blur"
            }],
            domain: [{
              required: !0,
              message: this.$lang.please_enter_system_href,
              trigger: "blur"
            }, {
              validator: a,
              trigger: "blur"
            }],
            system_url: [{
              required: !0,
              message: this.$lang.please_enter_webhome_page_link,
              trigger: "blur"
            }, {
              validator: a,
              trigger: "blur"
            }]
          },
          localFormRules: {
            language: [{
              required: !0,
              message: this.$lang.default_language_pla,
              trigger: "change"
            }]
          },
          showFormRules: {
            custom_clients_id_start: [{
              validator: e,
              trigger: "blur"
            }]
          },
          num_recordsOptions: [10, 15, 20, 25, 50, 100],
          btnLoading: !1,
          license_type: 1
        };
      },
      methods: {
        PrefixInteger: function (e, a) {
          return (Array(a).join(0) + e).slice(-a);
        },
        onCopy: function () {
          this.$message({
            message: this.$lang.copy_success,
            type: "success"
          });
        },
        getDetail: function () {
          var e = this,
            a = [];
          switch (this.activeName) {
            case "1":
              a = ["company_name", "domain", "system_url"], Object(n["a"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : e.baseInfoForm = a.data.data;
              });
              break;
            case "2":
              a = ["language", "allow_user_language"], Object(n["a"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : e.localForm = a.data.data;
              });
              break;
            case "3":
              a = ["per_page_limit", "credit_limit", "allow_custom_clients_id", "custom_clients_id_start"], Object(n["a"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : e.showForm = a.data.data;
              });
              break;
            case "4":
              a = ["cancellation_time", "home_ip_check", "admin_ip_check"], Object(n["a"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : e.baseSafeForm = a.data.data;
              });
              break;
            case "5":
              a = ["main_tenance_mode", "main_tenance_mode_message", "main_tenance_mode_url"], Object(n["a"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : e.modeForm = a.data.data;
              });
              break;
            case "6":
              Object(n["c"])({
                param: a
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : (e.debugForm = a.data.data, e.endDate = 1e3 * a.data.data.shd_debug_model_expire_time);
              });
              break;
            default:
              break;
          }
        },
        handleClick: function (e) {
          this.activeName = e.name, this.getDetail();
        },
        getOptions: function () {
          var e = this,
            a = ["language"];
          Object(n["b"])({
            param: a
          }).then(function (a) {
            200 !== a.data.status ? e.$message({
              message: a.data.msg,
              type: "error"
            }) : e.languageOptions = a.data.data.language.lang_file_config;
          });
        },
        submitForm: function () {
          var e = this;
          switch (this.activeName) {
            case "1":
              this.$refs.baseInfoForm.validate(function (a) {
                a && (e.btnLoading = !0, Object(n["f"])(e.baseInfoForm).then(function (a) {
                  200 !== a.data.status ? (e.$message({
                    message: a.data.msg,
                    type: "error"
                  }), e.btnLoading = !1) : (e.$message({
                    message: a.data.msg,
                    type: "success"
                  }), e.getDetail(), e.btnLoading = !1);
                }));
              });
              break;
            case "2":
              this.$refs.localForm.validate(function (a) {
                a && (e.btnLoading = !0, e.languageOptions.map(function (a) {
                  a.display_lang == e.localForm.language && e.$set(e.localForm, "language_system", a.display_flag);
                }), Object(n["f"])(e.localForm).then(function (a) {
                  200 !== a.data.status ? (e.$message({
                    message: a.data.msg,
                    type: "error"
                  }), e.btnLoading = !1) : (e.$message({
                    message: a.data.msg,
                    type: "success"
                  }), e.getDetail(), e.btnLoading = !1);
                }));
              });
              break;
            case "3":
              this.$refs.showForm.validate(function (a) {
                a && (e.btnLoading = !0, Object(n["f"])(e.showForm).then(function (a) {
                  200 !== a.data.status ? (e.$message({
                    message: a.data.msg,
                    type: "error"
                  }), e.btnLoading = !1) : (e.$message({
                    message: a.data.msg,
                    type: "success"
                  }), e.getDetail(), e.btnLoading = !1);
                }));
              });
              break;
            case "4":
              this.btnLoading = !0, Object(n["f"])(this.baseSafeForm).then(function (a) {
                200 !== a.data.status ? (e.$message({
                  message: a.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: a.data.msg,
                  type: "success"
                }), e.getDetail(), e.btnLoading = !1);
              });
              break;
            case "5":
              this.btnLoading = !0, Object(n["f"])(this.modeForm).then(function (a) {
                200 !== a.data.status ? (e.$message({
                  message: a.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: a.data.msg,
                  type: "success"
                }), e.getDetail(), e.btnLoading = !1);
              });
              break;
            case "6":
              this.btnLoading = !0;
              var a = this.debugForm.shd_debug_model,
                t = {
                  shd_debug_model: a
                };
              Object(n["g"])(t).then(function (a) {
                200 !== a.data.status ? (e.$message({
                  message: a.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: a.data.msg,
                  type: "success"
                }), e.getDetail(), e.btnLoading = !1);
              });
              break;
            default:
              break;
          }
        },
        resetForm: function () {
          this.$refs.baseInfoForm.resetFields(), this.$refs.localForm.resetFields(), this.$refs.showForm.resetFields(), this.$refs.baseSafeForm.resetFields(), this.$refs.modeForm.resetFields(), this.getDetail();
        }
      },
      created: function () {
        this.getOptions(), this.getDetail(), this.license_type = sessionStorage.getItem("zjmf_cw_license_type");
      },
      mounted: function () {
        var e = this;
        setInterval(function () {
          e.now = e.$moment();
        }, 1e3);
      },
      computed: {
        countDown: function () {
          var e = this.now,
            a = this.endDate,
            t = this.$moment.duration(a - e, "ms"),
            s = t.get("hours");
          t.get("minutes"), t.get("seconds");
          return this.PrefixInteger(s, 2);
        }
      }
    },
    r = o,
    i = (t("7b4c"), t("2877")),
    m = Object(i["a"])(r, s, l, !1, null, "1bfdabd9", null);
  a["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-1bfdabd9">
::v-deep .el-tabs__content {
  padding-bottom: 10px;
}
.self-text-area {
  padding: 0 10px;
  height: 300px;
  width: 490px;
  overflow-x: hidden;
  border: 1px solid #dcdfe6;
}
.el-alert {
  padding: 0 !important;
}
</style>
