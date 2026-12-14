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
        sendCode: async function () {
          this.countDown();
          const { data } = await Object(i["i"])({ action: this.secondAction });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
          }
        },
        secondVerifyClose: function () {
          this.$refs.secondVerifyForm.clearValidate(), this.$refs.secondVerifyForm.resetFields(), this.secondVerifyVis = !1;
        },
        secondVerifySubmit: function () {
          this.$refs.secondVerifyForm.validate(async (valid) => {
            if (!valid) return false;
            this.$emit("secondeVerifySuccess", this.secondVerifyFormData.code);
          });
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
