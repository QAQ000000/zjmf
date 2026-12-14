<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" label-width="140px" label-position="top">
      <el-form-item :label="$lang.two_secondary_is_on" prop="second_verify_home">
        <el-switch active-value="1" inactive-value="0" v-model="formData.second_verify_home"></el-switch>
      </el-form-item>
      <el-form-item v-if='"1" === formData.second_verify_home' :label="$lang.foreground_verification_method" prop="second_verify_action_home_type">
        <el-checkbox-group v-model="formData.second_verify_action_home_type">
          <el-checkbox v-for="(n, r) in pageData.home_type" :key="r" :label="n.name">{{ n.name_zh }}&#32;</el-checkbox>
        </el-checkbox-group>
      </el-form-item>
      <el-form-item v-if='"1" === formData.second_verify_home' :label="$lang.front_desk_action" prop="second_verify_action_home">
        <el-checkbox-group v-model="formData.second_verify_action_home">
          <el-checkbox v-for="(n, r) in pageData.home_action" :key="r" :label="n.name">&#32;{{ n.name_zh }}</el-checkbox>
        </el-checkbox-group>
      </el-form-item>
      <el-form-item :label="$lang.two_secondary_is_on_last" prop="second_verify_admin">
        <el-switch active-value="1" inactive-value="0" v-model="formData.second_verify_admin"></el-switch>
      </el-form-item>
      <el-form-item v-if='"1" === formData.second_verify_admin' :label="$lang.last_desk_action" prop="second_verify_action_admin">
        <el-checkbox-group v-model="formData.second_verify_action_admin">
          <el-checkbox v-for="(n, r) in pageData.admin_action" :key="r" :label="n.name">&#32;{{ n.name_zh }}</el-checkbox>
        </el-checkbox-group>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
  <second :secondVerifyVis="secondVerifyVis" :secondAction="secondAction" @secondClose="secondVerifyVis = false" @secondeVerifySuccess="secondeVerifySuccess"></second>
</div>
</template>

<script>
// Baseline module 6d57 in js/Second~31ecd969.2ab6290c.js:1:718
export default function (e, n, t) {
  "use strict";

  t.r(n);
  var r = __adminRender0,
    o = __adminStaticRenderFns0;
  t("4de4");
  t("caad");
  t("2532");
  var i = t("a494"),
    c = t("bbcf"),
    s = t("7ded"),
    u = {
      data: function () {
        return {
          screenWidth: document.body.clientWidth,
          pageData: {
            admin_action: [],
            home_action: [],
            home_type: []
          },
          formData: {
            second_verify_home: "0",
            second_verify_action_home_type: [],
            second_verify_action_home: [],
            second_verify_admin: "0",
            second_verify_action_admin: []
          },
          btnLoading: !1,
          second_verify_admin: 0,
          second_verify_action_admin: [],
          secondVerifyVis: !1,
          secondAction: "second_verify_set"
        };
      },
      components: {
        second: c["a"]
      },
      methods: {
        async getPageData() {
          const {data} = await Object(i["D"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          const settings = data.data;
          this.pageData = settings;
          this.formData.second_verify_home = settings.second_verify_home;
          this.formData.second_verify_action_home_type = settings.second_verify_action_home_type.filter(type => type !== "");
          this.formData.second_verify_action_home = settings.second_verify_action_home.filter(action => action !== "");
          this.formData.second_verify_admin = settings.second_verify_admin;
          this.formData.second_verify_action_admin = settings.second_verify_action_admin.filter(action => action !== "");
        },
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            if (this.second_verify_admin === 1 && this.second_verify_action_admin.includes("second_verify_set")) {
              this.secondVerifyVis = true;
            } else {
              this.submitApi();
            }
          });
        },
        async submitApi() {
          this.btnLoading = true;
          const {data} = await Object(i["C"])(this.formData);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.getPageData();
            this.$message.success(data.msg);
            this.secondVerifyVis = false;
          }
          this.btnLoading = false;
        },
        resetForm: function () {
          this.getPageData();
        },
        async getCommonData() {
          const {data} = await Object(s["b"])();
          if (data.status !== 200) return false;
          this.second_verify_admin = parseInt(data.data.second_verify_admin);
          this.second_verify_action_admin = data.data.second_verify_action_admin;
        },
        secondeVerifySuccess: function (e) {
          this.formData.code = e, this.submitApi();
        },
        resize: function () {
          this.screenWidth = document.body.clientWidth;
        }
      },
      created: function () {
        this.getPageData(), this.getCommonData();
      },
      mounted: function () {
        window.addEventListener("resize", this.resize);
      }
    },
    d = u,
    f = t("2877"),
    l = Object(f["a"])(d, r, o, !1, null, "536c1218", null);
  n["default"] = l.exports;
}
</script>
