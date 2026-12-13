<template>
<div>
  <h5 class="mt-0">{{ $lang.permissions_managment_tips }}</h5>
  <el-button size="small" icon="el-icon-plus" type="success" @click="permissionsAdd">{{ $lang.add_a_group }}</el-button>
  <el-button size="small" type="primary" @click="dialogVisible = true">{{ $lang.copy_a_group }}</el-button>
  <el-table class="mt-10" style="width: 100%" border="" :data="tableData.filter(function (t) {   return !search || t.name.toLowerCase().includes(search.toLowerCase()); })">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column label="ID" prop="id" width="70" align="center"></el-table-column>
    <el-table-column :label="$lang.group_name2" prop="name"></el-table-column>
    <el-table-column :label="$lang.explain" prop="remark"></el-table-column>
    <el-table-column :label="$lang.state" width="80" align="center">
      <template slot-scope="t">
        <span>&#32;{{ 1 === t.row.status ? $lang.normal : $lang.forbidden }}&#32;</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.group_menbers" prop="user_login"></el-table-column>
    <el-table-column align="left" :label="$lang.operation" width="120">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" :disabled="1 === t.row.id" @click="handleEdit(t.$index, t.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="1 === t.row.id" @click="handleDelete(t.$index, t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title="$lang.copy_a_group" :visible="dialogVisible" width="35%" @update:visible="dialogVisible = $event" @closed="handleClose">
    <el-form ref="form" :model="formData" :rules="rules" label-width="120px">
      <el-form-item :label="$lang.old_group" prop="role_id">
        <el-select style="width: 100%" :placeholder="$lang.old_group_pla" v-model="formData.role_id">
          <el-option v-for="(e, t) in tableData" :key="t" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.new_group_name1" prop="role_name">
        <el-input type="text" :placeholder="$lang.new_group_name1_pla" v-model="formData.role_name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.new_group_desc" prop="role_remark">
        <el-input type="text" :placeholder="$lang.new_group_desc_pla" v-model="formData.role_remark"></el-input>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button @click="dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="subLoading" @click="submit">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 42e6 in js/PermissionsManagment~f71cff67.f7aac5d3.js:1:893
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,

    o = a("224c"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.group_permissions
      },
      data: function () {
        return {
          subLoading: !1,
          dialogVisible: !1,
          tableLoading: !1,
          tableData: [],
          search: "",
          dialogFormVisible: !1,
          seleceArray: [],
          addFromData: {
            type: []
          },
          rules: {
            role_id: [{
              required: !0,
              message: this.$lang.old_group_pla,
              trigger: "change"
            }],
            role_name: [{
              required: !0,
              message: this.$lang.new_group_name1_pla,
              trigger: "blur"
            }]
          },
          formData: {
            role_id: "",
            role_name: "",
            role_remark: ""
          }
        };
      },
      methods: {
        submit() {
          this.subLoading = true;
          Object(o["b"])(this.formData).then(response => {
            200 === response.data.status ? (this.dialogVisible = false, this.getList(), this.$message.success(response.data.msg)) : this.$message.error(response.data.msg);
            this.subLoading = false;
          }).catch(() => {
            this.subLoading = false;
            this.$message.error(res.data.msg);
          });
        },
        handleClose() {
          this.subLoading = false;
          this.$refs["form"].resetFields();
        },
        handleEdit(e, t) {
          this.$router.push({name: "permissionsEdit", query: {id: t.id}});
        },
        handleDelete(e, t) {
          const id = t.id;
          this.$confirm(this.$lang.whether_to_delete_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => this.deletePermiss(id)).catch(() => {});
        },
        permissionsAdd() {
          this.$router.push({name: "permissionsEdit"});
        },
        async getList() {
          this.tableLoading = true;
          const response = await Object(o["f"])();
          const data = response.data;
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.tableData = data.roles;
          this.tableLoading = false;
        },
        async deletePermiss(e) {
          const response = await Object(o["c"])(e);
          const data = response.data;
          204 === data.status && (this.getList(), this.$message({type: "success", message: this.$lang.successfully_delete}));
        }
      },
      created: function () {
        this.getList();
      }
    },
    i = s,
    c = a("2877"),
    u = Object(c["a"])(i, n, r, !1, null, null, null);
  t["default"] = u.exports;
}
</script>
