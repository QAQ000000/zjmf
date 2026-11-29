<template>
<div class="login">
  <el-dialog v-on="$listeners" v-bind="$attrs" width="500px" @open="onOpen" @close="onClose">
    <el-row :gutter="15">
      <el-col style="margin-bottom: 20px">
        <span class="login_tabs" style="padding-right: 10px">登录</span>
        <span class="login_tabs" style="padding-left: 10px" @click="goWeb">注册</span>
      </el-col>
      <el-form ref="elForm" :model="formData" :rules="rules" size="medium" :label-width="null">
        <el-col :span="16">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item prop="username">
                <el-input :style='{   width: "100%" }' placeholder="手机号码/邮箱地址" :maxlength="50" v-model="formData.username"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item prop="password">
                <el-input :style='{   width: "100%" }' placeholder="请输入密码" :maxlength="50" show-password="" auto-complete="new-password" v-model="formData.password"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button @click="close">关闭</el-button>
      <el-button type="primary" :loading="loading" @click="handelConfirm">确定</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 42f7 in js/appStoreNew~f71cff67.de009c86.js:1:92
export default function (t, e, a) {
  "use strict";

  var n = __adminRender0,
    s = __adminStaticRenderFns0,
    r = (a("96cf"), a("1da1")),
    i = a("a3ab"),
    o = {
      data: function () {
        return {
          loading: !1,
          formData: {
            username: void 0,
            password: void 0
          },
          rules: {
            username: [{
              required: !0,
              message: "请输入手机号码/邮箱地址",
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: "请输入密码",
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {},
      mounted: function () {},
      methods: {
        goWeb: function () {
          open("https://www.idcsmart.com/index.html?showType=register");
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields();
        },
        close: function () {
          this.$emit("update:visible", !1);
        },
        emitUserNameCb: function (t) {
          this.$emit("user-name", t);
        },
        loginCompleteCb: function () {
          this.$emit("login-success", !0);
        },
        handelConfirm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
              var n, s;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.loading = !0, e.next = 5, Object(i["h"])(t.formData);
                  case 5:
                    if (n = e.sent, s = n.data, 200 === s.status) {
                      e.next = 11;
                      break;
                    }
                    return t.$message.error(s.msg), t.loading = !1, e.abrupt("return");
                  case 11:
                    t.loading = !1, t.$message.success(s.msg), t.emitUserNameCb(s.username), t.loginCompleteCb();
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
        }
      },
      computed: {},
      watch: {}
    },
    l = o,
    c = (a("91da"), a("2877")),
    u = Object(c["a"])(l, n, s, !1, null, "9002cd48", null);
  e["a"] = u.exports;
}
</script>
