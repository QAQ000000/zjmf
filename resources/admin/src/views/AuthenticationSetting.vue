<template>
<div>
  <h5 style="margin-top: 0">&#32;{{ $lang.authorization_setting_tips_text }}&#32;<el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=67&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-row v-if='"second" === activeName' type="flex" justify="end">
    <el-button style="position: absolute; right: 0; top: 2px; z-index: 999" type="primary" size="small" @click="jumpUrl">&#32;{{ $lang.moreInterface1 }}</el-button>
  </el-row>
  <el-tabs @tab-click="tabClick" v-model="activeName">
    <el-tab-pane :label="$lang.basic" name="first">
      <el-row style="overflow: auto" :gutter="15">
        <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto">
          <el-col :span="24">
            <div class="set-div-f">
              <el-form-item :label="$lang.name_authentication" prop="certifi_open">
                <el-switch active-text="" active-value="1" inactive-value="2" v-model="formData.certifi_open"></el-switch>
              </el-form-item>
              <el-form-item :label="$lang.advanced_setting" prop="certifi_business_btn">
                <el-switch active-text="" active-value="1" inactive-value="2" v-model="formData.certifi_business_btn"></el-switch>
              </el-form-item>
            </div>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.auto_update_name" prop="certifi_realname">
              <el-switch :active-text="$lang.auto_update_name_tips_text" active-value="1" inactive-value="0" v-model="formData.certifi_realname"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.phone_num_binding_must" prop="certifi_isbindphone">
              <span slot="label">&#32;{{ $lang.phone_num_binding_must }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.phone_num_binding_must_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch active-value="1" inactive-value="0" v-model="formData.certifi_isbindphone"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.send_message_automatically_after_audit" prop="artificial_auto_send_msg">
              <el-switch :active-text="$lang.send_message_automatically_after_audit_tip" active-value="1" inactive-value="0" @change='switchChange("artificial_auto_send_msg")' v-model="formData.artificial_auto_send_msg"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.no_real_name_down_product" prop="certifi_is_stop">
              <el-switch :active-text="$lang.no_real_name_down_product_tips_text" active-value="1" inactive-value="0" v-model="formData.certifi_is_stop"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_is_stop &amp;&amp; "1" === formData.certifi_open' :span="23">
            <el-form-item :label="$lang.suspension_period" prop="certifi_stop_day">
              <el-input-number :style='{   width: "200px" }' size="small" :placeholder="$lang.suspension_period_tips_text" clearable="" :controls="false" :precision="0" v-model="formData.certifi_stop_day"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.need_card_id" prop="certifi_is_upload">
              <el-switch :active-text="$lang.need_card_id_tips_text" active-value="1" inactive-value="2" v-model="formData.certifi_is_upload"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.enterprise_certification_advanced_settings" prop="certifi_business_open">
              <el-switch :active-text="$lang.enterprise_certification_advanced_settings_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_open")' v-model="formData.certifi_business_open"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.business_license_upload" prop="certifi_business_is_upload">
              <el-switch :active-text="$lang.business_license_upload_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_is_upload")' v-model="formData.certifi_business_is_upload"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.power_of_attorney_upload" prop="certifi_business_is_author">
              <el-switch :active-text="$lang.power_of_attorney_upload_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_is_author")' v-model="formData.certifi_business_is_author"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; 1 == edition &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item v-if="formData.certifi_business_author_path">
              <div class="show-file">
                <p>{{ uploadFileName }}</p>
                <p>
                  <el-button size="mini" type="primary" @click="viewFile">{{ $lang.to_view }}</el-button>
                  <el-button size="mini" type="primary" @click="downloadFile">{{ $lang.download }}</el-button>
                  <el-button size="mini" @click="deleteFile">{{ $lang.delete }}</el-button>
                </p>
              </div>
            </el-form-item>
            <el-form-item v-else>
              <el-upload class="upload-demo" :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess">
                <el-button size="small" type="primary">{{ $lang.upload_sample_file }}</el-button>
              </el-upload>
            </el-form-item>
          </el-col>
        </el-form>
      </el-row>
      <el-col :span="24">
        <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-col>
    </el-tab-pane>
    <el-tab-pane :label="$lang.interface_settings" name="second">
      <apiSetting v-if="apiListShow"></apiSetting>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div>
  <el-row>
    <el-col :span="24">
      <el-table :data="tableData" border="" row-key="id">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80">
          <template slot-scope="{ row: i }">
            <i class="el-icon-rank cursor-grabbing mr-20"></i>
            <span>{{ i.id }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="title" :label="$lang.interface_name"></el-table-column>
        <el-table-column prop="certifi_type" :label="$lang.type">
          <template slot-scope="e">
            <span>{{ _f("smsType")(e.row.certifi_type) }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="author" :label="$lang.developer"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="80" align="center">
          <template slot-scope="e">
            <i v-if="0 == e.row.status" class="el-icon-circle-close no-icon"></i>
            <i v-else-if="1 == e.row.status" class="el-icon-circle-check yes-icon"></i>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="200">
          <template slot-scope="{ row: i }">
            <el-button v-if="3 !== i.status" class="span-warning" size="small" type="text" @click="applyApi(i)">&#32;{{ $lang.interface_apply }}&#32;</el-button>
            <el-button v-if="0 === i.status" class="span-primary" size="small" type="text" @click='plToggleHandleClick(i.id, "enable")'>{{ $lang.start_using }}</el-button>
            <el-button v-if="1 === i.status" class="span-danger" size="small" type="text" @click='plToggleHandleClick(i.id, "disable")'>{{ $lang.forbidden }}</el-button>
            <el-button v-if="3 !== i.status" class="span-info" size="small" type="text" @click="plSettingHandleClick(i.id)">{{ $lang.configuration }}&#32;</el-button>
            <el-button v-if="3 === i.status" class="span-success" size="small" type="text" @click="plInstallHandleClick(i.name)">{{ $lang.install }}&#32;</el-button>
            <el-button v-if="3 !== i.status" class="span-warning" size="small" type="text" @click="plUnInstallHandleClick(i.id)">{{ $lang.uninstall }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="plInfo.title" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <span v-if="plInfo.title === $lang.ali_web_pay_text || plInfo.title === $lang.ali_ewm_pay_text || plInfo.title === $lang.ali_mdm_pay_text" slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=68&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <span v-else-if='"微信支付" === plInfo.title' slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=169&amp;page=1&amp;extra=#pid306" target="blank">&#32;{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <el-form ref="configForm" :label-width="labelWidth">
      <el-form-item v-for="(item, i) in plInfo.config" :key="i" :label="item.title" prop="">
        <el-input v-if='"text" === item.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter + item.title" :disabled="item.attribute" clearable="" v-model="item.value"></el-input>
        <el-select v-if='"select" === item.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose + item.title" :disabled="item.attribute" clearable="" v-model="item.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <template v-if='"radio" === item.type'>
          <el-radio v-for="(i, n) in item.options" :key="n" :disabled="item.attribute" :label="n.toString()" v-model="item.value">{{ i }}</el-radio>
        </template>
        <el-checkbox v-if='"checkbox" === item.type' :disabled="item.attribute" v-model="item.value">{{ $lang.alternative_option }}</el-checkbox>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="saveHandleClick">{{ $lang.save_the_changes }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="pltitle" :visible="uninstallDialogVisible" width="30%" @update:visible="uninstallDialogVisible = $event" @open="getGetways" @close="plDialogClose">
    <span>{{ $lang.yes_or_no }}{{ pltitle }}{{ $lang.this_api }}</span>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="uninstallDialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="sure">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module 9afb in js/authenticationSetting~31ecd969.d736173e.js:1:1740
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var i = __adminRender0,
    n = __adminStaticRenderFns0,
    r = (a("4160"), a("caad"), a("baa5"), a("b0c0"), a("d3b7"), a("ac1f"), a("25f0"), a("2532"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("a27e");
  function o(t) {
    return Object(s["a"])({
      url: "certifi_alipay",
      method: "put",
      data: t
    });
  }
  function l() {
    return Object(s["a"])({
      url: "certifi_three_type"
    });
  }
  function c() {
    return Object(s["a"])({
      url: "certifi_types"
    });
  }
  function u() {
    return Object(s["a"])({
      url: "config_certifi/setting"
    });
  }
  function f(t) {
    return Object(s["a"])({
      url: "config_certifi/setting",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(s["a"])({
      url: "config_certifi/authorDel",
      method: "delete",
      data: t
    });
  }
  var p = __adminRender1,
    d = __adminStaticRenderFns1,
    m = (a("a15b"), a("d81d"), a("ba28")),
    g = a("aa47"),
    b = a("6a8e"),
    h = {
      metaInfo: {
        title: window.zjmf_cw_lang.real_name_interface
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "certification",
          tableData: [],
          dialogVisible: !1,
          plInfo: {},
          btnLoading: !1,
          toggleparam: {},
          plid: 0,
          pltitle: "",
          uninstallDialogVisible: !1,
          plModel: {
            newGatewayId: void 0
          },
          gateway: []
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
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(m["a"])(t.moduleName);
                case 3:
                  a = e.sent, i = a.data, 200 === i.status ? t.tableData = i.data : t.$message.error(i.msg), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plInstallHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.sure_install_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["c"])({
                    name: t,
                    module: "certification"
                  });
                case 2:
                  i = a.sent, n = i.data, 200 === n.status ? (e.getData(), e.$message.success(n.msg)) : e.$message.warning(n.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.uninstallDialogVisible = !0, this.plid = t, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, Object(m["h"])({
                    id: t.plid,
                    default: t.plModel.newGatewayId
                  });
                case 3:
                  a = e.sent, i = a.data, 200 === i.status ? (t.getData(), t.$message.success(i.msg), t.uninstallDialogVisible = !1) : t.$message.warning(i.msg), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plToggleHandleClick: function (t, e) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var n, r;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return a.toggleparam.id = t, a.toggleparam.disable = void 0, a.toggleparam.enable = void 0, a.toggleparam[e] = e, i.next = 6, Object(m["g"])(a.toggleparam);
                case 6:
                  n = i.sent, r = n.data, 200 === r.status ? (a.getData(), a.$message.success(r.msg), a.uninstallDialogVisible = !1) : a.$message.warning(r.msg);
                case 9:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        plToggleApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, t.toggleparam.default = t.plModel.newGatewayId, e.next = 4, Object(m["g"])(t.toggleparam);
                case 4:
                  a = e.sent, i = a.data, 200 === i.status ? (t.getData(), t.$message.success(i.msg), t.uninstallDialogVisible = !1) : t.$message.warning(i.msg), t.btnLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plSettingHandleClick: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["e"])(t);
                case 2:
                  i = a.sent, n = i.data, 200 === n.status ? e.plInfo = n.data.data : e.$message.error(n.msg), e.dialogVisible = !0;
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        plCopyHandleClick: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(m["b"])({
                    name: t.name
                  });
                case 2:
                  i = a.sent, n = i.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        saveHandleClick: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i, n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (i in a = {
                    id: t.plInfo.id,
                    module: "certification",
                    config: []
                  }, t.plInfo.config) a.config[i] = t.plInfo.config[i].value;
                  return t.btnLoading = !0, e.next = 5, Object(m["d"])(t.$qs.stringify(a));
                case 5:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), t.dialogVisible = !1, t.getData()), t.btnLoading = !1;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getGetways: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(b["d"])();
                case 2:
                  if (a = e.sent, i = a.data, 200 === i.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.gateway = i.gateway;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        sure: function () {
          this.plUnInstallApi();
        },
        plDialogClose: function () {},
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            g["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
                  var i, n, r, s, o;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (i = t.tableData[a.oldIndex], n = t.tableData[a.newIndex], a.newIndex !== a.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        return a.newIndex > a.oldIndex && (n = t.tableData[a.newIndex]), a.newIndex < a.oldIndex && (n = 0 === a.newIndex ? {
                          id: 0
                        } : t.tableData[a.newIndex - 1]), r = {
                          id: i.id,
                          moduleName: i.module,
                          pre_id: n.id
                        }, e.next = 9, Object(m["f"])(r);
                      case 9:
                        s = e.sent, o = s.data, 200 !== o.status ? t.$message.error(o.msg) : (t.$message.success(o.msg), t.getData());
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
    v = h,
    w = a("2877"),
    y = Object(w["a"])(v, p, d, !1, null, "383b06be", null),
    D = y.exports,
    $ = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.real_name_seetings
      },
      components: {
        apiSetting: D
      },
      data: function () {
        return {
          edition: "",
          uploadFileName: "",
          viewFileUrl: "",
          uploadAction: this.$baseUrl + "/upload_author",
          activeName: "first",
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          areaWidth: window.document.body.clientWidth > 768 ? "640px" : "260px",
          formData: {
            certifi_open: void 0,
            certifi_is_stop: void 0,
            certifi_realname: void 0,
            certifi_stop_day: void 0,
            certifi_is_upload: void 0,
            certifi_select: [],
            certifi_isbindphone: void 0,
            artificial_auto_send_msg: void 0,
            certifi_business_open: void 0,
            certifi_business_is_upload: void 0,
            certifi_business_is_author: void 0,
            certifi_business_author_path: void 0,
            certifi_business_btn: void 0
          },
          settingsFormData: {
            certifi_phonethree_appcode: "",
            certifi_type: "",
            certifi_app_id: void 0,
            certifi_alipay_public_key: void 0,
            certifi_merchant_private_key: void 0,
            certifi_alipay_biz_code: void 0,
            certifi_appcode: void 0,
            certifi_three_type: "",
            name: ""
          },
          rules: {},
          settingRules: {
            certifi_type: [{
              required: !0,
              message: this.$lang.please_select_rz_api,
              trigger: "change"
            }],
            certifi_app_id: [{
              required: !0,
              message: this.$lang.please_enter + "AppID",
              trigger: "blur"
            }],
            certifi_alipay_public_key: [{
              required: !0,
              message: this.$lang.please_input_ali_gy,
              trigger: "blur"
            }],
            certifi_merchant_private_key: [{
              required: !0,
              message: this.$lang.please_input_business_gy,
              trigger: "blur"
            }],
            certifi_alipay_biz_code: [{
              required: !0,
              message: this.$lang.please_select_rz_fs,
              trigger: "change"
            }]
          },
          cetifi_typeOptions: [],
          certifi_selectOptions: [],
          certifi_alipay_biz_codeOptions: [],
          threeOptions: [],
          btnLoading: !1,
          apiListShow: !1
        };
      },
      methods: {
        switchChange: function (t) {
          0 == this.edition && (this.$message.error(this.$lang.free_version_this_feature_is_not_available), this.formData[t] = 0);
        },
        viewFile: function () {
          open(this.viewFileUrl);
        },
        downloadFile: function () {
          location.href = this.$baseUrl.replace(/\/+$/, "") + "/config_certifi/authorDown";
        },
        deleteFile: function () {
          var t = this;
          _().then(function (e) {
            200 === e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
          });
        },
        beforeUpload: function (t) {
          var e = t.name.lastIndexOf("."),
            a = t.name.substring(e + 1, t.name.length),
            i = ["zip", "ZIP", "rar", "RAR"];
          if (i.includes(a)) return this.$message.error(this.$lang.not_uploaded_successfully), !1;
        },
        uploadSuccess: function (t, e, a) {
          this.uploadFileName = t.data.origin_name, this.formData.certifi_business_author_path = t.data.savename, this.viewFileUrl = t.path;
        },
        getType: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, c();
                case 2:
                  a = e.sent, i = a.data, t.cetifi_typeOptions = i.data;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        checkChange: function (t) {
          t.includes("artificial") ? (this.formData.certifi_select = ["artificial"], this.certifi_selectOptions.forEach(function (t) {
            t.disabled = "artificial" !== t.value;
          })) : this.certifi_selectOptions.forEach(function (t) {
            t.disabled = !1;
          }), this.$forceUpdate();
        },
        getThree: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, l();
                case 2:
                  a = e.sent, i = a.data, t.threeOptions = i.data;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, u();
                case 2:
                  a = e.sent, i = a.data.data, t.formData.certifi_select = i.certifi_select.split(","), i.certifi_select.split(",").forEach(function (e) {
                    "artificial" === e && (t.formData.certifi_select = ["artificial"], t.certifi_selectOptions.forEach(function (t) {
                      t.disabled = "artificial" !== t.value;
                    }));
                  }), t.formData.certifi_open = i.certifi_open || void 0, t.formData.certifi_is_stop = i.certifi_is_stop || void 0, t.formData.certifi_realname = i.certifi_realname || void 0, t.formData.certifi_stop_day = i.certifi_stop_day || void 0, t.formData.certifi_is_upload = i.certifi_is_upload || void 0, t.formData.certifi_isbindphone = i.certifi_isbindphone || void 0, t.formData.artificial_auto_send_msg = i.artificial_auto_send_msg || void 0, t.formData.certifi_business_open = i.certifi_business_open || void 0, t.formData.certifi_business_is_upload = i.certifi_business_is_upload || void 0, t.formData.certifi_business_is_author = i.certifi_business_is_author || void 0, t.formData.certifi_business_author_path = i.certifi_business_author_path || void 0, t.formData.certifi_business_btn = i.certifi_business_btn || void 0, t.uploadFileName = i.certifi_business_author_path ? i.certifi_business_author_path.split("^")[1].toString() : "", t.viewFileUrl = i.certifi_business_author_path_url, t.edition = a.data.edition, t.settingsFormData.certifi_alipay_biz_code = i.certifi_alipay_biz_code || "", t.settingsFormData.certifi_alipay_public_key = i.certifi_alipay_public_key || "", t.settingsFormData.certifi_app_id = i.certifi_app_id || "", t.settingsFormData.certifi_merchant_private_key = i.certifi_merchant_private_key || "", t.settingsFormData.certifi_phonethree_appcode = i.certifi_phonethree_appcode || "", t.settingsFormData.certifi_type = i.certifi_type || void 0, t.cetifi_typeOptions.forEach(function (e) {
                    e.value === t.settingsFormData.certifi_type && (t.settingsFormData.name = e.name);
                  }), t.settingsFormData.certifi_appcode = i.certifi_appcode || void 0, t.settingsFormData.certifi_three_type = i.certifi_three_type || void 0;
                case 30:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
              var i, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return t.btnLoading = !0, e.next = 5, f(t.formData);
                  case 5:
                    i = e.sent, n = i.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData()), t.btnLoading = !1;
                  case 9:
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
        submitSettingForm: function () {
          var t = this;
          this.$refs.elSettingForm.validate(function () {
            var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
              var i, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return t.btnLoading = !0, t.settingsFormData.certifi_select = t.formData.certifi_select, e.next = 6, o(t.settingsFormData);
                  case 6:
                    i = e.sent, n = i.data, 200 !== n.status ? t.$message.error(n.msg) : (t.getData(), t.$message.success(n.msg)), t.btnLoading = !1;
                  case 10:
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
        tabClick: function () {
          "second" != this.activeName || this.apiListShow || (this.apiListShow = !0);
        },
        jumpUrl: function () {
          window.open("https://market.idcsmart.com/shop/#/app-store?type=certification");
        }
      },
      created: function () {
        this.getData();
      },
      computed: {
        idEmpty: function () {
          return this.formData.certifi_is_stop;
        }
      },
      watch: {
        idEmpty: function (t, e) {
          "2" === t && (this.formData.certifi_stop_day = void 0);
        },
        "settingsFormData.certifi_type": {
          handler: function (t, e) {
            var a = this;
            this.cetifi_typeOptions.forEach(function (t) {
              t.value === a.settingsFormData.certifi_type && (a.settingsFormData.name = t.name);
            });
          },
          deep: !0
        }
      }
    },
    x = $,
    k = (a("19c5"), Object(w["a"])(x, i, n, !1, null, "0c380670", null));
  e["default"] = k.exports;
}
</script>

<style scoped data-scope="data-v-0c380670">
.interface::v-deep .el-form-item__label {
  line-height: 20px;
}
::v-deep .el-tabs .el-tab-pane .el-switch__label.el-switch__label--right {
  padding-right: 50px;
  white-space: nowrap;
}
.show-file {
  height: 40px;
  width: 500px;
  padding: 0 20px;
  background: #f2f2f2;
  color: #7f7f7f;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.set-div-f,.show-file {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
@media screen and (max-width:768px) {
  .set-div-f {
    display: block;
  }
}
</style>
