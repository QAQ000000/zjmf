<template>
<div>
  <h5 class="mt-0">
    <el-row type="flex" justify="space-between">
      <span>&#32;{{ $lang.payment_interface_tips }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/539.html" target="blank">&#32;{{ $lang.help_document }}</el-link></span>
      <el-button type="primary" size="small" @click="jumpUrl">{{ $lang.moreInterface3 }}</el-button>
    </el-row>
  </h5>
  <el-row>
    <el-col :span="24">
      <el-table :data="tableData" border="" row-key="id">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80" sortable="">
          <template slot-scope="{ row: n }">
            <i class="el-icon-rank cursor-grabbing mr-20"></i>
            <span>{{ n.id }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="title" :label="$lang.plug_name"></el-table-column>
        <el-table-column prop="name" :label="$lang.identification"></el-table-column>
        <el-table-column prop="description" :label="$lang.describe"></el-table-column>
        <el-table-column prop="author" :label="$lang.author"></el-table-column>
        <el-table-column prop="version" :label="$lang.versions" sortable="" width="80" align="center"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" sortable="" width="80" align="center">
          <template slot-scope="e">
            <i v-if="0 == e.row.status" class="el-icon-circle-close no-icon"></i>
            <i v-else-if="1 == e.row.status" class="el-icon-circle-check yes-icon"></i>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="200">
          <template slot-scope="{ row: n }">
            <el-button v-if="3 === n.status" class="span-success" size="small" type="text" @click="plInstallHandleClick(n.name)">{{ $lang.install }}&#32;</el-button>
            <el-button v-if="3 !== n.status" class="span-warning" size="small" type="text" @click="plUnInstallHandleClick(n.id)">{{ $lang.uninstall }}&#32;</el-button>
            <el-button v-if="0 === n.status" class="span-primary" size="small" type="text" @click='plToggleHandleClick(n.id, "enable")'>{{ $lang.start_using }}</el-button>
            <el-button v-if="1 === n.status" class="span-danger" size="small" type="text" @click='plToggleHandleClick(n.id, "disable")'>{{ $lang.forbidden }}</el-button>
            <el-button v-if="3 !== n.status" class="span-info" size="small" type="text" @click="plSettingHandleClick(n.id)">{{ $lang.configuration }}&#32;</el-button>
            <el-button v-if='"UserCustom" === n.name' class="span-primary" size="small" type="text" @click="plCopyHandleClick(n)">{{ $lang.copy }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="plInfo.title" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <span v-if="plInfo.title === $lang.ali_web_pay_text || plInfo.title === $lang.ali_ewm_pay_text || plInfo.title === $lang.ali_mdm_pay_text" slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=68&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <span v-else-if="plInfo.title === $lang.wx_pay" slot="title">&#32;{{ plInfo.title }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.configuration_dialog_hint }}</el-col><el-col class="tar" :span="24"><el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=169&amp;page=1&amp;extra=#pid306" target="blank">&#32;{{ $lang.help_document }}</el-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
    <el-form ref="configForm" :label-width="labelWidth">
      <el-form-item v-for="(item, n) in plInfo.config" :key="n" :label="item.title" prop="">
        <el-input v-if='"text" === item.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="3" :placeholder="$lang.please_enter + item.title" :disabled="item.attribute" clearable="" v-model="item.value"></el-input>
        <el-select v-if='"select" === item.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose + item.title" :disabled="item.attribute" clearable="" v-model="item.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <el-radio v-if='"radio" === item.type' :disabled="item.attribute" v-model="item.value">&#32;{{ $lang.alternative_option }}</el-radio>
        <el-checkbox v-if='"checkbox" === item.type' :disabled="item.attribute" v-model="item.value">&#32;{{ $lang.alternative_option }}</el-checkbox>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="saveHandleClick">{{ $lang.save_the_changes }}&#32;</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="pltitle" :visible="uninstallDialogVisible" width="30%" @update:visible="uninstallDialogVisible = $event" @open="getGetways" @close="plDialogClose">
    <span>{{ pltitle }}{{ $lang.pay_tips_text }}</span>
    <el-form ref="plForm" :model="plModel">
      <el-form-item label="" prop="newGatewayId" :rules="[{   required: true,   message: $lang.please_select_new_api }]">
        <el-select class="mt-20" style="width: 100%" size="small" v-model="plModel.newGatewayId">
          <el-option v-for="(e, n) in gateway" :key="n" :value="e.id" :label="e.title" :disabled="e.id === plid">{{ e.title }}</el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="uninstallDialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="sure">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module ae17 in js/PaymentInterface~f71cff67.5d2213d1.js:1:1281
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    l = __adminStaticRenderFns0,
    r = (a("b0c0"), a("96cf"), a("1da1")),
    s = a("a27e");
  function i(t) {
    return Object(s["a"])({
      url: "pl_index/".concat(t, "/")
    });
  }
  function o(t) {
    return Object(s["a"])({
      url: "pl_install",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(s["a"])({
      url: "pl_toggle",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(s["a"])({
      url: "pl_setting/gateways/".concat(t)
    });
  }
  function p(t) {
    return Object(s["a"])({
      url: "pl_setting_post",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(s["a"])({
      url: "pl_uninstall",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(s["a"])({
      url: "pl_copy",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(s["a"])({
      url: "pl_sort/".concat(t.moduleName, "/"),
      method: "post",
      data: t
    });
  }
  var f = a("aa47"),
    b = a("6a8e"),
    _ = {
      metaInfo: {
        title: window.zjmf_cw_lang.payment_interface
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "gateways",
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
        }
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, i(t.moduleName);
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? t.tableData = n.data : t.$message.error(n.msg), t.tableLoading = !1;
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
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, o({
                    name: t,
                    module: "gateways"
                  });
                case 2:
                  n = a.sent, l = n.data, 200 === l.status ? (e.getData(), e.$message.success(l.msg)) : e.$message.warning(l.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        plUnInstallHandleClick: function (t) {
          this.uninstallDialogVisible = !0, this.plid = t, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, e.next = 3, d({
                    id: t.plid,
                    default: t.plModel.newGatewayId
                  });
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getData(), t.$message.success(n.msg), t.uninstallDialogVisible = !1) : t.$message.warning(n.msg), t.btnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        plToggleHandleClick: function (t, e) {
          var a = this;
          this.toggleparam.id = t, this.toggleparam.disable = void 0, this.toggleparam.enable = void 0, this.toggleparam[e] = e, "enable" === e ? this.$confirm(this.$lang.sure_enable_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  a.plToggleApi(a.toggleparam);
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {}) : "disable" === e && (this.uninstallDialogVisible = !0, this.plid = t, this.pltitle = this.$lang.forbidden);
        },
        plToggleApi: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.btnLoading = !0, t.toggleparam.default = t.plModel.newGatewayId, e.next = 4, c(t.toggleparam);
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
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, u(t);
                case 2:
                  n = a.sent, l = n.data, 200 === l.status ? e.plInfo = l.data.data : e.$message.error(l.msg), e.dialogVisible = !0;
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
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, g({
                    name: t.name
                  });
                case 2:
                  n = a.sent, l = n.data, 200 !== l.status ? e.$message.error(l.msg) : (e.$message.success(l.msg), e.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        jumpUrl: function () {
          window.open("https://market.idcsmart.com/shop/#/app-store?type=gateways");
        },
        saveHandleClick: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n, l, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (n in a = {
                    id: t.plInfo.id,
                    module: "gateways",
                    config: []
                  }, t.plInfo.config) a.config[n] = t.plInfo.config[n].value;
                  return t.btnLoading = !0, e.next = 5, p(t.$qs.stringify(a));
                case 5:
                  l = e.sent, r = l.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), t.dialogVisible = !1, t.getData()), t.btnLoading = !1;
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
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(b["d"])();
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
          this.$refs.plForm.validate(function (e) {
            if (!e) return !1;
            t.pltitle === t.$lang.forbidden ? t.plToggleApi() : t.pltitle === t.$lang.uninstall && t.plUnInstallApi();
          });
        },
        plDialogClose: function () {
          this.$refs.plForm.clearValidate(), this.$refs.plForm.resetFields();
        },
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            f["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
                  var n, l, r, s, i;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (n = t.tableData[a.oldIndex], l = t.tableData[a.newIndex], a.newIndex !== a.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        return a.newIndex > a.oldIndex && (l = t.tableData[a.newIndex]), a.newIndex < a.oldIndex && (l = 0 === a.newIndex ? {
                          id: 0
                        } : t.tableData[a.newIndex - 1]), r = {
                          id: n.id,
                          moduleName: n.module,
                          pre_id: l.id
                        }, e.next = 9, m(r);
                      case 9:
                        s = e.sent, i = s.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.getData());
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
    h = _,
    w = a("2877"),
    v = Object(w["a"])(h, n, l, !1, null, "de028fb4", null);
  e["default"] = v.exports;
}
</script>
