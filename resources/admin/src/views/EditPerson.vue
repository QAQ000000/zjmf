<template>
<div>
  <h2>{{ $lang.change_password }}</h2>
  <el-divider></el-divider>
  <el-form ref="elForm" :model="formData" :rules="rules" size="medium" :label-width="labelWidth">
    <el-row :gutter="15">
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.user_name" prop="user_login">
          <el-input :style='{   width: "100%" }' size="small" disabled="" :placeholder="$lang.please_enter_user_name" clearable="" v-model="formData.user_login"></el-input>
        </el-form-item>
      </el-col>
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.email" prop="user_email">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_email" clearable="" v-model="formData.user_email"></el-input>
        </el-form-item>
      </el-col>
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.language" prop="language">
          <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_language" v-model="formData.language">
            <el-option v-for="e in languageOptions" :key="e.display_flag" :label="e.display_name" :value="e.display_flag" :disabled="e.disabled"></el-option>
          </el-select>
        </el-form-item>
      </el-col>
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.original_password" prop="original_pass">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_old_pwd" clearable="" show-password="" v-model="formData.original_pass"></el-input>
        </el-form-item>
      </el-col>
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.new_password" prop="user_pass">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_new_pwd" clearable="" show-password="" v-model="formData.user_pass"></el-input>
        </el-form-item>
      </el-col>
      <el-col :span="8" :xs="24" :sm="12" :md="8">
        <el-form-item :label="$lang.confirm_password" prop="re_user_pass">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_confirm_password" clearable="" show-password="" v-model="formData.re_user_pass"></el-input>
        </el-form-item>
      </el-col>
    </el-row>
    <el-col class="tac" :span="24">
      <el-form-item size="large">
        <el-button size="small" type="primary" :loading="loading" @click="submitForm">{{ $lang.submit }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-form-item>
    </el-col>
  </el-form>
  <second :secondVerifyVis="secondVerifyVis" :secondAction="secondAction" @secondClose="secondVerifyVis = false" @secondeVerifySuccess="secondeVerifySuccess"></second>
</div>
</template>

<script>
// Baseline module 92cc in js/EditPerson~31ecd969.cb5f7a14.js:1:477
export default function (e, a, t) {
  "use strict";

  t.r(a);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (t("caad"), t("2532"), t("96cf"), t("1da1")),
    i = t("4aaa"),
    o = t("7ded"),
    l = t("bbcf"),
    c = {
      inject: ["reload"],
      data: function () {
        var e = this,
          a = function (a, t, r) {
            e.formData.original_pass === e.formData.user_pass && e.formData.original_pass && e.formData.original_pass ? r(new Error(e.$lang.password_not_the_same)) : r();
          },
          t = function (a, t, r) {
            "" === e.formData.re_user_pass && "" !== e.formData.user_pass ? r(new Error(e.$lang.please_enter_your_password_again)) : e.formData.user_pass !== e.formData.re_user_pass ? r(new Error(e.$lang.two_passwords_do_not_match)) : r();
          };
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          loading: !1,
          formData: {
            user_login: void 0,
            user_email: void 0,
            language: void 0,
            original_pass: void 0,
            user_pass: void 0,
            re_user_pass: void 0
          },
          rules: {
            user_login: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            user_email: [{
              required: !0,
              message: this.$lang.enter_email,
              trigger: "blur"
            }],
            language: [{
              required: !0,
              message: this.$lang.select_language,
              trigger: "change"
            }],
            user_pass: [{
              required: !1,
              validator: a,
              trigger: "blur"
            }],
            re_user_pass: [{
              required: !1,
              validator: t,
              trigger: "blur"
            }]
          },
          languageOptions: [],
          second_verify_admin: 0,
          second_verify_action_admin: [],
          secondVerifyVis: !1,
          secondAction: "modify_password"
        };
      },
      created: function () {
        this.getAdminData(), this.getCommonData();
      },
      mounted: function () {},
      components: {
        second: l["a"]
      },
      methods: {
        getAdminData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var t, r, s, n, o;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["b"])();
                case 2:
                  if (t = a.sent, r = t.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), a.abrupt("return");
                case 7:
                  for (n in s = [], r.data.lang) o = {}, o.label = r.data.lang[n], o.value = n, s.push(o);
                  e.languageOptions = JSON.parse(localStorage.getItem("zjmf_cw_lang_obj")), e.formData = r.data.user;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var a = Object(n["a"])(regeneratorRuntime.mark(function a(t) {
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    if (t) {
                      a.next = 2;
                      break;
                    }
                    return a.abrupt("return", !1);
                  case 2:
                    1 === e.second_verify_admin && e.second_verify_action_admin.includes("modify_password") ? e.secondVerifyVis = !0 : e.editAdminDataApi();
                  case 3:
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
        editAdminDataApi: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var t, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.loading = !0, a.next = 3, Object(i["a"])(e.formData);
                case 3:
                  if (t = a.sent, r = t.data, 200 === r.status) {
                    a.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), e.loading = !1, a.abrupt("return");
                case 9:
                  e.$message.success(r.msg), e.loading = !1, e.reload();
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        getCommonData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var t, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["b"])();
                case 2:
                  if (t = a.sent, r = t.data, 200 === r.status) {
                    a.next = 6;
                    break;
                  }
                  return a.abrupt("return", !1);
                case 6:
                  e.second_verify_admin = parseInt(r.data.second_verify_admin), e.second_verify_action_admin = r.data.second_verify_action_admin;
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        secondeVerifySuccess: function (e) {
          this.formData.code = e, this.editAdminDataApi();
        }
      },
      computed: {},
      watch: {}
    },
    d = c,
    u = t("2877"),
    m = Object(u["a"])(d, r, s, !1, null, "3fa1cf92", null);
  a["default"] = m.exports;
}
</script>
