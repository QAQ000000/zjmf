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
        changeOpen: async function () {
          const response = await Object(o["t"])({
            id: this.formData.id,
            ticket_open: this.formData.ticket_open
          });
          if (200 != response.data.status) return this.$message.error(response.data.msg);
          this.$message.success(response.data.msg);
        },
        getData: async function () {
          this.btnLoading = true;
          const response = await Object(o["s"])();
          if (200 != response.data.status) return this.$message.error(response.data.msg);
          const {info} = response.data.data;
          this.formData.username = info.username;
          this.usernameFlag = !this.$valIsNull(this.formData.username);
          this.formData.password = info.password;
          this.formData.id = info.id;
          this.formData.ticket_open = info.ticket_open;
          this.btnLoading = false;
        },
        testUrl: function () {
          this.$refs["resourcePoolForm"].validate(async valid => {
            if (!valid) return;
            this.btnLoading = true;
            const saved = await Object(o["g"])(this.formData);
            if (200 != saved.data.status) {
              this.btnLoading = false;
              return this.$message.error(saved.data.msg);
            }
            const checked = await Object(o["n"])();
            this.btnLoading = false;
            if (200 !== checked.data.status) {
              this.$message.error(checked.data.msg);
              return;
            }
            this.alertTitle = checked.data.data.desc;
            this.alertType = 1 == checked.data.data.status ? "success" : "error";
            this.showAlert = true;
          });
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
