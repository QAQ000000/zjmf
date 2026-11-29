<template>
<div class="box">
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <template>
        <mailSettingsTable1></mailSettingsTable1>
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
<div>
  <el-row>
    <el-col :span="24">
      <el-table v-loading="updateLoading" :data="tableData" border="" row-key="id">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80">
          <template slot-scope="{ row: a }">
            <i class="el-icon-rank cursor-grabbing mr-20"></i>
            <span>{{ a.id }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="title" :label="$lang.interface_name"></el-table-column>
        <el-table-column prop="author" :label="$lang.developer"></el-table-column>
        <el-table-column prop="version" :label="$lang.current_version"></el-table-column>
        <el-table-column prop="app_version" :label="$lang.latest_version"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="80" align="center">
          <template slot-scope="e">
            <i v-if="0 == e.row.status" class="el-icon-circle-close no-icon"></i>
            <i v-else-if="1 == e.row.status" class="el-icon-circle-check yes-icon"></i>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="240">
          <template slot-scope="{ row: a }">
            <el-button v-if="3 !== a.status" class="span-warning" size="small" type="text" @click="applyApi(a)">&#32;{{ $lang.interface_apply }}&#32;</el-button>
            <el-button v-if="0 === a.status" class="span-primary" size="small" type="text" @click='plToggleHandleClick(a.id, "enable")'>{{ $lang.start_using }}</el-button>
            <el-button v-if="1 === a.status" class="span-danger" size="small" type="text" @click='plToggleHandleClick(a.id, "disable")'>{{ $lang.forbidden }}</el-button>
            <el-button v-if="3 !== a.status" class="span-info" size="small" type="text" @click="plSettingHandleClick(a.id)">{{ $lang.configuration }}&#32;</el-button>
            <el-button v-if="3 === a.status" class="span-success" size="small" type="text" @click="plAzClick(a.name)">{{ $lang.install }}&#32;</el-button>
            <el-button v-if="3 !== a.status" class="span-warning" size="small" type="text" @click="plUnInstallHandleClick(a)">{{ $lang.uninstall }}&#32;</el-button>
            <el-popover v-if="3 !== a.status &amp;&amp; 1 == a.update_btn &amp;&amp; 1 == a.update_disable" placement="top-start" title="" width="100" trigger="hover">&#32;{{ $lang.plug_in_expired_please_renew }}&#32;<span slot="reference"><el-button class="span-warning ml-10" :disabled="1 == a.update_disable" size="small" type="text" @click="handleUpdate(a)">&#32;{{ $lang.update }}&#32;</el-button></span></el-popover>
            <template v-else>
              <el-button v-if="3 !== a.status &amp;&amp; 1 == a.update_btn" class="span-warning ml-10" slot="reference" :loading="a.loading" :disabled="1 == a.update_disable" size="small" type="text" @click="handleUpdate(a)">&#32;{{ $lang.update }}&#32;</el-button>
            </template>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="plInfo.title" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <span v-if='"支付宝网页支付" === plInfo.title || "支付宝扫码支付" === plInfo.title || "支付宝当面付" === plInfo.title' slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=68&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <span v-else-if='"微信支付" === plInfo.title' slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=169&amp;page=1&amp;extra=#pid306" target="blank">&#32;{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <el-form ref="configForm" :label-width="labelWidth">
      <el-form-item v-for="(item, a) in plInfo.config" :key="a" :label="item.title" prop="">
        <el-input v-if='"text" === item.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter + item.title" :disabled="item.attribute" clearable="" v-model="item.value"></el-input>
        <el-select v-if='"select" === item.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose + item.title" :disabled="item.attribute" clearable="" v-model="item.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <template v-if='"radio" === item.type'>
          <el-radio v-for="(a, r) in item.options" :key="r" :disabled="item.attribute" :label="r.toString()" v-model="item.value">{{ a }}</el-radio>
        </template>
        <el-checkbox v-if='"checkbox" === item.type' :disabled="item.attribute" v-model="item.value">{{ $lang.alternative_option }}</el-checkbox>
        <label v-if="!$valIsNull(item.tip)">{{ item.tip }}</label>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="saveHandleClick">{{ $lang.save_the_changes }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="pltitle" :visible="uninstallDialogVisible" width="30%" @update:visible="uninstallDialogVisible = $event" @open="getGetways" @close="plDialogClose">
    <p>
      <label>{{ $lang.default_interface }}</label>
      <el-select clearable="" v-model="xzMrApi">
        <el-option v-for="e in apiList" :key="e.id" :disabled="e.id == plId" :value="e.name" :label="e.title">{{ e.title }}&#32;</el-option>
      </el-select>
    </p>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click='(uninstallDialogVisible = false, xzMrApi = "")'>{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="sure">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.hint" :visible="dialogVisibleAz" width="30%" @update:visible="dialogVisibleAz = $event">
    <span>{{ $lang.install_hint }}</span>
    <template>
      <el-radio label="1" v-model="mrRadio">{{ $lang.yes }}</el-radio>
      <el-radio label="0" v-model="mrRadio">{{ $lang.fou }}</el-radio>
    </template>
    <span class="dialog-footer" slot="footer">
      <el-button @click="dialogVisibleAz = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="plInstallHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module 123b in js/Email~31ecd969.9fb1d5cd.js:1:86
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("96cf"), n("1da1")),
    i = n("6770"),
    o = __adminRender1,
    l = __adminStaticRenderFns1,
    c = (n("d81d"), n("b0c0"), n("5530")),
    u = n("8180"),
    d = n("aa47"),
    p = n("6a8e"),
    m = {
      metaInfo: {
        title: window.zjmf_cw_lang.interface_settings
      },
      data: function () {
        return {
          jyFlag: !1,
          updateLoading: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "mail",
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
          xzMrApi: "",
          apiList: []
        };
      },
      filters: {
        statusFilter: function (t) {
          return 0 === t ? "禁用" : 1 === t ? "启用" : 3 === t ? "未安装" : void 0;
        }
      },
      methods: {
        handleUpdate: function (t) {
          var e = this,
            n = {
              name: t.name,
              module: t.module,
              id: t.id,
              app_id: t.app_id
            };
          this.updateLoading = !0, Object(u["k"])(n).then(function (t) {
            200 === t.data.status ? (e.getData(), e.$message.success(t.data.msg)) : e.$message.error(t.data.msg), e.updateLoading = !1;
          }).catch(function (t) {
            e.updateLoading = !1;
          });
        },
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(u["a"])();
                case 3:
                  n = e.sent, a = n.data, 200 == a.status ? (t.tableData = a.data, t.apiList = [], a.data.map(function (e) {
                    3 != e.status && t.apiList.push(e);
                  })) : t.$message.error(a.msg), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plAzClick: function (t) {
          this.azName = t, this.dialogVisibleAz = !0;
        },
        plInstallHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(u["e"])({
                    name: t.azName,
                    module: "mail",
                    mail_default_send: t.mrRadio
                  });
                case 2:
                  n = e.sent, a = n.data, 200 === a.status ? (t.getData(), t.$message.success(a.msg), t.dialogVisibleAz = !1) : t.$message.warning(a.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.jyFlag = !1, this.uninstallDialogVisible = !0, this.plName = t.name, this.plId = t.id, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(u["j"])({
                    id: t.plId,
                    module: "mail",
                    mail_default_send_name: t.xzMrApi
                  });
                case 3:
                  n = e.sent, a = n.data, 200 === a.status ? (t.getData(), t.$message.success(a.msg), t.uninstallDialogVisible = !1, t.xzMrApi = "") : t.$message.warning(a.msg), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plToggleHandleClick: function (t, e) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (n.toggleparam.id = t, n.toggleparam.disable = void 0, n.toggleparam.enable = void 0, n.toggleparam[e] = e, "enable" != e) {
                    a.next = 10;
                    break;
                  }
                  return a.next = 7, Object(u["i"])(n.toggleparam);
                case 7:
                  r = a.sent, s = r.data, 200 === s.status ? (n.getData(), n.$message.success(s.msg), n.uninstallDialogVisible = !1) : n.$message.warning(s.msg);
                case 10:
                  "disable" == e && (n.jyFlag = !0, n.pltitle = n.$lang.forbidden, n.plId = t, n.uninstallDialogVisible = !0);
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        plToggleApi: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, t.toggleparam.default = t.plModel.newGatewayId, e.next = 4, Object(u["i"])(t.toggleparam);
                case 4:
                  n = e.sent, a = n.data, 200 === a.status ? (t.getData(), t.$message.success(a.msg), t.uninstallDialogVisible = !1) : t.$message.warning(a.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plSettingHandleClick: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(u["c"])(t);
                case 2:
                  a = n.sent, r = a.data, 200 === r.status ? e.plInfo = r.data.data : e.$message.error(r.msg), e.dialogVisible = !0;
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        plCopyHandleClick: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(u["d"])({
                    name: t.name
                  });
                case 2:
                  a = n.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData());
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        saveHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a, r, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (a in n = {
                    id: t.plInfo.id,
                    module: "mail",
                    config: []
                  }, t.plInfo.config) n.config[a] = t.plInfo.config[a].value;
                  return t.btnLoading = !0, e.next = 5, Object(u["f"])(t.$qs.stringify(n));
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
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(p["d"])();
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.gateway = a.gateway;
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
          this.jyFlag = !1, this.uninstallDialogVisible = !1, this.xzMrApi = "";
        },
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            d["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(s["a"])(regeneratorRuntime.mark(function e(n) {
                  var a, r, s, i, o;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (a = t.tableData[n.oldIndex], r = t.tableData[n.newIndex], n.newIndex !== n.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        return n.newIndex > n.oldIndex && (r = t.tableData[n.newIndex]), n.newIndex < n.oldIndex && (r = 0 === n.newIndex ? {
                          id: 0
                        } : t.tableData[n.newIndex - 1]), s = {
                          id: a.id,
                          moduleName: a.module,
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
                function n(t) {
                  return e.apply(this, arguments);
                }
                return n;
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
    g = m,
    f = (n("18c04"), n("2877")),
    b = Object(f["a"])(g, o, l, !1, null, "4c65f430", null),
    _ = b.exports,
    h = {
      components: {
        mailSettingsTable1: _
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
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["k"])();
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(a.msg), e.abrupt("return");
                case 7:
                  t.typeOptions = a.msg_config.sms_operator_list, t.formData = a.msg_config;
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
            var e = Object(s["a"])(regeneratorRuntime.mark(function e(n) {
              var a, r;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (n) {
                      e.next = 3;
                      break;
                    }
                    return t.$message.error(t.$lang.complete_required_information), e.abrupt("return");
                  case 3:
                    return t.btnLoading = !0, t.$delete(t.formData, "sms_operator_list"), e.next = 7, Object(i["l"])(t.formData);
                  case 7:
                    if (a = e.sent, r = a.data, 200 === r.status) {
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
            var n, a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return n = {
                    sms_operator: t.testSendFrom.sms_operator
                  }, e.next = 3, Object(i["p"])(n);
                case 3:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : t.sms_countryOptions = r.sms;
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
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.testSendFrom.sms_operator = t.formData.smg_operator, t.submitLoading = !0, e.next = 4, Object(i["j"])(t.testSendFrom);
                case 4:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : t.$message.success(a.msg), t.submitLoading = !1;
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
    v = h,
    w = (n("d1a6"), Object(f["a"])(v, a, r, !1, null, "66d3fb31", null));
  e["default"] = w.exports;
}
</script>

<style scoped data-scope="data-v-4c65f430">
.ml-10 {
  margin-left: 10px;
}
</style>

<style scoped data-scope="data-v-66d3fb31">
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
