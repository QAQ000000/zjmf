<template>
<div class="admin_edit">
  <h2>{{ $route.query.id ? $lang.edit_employee_profile : $lang.add_employee }}</h2>
  <el-divider></el-divider>
  <el-row style="margin-bottom: 60px">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" inline="" label-position="top">
      <div class="wrapper__from mb-20" :data-title="$lang.information">
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.employee_role" :prop='1 === formData.id ? "" : "adminName"'>
            <el-select :style='{   width: "200px" }' size="small" :disabled="1 === formData.id" :placeholder="$lang.please_select_employee_role" clearable="" filterable="" v-model="formData.adminName">
              <el-option v-for="(e, t) in adminNameOptions" :key="t" :label="e.name" :value="e.id" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.user_name" prop="userName">
            <el-input :style='{   width: "200px" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_user_name" clearable="" v-model="formData.userName"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.real_user_name" prop="realName">
            <el-input :style='{   width: "200px" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_real_user_name" clearable="" v-model="formData.realName"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.email" prop="email">
            <el-input :style='{   width: "200px" }' size="small" autocomplete="off" :placeholder="$lang.enter_email" clearable="" v-model="formData.email"></el-input>
          </el-form-item>
          <admin-alert-contact :form="formData" />
          <el-form-item :label="$lang.password" prop="pwd">
            <el-input :style='{   width: "200px" }' size="small" type="password" maxlength="64" autocomplete="new-password" :placeholder="$lang.please_enter_password" clearable="" v-model="formData.pwd"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.confirm_password" prop="confirmPwd" :show-message="pwdDiff" :error="pwdDiffMsg">
            <el-input :style='{   width: "200px" }' size="small" type="password" maxlength="64" autocomplete="new-password" :placeholder="$lang.please_enter_confirm_password" clearable="" @input="confirmPwdChange" v-model="formData.confirmPwd"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.language" prop="language">
            <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_language" v-model="formData.language">
              <el-option v-for="e in languageOptions" :key="e.display_flag" :label="e.display_name" :value="e.display_flag" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label=" " prop="disable">
            <el-switch :active-value="true" :inactive-value="false" :inactive-text="$lang.check_disable_account" v-model="formData.disable"></el-switch>
          </el-form-item>
          <el-form-item label=" ">
            <el-switch :active-value="1" :inactive-value="0" :inactive-text="$lang.whether_receive_business_mail" v-model="formData.is_receive"></el-switch>
          </el-form-item>
        </el-row>
      </div>
      <div class="wrapper__from" :data-title="$lang.work_order_setting">
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.work_order_department" prop="department">
            <el-checkbox-group v-model="formData.department">
              <el-checkbox v-for="(t, r) in departmentOptions" :key="r" :label="t.id" :disabled="t.disabled">{{ t.name }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item :label="$lang.work_order_signature" prop="signature">
            <el-input :style="{   width: textareaWidth }" size="small" type="textarea" :placeholder="$lang.please_enter_work_order_signature" :autosize="{   minRows: 2,   maxRows: 4 }" v-model="formData.signature"></el-input>
          </el-form-item>
        </el-row>
      </div>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
  <second :secondVerifyVis="secondVerifyVis" :secondAction="secondAction" @secondClose="secondVerifyVis = false" @secondeVerifySuccess="secondeVerifySuccess"></second>
</div>
</template>

<script>
// Baseline module 343a in js/AdminEdit~31ecd969.ac1f09fd.js:1:331
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("caad"), a("a9e3"), a("2532"), a("96cf"), a("1da1")),
    s = a("c9da"),
    o = a("bbcf"),
    l = a("7ded"),
    alertContact = a("admin-alert-contact"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.employee_edit
      },
      data: function () {
        var e = this,
          t = function (t, a, r) {
            "" === e.formData.confirmPwd ? r(new Error(e.$lang.please_confirm_password_again)) : e.formData.pwd !== e.formData.confirmPwd ? r(new Error(e.$lang.two_passwords_do_not_match)) : r();
          };
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          textareaWidth: window.document.body.clientWidth > 768 ? "640px" : "200px",
          submitFormInfo: {},
          formData: {
            ...alertContact.values(),
            is_receive: 0,
            adminName: void 0,
            userName: void 0,
            realName: void 0,
            email: void 0,
            pwd: void 0,
            confirmPwd: void 0,
            department: [],
            signature: void 0,
            remarks: void 0,
            templates: void 0,
            language: "",
            disable: !1,
            is_sale: 0,
            sale_is_use: 0,
            only_mine: 0
          },
          savedContact: alertContact.values(),
          rules: {
            adminName: [{
              required: !0,
              message: this.$lang.please_select_employee_role,
              trigger: "change"
            }],
            userName: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^[a-zA-Z][0-9a-zA-Z]{3,14}$/,
              message: this.$lang.please_input_pwd_tips_text,
              trigger: "blur"
            }],
            realName: [{
              required: !0,
              message: this.$lang.please_enter_real_user_name,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^[\u4E00-\u9FA5a-zA-Z0-9]/,
              message: this.$lang.please_input_num_zm_tips_text,
              trigger: "blur"
            }],
            email: [{
              required: !0,
              message: this.$lang.enter_email,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            pwd: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            confirmPwd: [{
              required: !0,
              validator: t,
              trigger: "blur"
            }],
            department: [{
              required: !1,
              type: "array",
              message: this.$lang.please_select_one_department,
              trigger: "change"
            }],
            signature: [{
              required: !1,
              message: this.$lang.please_enter_work_order_signature,
              trigger: "blur"
            }],
            remarks: [{
              required: !1,
              message: this.$lang.please_enter_sm_remark,
              trigger: "blur"
            }],
            templates: [{
              required: !1,
              message: this.$lang.please_enter_template,
              trigger: "change"
            }],
            language: [{
              required: !0,
              message: this.$lang.select_language,
              trigger: "change"
            }]
          },
          adminNameOptions: [],
          departmentOptions: [],
          languageOptions: [],
          pwdDiff: !1,
          pwdDiffMsg: "",
          btnLoading: !1,
          second_verify_admin: 0,
          second_verify_action_admin: [],
          secondVerifyVis: !1,
          secondAction: "create_admin"
        };
      },
      components: {
        second: o["a"],
        AdminAlertContact: alertContact.default
      },
      methods: {
        submitForm: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.confirmPwdChange(), e.$refs.elForm.validate(function () {
                    var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (a && e.formData.pwd === e.formData.confirmPwd) {
                              t.next = 4;
                              break;
                            }
                            return t.abrupt("return", -1);
                          case 4:
                            e.$route.query.id ? e.$route.query.id && (1 === e.second_verify_admin && e.second_verify_action_admin.includes("edit_admin") ? (e.secondAction = "edit_admin", e.secondVerifyVis = !0) : e.editApi()) : 1 === e.second_verify_admin && e.second_verify_action_admin.includes("create_admin") ? (e.secondAction = "create_admin", e.secondVerifyVis = !0) : e.createApi();
                          case 5:
                          case "end":
                            return t.stop();
                        }
                      }, t);
                    }));
                    return function (e) {
                      return t.apply(this, arguments);
                    };
                  }());
                case 2:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        createApi: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.assignment(), e.btnLoading = !0, t.next = 4, Object(s["b"])(e.submitFormInfo);
                case 4:
                  a = t.sent, 200 === a.data.status ? (e.$message.success(e.$lang.successfully_added), e.$router.push({
                    name: "adminManagement"
                  })) : e.$message.error("".concat(a.data.msg)), e.btnLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editApi: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.submitFormInfo.id = Number(e.$route.query.id), e.assignment(), e.btnLoading = !0, t.next = 5, Object(s["h"])(e.submitFormInfo);
                case 5:
                  a = t.sent, 200 === a.data.status ? (e.editInit(), e.$message.success(e.$lang.update_data_successful), e.$router.push({
                    name: "adminManagement"
                  })) : e.$message.error("".concat(a.data.msg)), e.btnLoading = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
          Object.assign(this.formData, this.savedContact);
        },
        goBack: function () {
          this.$router.go(-1);
        },
        assignment: function () {
          Object.assign(this.submitFormInfo, alertContact.values(this.formData));
          this.submitFormInfo.role_id = this.formData.adminName, this.submitFormInfo.user_login = this.formData.userName, this.submitFormInfo.user_nickname = this.formData.realName, this.submitFormInfo.user_email = this.formData.email, this.submitFormInfo.user_pass = this.formData.pwd, this.submitFormInfo.signature = this.formData.signature, this.submitFormInfo.user_status = this.formData.disable ? 0 : 1, this.submitFormInfo.language = this.formData.language, this.submitFormInfo.dept_id = this.formData.department, this.submitFormInfo.is_sale = this.formData.is_sale, this.submitFormInfo.sale_is_use = this.formData.sale_is_use, this.submitFormInfo.only_mine = this.formData.only_mine, this.submitFormInfo.is_receive = this.formData.is_receive;
        },
        editInit: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n, i, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = e.$route.query.id, t.next = 3, Object(s["d"])(a);
                case 3:
                  if (r = t.sent, n = r.data, i = r.data.user, 200 === n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(n.msg), t.abrupt("return");
                case 9:
                  e.departmentOptions = n.depts, e.adminNameOptions = n.roles, e.formData.id = i.id, e.formData.realName = i.user_nickname, e.formData.adminName = i.role_id, e.formData.userName = i.user_login, e.formData.email = i.user_email, e.formData.signature = i.signature, e.formData.language = i.language, e.formData.disable = Boolean(!i.user_status), e.formData.is_sale = i.is_sale, e.formData.sale_is_use = i.sale_is_use, e.formData.only_mine = i.only_mine, e.formData.is_receive = i.is_receive, e.$set(e.formData, "department", n.dept_select), o = JSON.parse(localStorage.getItem("userInfo") || "null");
                  e.savedContact = alertContact.values(i);
                  Object.assign(e.formData, e.savedContact);
                  if (o && o.id === i.id) {
                    const {other_contact, ...profile} = i;
                    localStorage.setItem("userInfo", JSON.stringify(profile));
                    e.$store.dispatch("addmanagerInfo", profile);
                  }
                case 28:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addInit: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["a"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.departmentOptions = r.depts, e.adminNameOptions = r.roles;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        confirmPwdChange: function () {
          this.formData.confirmPwd !== this.formData.pwd ? (this.pwdDiff = !0, this.pwdDiffMsg = this.$lang.two_passwords_do_not_match) : (this.pwdDiff = !1, this.pwdDiffMsg = "");
        },
        getCommonData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["b"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.second_verify_admin = parseInt(r.data.second_verify_admin), e.second_verify_action_admin = r.data.second_verify_action_admin;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        secondeVerifySuccess: function (e) {
          this.submitFormInfo.code = e, this.$route.query.id ? this.$route.query.id && this.editApi() : this.createApi();
        }
      },
      created: function () {
        this.getCommonData(), this.languageOptions = JSON.parse(localStorage.getItem("zjmf_cw_lang_obj"));
      },
      mounted: function () {
        this.$route.query.id ? (this.rules.pwd = [], this.rules.confirmPwd = [], this.editInit()) : this.addInit();
      }
    },
    d = c,
    m = (a("391c"), a("2877")),
    u = Object(m["a"])(d, r, n, !1, null, "67239e5a", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-67239e5a">
.admin_edit::v-deep .el-checkbox__label {
  display: inline-grid;
  white-space: pre-line;
  word-wrap: break-word;
  overflow: hidden;
  line-height: 20px;
}
@media screen and (max-width:768px) {
  .admin_edit::v-deep .el-checkbox-group {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
  }
}
.el-switch__label>span {
  display: inline-block;
  width: 221px;
}
</style>
