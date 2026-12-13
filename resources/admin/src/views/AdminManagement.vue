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
    i = n("a9e3"),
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
        async editAdmin(e, t) {
          this.$router.push({name: "adminEdit", query: {id: t.id}});
        },
        toAdd() {
          this.$router.push({name: "adminEdit"});
        },
        change() {
          this.$forceUpdate();
        },
        async getAdminData() {
          this.tableLoading = true;
          const response = await Object(s["e"])(this.limit, this.currentPage);
          const data = response.data;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData = data.list;
          this.total = data.count;
          this.tableLoading = false;
        },
        async deleteAdmin(e) {
          if (1 === e.id) {
            this.$message.error(this.$lang.id_one_no_del);
            return;
          }
          const result = await this.$confirm(this.$lang.is_del_user_tips_text, this.$lang.delete_tips_text, {
            confirmButtonText: this.$lang.sure_del_text,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).catch(error => error);
          if ("confirm" !== result) {
            return this.$message.info(this.$lang.cancel_del_text);
          }
          const response = await Object(s["c"])(e.id);
          const data = response.data;
          200 !== data.status ? this.$message.error(data.msg) : (this.$message.success(data.msg), this.getAdminData());
        },
        async handleSizeChange(e) {
          this.limit = e;
          const response = await Object(s["e"])(this.limit, this.currentPage);
          const data = response.data;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.total = data.count;
          this.tableData = data.list;
        },
        async handleCurrentChange(e) {
          this.currentPage = e;
          const response = await Object(s["e"])(this.limit, this.currentPage);
          const data = response.data;
          if (200 !== data.status) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.tableData = data.list;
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
