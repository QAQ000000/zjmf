<template>
<div>
  <h5 class="mt-0">{{ $lang.here_can_customize_status }}</h5>
  <el-row class="mt-10">
    <el-col :md="24">
      <el-button size="small" type="success" @click="addHandleClick"><i class="el-icon-plus"></i>&#32;{{ $lang.add }}&#32;</el-button>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="workOrderStatusTableData" :default-sort='{   prop: "order" }' border="">
    <div slot="empty">
      <span v-if="!workOrderStatusTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(workOrderStatusTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable=""></el-table-column>
    <el-table-column :label="$lang.title">
      <template slot-scope="e">
        <span :style="{   color: e.row.color }">{{ e.row.title }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="order" :label="$lang.sort" sortable="">
      <template slot-scope="{ row: row }">
        <template v-if="row.isEdit">
          <el-input-number style="width: 50px" size="mini" :controls="false" :precision="0" v-model="row.order"></el-input-number>
          <i class="el-icon-check cursor-pointer ml-10" @click="saveRowEdit(row)"></i>
        </template>
        <template v-else>
          <span>{{ row.order }}</span>
          <i class="el-icon-edit-outline ml-10 cursor-pointer" @click="row.isEdit = true"></i>
        </template>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operate" width="150">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editHandleClick(e.row.id)">{{ $lang.edit }}</el-button>
        <el-button v-if="![1, 2, 3, 4, 5].includes(e.row.id)" class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(e.row.id)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title='"" === statusId ? $lang.add_process_sheet_state : $lang.modify_workorder_status' :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event" @closed="dialogClosed">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
      <el-form-item :label="$lang.state_title" prop="title">
        <el-input :style='{   width: "80%" }' size="small" :placeholder="$lang.enter_file_title" clearable="" :disabled='"" !== statusId' v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.state_the_color" prop="color">
        <el-color-picker v-model="formData.color"></el-color-picker>
      </el-form-item>
      <el-form-item :label="$lang.product_sort" prop="order">
        <el-input-number :style='{   width: "30%" }' size="small" :controls="false" :min="1" :max="1e4" label="" v-model="formData.order"></el-input-number>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 5a4e in js/WorkOrderStatus~f71cff67.3b03ebaa.js:1:729
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    o = a("5394"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.work_order_status
      },
      data: function () {
        return {
          statusId: "",
          tableLoading: !1,
          workOrderStatusTableData: [],
          dialogFormVisible: !1,
          formData: {
            title: "",
            color: "#000000",
            show_active: !1,
            show_await: !1,
            auto_close: !1,
            order: 0
          },
          rules: {
            title: [{
              required: !0,
              message: this.$lang.enter_file_title,
              trigger: "blur"
            }],
            show_active: [],
            show_await: [],
            auto_close: [],
            order: []
          },
          btnLoading: !1
        };
      },
      methods: {
        async saveRowEdit(t) {
          const response = await Object(o["c"])(t);
          const {data} = response;
          if (200 !== data.status) return this.$message.error(data.msg);
          this.$message.success(data.msg);
          t.isEdit = !1;
          this.getData();
        },
        addHandleClick: function () {
          this.dialogFormVisible = !0, this.statusId = "";
        },
        async getData() {
          this.tableLoading = !0;
          const response = await Object(o["e"])();
          const {data} = response;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            this.tableLoading = !1;
            return;
          }
          this.tableLoading = !1;
          for (let index = 0; index < data.data.length; index++) data.data[index].isEdit = !1;
          this.workOrderStatusTableData = data.data;
        },
        async getFormInfoById() {
          const response = await Object(o["d"])(this.statusId);
          const {data} = response;
          200 === data.status ? (data.data.show_active = Boolean(data.data.show_active), data.data.show_await = Boolean(data.data.show_await), data.data.auto_close = Boolean(data.data.auto_close), this.formData = data.data) : this.$message({
            message: data.msg,
            type: "error"
          });
        },
        editHandleClick: function (t) {
          this.statusId = t, this.getFormInfoById(), this.dialogFormVisible = !0;
        },
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return;
            let response;
            this.btnLoading = !0;
            response = "" === this.statusId ? await Object(o["a"])(this.formData) : await Object(o["c"])(this.formData);
            const {data} = response;
            200 === data.status ? (this.$message({message: data.msg, type: "success"}), this.getData(), this.dialogFormVisible = !1) : this.$message({message: data.msg, type: "error"});
            this.btnLoading = !1;
          });
        },
        deleteHandleClick: function (t) {
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const response = await Object(o["b"])({id: t});
            const {data} = response;
            200 !== data.status ? this.$message.error(data.msg) : (this.$message.success(data.msg), this.getData());
          }).catch(function () {});
        },
        dialogClosed: function () {
          this.$refs.elForm.resetFields();
        }
      },
      created: function () {
        this.getData();
      }
    },
    l = i,
    c = (a("b12a"), a("2877")),
    u = Object(c["a"])(l, r, s, !1, null, "58a4da42", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-58a4da42">
.yes-icon {
  color: #fff;
  font-size: 1rem;
  background-color: #55b335;
  border-radius: 50%;
}
.no-icon {
  color: #fff;
  font-size: 1rem;
  background-color: #9c9c9c;
  border-radius: 50%;
}
</style>
