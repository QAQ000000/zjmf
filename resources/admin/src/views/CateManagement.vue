<template>
<div class="cate-managment">
  <h2>分类管理</h2>
  <div style="margin-bottom: 10px">
    <el-button type="primary" size="small" :loading="createLoading" @click="createCate">创建分类</el-button>
  </div>
  <el-table style="width: 100%; margin-bottom: 20px" :data="tableData" row-key="id" border="" default-expand-all="" :tree-props='{   children: "son" }'>
    <el-table-column prop="name" label="分类名称">
      <template slot-scope="{ row: n }">
        <div style="padding: 5px 0px">
          <div class="active-color" @click="editCate(n)">{{ n.name }}</div>
          <div>
            <span>{{ n.keywords }}</span>
            <span class="ml-10">{{ n.type_name }}</span>
          </div>
        </div>
      </template>
    </el-table-column>
    <el-table-column label="操作" width="200">
      <template slot-scope="{ row: n }">
        <div>
          <el-button type="text" size="small" @click="addCate(n)">添加</el-button>
          <el-button type="text" size="small" @click="editCate(n)">编辑</el-button>
        </div>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title='editFlag ? "编辑分类" : "创建分类"' :visible="showCreateDialog" width="30%" :before-close="handleClose" @update:visible="showCreateDialog = $event">
    <el-form ref="form" :rules="rules" :model="formData" label-width="80px">
      <el-form-item label="分类名称" prop="name">
        <el-input size="small" placeholder="请输入分类名称" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item label="分类类型" prop="link_type">
        <el-select style="width: 100%" size="small" placeholder="请选择分类类型" v-model="formData.link_type">
          <el-option v-for="t in cateOptions" :key="t.id" :label="t.name" :value="t.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="关键字" prop="keyword">
        <el-input size="small" placeholder="请输入关键字，多个用 ',' 隔开" v-model="formData.keyword"></el-input>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button type="primary" :loading="submitLoading" @click="createCateSubmit">确 定</el-button>
      <el-button @click="handleClose">取 消</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 7dff in js/cateManagement~f71cff67.33b6880f.js:1:3897
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("b0c0"), a("26476")),
    i = {
      data: function () {
        return {
          editFlag: !1,
          createLoading: !1,
          submitLoading: !1,
          showCreateDialog: !1,
          parent_id: void 0,
          currenId: void 0,
          cateOptions: [],
          formData: {
            name: void 0,
            link_type: void 0,
            keyword: void 0
          },
          rules: {
            name: [{
              required: !0,
              message: "请输入分类名称",
              trigger: "blur"
            }],
            link_type: [{
              required: !0,
              message: "请选择分类类型",
              trigger: "blur"
            }]
          },
          tableData: []
        };
      },
      created: function () {},
      mounted: function () {
        this.getData();
      },
      methods: {
        editCate: function (t) {
          var e = this;
          this.currenId = t.id, this.editFlag = !0, Object(o["f"])({
            id: t.id
          }).then(function (t) {
            200 === t.data.status && (e.cateOptions = t.data.data.link_type, e.formData.name = t.data.data.data.name, e.formData.link_type = t.data.data.data.link_type, e.formData.keyword = t.data.data.data.keywords, e.showCreateDialog = !0);
          });
        },
        addCate: function (t) {
          var e = this;
          this.editFlag = !1, this.parent_id = t.id, Object(o["e"])().then(function (t) {
            200 === t.data.status && (e.cateOptions = t.data.data.link_type, e.showCreateDialog = !0);
          });
        },
        handleClose: function () {
          this.formData = {
            name: void 0,
            link_type: void 0,
            keyword: void 0
          }, this.showCreateDialog = !1;
        },
        getData: function () {
          var t = this;
          Object(o["g"])().then(function (e) {
            200 === e.data.status && (t.tableData = e.data.data);
          });
        },
        createCateSubmit: function () {
          var t = this;
          this.$refs["form"].validate(function (e) {
            if (e) if (t.editFlag) {
              var a = t.formData,
                n = a.name,
                r = a.link_type,
                i = a.keyword,
                s = {
                  id: t.currenId,
                  name: n,
                  link_type: r,
                  keyword: i
                };
              t.submitLoading = !0, Object(o["n"])(s).then(function (e) {
                200 === e.data.status && (t.handleClose(), t.$message.success(e.data.msg), t.getData()), t.submitLoading = !1;
              });
            } else {
              var u = t.formData,
                l = u.name,
                c = u.link_type,
                d = u.keyword,
                f = {
                  parent_id: t.parent_id,
                  name: l,
                  link_type: c,
                  keyword: d
                };
              t.submitLoading = !0, Object(o["m"])(f).then(function (e) {
                200 === e.data.status && (t.handleClose(), t.$message.success(e.data.msg), t.getData()), t.submitLoading = !1;
              });
            }
          });
        },
        createCate: function () {
          var t = this;
          this.editFlag = !1, this.parent_id = void 0, this.createLoading = !0, Object(o["e"])().then(function (e) {
            200 === e.data.status && (t.cateOptions = e.data.data.link_type, t.showCreateDialog = !0), t.createLoading = !1;
          });
        }
      },
      computed: {},
      watch: {}
    },
    s = i,
    u = (a("a7f9"), a("2877")),
    l = Object(u["a"])(s, n, r, !1, null, "1d2e0f8f", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-1d2e0f8f">
.active-color {
  color: #2f54ea;
  cursor: pointer;
}
::v-deep .el-table__indent,::v-deep .el-table__placeholder {
  display: none;
}
.ml-10 {
  margin-left: 10px;
}
::v-deep .el-table__expand-icon {
  float: right !important;
  margin-top: 8px !important;
}
::v-deep .el-table__row--level-1 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-1 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 20px !important;
}
::v-deep .el-table__row--level-2 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-2 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 40px !important;
}
::v-deep .el-table__row--level-3 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-3 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 60px !important;
}
::v-deep .el-table__row--level-4 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-4 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 80px !important;
}
::v-deep .el-table__row--level-5 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-5 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 100px !important;
}
::v-deep .el-table__row--level-6 {
  background: #f9f9fb;
}
::v-deep .el-table__row--level-6 td:first-of-type .cell {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
  padding-left: 120px !important;
}
</style>
