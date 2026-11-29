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
// Baseline module bbcf in js/Second~31ecd969.2ab6290c.js:1:10406
export default function (e, n, t) {
  "use strict";

  var r = __adminRender0,
    o = __adminStaticRenderFns0,
    a = (t("96cf"), t("1da1")),
    i = t("7ded"),
    c = {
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
            n = 60;
          this.changeBtnValue = n + "s" + this.$lang.try_again, this.timer = setInterval(function () {
            0 === n ? (clearInterval(e.timer), e.codeBtnDisabled = !1, e.changeBtnValue = e.$lang.get_code) : (e.codeBtnDisabled = !0, e.changeBtnValue = n + "s" + e.$lang.try_again, n--);
          }, 1e3);
        },
        sendCode: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var t, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.countDown(), n.next = 3, Object(i["i"])({
                    action: e.secondAction
                  });
                case 3:
                  t = n.sent, r = t.data, 200 !== r.status ? e.$message.error(r.msg) : e.$message.success(r.msg);
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        secondVerifyClose: function () {
          this.$refs.secondVerifyForm.clearValidate(), this.$refs.secondVerifyForm.resetFields(), this.secondVerifyVis = !1;
        },
        secondVerifySubmit: function () {
          var e = this;
          this.$refs.secondVerifyForm.validate(function () {
            var n = Object(a["a"])(regeneratorRuntime.mark(function n(t) {
              return regeneratorRuntime.wrap(function (n) {
                while (1) switch (n.prev = n.next) {
                  case 0:
                    if (t) {
                      n.next = 2;
                      break;
                    }
                    return n.abrupt("return", !1);
                  case 2:
                    e.$emit("secondeVerifySuccess", e.secondVerifyFormData.code);
                  case 3:
                  case "end":
                    return n.stop();
                }
              }, n);
            }));
            return function (e) {
              return n.apply(this, arguments);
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
    s = c,
    u = t("2877"),
    d = Object(u["a"])(s, r, o, !1, null, "6bb542ed", null);
  n["a"] = d.exports;
}
</script>
