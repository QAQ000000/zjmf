<template>
<div>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="mySecondVerifyVis" :title="$lang.secondary_validation" width="500px" @update:visible="mySecondVerifyVis = $event" @close="secondDialogClose">
    <el-form ref="secondVerifyForm" :model="secondVerifyFormData" :rules="secondVerifyRules" size="medium" label-width="130px">
      <el-form-item :label="$lang.verification_code" prop="code">
        <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_verification_code" clearable="" v-model="secondVerifyFormData.code">
          <el-button slot="append" :disabled="changeBtnValue !== $lang.get_code" @click="sendCode">{{ changeBtnValue }}</el-button>
        </el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="secondVerifyClose">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="btnLoading" @click="secondVerifySubmit">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module bbcf in js/PermissionsEdit~31ecd969.b2153a36.js:154:12845
export default function (e, t, r) {
  "use strict";

  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (r("96cf"), r("1da1")),
    i = r("7ded"),
    s = {
      props: {
        secondVerifyVis: {
          type: Boolean,
          default: !1
        },
        secondAction: {
          type: String,
          default: ""
        }
      },
      data: function () {
        return {
          mySecondVerifyVis: !1,
          changeBtnValue: this.$lang.get_code,
          secondVerifyFormData: {
            code: void 0
          },
          secondVerifyRules: {
            code: [{
              required: !0,
              message: this.$lang.enter_verification_code,
              trigger: "blur"
            }]
          },
          btnLoading: !1,
          selectedTypeAccount: ""
        };
      },
      methods: {
        secondDialogClose: function () {
          this.$emit("secondClose", !1), this.$refs.secondVerifyForm.clearValidate(), this.$refs.secondVerifyForm.resetFields();
        },
        countDown: function () {
          var e = this,
            t = 60;
          this.changeBtnValue = t + "s" + this.$lang.try_again, this.timer = setInterval(function () {
            0 === t ? (clearInterval(e.timer), e.codeBtnDisabled = !1, e.changeBtnValue = e.$lang.get_code) : (e.codeBtnDisabled = !0, e.changeBtnValue = t + "s" + e.$lang.try_again, t--);
          }, 1e3);
        },
        sendCode: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.countDown(), t.next = 3, Object(i["i"])({
                    action: e.secondAction
                  });
                case 3:
                  r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : e.$message.success(n.msg);
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        secondVerifyClose: function () {
          this.$refs.secondVerifyForm.clearValidate(), this.$refs.secondVerifyForm.resetFields(), this.secondVerifyVis = !1;
        },
        secondVerifySubmit: function () {
          var e = this;
          this.$refs.secondVerifyForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(r) {
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    e.$emit("secondeVerifySuccess", e.secondVerifyFormData.code);
                  case 3:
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
      watch: {
        secondVerifyVis: function (e) {
          this.mySecondVerifyVis = e;
        }
      },
      mounted: function () {
        this.mySecondVerifyVis = this.secondVerifyVis;
      }
    },
    c = s,
    d = r("2877"),
    u = Object(d["a"])(c, n, a, !1, null, "6bb542ed", null);
  t["a"] = u.exports;
}
</script>
