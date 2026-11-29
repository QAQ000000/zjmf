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
    u = (r("b0c0"), r("a9e3"), r("96cf"), r("1da1")),
    o = r("4e25"),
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
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.$refs.elForm.validate(function () {
                    var e = Object(u["a"])(regeneratorRuntime.mark(function e(r) {
                      var n, a;
                      return regeneratorRuntime.wrap(function (e) {
                        while (1) switch (e.prev = e.next) {
                          case 0:
                            if (r) {
                              e.next = 4;
                              break;
                            }
                            return e.abrupt("return", -1);
                          case 4:
                            if (t.$route.query.id) {
                              e.next = 13;
                              break;
                            }
                            return t.btnLoading = !0, e.next = 8, Object(o["b"])(t.formData);
                          case 8:
                            n = e.sent, 200 === n.data.status ? (t.$message.success(t.$lang.successfully_added), t.$router.push({
                              name: "munualResource",
                              params: {
                                tabIndex: 2
                              }
                            })) : t.$message.error("".concat(n.data.msg)), t.btnLoading = !1, e.next = 22;
                            break;
                          case 13:
                            if (!t.$route.query.id) {
                              e.next = 22;
                              break;
                            }
                            return Object.assign(t.submitFormInfo, t.formData), t.submitFormInfo.id = Number(t.$route.query.id), t.btnLoading = !0, e.next = 19, Object(o["o"])(t.submitFormInfo);
                          case 19:
                            a = e.sent, 200 === a.data.status ? (t.editInit(), t.$message.success(t.$lang.update_data_successful), t.$router.push({
                              name: "munualResource",
                              params: {
                                tabIndex: 2
                              }
                            })) : t.$message.error("".concat(a.data.msg)), t.btnLoading = !1;
                          case 22:
                          case "end":
                            return e.stop();
                        }
                      }, e);
                    }));
                    return function (t) {
                      return e.apply(this, arguments);
                    };
                  }());
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        editInit: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            var r, n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return r = t.$route.query.id, e.next = 3, Object(o["s"])({
                    id: r
                  });
                case 3:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 8;
                    break;
                  }
                  return a.msg && t.$message.error(a.msg), e.abrupt("return");
                case 8:
                  t.formData = a.data[0];
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addInit: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.formData.name = void 0, t.formData.phone = void 0, t.formData.bz = void 0;
                case 3:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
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
