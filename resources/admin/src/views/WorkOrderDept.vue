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
        async getData() {
          this.tableLoading = !0;
          const response = await Object(i["l"])();
          const {data} = response;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            this.tableLoading = !1;
            return;
          }
          this.workOrderDeptTableData = data.data;
          this.tableLoading = !1;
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
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const response = await Object(i["d"])({id: t});
            const {data} = response;
            200 === data.status ? (this.$message.success(data.msg), this.getData()) : this.$message.error(data.msg);
          }).catch(function () {});
        },
        async moveUpHandleClick(t) {
          const response = await Object(i["n"])({id: t});
          const {data} = response;
          200 === data.status ? (this.$message.success(data.msg), this.getData()) : this.$message.error(data.msg);
        },
        async moveDownHandleClick(t) {
          const response = await Object(i["m"])({id: t});
          const {data} = response;
          200 === data.status ? (this.$message.success(data.msg), this.getData()) : this.$message.error(data.msg);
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
