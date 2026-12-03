<template>
<div class="add">
  <h2>{{ id ? $lang.edit_interface : $lang.add_an_interface }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap pb-20">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="114px" label-position="top">
      <el-form-item :label="$lang.name" prop="name">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_interface_name" clearable="" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.ip_address" prop="ip_address">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_ip_address_or_domain_name" clearable="" v-model="formData.ip_address"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.host_name" prop="hostname">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_host_name" clearable="" v-model="formData.hostname"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.interface" prop="gid">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_the_interface" clearable="" v-model="formData.gid">
          <el-option v-for="e in gidOptions" :key="e.id" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.user_name" prop="username">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_user_name" clearable="" v-model="formData.username"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.password" prop="password">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_password" clearable="" show-password="" v-model="formData.password"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.port" prop="port">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_port" clearable="" v-model="formData.port"></el-input>
      </el-form-item>
      <el-form-item label="SSL" prop="secure">
        <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.select_check_use_SSL" v-model="formData.secure"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.enable_disable" prop="disabled">
        <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.check_disable_interface" v-model="formData.disabled"></el-switch>
      </el-form-item>
      <el-form-item label="Hash" prop="accesshash">
        <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.enter_Hash" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="formData.accesshash"></el-input>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 1f7a in js/AddServer~31ecd969.d79cefa2.js:1:90
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("c975"), a("d3b7"), a("4d63"), a("ac1f"), a("25f0"), a("96cf"), a("1da1")),
    i = a("bdf0"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_an_interface
      },
      data: function () {
        var e = this,
          t = function (t, a, r) {
            -1 !== a.indexOf("http") ? r(new Error(e.$lang.enter_domain_name)) : r();
          };
        return {
          id: this.$route.query.id,
          formData: {
            name: void 0,
            ip_address: void 0,
            assigned_ips: void 0,
            hostname: void 0,
            gid: void 0,
            noc: "",
            status_address: void 0,
            username: void 0,
            password: void 0,
            disabled: !1,
            accesshash: void 0,
            port: 80,
            secure: 0
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_interface_name,
              trigger: "blur"
            }],
            ip_address: [{
              required: !0,
              message: this.$lang.please_enter_ip_address_or_domain_name,
              trigger: "blur"
            }, {
              trigger: "blur",
              validator: t
            }],
            assigned_ips: [],
            hostname: [{
              required: !1,
              message: this.$lang.enter_host_name,
              trigger: "blur"
            }],
            gid: [{
              required: !0,
              message: this.$lang.select_the_interface,
              trigger: "change"
            }],
            accountNum: [],
            status_address: [],
            username: [{
              required: !1,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            password: [],
            disabled: [],
            serviceType: [],
            accesshash: [],
            port: [{
              required: !1,
              message: this.$lang.please_enter_port,
              trigger: "blur"
            }],
            secure: []
          },
          nocAction: this.$baseUrl + "/upload_image",
          gidOptions: [],
          serviceTypeOptions: [{
            label: this.$lang.option_a,
            value: 1
          }, {
            label: this.$lang.option_b,
            value: 2
          }],
          secureOptions: [{
            label: this.$lang.select_check_use_SSL,
            value: 1
          }],
          imageUrl: ""
        };
      },
      methods: {
        getDetail: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if ("" === e.id || void 0 === e.id) {
                    t.next = 8;
                    break;
                  }
                  return t.next = 3, Object(i["m"])(e.id);
                case 3:
                  a = t.sent, r = a.data, e.formData = r.server, e.formData.password = e.formData.password.toString(), e.imageUrl = r.server.noc;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addServerInit: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["c"])();
                case 2:
                  a = t.sent;
                  e.gidOptions = a.data.data?.groups || [];
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        nocSuccess: function (e, t, a) {
          if (200 !== e.status) return this.$message.error(this.$lang.upload_avatar_fail), !1;
          this.formData.noc = e.savename, this.imageUrl = e.tmp;
        },
        secureChange: function (e) {
          this.formData.port = e ? 443 : 80;
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s, n, o;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 4;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 4:
                    if ("" === e.id || void 0 === e.id) {
                      t.next = 13;
                      break;
                    }
                    return e.formData.id = e.id, t.next = 8, Object(i["h"])(e.formData);
                  case 8:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.$router.go(-1)), t.next = 18;
                    break;
                  case 13:
                    return t.next = 15, Object(i["d"])(e.formData);
                  case 15:
                    n = t.sent, o = n.data, 200 !== o.status ? e.$message.error(o.msg) : (e.$message.success(o.msg), e.$router.go(-1));
                  case 18:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        nocBeforeUpload: function (e) {
          var t = e.size / 1024 / 1024 < 2;
          t || this.$message.error(this.$lang.upload_exceed_2);
          var a = new RegExp("image/*").test(e.type);
          return a || this.$message.error(this.$lang.selecte_image_file), t && a;
        }
      },
      mounted: function () {
        this.getDetail(), this.addServerInit();
      }
    },
    l = o,
    c = (a("4764"), a("2877")),
    u = Object(c["a"])(l, r, s, !1, null, "3d5cd214", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-3d5cd214">
.text-cent {
  text-align: center;
}
::v-deep .el-input--suffix .el-input__inner {
  padding-right: 55px;
}
::v-deep .el-form-item__label {
  line-height: 20px;
}
@media screen and (max-width:767px) {
  .from-box {
    margin: 0;
  }
}
</style>
