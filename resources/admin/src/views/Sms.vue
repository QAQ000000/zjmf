<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <template>
        <smsSettingsTable></smsSettingsTable>
      </template>
    </el-form>
  </el-row>
  <el-dialog :title="$lang.test_send" :visible="testDialog" width="600px" @update:visible="testDialog = $event" @open="testSendPage" @close='testSendFrom.phone = ""'>
    <el-form ref="suspendRef" :model="testSendFrom" label-width="auto">
      <el-form-item :label="$lang.cellphone" prop="phone">
        <el-input size="small" :placeholder="$lang.enter_cellphone" v-model="testSendFrom.phone">
          <el-select slot="prepend" size="small" filterable="" v-model="testSendFrom.code">
            <el-option v-for="t in sms_countryOptions" :key="t.id" :label="t.link" :value="t.phone_code"></el-option>
          </el-select>
        </el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="testDialog = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="submitLoading" @click="testSend">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<legacy-template index="1">
<!-- @include ./Sms/sms-drivers.html -->
</legacy-template>

<script>
// Baseline module 0671 in js/SmsTemplateI~31ecd969.fd1928d8.js:1:93
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("6770"),
    o = __adminRender1,
    l = __adminStaticRenderFns1,
    c = (a("a15b"), a("d81d"), a("b0c0"), a("5530")),
    u = a("8180"),
    d = a("dc57"),
    p = a("aa47"),
    m = a("6a8e"),
    g = {
      metaInfo: {
        title: window.zjmf_cw_lang.interface_settings
      },
      data: function () {
        return {
          jyFlag: !1,
          azDisabled: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "sms",
          tableData: [],
          dialogVisible: !1,
          plInfo: {},
          btnLoading: !1,
          toggleparam: {},
          plName: "",
          plId: 0,
          pltitle: "",
          uninstallDialogVisible: !1,
          plModel: {
            newGatewayId: void 0
          },
          gateway: [],
          dialogVisibleAz: !1,
          mrRadio: "1",
          azName: "",
          xzMrApi: void 0,
          delRadio: "1",
          apiList: []
        };
      },
      filters: {
        statusFilter: function (t) {
          return 0 === t ? "禁用" : 1 === t ? "启用" : 3 === t ? "未安装" : void 0;
        },
        smsType: function (t) {
          var e = [];
          return t.map(function (t) {
            e.push(t.name_zh);
          }), e.join("/");
        }
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(u["b"])(t.moduleName);
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.tableData = n.data, t.apiList = [], n.data.map(function (e) {
                    3 != e.status && t.apiList.push(e);
                  })) : t.$message.error(n.msg), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plAzClick: function (t) {
          1 == t.sms_type.length && "cnpro" == t.sms_type[0].name ? (this.azDisabled = !0, this.mrRadio = "0") : (this.azDisabled = !1, this.mrRadio = "1"), this.azName = t.name, this.dialogVisibleAz = !0;
        },
        plInstallHandleClick: Object(d["a"])(Object(s["a"])(regeneratorRuntime.mark(function t() {
          var e, a;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(u["e"])({
                  name: this.azName,
                  module: "sms",
                  sms_default_send: this.mrRadio
                });
              case 2:
                e = t.sent, a = e.data, 200 === a.status ? (this.getData(), this.$message.success(a.msg), this.dialogVisibleAz = !1) : this.$message.warning(a.msg);
              case 5:
              case "end":
                return t.stop();
            }
          }, t, this);
        }))),
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.jyFlag = !1, this.uninstallDialogVisible = !0, this.plName = t.name, this.plId = t.id, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(u["j"])({
                    id: t.plId,
                    module: "sms",
                    sms_default_send_name: t.xzMrApi,
                    sms_delete_template: t.delRadio
                  });
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getData(), t.$message.success(n.msg), t.uninstallDialogVisible = !1, t.xzMrApi = void 0, t.delRadio = "1") : t.$message.warning(n.msg), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plToggleHandleClick: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var r, s;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  if (a.toggleparam.id = t, a.toggleparam.disable = void 0, a.toggleparam.enable = void 0, a.toggleparam[e] = e, "enable" != e) {
                    n.next = 10;
                    break;
                  }
                  return n.next = 7, Object(u["i"])(a.toggleparam);
                case 7:
                  r = n.sent, s = r.data, 200 === s.status ? (a.getData(), a.$message.success(s.msg), a.uninstallDialogVisible = !1) : a.$message.warning(s.msg);
                case 10:
                  "disable" == e && (a.jyFlag = !0, a.pltitle = a.$lang.forbidden, a.plId = t, a.uninstallDialogVisible = !0);
                case 11:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        plToggleApi: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, t.toggleparam.default = t.plModel.newGatewayId, e.next = 4, Object(u["i"])(t.toggleparam);
                case 4:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getData(), t.$message.success(n.msg), t.uninstallDialogVisible = !1) : t.$message.warning(n.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plSettingHandleClick: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(u["g"])(t);
                case 2:
                  n = a.sent, r = n.data, 200 === r.status ? e.plInfo = r.data.data : e.$message.error(r.msg), e.dialogVisible = !0;
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        plCopyHandleClick: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(u["d"])({
                    name: t.name
                  });
                case 2:
                  n = a.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        saveHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (n in a = {
                    id: t.plInfo.id,
                    module: "sms",
                    config: []
                  }, t.plInfo.config) a.config[n] = t.plInfo.config[n].value;
                  return t.btnLoading = !0, e.next = 5, Object(u["f"])(t.$qs.stringify(a));
                case 5:
                  r = e.sent, s = r.data, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.dialogVisible = !1, t.getData()), t.btnLoading = !1;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getGetways: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(m["d"])();
                case 2:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.gateway = n.gateway;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        sure: function () {
          var t = this;
          if (this.jyFlag) {
            var e = Object(c["a"])({}, this.toggleparam);
            e.default = this.xzMrApi, Object(u["i"])(e).then(function (e) {
              200 === e.data.status ? (t.getData(), t.$message.success(e.data.msg), t.uninstallDialogVisible = !1) : t.$message.warning(e.data.msg);
            });
          } else this.plUnInstallApi();
        },
        plDialogClose: function () {
          this.jyFlag = !1, this.uninstallDialogVisible = !1, this.xzMrApi = void 0, this.delRadio = "1";
        },
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            p["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(s["a"])(regeneratorRuntime.mark(function e(a) {
                  var n, r, s, i, o;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (n = t.tableData[a.oldIndex], r = t.tableData[a.newIndex], a.newIndex !== a.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        return a.newIndex > a.oldIndex && (r = t.tableData[a.newIndex]), a.newIndex < a.oldIndex && (r = 0 === a.newIndex ? {
                          id: 0
                        } : t.tableData[a.newIndex - 1]), s = {
                          id: n.id,
                          moduleName: n.module,
                          pre_id: r.id
                        }, e.next = 9, Object(u["h"])(s);
                      case 9:
                        i = e.sent, o = i.data, 200 !== o.status ? t.$message.error(o.msg) : (t.$message.success(o.msg), t.getData());
                      case 12:
                      case "end":
                        return e.stop();
                    }
                  }, e);
                }));
                function a(t) {
                  return e.apply(this, arguments);
                }
                return a;
              }()
            });
          }, 500);
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {
        this.rowDrag();
      }
    },
    f = g,
    b = (a("a5f4"), a("2877")),
    _ = Object(b["a"])(f, o, l, !1, null, "f322ba9a", null),
    h = _.exports,
    v = {
      components: {
        smsSettingsTable: h
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          formData: {
            shd_allow_sms_send: 0,
            sms_operator: void 0
          },
          rules: {
            smg_operator: [{
              required: !1,
              message: this.$lang.select_sms_provider,
              trigger: "change"
            }],
            sms_operator: [{
              required: !1,
              message: this.$lang.select_sms_provider,
              trigger: "change"
            }],
            sms_international: [],
            accesskeyid: [],
            accesskeysecret: [],
            signature: [],
            interaccesskeyid: [],
            interaccesskeysecret: [],
            intersignature: [],
            submail_appid: [],
            submail_appkey: [],
            submail_signname: [],
            submail_interappid: [],
            submail_interappkey: [],
            submail_intersignname: []
          },
          typeOptions: [],
          btnLoading: !1,
          submitLoading: !1,
          testDialog: !1,
          testSendFrom: {
            sms_operator: "aliyun",
            code: "+86",
            phone: ""
          },
          sms_countryOptions: []
        };
      },
      methods: {
        goApplication: function () {
          "aliyun" === this.formData.smg_operator ? open("https://www.aliyun.com/product/sms?spm=5176.10695662.1128094.1.2a6b4beeoQkcCw") : "submail" === this.formData.smg_operator ? open("https://www.mysubmail.com/chs/store") : "smsbao" === this.formData.smg_operator && open("http://www.smsbao.com/");
        },
        smsInit: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["k"])();
                case 2:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 7:
                  t.typeOptions = n.msg_config.sms_operator_list, t.formData = n.msg_config;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(s["a"])(regeneratorRuntime.mark(function e(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 3;
                      break;
                    }
                    return t.$message.error(t.$lang.complete_required_information), e.abrupt("return");
                  case 3:
                    return t.btnLoading = !0, t.$delete(t.formData, "sms_operator_list"), e.next = 7, Object(i["l"])(t.formData);
                  case 7:
                    if (n = e.sent, r = n.data, 200 === r.status) {
                      e.next = 13;
                      break;
                    }
                    return t.$message.error(r.msg), t.btnLoading = !1, e.abrupt("return");
                  case 13:
                    t.smsInit(), t.btnLoading = !1, t.$message.success(r.msg);
                  case 16:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        testSendPage: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return a = {
                    sms_operator: t.testSendFrom.sms_operator
                  }, e.next = 3, Object(i["p"])(a);
                case 3:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : t.sms_countryOptions = r.sms;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        testSend: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.testSendFrom.sms_operator = t.formData.smg_operator, t.submitLoading = !0, e.next = 4, Object(i["j"])(t.testSendFrom);
                case 4:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : t.$message.success(n.msg), t.submitLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      created: function () {}
    },
    w = v,
    y = (a("b53d6"), Object(b["a"])(w, n, r, !1, null, "10ff196c", null));
  e["default"] = y.exports;
}
</script>

<style scoped data-scope="data-v-f322ba9a">
.ml-10 {
  margin-left: 10px;
}
</style>

<style scoped data-scope="data-v-10ff196c">
.box::v-deep .el-input-group__prepend .el-select {
  width: 200px;
}
.box .applicationForm {
  position: relative;
}
.box .applicationForm .application {
  display: inline-block;
}
</style>
