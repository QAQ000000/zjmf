<template>
<div class="theme-template">
  <h2>{{ $lang.secondary_validation }}</h2>
  <el-row class="topform_wrap" :gutter="15">
    <el-tabs @tab-click="handleClick" v-model="activeName">
      <el-tab-pane :label="$lang.foreground_secondary_verification_enabled" name="1">
        <el-form ref="forwardForm" class="mt-20" :model="forwardForm" label-position="top" label-width="150px">
          <el-form-item :label="$lang.membership_center_open_secondary_verification" prop="second_verify_home">
            <el-switch active-value="1" inactive-value="0" v-model="forwardForm.second_verify_home"></el-switch>
            <span class="ml-10">{{ $lang.membershipMsg }}</span>
          </el-form-item>
          <el-form-item v-if='"1" === forwardForm.second_verify_home' :label="$lang.verify_way" prop="second_verify_action_home_type">
            <el-checkbox-group v-model="forwardForm.second_verify_action_home_type">
              <el-checkbox v-for="(t, n) in pageData.home_type" :key="n" :label="t.name">{{ t.name_zh }}&#32;</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item v-if='"1" === forwardForm.second_verify_home' :label="$lang.customer_relat" prop="second_verify_action_home">
            <el-checkbox-group v-model="forwardForm.second_verify_action_home">
              <el-checkbox v-for="(t, n) in pageData.home_action_user" :key="n" :label="t.name" :disabled='"关闭二次验证" == t.name_zh'>&#32;{{ t.name_zh }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
          <el-form-item v-if='"1" === forwardForm.second_verify_home' :label="$lang.product_service" prop="second_verify_action_home">
            <el-checkbox-group v-model="forwardForm.second_verify_action_home">
              <el-checkbox v-for="(t, n) in pageData.home_action" :key="n" :label="t.name">&#32;{{ t.name_zh }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane :label="$lang.backstage_secondary_validation_enable" name="2">
        <el-form ref="backForm" class="mt-20" :model="backForm" label-position="top" label-width="150px">
          <el-form-item :label="$lang.background_secondary_verification_whether_open" prop="second_verify_admin">
            <el-switch active-value="1" inactive-value="0" v-model="backForm.second_verify_admin"></el-switch>
          </el-form-item>
          <el-form-item v-if='"1" === backForm.second_verify_admin' prop="second_verify_action_admin">
            <el-checkbox-group v-model="backForm.second_verify_action_admin">
              <el-checkbox v-for="(t, n) in pageData.admin_action" :key="n" :label="t.name">&#32;{{ t.name_zh }}</el-checkbox>
            </el-checkbox-group>
          </el-form-item>
        </el-form>
      </el-tab-pane>
    </el-tabs>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
  <second :secondVerifyVis="secondVerifyVis" :secondAction="secondAction" @secondClose="secondVerifyVis = false" @secondeVerifySuccess="secondeVerifySuccess"></second>
</div>
</template>

<script>
// Baseline module 2b45 in js/TwiceConfirm~31ecd969.d9c0d07f.js:1:398
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var n = __adminRender0,
    o = __adminStaticRenderFns0,
    r = (requireModule("caad"), requireModule("ac1f"), requireModule("2532"), requireModule("1276"), requireModule("96cf"), requireModule("1da1")),
    i = requireModule("ce3c"),
    c = requireModule("7ded"),
    s = requireModule("bbcf"),
    d = {
      components: {
        second: s["a"]
      },
      metaInfo: {
        title: window.zjmf_cw_lang.secondary_validation
      },
      data: function () {
        return {
          activeName: "1",
          btnLoading: !1,
          forwardForm: {
            second_verify_home: "",
            second_verify_action_home_type: [],
            second_verify_action_home: []
          },
          backForm: {
            second_verify_admin: "",
            second_verify_action_admin: []
          },
          second_verify_admin: void 0,
          second_verify_action_admin: void 0,
          pageData: {
            admin_action: [],
            home_action: [],
            home_type: [],
            home_action_user: []
          },
          secondVerifyVis: !1,
          secondAction: "second_verify_set"
        };
      },
      mounted: function () {
        this.getOptions(), this.getData(), this.getCommonData();
      },
      methods: {
        secondeVerifySuccess: function (e) {
          this.submitApi(e);
        },
        getCommonData: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(c["b"])();
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.second_verify_admin = parseInt(n.data.second_verify_admin), e.second_verify_action_admin = n.data.second_verify_action_admin;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleClick: function () {
          this.getData();
        },
        submitForm: function () {
          1 === this.second_verify_admin && ("2" === this.activeName || this.second_verify_action_admin.includes("second_verify_set")) ? this.secondVerifyVis = !0 : this.submitApi();
        },
        submitApi: function (t) {
          var e = this;
          switch (this.activeName) {
            case "1":
              this.btnLoading = !0, Object(i["f"])(Object.assign({}, this.forwardForm, {
                code: t
              })).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.btnLoading = !1, e.getOptions(), e.getData(), e.getCommonData());
              });
              break;
            case "2":
              this.btnLoading = !0, Object(i["f"])(Object.assign({}, this.backForm, {
                code: t
              })).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.btnLoading = !1, e.getOptions(), e.getData(), e.getCommonData());
              });
              break;
            default:
              break;
          }
        },
        resetForm: function () {
          this.$refs.forwardForm.resetFields(), this.$refs.backForm.resetFields(), this.getData();
        },
        getOptions: function () {
          var e = this,
            t = ["second_verify_home", "second_verify_admin"];
          Object(i["b"])({
            param: t
          }).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : (e.pageData.home_type = t.data.data.second_verify_home.home_type, e.pageData.home_action = t.data.data.second_verify_home.home_action, e.pageData.home_action_user = t.data.data.second_verify_home.home_action_user, e.pageData.admin_action = t.data.data.second_verify_admin.admin_action);
          });
        },
        getData: function () {
          var e = this,
            t = [];
          switch (this.activeName) {
            case "1":
              t = ["second_verify_home", "second_verify_action_home_type", "second_verify_action_home"], Object(i["a"])({
                param: t
              }).then(function (t) {
                200 !== t.data.status ? e.$message({
                  message: t.data.msg,
                  type: "error"
                }) : (e.forwardForm.second_verify_home = t.data.data.second_verify_home, e.forwardForm.second_verify_action_home_type = t.data.data.second_verify_action_home_type ? t.data.data.second_verify_action_home_type.split(",") : [], e.forwardForm.second_verify_action_home = t.data.data.second_verify_action_home ? t.data.data.second_verify_action_home.split(",") : []);
              });
              break;
            case "2":
              t = ["second_verify_admin", "second_verify_action_admin"], Object(i["a"])({
                param: t
              }).then(function (t) {
                200 !== t.data.status ? e.$message({
                  message: t.data.msg,
                  type: "error"
                }) : (e.backForm.second_verify_admin = t.data.data.second_verify_admin, e.backForm.second_verify_action_admin = t.data.data.second_verify_action_admin ? t.data.data.second_verify_action_admin.split(",") : []);
              });
              break;
            default:
              break;
          }
        }
      }
    },
    _ = d,
    m = (requireModule("1319"), requireModule("2877")),
    f = Object(m["a"])(_, n, o, !1, null, "59d58c23", null);
  exports["default"] = f.exports;
}
</script>

<style scoped data-scope="data-v-59d58c23">
::v-deep .el-form--label-top .el-form-item__label {
  line-height: 20px !important;
}
.regOptionsWrapper {
  display: grid;
  grid-template-columns: repeat(2,1fr);
  max-width: 200px;
}
</style>
