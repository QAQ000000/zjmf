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
// Baseline module 42f7 in js/appDetail~appInner~f71cff67.83c3551c.js:1:4152
export default function (e, t, a) {
  "use strict";

  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("a3ab"),
    c = {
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
        emitUserNameCb: function (e) {
          this.$emit("user-name", e);
        },
        loginCompleteCb: function () {
          this.$emit("login-success", !0);
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.loading = !0, t.next = 5, Object(i["h"])(e.formData);
                  case 5:
                    if (n = t.sent, r = n.data, 200 === r.status) {
                      t.next = 11;
                      break;
                    }
                    return e.$message.error(r.msg), e.loading = !1, t.abrupt("return");
                  case 11:
                    e.loading = !1, e.$message.success(r.msg), e.emitUserNameCb(r.username), e.loginCompleteCb();
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      },
      computed: {},
      watch: {}
    },
    o = c,
    l = (a("91da"), a("2877")),
    u = Object(l["a"])(o, n, r, !1, null, "9002cd48", null);
  t["a"] = u.exports;
}
</script>
