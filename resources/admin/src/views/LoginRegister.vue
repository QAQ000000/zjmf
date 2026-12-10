<template>
<div class="theme-template">
  <h2>{{ $lang.register_and_login }}</h2>
  <el-row class="topform_wrap" :gutter="15">
    <el-tabs @tab-click="handleClick" v-model="activeName">
      <el-tab-pane :label="$lang.basic" name="1">
        <el-form ref="baseForm" class="mt-20" :model="baseForm" label-width="100px" label-position="top">
          <p style="font-size: 12px; font-weight: 700">{{ $lang.international_telephone_master_switch }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">&#32;{{ $lang.be_unacted_on }}&#32;</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></p>
          <el-form-item label="">
            <el-switch active-value="1" inactive-value="0" v-model="baseForm.allow_login_register"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.customer_registration">
            <el-checkbox true-label="1" false-label="0" v-model="baseForm.allow_register_phone">{{ $lang.cellphone }}&#32;</el-checkbox>
            <el-checkbox true-label="1" false-label="0" v-model="baseForm.allow_register_email">{{ $lang.email }}&#32;</el-checkbox>
          </el-form-item>
          <el-form-item :label="$lang.customer_login">
            <el-checkbox true-label="1" false-label="0" v-model="baseForm.allow_login_phone">{{ $lang.cellphone }}&#32;</el-checkbox>
            <el-checkbox true-label="1" false-label="0" v-model="baseForm.allow_login_email">{{ $lang.email }}&#32;</el-checkbox>
            <el-checkbox true-label="1" false-label="0" v-model="baseForm.allow_id">ID</el-checkbox>
          </el-form-item>
          <el-form-item :label="$lang.mailbox_registration_needs_validated" prop="allow_email_register_code">
            <el-switch active-value="1" inactive-value="0" v-model="baseForm.allow_email_register_code"></el-switch>
          </el-form-item>
          <el-form-item>
            <el-button type="text" data-testid="registration-email-allowlist-link" @click="$router.push('/general-settings/login-setting')">注册邮箱白名单</el-button>
          </el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane :label="$lang.optional_fields_for_registration" name="2">
        <el-form ref="registerFrom" class="mt-20" :model="registerFrom" label-width="100px" label-position="top">
          <el-form-item :label="$lang.optional_fields_for_registration" prop="clients_profoptional">
            <template v-for="(item, r) in regOptions">
              <span :key="r" class="mr-20 regOptionsWrapper">
                <el-checkbox v-model="item.check">{{ item.label }}</el-checkbox>
                <el-checkbox true-label="1" false-label="0" :disabled="!item.check" v-model="item.require">{{ $lang.must_fill_in }}&#32;</el-checkbox>
              </span>
            </template>
          </el-form-item>
        </el-form>
      </el-tab-pane>
    </el-tabs>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 3f8c8 in js/LoginRegister~31ecd969.3ea4b149.js:1:359
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    o = __adminStaticRenderFns0,
    l = (a("4de4"), a("caad"), a("b0c0"), a("2532"), a("ce3c")),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.register_and_login
      },
      data: function () {
        return {
          activeName: "1",
          btnLoading: !1,
          baseForm: {
            allow_login_register: !1,
            allow_register_phone: "",
            allow_register_email: "",
            allow_login_phone: "",
            allow_login_email: "",
            allow_id: "",
            allow_email_register_code: ""
          },
          registerFrom: {
            Clients_profoptional_list: "",
            login_register_custom_require: [],
            clients_profoptional: []
          },
          regOptions: []
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        handleClick: function () {
          this.getData();
        },
        submitForm: function () {
          var e = this;
          switch (this.activeName) {
            case "1":
              this.btnLoading = !0, Object(l["f"])(this.baseForm).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.getData(), e.btnLoading = !1);
              });
              break;
            case "2":
              for (var t = 0; t < this.regOptions.length; t++) {
                var a = this.regOptions[t];
                this.registerFrom.login_register_custom_require[t] = {}, this.$set(this.registerFrom.login_register_custom_require[t], "name", a.value), this.$set(this.registerFrom.login_register_custom_require[t], "require", a.require);
              }
              this.registerFrom.clients_profoptional = [];
              for (var r = 0; r < this.regOptions.length; r++) {
                var o = this.regOptions[r];
                o.check && this.registerFrom.clients_profoptional.push(o.value);
              }
              this.registerFrom.login_register_custom_require = this.registerFrom.login_register_custom_require.filter(function (t) {
                return e.registerFrom.clients_profoptional.includes(t.name);
              }), Object(l["f"])(this.registerFrom).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.getData(), e.btnLoading = !1);
              });
              break;
            default:
              break;
          }
        },
        resetForm: function () {
          this.$refs.baseForm.resetFields(), this.$refs.registerFrom.resetFields(), this.getData();
        },
        getData: function () {
          var e = this,
            t = [];
          switch (this.activeName) {
            case "1":
              for (var a in this.baseForm) t.push(a);
              Object(l["a"])({
                param: t
              }).then(function (t) {
                200 !== t.data.status ? e.$message({
                  message: t.data.msg,
                  type: "error"
                }) : e.baseForm = t.data.data;
              });
              break;
            case "2":
              t = ["Clients_profoptional_list"], Object(l["b"])({
                param: t
              }).then(function (t) {
                if (200 !== t.data.status) e.$message({
                  message: t.data.msg,
                  type: "error"
                });else {
                  var a = [];
                  for (var r in t.data.data.Clients_profoptional_list.login_register_custom_require_list) {
                    var o = t.data.data.Clients_profoptional_list.login_register_custom_require_list[r],
                      l = {
                        label: o,
                        value: r
                      };
                    a.push(l);
                  }
                  for (var i = 0; i < a.length; i++) {
                    var s = a[i];
                    s.check = t.data.data.Clients_profoptional_list.clients_profoptional_checked.includes(s.value);
                  }
                  for (var n = 0; n < t.data.data.Clients_profoptional_list.login_register_custom_require.length; n++) for (var c = t.data.data.Clients_profoptional_list.login_register_custom_require[n], u = 0; u < a.length; u++) {
                    var _ = a[u];
                    c.name === _.value && (_.require = c.require);
                  }
                  e.regOptions = a;
                }
              });
              break;
            default:
              break;
          }
        }
      }
    },
    s = i,
    n = (a("7292"), a("2877")),
    c = Object(n["a"])(s, r, o, !1, null, "2fe73301", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-2fe73301">
::v-deep .el-form-item__label {
  line-height: 20px;
}
.regOptionsWrapper {
  display: grid;
  grid-template-columns: repeat(2,1fr);
  max-width: 200px;
}
</style>
