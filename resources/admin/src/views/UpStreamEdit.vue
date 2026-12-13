<template>
<div class="admin_edit">
  <h2>{{ $route.query.id ? $lang.edit_upstream_data : $lang.add_the_upstream }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.upstream_name" prop="name">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.enter_upstream_name" clearable="" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.contact_information" prop="phone">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.enter_contact_information" clearable="" v-model="formData.phone"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.remark" prop="bz">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.enter_remarks" clearable="" v-model="formData.bz"></el-input>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 94d8 in js/UpStreamEdit~31ecd969.d841499f.js:1:3769
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (r("b0c0"), r("a9e3"), r("4e25")),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.admin_eidt
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          submitFormInfo: {},
          formData: {
            name: void 0,
            phone: void 0,
            bz: void 0
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_upstream_name,
              trigger: "blur"
            }],
            phone: [{
              required: !1,
              message: this.$lang.enter_contact_information,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      methods: {
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return -1;
            if (this.$route.query.id) {
              Object.assign(this.submitFormInfo, this.formData);
              this.submitFormInfo.id = Number(this.$route.query.id);
              this.btnLoading = true;
              const response = await Object(o["o"])(this.submitFormInfo);
              if (200 === response.data.status) {
                this.editInit();
                this.$message.success(this.$lang.update_data_successful);
                this.$router.push({name: "munualResource", params: {tabIndex: 2}});
              } else {
                this.$message.error("".concat(response.data.msg));
              }
              this.btnLoading = false;
              return;
            }
            this.btnLoading = true;
            const response = await Object(o["b"])(this.formData);
            if (200 === response.data.status) {
              this.$message.success(this.$lang.successfully_added);
              this.$router.push({name: "munualResource", params: {tabIndex: 2}});
            } else {
              this.$message.error("".concat(response.data.msg));
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        editInit: async function () {
          const response = await Object(o["s"])({id: this.$route.query.id});
          const {data} = response;
          if (200 !== data.status) {
            if (data.msg) this.$message.error(data.msg);
            return;
          }
          this.formData = data.data[0];
        },
        addInit: function () {
          this.formData.name = void 0;
          this.formData.phone = void 0;
          this.formData.bz = void 0;
        },
        confirmPwdChange: function () {
          this.formData.confirmPwd !== this.formData.pwd ? (this.pwdDiff = !0, this.pwdDiffMsg = this.$lang.two_password_not_match) : (this.pwdDiff = !1, this.pwdDiffMsg = "");
        }
      },
      mounted: function () {
        this.$route.query.id ? this.editInit() : this.addInit();
      }
    },
    c = i,
    s = (r("58ce"), r("2877")),
    d = Object(s["a"])(c, n, a, !1, null, "41985f4d", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-41985f4d">
::v-deep .el-form-item__label {
  line-height: 20px;
}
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
