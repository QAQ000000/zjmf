<template>
<div>
  <h5 class="mt-0">{{ $lang.this_is_support_work_order }}</h5>
  <el-row class="mt-10">
    <el-col :md="24">
      <el-button size="small" type="success" @click="newDeptHandleClick"><i class="el-icon-plus"></i>&#32;{{ $lang.add_a_new_department }}&#32;</el-button>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="workOrderDeptTableData" :default-sort='{   prop: "id",   order: "descending" }' border="">
    <div slot="empty">
      <span v-if="!workOrderDeptTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(workOrderDeptTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="name" :label="$lang.department_name"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column :label="$lang.whether_to_hide" width="120" align="center">
      <template slot-scope="{ row: row }">
        <el-switch :active-value="1" :inactive-value="0" disabled="" v-model="row.hidden"></el-switch>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.auto_reply" width="120" align="center">
      <template slot-scope="{ row: row }">
        <el-switch :active-value="1" :inactive-value="0" disabled="" v-model="row.auto_reply"></el-switch>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editHandleClick(e.row.id)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(e.row.id)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module e653 in js/WorkOrderDept~f71cff67.a5151496.js:1:1792
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    c = (n("96cf"), n("1da1")),
    i = n("22fc"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.work_order_department
      },
      data: function () {
        return {
          tableLoading: !1,
          workOrderDeptTableData: []
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(c["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(i["l"])();
                case 3:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(a.msg), t.tableLoading = !1, e.abrupt("return");
                case 9:
                  t.workOrderDeptTableData = a.data, t.tableLoading = !1;
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        newDeptHandleClick: function () {
          this.$router.push({
            path: "/new-work-order-dept"
          });
        },
        editHandleClick: function (t) {
          this.$router.push({
            path: "/new-work-order-dept",
            query: {
              id: t
            }
          });
        },
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(c["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["d"])({
                    id: t
                  });
                case 2:
                  a = n.sent, r = a.data, 200 === r.status ? (e.$message.success(r.msg), e.getData()) : e.$message.error(r.msg);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))).catch(function () {});
        },
        moveUpHandleClick: function (t) {
          var e = this;
          return Object(c["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["n"])({
                    id: t
                  });
                case 2:
                  a = n.sent, r = a.data, 200 === r.status ? (e.$message.success(r.msg), e.getData()) : e.$message.error(r.msg);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        moveDownHandleClick: function (t) {
          var e = this;
          return Object(c["a"])(regeneratorRuntime.mark(function n() {
            var a, r;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["m"])({
                    id: t
                  });
                case 2:
                  a = n.sent, r = a.data, 200 === r.status ? (e.$message.success(r.msg), e.getData()) : e.$message.error(r.msg);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      mounted: function () {
        this.getData();
      }
    },
    o = s,
    u = n("2877"),
    l = Object(u["a"])(o, a, r, !1, null, "57502afd", null);
  e["default"] = l.exports;
}
</script>
