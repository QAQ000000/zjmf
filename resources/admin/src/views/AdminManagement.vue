<template>
<div class="admin">
  <h5>{{ $lang.admin_management_tips_text }}</h5>
  <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="toAdd">{{ $lang.add_employee }}</el-button>
  <el-table class="mt-10" style="width: 100%" border="" :data="tableData.filter(function (t) {   return !search || t.user_login.toLowerCase().includes(search.toLowerCase()); })">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column label="ID" prop="id" width="70" align="center"></el-table-column>
    <el-table-column :label="$lang.real_name_des" prop="user_nickname"></el-table-column>
    <el-table-column :label="$lang.email_address_text" prop="user_email"></el-table-column>
    <el-table-column label="手机号" prop="mobile" width="110">
      <template slot-scope="{row}">{{ row.mobile || '—' }}</template>
    </el-table-column>
    <el-table-column label="通知渠道" width="160">
      <template slot-scope="{row}">
        <el-tag v-for="channel in readyChannels(row)" :key="channel" size="mini">{{ channel }}</el-tag>
        <span v-if="!readyChannels(row).length">—</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.user_name" prop="user_login"></el-table-column>
    <el-table-column :label="$lang.management_role" prop="role"></el-table-column>
    <el-table-column :label="$lang.fpddbm" prop="dept"></el-table-column>
    <el-table-column :label="$lang.is_sales" prop="is_sale" width="100" align="center">
      <template slot-scope="t">
        <i v-if="1 == t.row.is_sale" class="el-icon-circle-check yes-icon"></i>
        <i v-if="0 == t.row.is_sale" class="el-icon-circle-close no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.sales_is_open" prop="sale_is_use" width="120" align="center">
      <template slot-scope="t">
        <i v-if="1 == t.row.sale_is_use" class="el-icon-circle-check yes-icon"></i>
        <i v-if="0 == t.row.sale_is_use" class="el-icon-circle-close no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="125" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editAdmin(t.$index, t.row)">{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="1 === t.row.id" @click="deleteAdmin(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module b98d in js/AdminManagement~f71cff67.b55158ee.js:1:94
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (n("a9e3"), n("96cf"), n("1da1")),
    s = n("c9da"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.employee_management
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          search: "",
          row: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1
        };
      },
      methods: {
        readyChannels(row) {
          const channels = row.notification_channels || {};
          return Object.entries({email: "邮件", sms: "短信", webhook: "Webhook"})
            .filter(([key]) => channels[key]).map(([, label]) => label);
        },
        editAdmin: function (e, t) {
          var n = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  n.$router.push({
                    name: "adminEdit",
                    query: {
                      id: t.id
                    }
                  });
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toAdd: function () {
          this.$router.push({
            name: "adminEdit"
          });
        },
        change: function () {
          this.$forceUpdate();
        },
        getAdminData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["e"])(e.limit, e.currentPage);
                case 3:
                  if (n = t.sent, a = n.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 8:
                  e.tableData = a.list, e.total = a.count, e.tableLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        deleteAdmin: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var a, r, i;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  if (1 !== e.id) {
                    n.next = 4;
                    break;
                  }
                  t.$message.error(t.$lang.id_one_no_del), n.next = 14;
                  break;
                case 4:
                  return n.next = 6, t.$confirm(t.$lang.is_del_user_tips_text, t.$lang.delete_tips_text, {
                    confirmButtonText: t.$lang.sure_del_text,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).catch(function (e) {
                    return e;
                  });
                case 6:
                  if (a = n.sent, "confirm" === a) {
                    n.next = 9;
                    break;
                  }
                  return n.abrupt("return", t.$message.info(t.$lang.cancel_del_text));
                case 9:
                  return n.next = 11, Object(s["c"])(e.id);
                case 11:
                  r = n.sent, i = r.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.getAdminData());
                case 14:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return t.limit = e, n.next = 3, Object(s["e"])(t.limit, t.currentPage);
                case 3:
                  if (a = n.sent, r = a.data, 200 === r.status) {
                    n.next = 8;
                    break;
                  }
                  return t.$message.error(r.msg), n.abrupt("return");
                case 8:
                  t.total = r.count, t.tableData = r.list;
                case 10:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return t.currentPage = e, n.next = 3, Object(s["e"])(t.limit, t.currentPage);
                case 3:
                  if (a = n.sent, r = a.data, 200 === r.status) {
                    n.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), n.abrupt("return");
                case 8:
                  t.tableData = r.list;
                case 9:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      mounted: function () {
        this.getAdminData();
      }
    },
    c = l,
    o = n("2877"),
    u = Object(o["a"])(c, a, r, !1, null, "5a099565", null);
  t["default"] = u.exports;
}
</script>
