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
    o = __adminStaticRenderFns0,
    a = (t("4de4"), t("caad"), t("2532"), t("96cf"), t("1da1")),
    i = t("a494"),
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
        getPageData: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var t, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["D"])();
                case 2:
                  t = n.sent, r = t.data, 200 !== r.status ? e.$message.error(r.msg) : (e.pageData = r.data, e.formData.second_verify_home = r.data.second_verify_home, e.formData.second_verify_action_home_type = r.data.second_verify_action_home_type.filter(function (e) {
                    return "" !== e;
                  }), e.formData.second_verify_action_home = r.data.second_verify_action_home.filter(function (e) {
                    return "" !== e;
                  }), e.formData.second_verify_admin = r.data.second_verify_admin, e.formData.second_verify_action_admin = r.data.second_verify_action_admin.filter(function (e) {
                    return "" !== e;
                  }));
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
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
                    1 === e.second_verify_admin && e.second_verify_action_admin.includes("second_verify_set") ? e.secondVerifyVis = !0 : e.submitApi();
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
        },
        submitApi: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var t, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.btnLoading = !0, n.next = 3, Object(i["C"])(e.formData);
                case 3:
                  t = n.sent, r = t.data, 200 !== r.status ? e.$message.error(r.msg) : (e.getPageData(), e.$message.success(r.msg), e.secondVerifyVis = !1), e.btnLoading = !1;
                case 7:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        resetForm: function () {
          this.getPageData();
        },
        getCommonData: function () {
          var e = this;
          return Object(a["a"])(regeneratorRuntime.mark(function n() {
            var t, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(s["b"])();
                case 2:
                  if (t = n.sent, r = t.data, 200 === r.status) {
                    n.next = 6;
                    break;
                  }
                  return n.abrupt("return", !1);
                case 6:
                  e.second_verify_admin = parseInt(r.data.second_verify_admin), e.second_verify_action_admin = r.data.second_verify_action_admin;
                case 8:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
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
