<template>
<div>
  <el-dialog v-on="$listeners" v-bind="$attrs" @open="onOpen" @close="onClose">
    <el-row :gutter="15">
      <el-form ref="formData" :model="formData" :rules="rules" size="medium" label-width="auto">
        <el-col :span="22">
          <el-row>
            <el-col :span="24">
              <el-form-item :label="$lang.password" prop="password">
                <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_password" show-password="" auto-complete="new-password" v-model="formData.password">
                  <el-button slot="append" @click="creatCode(9)">{{ $lang.random_cipher }}</el-button>
                </el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.whether_to_crack_other_users" prop="other_user">
                <el-switch :active-value="1" :inactive-value="0" v-model="formData.other_user"></el-switch>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item v-if="1 === formData.other_user" :label="$lang.other_user_name" prop="user">
                <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_other_user_name" clearable="" v-model="formData.user"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button @click="close">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="loading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module bd52 in js/ConfigureEdit~CustomerProductInnerpage~MunualResource~31ecd969.558d4444.js:1:11835
export default function (t, e, r) {
  "use strict";

  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    s = (r("4d63"), r("ac1f"), r("25f0"), r("4e25")),
    i = {
      data: function () {
        return {
          loading: !1,
          formData: {
            id: "",
            password: void 0,
            other_user: !1,
            user: void 0
          },
          rules: {
            password: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            user: [{
              required: !0,
              message: this.$lang.please_enter_other_user_name,
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {
        var t = this;
        this.$eventBus.$on("crackPass", function (e) {
          t.formData.id = e;
        });
      },
      mounted: function () {},
      methods: {
        creatCode: function (t) {
          for (var e = "", r = parseInt(t), n = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "a", "b", "c", "d", "e", "f", "g", "h", "i", "j", "k", "l", "m", "n", "o", "p", "q", "r", "s", "t", "u", "v", "w", "x", "y", "z", "A", "B", "C", "D", "E", "F", "G", "H", "I", "J", "K", "L", "M", "N", "O", "P", "Q", "R", "S", "T", "U", "V", "W", "X", "Y", "Z"], a = 0; a < r; a++) {
            var o = Math.floor(62 * Math.random());
            e += n[o];
          }
          var s = /^(?=.*?[a-z])(?=.*?[A-Z])(?=.*?\d).*$/,
            i = new RegExp(s);
          i.test(e) ? this.formData.password = e : this.creatCode(9);
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.formData.resetFields();
        },
        close: function () {
          this.$emit("update:visible", !1);
        },
        handelConfirm: function () {
          this.$refs.formData.validate(async valid => {
            if (!valid) return;
            this.loading = true;
            const {data} = await (0, s.e)(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              this.loading = false;
              return;
            }
            this.loading = false;
            this.$message.success(data.msg);
            this.onClose();
            this.$emit("crackpass-success", true);
          });
        }
      },
      computed: {},
      watch: {}
    },
    u = i,
    c = r("2877"),
    l = Object(c["a"])(u, n, a, !1, null, "d14fcff0", null);
  e["a"] = l.exports;
}
</script>
