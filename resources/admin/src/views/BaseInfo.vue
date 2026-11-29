<template>
<div>
  <h2>{{ $lang.basic_information }}</h2>
  <el-tabs v-model="activeName">
    <el-tab-pane :label="$lang.official_website" name="official"></el-tab-pane>
    <el-tab-pane :label="$lang.member_center" name="menber"></el-tab-pane>
  </el-tabs>
  <el-row class="topform_wrap">
    <el-form v-if='"official" === activeName' ref="generalForm" :model="generalFormData" :rules="generalFormRules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.cellphone" prop="main_phone">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_phone" clearable="" v-model="generalFormData.main_phone"></el-input>
      </el-form-item>
      <el-form-item label="qq" prop="company_qq">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_qq" clearable="" v-model="generalFormData.company_qq"></el-input>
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
    <menber-base-info v-else-if='"menber" === activeName' ref="menberBaseInfo"></menber-base-info>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="theme-template">
  <el-row class="topform_wrap" :gutter="15">
    <el-form ref="baseForm" class="mt-20" :model="baseForm" label-width="100px" label-position="top">
      <el-form-item :label="$lang.logo_address_login_page" prop="logo_url">
        <span slot="label">&#32;{{ $lang.logo_address_login_page }}&#32;<el-popover placement="top-start" title="" trigger="hover"><el-row><el-col :span="24">举例1：图片位置 /public/upload/logo1.png，此处填写：/upload/logo1.png</el-col><el-col :span="24">{{ $lang.img_width_not_exceeding_220 }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.explicit_address_logo" clearable="" v-model="baseForm.logo_url"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.logo_address_login_page_2" prop="logo_url_home">
        <span slot="label">&#32;{{ $lang.logo_address_login_page_2 }}&#32;<el-popover placement="top-start" title="" trigger="hover"><el-row><el-col :span="24">举例1：图片位置 /public/upload/logo1.png，此处填写：/upload/logo1.png</el-col><el-col :span="24">{{ $lang.img_width_not_exceeding_150 }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.explicit_address__customer_centerlogo" clearable="" v-model="baseForm.logo_url_home"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.logo_address_login_page_3" prop="logo_url_home">
        <span slot="label">&#32;{{ $lang.logo_address_login_page_3 }}&#32;<el-popover placement="top-start" title="" trigger="hover"><el-row><el-col :span="24">举例1：图片位置 /public/upload/logo1.png，此处填写：/upload/logo1.png</el-col><el-col :span="24">{{ $lang.square_pictures_recommended }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.set_logo" clearable="" v-model="baseForm.logo_url_home_mini"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.logo_address_login_page_4" prop="logo_url_home">
        <span slot="label">&#32;{{ $lang.logo_address_login_page_4 }}&#32;</span>
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.logo_address_login_page_4_pla" clearable="" v-model="baseForm.logo_url_bill"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.login_page_description" prop="custom_login_background_description">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_background_image_describe" clearable="" v-model="baseForm.custom_login_background_description"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.company_mail" prop="company_email">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_company_mail" clearable="" v-model="baseForm.company_email"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.privacy_policy_address" prop="privacy_clause_url">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_privacy_policy_address" clearable="" v-model="baseForm.privacy_clause_url"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.privacy_service_address" prop="server_clause_url">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_privacy_service_address" clearable="" v-model="baseForm.server_clause_url"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.app_specification" prop="cart_product_description">
        <span slot="label">&#32;{{ $lang.app_specification }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.shopping_cart_settlement_description }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.please_enter" :autosize="{   minRows: 4,   maxRows: 5 }" v-model="baseForm.cart_product_description"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.login_page_name" prop="custom_login_background_char">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_background_img_text" clearable="" v-model="baseForm.custom_login_background_char"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.background_img_site" prop="custom_login_background_img">
        <span slot="label">&#32;{{ $lang.background_img_site }}&#32;<el-popover placement="top-start" title="" trigger="hover"><el-row><el-col :span="24">{{ $lang.images_are_recommended }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_background_img_site" clearable="" v-model="baseForm.custom_login_background_img"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.login_encrypt_template" prop="allow_new_login_template">
        <span slot="label">&#32;{{ $lang.login_encrypt_template }}&#32;<el-popover placement="top-start" title="" trigger="hover"><el-row><el-col :span="24">{{ $lang.seeting_login_encrypt_template }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-select :style='{   width: "260px" }' multiple="" :placeholder='"" + $lang.please_choose + $lang.login_encrypt_template' v-model="baseForm.allow_new_login_template">
          <el-option v-for="e in templates" :key="e.name" :label="e.name" :value="e.name"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
  </el-row>
</div>
</legacy-template>

<script>
// Baseline module 323d in js/BaseInfo~31ecd969.034dfc6c.js:1:89
export default function (e, a, t) {
  "use strict";

  t.r(a);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (t("96cf"), t("1da1")),
    l = t("a494"),
    s = __adminRender1,
    i = __adminStaticRenderFns1,
    c = (t("4de4"), t("ce3c")),
    u = {
      data: function () {
        return {
          btnLoading: !1,
          baseForm: {
            logo_url: "",
            logo_url_home: "",
            logo_url_home_mini: "",
            logo_url_bill: "",
            custom_login_background_description: "",
            company_email: "",
            privacy_clause_url: "",
            server_clause_url: "",
            cart_product_description: "",
            custom_login_background_char: "",
            custom_login_background_img: "",
            allow_new_login_template: []
          },
          themes_templates: [],
          templates: []
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        getLoginConfig: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var t;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, a.next = 3, Object(c["d"])();
                case 3:
                  t = a.sent, e.templates = t.data.data.templates, e.baseForm.allow_new_login_template = t.data.data.allow_new_login_template.filter(function (e) {
                    return e;
                  }), a.next = 10;
                  break;
                case 8:
                  a.prev = 8, a.t0 = a["catch"](0);
                case 10:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 8]]);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.btnLoading = !0, Object(c["h"])({
            allow_new_login_template: this.baseForm.allow_new_login_template
          }).then(function (a) {
            200 !== a.data.status && (e.$message({
              message: a.data.msg,
              type: "error"
            }), e.btnLoading = !1);
          }), Object(c["f"])(this.baseForm).then(function (a) {
            200 !== a.data.status ? (e.$message({
              message: a.data.msg,
              type: "error"
            }), e.btnLoading = !1) : (e.$message({
              message: a.data.msg,
              type: "success"
            }), e.getData(), e.btnLoading = !1);
          });
        },
        resetForm: function () {
          this.$refs.baseForm.resetFields(), this.getData();
        },
        getData: function () {
          var e = this,
            a = [];
          for (var t in this.baseForm) a.push(t);
          Object(c["a"])({
            param: a
          }).then(function (a) {
            200 !== a.data.status ? e.$message({
              message: a.data.msg,
              type: "error"
            }) : e.baseForm = a.data.data;
          }), this.getLoginConfig();
        }
      }
    },
    _ = u,
    m = (t("e914"), t("2877")),
    g = Object(m["a"])(_, s, i, !1, null, "30d7fb16", null),
    p = g.exports,
    d = {
      metaInfo: {
        title: window.zjmf_cw_lang.basic_information
      },
      components: {
        MenberBaseInfo: p
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "190px" : null,
          activeName: "official",
          generalFormData: {
            company_qq: void 0,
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
          "official" === this.activeName ? this.submitOfficial() : "menber" === this.activeName && this.$refs.menberBaseInfo.submitForm();
        },
        submitOfficial: function () {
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
          "official" === this.activeName ? this.$refs.generalForm.resetFields() : "menber" === this.activeName && this.$refs.menberBaseInfo.resetForm(), this.getData();
        }
      },
      created: function () {
        this.getData();
      }
    },
    f = d,
    b = (t("38b6"), Object(m["a"])(f, r, n, !1, null, "472d63b4", null));
  a["default"] = b.exports;
}
</script>

<style data-compiled="Selector list merged across scopes">
[data-v-30d7fb16] .el-form-item__label,[data-v-472d63b4] .el-form-item__label{line-height:20px}
</style>
