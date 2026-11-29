<template>
<div>
  <el-input class="mr-10" :style='{   width: "150px" }' size="small" placeholder="输入关键字" clearable="" @keyup.enter.native="getData" v-model="search.search"></el-input>
  <el-button size="small" type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData">搜索</el-button>
  <el-table class="mt-20 mb-10" :data="tableData" @sort-change="changeSort">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
      <span v-if="!(tableData.length || tableLoading)">暂无数据</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="custom" width="80" align="center">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.id   } }'>
          <el-link type="primary">{{ r.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.customer_name2" align="center">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.uid   } }'>
          <el-link :style="{   color: r.group_colour }" type="primary">{{ r.username }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="authorize_type" :label="$lang.type" align="center" width="100" :formatter="function (t) {   return 0 === t.authorize_type ? $lang.specialty_version : $lang.phb; }"></el-table-column>
    <el-table-column prop="version" :label="$lang.versions" align="center" width="100" sortable="custom"></el-table-column>
    <el-table-column prop="diver_sum" :label="$lang.authorized_quantity_used" width="160" align="center" sortable="custom" :formatter='function (e) {   return e.diver_sum + "(" + e.diver_count + ")"; }'></el-table-column>
    <el-table-column prop="ip" label="IP" align="center" width="120" sortable="custom"></el-table-column>
    <el-table-column prop="next_date" :label="$lang.expire_date" align="center" width="120" sortable="custom"></el-table-column>
    <el-table-column prop="license" :label="$lang.auth_code" align="center"></el-table-column>
    <el-table-column prop="status" :label="$lang.state" align="center" width="90" sortable="custom">
      <template slot-scope="{ row: r }">
        <el-tag v-if='"暂停" === r.status' size="small" type="danger">{{ r.status }}</el-tag>
        <el-tag v-else-if='"正常" === r.status' size="small" type="success">{{ r.status }}</el-tag>
        <el-tag v-else size="small" type="info">{{ r.status }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column v-if='"list" === pageType' :label="$lang.operate" align="center" width="180">
      <template slot-scope="{ row: r }">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="groupEdit(r)">
          <router-link :to='{   name: "DcimAuthorizationUpdate",   query: {     id: r.id   } }'>{{ $lang.edit }}</router-link>
        </el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteRow(r)">{{ $lang.delete }}</el-button>
        <el-button class="span-warning" size="small" type="text" icon="el-icon-warning" @click="resetRow(r)">{{ $lang.reset }}</el-button>
      </template>
    </el-table-column>
    <el-table-column v-else-if='"disable" === pageType' :label="$lang.operate" align="center" width="100">
      <template slot-scope="{ row: r }">
        <el-button class="span-warning" size="small" type="text" icon="el-icon-warning" @click="recoverRow(r)">{{ $lang.recovery }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.listpages" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "listpages", $event)' @update:page-size='$set(search, "listpages", $event)'></el-pagination>
  <el-dialog :title="dialog.title" width="600px" :visible="dialog.show" @update:visible='$set(dialog, "show", $event)'>
    <el-form ref="elForm" :model="formData" :rules="formRules" size="medium" label-width="140px">
      <el-form-item :label="$lang.auth_code" prop="license">
        <el-input :style='{   width: "85%" }' :placeholder="$lang.enter_auth_code" clearable="" v-model="formData.license"></el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="dialog.show = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 59d9 in js/dcim~31ecd969.0244794b.js:1:10466
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("b0c0"), a("96cf"), a("1da1")),
    s = a("abe8"),
    i = a("2370"),
    o = {
      data: function () {
        return {
          pageType: "list",
          listFunction: s["f"],
          btnLoading: !1,
          formData: {
            license: null
          },
          formRules: {
            license: {
              required: !0,
              message: this.$lang.enter_auth_code,
              trigger: "blur"
            }
          }
        };
      },
      mixins: [i["a"]],
      watch: {
        $route: {
          handler: function (e) {
            "DcimAuthorization" === e.name ? (this.listFunction = s["f"], this.pageType = "list") : "DcimAuthorizationDisable" === e.name && (this.listFunction = s["d"], this.pageType = "disable");
          },
          immediate: !0
        }
      },
      methods: {
        deleteRow: function (e) {
          var t = this,
            a = {
              id: e.id,
              license: e.license
            };
          this.$confirm(this.$lang.del_auth_want_tips, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(l["a"])(regeneratorRuntime.mark(function e() {
            var r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["b"])(a);
                case 2:
                  r = e.sent, n = r.data, 200 === n.status ? (t.getData(), t.$message.success(n.msg)) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          })));
        },
        recoverRow: function (e) {
          var t = this,
            a = {
              id: e.id,
              license: e.license
            };
          this.$confirm(this.$lang.del_auth_want_tips1, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(l["a"])(regeneratorRuntime.mark(function e() {
            var r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["j"])(a);
                case 2:
                  r = e.sent, n = r.data, 200 === n.status ? (t.getData(), t.$message.success(n.msg)) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          })));
        },
        resetRow: function (e) {
          this.$refs.elForm && this.$refs.elForm.resetFields(), Object.assign(this.formData, e), this.dialog.show = !0, this.dialog.title = this.$lang.reset_authorization;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 8;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(s["l"])(e.formData);
                  case 4:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 === n.status ? (e.getData(), e.dialog.show = !1, e.$message.success(n.msg)) : e.$message.error(n.msg);
                  case 8:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      }
    },
    c = o,
    u = a("2877"),
    d = Object(u["a"])(c, r, n, !1, null, "0f7f3f65", null);
  t["default"] = d.exports;
}
</script>
