<template>
<div>
  <p>{{ $lang.export_list_hint }}</p>
  <el-button style="padding: 8px 14px" type="success" icon="el-icon-circle-plus" @click="dialogFormVisible = true">{{ $lang.add_export_items }}</el-button>
  <el-table ref="dataTable" class="mt-10" style="width: 100%" :data="billTableData" border="" @selection-change="handleSelectionChange" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!billTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(billTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="105" align="center"></el-table-column>
    <el-table-column prop="subtotal" width="300" :label="$lang.export_list_name"></el-table-column>
    <el-table-column prop="subtotal" :label="$lang.export_option"></el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="300" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="function (n) {   editBillHandleClick(e.row.id, e.row.uid); }">{{ $lang.export }}</el-button>
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="function (n) {   editBillHandleClick(e.row.id, e.row.uid); }">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="logpage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="logsize" :total="count" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog title="新增导出项" :visible="dialogFormVisible" @update:visible="dialogFormVisible = $event">
    <el-form :model="form">
      <el-form-item :required="true" label="导出列表名称">
        <el-select style="width: 70%" placeholder="请选择活动区域" size="small">
          <el-option label="区域一" value="shanghai"></el-option>
          <el-option label="区域二" value="beijing"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :required="true" label="导出选项名称">
        <el-select style="width: 70%" placeholder="请选择活动区域" size="small">
          <el-option label="区域一" value="shanghai"></el-option>
          <el-option label="区域二" value="beijing"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button type="primary" @click="dialogFormVisible = false">确 定</el-button>
      <el-button @click="dialogFormVisible = false">取 消</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 2992 in js/DCloudProduct~31ecd969.529282b1.js:1:799
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    c = {
      components: {},
      data: function () {
        return {
          dialogFormVisible: !1,
          billTableData: [{}],
          logpage: 1,
          logsize: 10,
          count: 0
        };
      },
      computed: {},
      watch: {},
      methods: {
        handleCurrentChange: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  e.search.page = t, e.getData();
                case 2:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        handleSizeChange: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  e.search.limit = t, e.getData();
                case 2:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      created: function () {},
      mounted: function () {},
      beforeCreate: function () {},
      beforeMount: function () {},
      beforeUpdate: function () {},
      updated: function () {},
      beforeDestroy: function () {},
      destroyed: function () {},
      activated: function () {}
    },
    i = c,
    u = n("2877"),
    s = Object(u["a"])(i, r, a, !1, null, "336957a5", null);
  e["default"] = s.exports;
}
</script>
