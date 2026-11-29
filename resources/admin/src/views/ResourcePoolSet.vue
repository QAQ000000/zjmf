<template>
<div>
  <h2>设置</h2>
  <el-tabs @tab-click="handleClick" v-model="activeName">
    <el-tab-pane label="登录信息" name="first">
      <el-form v-if='"first" == activeName' ref="resourcePoolForm" :model="formData" :rules="rules" label-position="top">
        <el-alert v-if="showAlert" :title="alertTitle" :type="alertType" @close="close"></el-alert>
        <el-form-item label="账号" prop="username">
          <el-input style="width: 300px" size="small" type="text" :disabled="usernameFlag" v-model="formData.username"></el-input>
        </el-form-item>
        <el-form-item label="资源池连接密钥" prop="password">
          <el-input style="width: 300px" size="small" type="text" show-password="" v-model="formData.password"></el-input>
        </el-form-item>
        <el-form-item label="">
          <el-button size="small" type="primary" :loading="btnLoading" @click="testUrl">保存</el-button>
        </el-form-item>
      </el-form>
    </el-tab-pane>
    <el-tab-pane label="工单传递" name="third">
      <el-form v-if='"third" == activeName' ref="resourcePoolForm" :model="formData" :rules="rules" :label-width="labelWidth">
        <el-row :gutter="15">
          <el-col :xs="24">
            <el-form-item label="工单传递：">
              <el-switch :active-value="1" :inactive-value="0" active-text="客户提交给资源池产品的工单，将会被自动传递至资源池，一旦资源池有回复，也将自动同步到系统中" @change="changeOpen" v-model="formData.ticket_open"></el-switch>
            </el-form-item>
          </el-col>
        </el-row>
      </el-form>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 5228 in js/resourcePoolSet~f71cff67.61b8bdeb.js:1:183
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    u = (r("96cf"), r("1da1")),
    o = r("db75"),
    s = {
      data: function () {
        return {
          activeName: "first",
          usernameFlag: !1,
          formData: {
            username: "",
            password: "",
            id: "",
            ticket_open: ""
          },
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : "",
          rules: {
            username: [{
              required: !0,
              message: "请输入账号",
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: "请输入密钥",
              trigger: "blur"
            }]
          },
          btnLoading: !1,
          showAlert: !1,
          alertTitle: "",
          alertType: ""
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        close: function () {
          this.showAlert = !1;
        },
        changeOpen: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            var r, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return r = {
                    id: t.formData.id,
                    ticket_open: t.formData.ticket_open
                  }, e.next = 3, Object(o["t"])(r);
                case 3:
                  if (a = e.sent, 200 == a.data.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(a.data.msg));
                case 6:
                  t.$message.success(a.data.msg);
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            var r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(o["s"])();
                case 3:
                  if (r = e.sent, 200 == r.data.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(r.data.msg));
                case 6:
                  t.formData.username = r.data.data.info.username, t.$valIsNull(t.formData.username) ? t.usernameFlag = !1 : t.usernameFlag = !0, t.formData.password = r.data.data.info.password, t.formData.id = r.data.data.info.id, t.formData.ticket_open = r.data.data.info.ticket_open, t.btnLoading = !1;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        testUrl: function () {
          var t = this;
          this.$refs["resourcePoolForm"].validate(function () {
            var e = Object(u["a"])(regeneratorRuntime.mark(function e(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!r) {
                      e.next = 15;
                      break;
                    }
                    return t.btnLoading = !0, e.next = 4, Object(o["g"])(t.formData);
                  case 4:
                    if (a = e.sent, 200 == a.data.status) {
                      e.next = 10;
                      break;
                    }
                    return t.btnLoading = !1, e.abrupt("return", t.$message.error(a.data.msg));
                  case 10:
                    return e.next = 12, Object(o["n"])();
                  case 12:
                    n = e.sent, t.btnLoading = !1, 200 === n.data.status ? 1 == n.data.data.status ? (t.alertTitle = n.data.data.desc, t.alertType = "success", t.showAlert = !0) : (t.alertTitle = n.data.data.desc, t.alertType = "error", t.showAlert = !0) : t.$message.error(n.data.msg);
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        handleClick: function () {}
      }
    },
    i = s,
    c = (r("27b5"), r("2877")),
    l = Object(c["a"])(i, a, n, !1, null, "5f26eb44", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-5f26eb44">
::v-deep .el-form--label-top .el-form-item__label {
  margin-bottom: 10px;
}
@media screen and (max-width:768px) {
  ::v-deep .el-input {
    width: 100% !important;
  }
}
</style>
