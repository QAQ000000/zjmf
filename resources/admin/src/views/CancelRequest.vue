<template>
<div class="cancel">
  <h2>{{ $lang.cancel_request }}</h2>
  <el-divider></el-divider>
  <el-form ref="elForm" :model="formData" :rules="rules" label-width="150px">
    <el-row :gutter="15">
      <el-form-item label-width="0" prop="tabs">
        <el-radio-group v-model="formData.tabs">
          <el-radio-button v-for="(t, n) in tabsOptions" :key="n" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio-button>
        </el-radio-group>
      </el-form-item>
    </el-row>
  </el-form>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column prop="relid" :label="$lang.hostid"></el-table-column>
    <el-table-column prop="type" :label="$lang.type">
      <template slot-scope="t">
        <span v-if='"Immediate" === t.row.type'>{{ $lang.immediately_cancel }}</span>
        <span v-if='"Endofbilling" === t.row.type'>{{ $lang.wait_bill_end }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="reason" :label="$lang.cancel_reason"></el-table-column>
    <el-table-column prop="username" :label="$lang.user_name"></el-table-column>
    <el-table-column prop="hostid" :label="$lang.hostid"></el-table-column>
    <el-table-column prop="uid" :label="$lang.user_id"></el-table-column>
    <el-table-column prop="domainstatus" :label="$lang.host_state"></el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.due_time"></el-table-column>
    <el-table-column prop="productname" :label="$lang.product_name"></el-table-column>
    <el-table-column prop="groupname" :label="$lang.group_name"></el-table-column>
    <el-table-column prop="type_desc" :label="$lang.display_type_description"></el-table-column>
    <el-table-column prop="product_desc" :label="$lang.display_product_description"></el-table-column>
    <el-table-column :label="$lang.operate">
      <template slot-scope="t">
        <el-button size="small" type="danger" icon="el-icon-delete" @click="deleteRequest(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module 4b27 in js/CancelRequest~f71cff67.296c77ab.js:1:94
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = a("c2b8"),
    c = {
      metaInfo: {
        title: window.zjmf_cw_lang.cancel_request
      },
      data: function () {
        return {
          tableData: [],
          cancelReasonOptions: [],
          formData: {
            tabs: 0
          },
          rules: {
            tabs: []
          },
          tabsOptions: [{
            label: this.$lang.cancel_request_pending,
            value: 0
          }, {
            label: this.$lang.audited_cancellation_request,
            value: 1
          }]
        };
      },
      methods: {
        async cancelReason() {
          try {
            const { data } = await s.a();
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.cancelReasonOptions = data.data || [];
          } catch (error) {
            if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          }
        },
        async getData() {
          const { data } = await Object(s["e"])();
          this.tableData = data.data;
        },
        async getCancelData() {
          const { data } = await Object(s["d"])();
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData = data.data;
        },
        async deleteRequest(row) {
          this.$confirm(this.$lang.delete_continue, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            Object(s["b"])(row.id).then(response => {
              if (200 !== response.data.status) {
                this.$message.error(response.msg);
                return;
              }
              this.$message.success(response.msg);
              this.getData();
            });
          }).catch(function () {});
        }
      },
      computed: {
        tabsVal: function () {
          return this.formData.tabs;
        }
      },
      watch: {
        tabsVal: function (e, t) {
          0 === e ? this.getData() : 1 === e && this.getCancelData();
        }
      },
      created: function () {
        this.getData(), this.cancelReason();
      }
    },
    u = c,
    o = a("2877"),
    i = Object(o["a"])(u, n, r, !1, null, null, null);
  t["default"] = i.exports;
}
</script>
