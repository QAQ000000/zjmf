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
    n = (a("96cf"), a("1da1")),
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
        saveRowEdit: function (t) {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["c"])(t);
                case 2:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 7;
                    break;
                  }
                  return e.$message.error(s.msg), a.abrupt("return");
                case 7:
                  e.$message.success(s.msg), t.isEdit = !1, e.getData();
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        addHandleClick: function () {
          this.dialogFormVisible = !0, this.statusId = "";
        },
        getData: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(o["e"])();
                case 3:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(r.msg), t.tableLoading = !1, e.abrupt("return");
                case 9:
                  for (t.tableLoading = !1, s = 0; s < r.data.length; s++) n = r.data[s], n.isEdit = !1;
                  t.workOrderStatusTableData = r.data;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getFormInfoById: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["d"])(t.statusId);
                case 2:
                  a = e.sent, r = a.data, 200 === r.status ? (r.data.show_active = Boolean(r.data.show_active), r.data.show_await = Boolean(r.data.show_await), r.data.auto_close = Boolean(r.data.auto_close), t.formData = r.data) : t.$message({
                    message: r.msg,
                    type: "error"
                  });
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        editHandleClick: function (t) {
          this.statusId = t, this.getFormInfoById(), this.dialogFormVisible = !0;
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(n["a"])(regeneratorRuntime.mark(function e(a) {
              var r, s, n, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 3;
                      break;
                    }
                    e.next = 20;
                    break;
                  case 3:
                    if ("" !== t.statusId) {
                      e.next = 13;
                      break;
                    }
                    return t.btnLoading = !0, e.next = 7, Object(o["a"])(t.formData);
                  case 7:
                    r = e.sent, s = r.data, 200 === s.status ? (t.$message({
                      message: s.msg,
                      type: "success"
                    }), t.getData(), t.dialogFormVisible = !1) : t.$message({
                      message: s.msg,
                      type: "error"
                    }), t.btnLoading = !1, e.next = 20;
                    break;
                  case 13:
                    return t.btnLoading = !0, e.next = 16, Object(o["c"])(t.formData);
                  case 16:
                    n = e.sent, i = n.data, 200 === i.status ? (t.$message({
                      message: i.msg,
                      type: "success"
                    }), t.getData(), t.dialogFormVisible = !1) : t.$message({
                      message: i.msg,
                      type: "error"
                    }), t.btnLoading = !1;
                  case 20:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["b"])({
                    id: t
                  });
                case 2:
                  r = a.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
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
