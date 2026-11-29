<template>
<div>
  <el-row>
    <el-col :span="24">
      <el-table :data="tableData">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="70" sortable="" align="center"></el-table-column>
        <el-table-column prop="title" :label="$lang.plug_name" sortable=""></el-table-column>
        <el-table-column prop="name" :label="$lang.identification" sortable=""></el-table-column>
        <el-table-column prop="description" :label="$lang.describe" sortable=""></el-table-column>
        <el-table-column prop="author" :label="$lang.author" sortable=""></el-table-column>
        <el-table-column prop="version" :label="$lang.versions" sortable=""></el-table-column>
        <el-table-column prop="status" :label="$lang.state" sortable="" width="80" align="center">
          <template slot-scope="e">
            <span>{{ _f("statusFilter")(e.row.status) }}</span>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="135" align="center">
          <template slot-scope="{ row: n }">
            <el-button v-if="3 === n.status" class="span-success" size="small" type="text" @click="plInstallHandleClick(n.name)">{{ $lang.install }}&#32;</el-button>
            <el-button v-if="3 !== n.status" class="span-warning" size="small" type="text" @click="plUnInstallHandleClick(n.id)">{{ $lang.uninstall }}&#32;</el-button>
            <el-button v-if="0 === n.status" class="span-primary" size="small" type="text" @click='plToggleHandleClick(n.id, "enable")'>{{ $lang.start_using }}</el-button>
            <el-button v-if="1 === n.status" class="span-danger" size="small" type="text" @click='plToggleHandleClick(n.id, "disable")'>{{ $lang.forbidden }}</el-button>
            <el-button v-if="3 !== n.status" class="span-info" size="small" type="text" @click="plSettingHandleClick(n.id)">{{ $lang.configuration }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="plInfo.title" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event">
    <el-form ref="configForm" label-width="150px">
      <el-form-item v-for="(item, n) in plInfo.config" :key="n" :label="item.title" prop="">
        <el-input v-if='"text" === item.type' :style='{   width: "100%" }' size="small" type="textarea" :rows="1" :placeholder="$lang.please_enter + item.title" clearable="" v-model="item.value"></el-input>
        <el-select v-if='"select" === item.type' :style='{   width: "100%" }' size="small" :placeholder="$lang.please_choose + item.title" clearable="" v-model="item.value">
          <el-option v-for="(t, e) in item.options" :key="e" :label="t" :value="e"></el-option>
        </el-select>
        <el-radio v-if='"radio" === item.type' v-model="item.value">{{ $lang.alternative_option }}</el-radio>
        <el-checkbox v-if='"checkbox" === item.type' v-model="item.value">{{ $lang.alternative_option }}</el-checkbox>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="saveHandleClick">{{ $lang.save_the_changes }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 62b6 in js/ModulePlugin~f71cff67.77a98e76.js:1:93
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    l = __adminStaticRenderFns0,
    s = (a("96cf"), a("1da1")),
    i = a("a27e");
  function r(t) {
    return Object(i["a"])({
      url: "pl_index/".concat(t, "/")
    });
  }
  function o(t) {
    return Object(i["a"])({
      url: "pl_install",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(i["a"])({
      url: "pl_toggle",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(i["a"])({
      url: "pl_setting/addons/".concat(t)
    });
  }
  function g(t) {
    return Object(i["a"])({
      url: "pl_setting_post",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(i["a"])({
      url: "pl_uninstall",
      method: "post",
      data: t
    });
  }
  var p = {
      metaInfo: {
        title: window.zjmf_cw_lang.module_plugin
      },
      data: function () {
        return {
          tableLoading: !1,
          moduleName: "addons",
          tableData: [],
          dialogVisible: !1,
          plInfo: {}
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
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, l;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, r(t.moduleName);
                case 3:
                  if (a = e.sent, n = a.data, 200 === n.status) for (l in t.tableData = [], n.data) t.tableData.push(n.data[l]);else t.$message.error(n.msg);
                  t.tableLoading = !1;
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
          }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, o({
                    name: t,
                    module: "addons"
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
          var e = this;
          this.$confirm(this.$lang.sure_uninstall_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, d({
                    id: t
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
        plToggleHandleClick: function (t, e) {
          var a = this,
            n = {};
          n.id = t, n[e] = e, this.$confirm(this.$lang.sure_enable_disable_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var e, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, c(n);
                case 2:
                  e = t.sent, l = e.data, 200 === l.status ? (a.getData(), a.$message.success(l.msg)) : a.$message.warning(l.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        plSettingHandleClick: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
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
        saveHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, l, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  for (n in a = {
                    id: t.plInfo.id,
                    module: "addons",
                    config: []
                  }, t.plInfo.config) a.config[n] = t.plInfo.config[n].value;
                  return e.next = 4, g(t.$qs.stringify(a));
                case 4:
                  l = e.sent, s = l.data, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.dialogVisible = !1);
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {}
    },
    m = p,
    f = a("2877"),
    b = Object(f["a"])(m, n, l, !1, null, "d82065bc", null);
  e["default"] = b.exports;
}
</script>
