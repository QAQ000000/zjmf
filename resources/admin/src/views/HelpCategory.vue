<template>
<div class="category-management">
  <el-button size="small" type="success" icon="el-icon-plus" @click="toAdd">{{ $lang.add_classify }}</el-button>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="70" align="center"></el-table-column>
    <el-table-column prop="title" :label="$lang.classify_name"></el-table-column>
    <el-table-column prop="hidden" :label="$lang.conceal" width="80" align="center">
      <template slot-scope="{ row: t }">
        <i v-if="1 === t.hidden" class="el-icon-circle-check yes-icon "></i>
        <i v-else class="el-icon-circle-close no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operate" width="120" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" :disabled="1 === t.row.id || 2 === t.row.id" @click="editCategory(t.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="1 === t.row.id || 2 === t.row.id" @click="delCategory(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="isAdd ? $lang.add_help_classify : $lang.edit_help_classify" width="600px" @open="onOpen" @close='onClose("elForm")'>
    <el-row :gutter="15">
      <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
        <el-col v-if="isEdit" :span="24">
          <el-form-item label="ID" prop="id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_ID" clearable="" readonly="" v-model="formData.id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="24">
          <el-form-item :label="$lang.classify_name" prop="title">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_classify_name" clearable="" v-model="formData.title"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="24">
          <el-form-item :label="$lang.access_to_the_alias" prop="bm">
            <el-col :span="1">
              <el-popover placement="top-start" title="" width="200" trigger="hover">
                <el-row>
                  <el-col :span="24">{{ $lang.help_classify_hint }}</el-col>
                </el-row>
                <i class="el-icon-question blue_qus" slot="reference"></i>
              </el-popover>
            </el-col>
            <el-col :span="22">
              <span>&#32;{{ originUrl }}</span>
              <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.please_enter_an_access_alias" clearable="" @blur="bmVerify" v-model="formData.alias"></el-input>
              <span class="ml-10">
                <i v-if="bmVerifyLoding" class="el-icon-loading"></i>
                <el-tooltip v-if="formData.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 1 === isUsed" effect="light" :content="$lang.the_alias_available" placement="right">
                  <i class="el-icon-circle-check yes-icon"></i>
                </el-tooltip>
                <el-tooltip v-if="formData.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 0 === isUsed" effect="light" :content="$lang.alias_not_available" placement="right">
                  <i class="el-icon-circle-close no-icon"></i>
                </el-tooltip>
              </span>
            </el-col>
          </el-form-item>
        </el-col>
        <el-col :span="24">
          <el-form-item :label="$lang.whether_to_hide" prop="hidden">
            <el-switch active-value="1" inactive-value="0" v-model="formData.hidden"></el-switch>
          </el-form-item>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 3b00 in js/HelpCategory~31ecd969.8d29a18a.js:1:192
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("4de4"), a("a9e3"), a("ac1f"), a("841c");
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = a("94ca2"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.help_classification
      },
      data: function () {
        return {
          isUsed: null,
          originUrl: "",
          alias: "",
          bmVerifyLoding: !1,
          tableLoading: !1,
          tableData: [],
          dialogVisible: !1,
          isAdd: !1,
          isEdit: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            parent_id: 2
          },
          total: 0,
          formData: {
            id: void 0,
            title: "",
            parent_id: 2,
            status: "",
            hidden: "0",
            sort: 0,
            alias: ""
          },
          rules: {
            title: [{
              required: !0,
              message: this.$lang.enter_classify_name,
              trigger: "blur"
            }, {
              pattern: /^.{1,10}$/,
              message: "分类名称10字以内",
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      methods: {
        bmVerify: async function () {
          if (!this.formData.alias) return;

          this.bmVerifyLoding = !0;
          const params = { alias: this.formData.alias };
          if (this.isEdit) params.id = this.formData.id;
          const { data } = await Object(s["c"])(params);
          if (data.status === 200) {
            this.isUsed = data.data;
          } else {
            this.$message.error(data.msg);
          }
          this.bmVerifyLoding = !1;
        },
        getData: async function () {
          this.tableLoading = !0;
          const { data } = await Object(s["h"])(this.search);
          if (data.status === 200) {
            this.tableData = data.data.list.filter(category => category.parent_id === 2);
            this.total = data.data.meta.total;
          } else {
            this.$message.error(data.msg);
          }
          this.tableLoading = !1;
        },
        handleSizeChange: async function () {
          this.search.page = 1;
          this.getData();
        },
        handleCurrentChange: async function () {
          this.getData();
        },
        toAdd: async function () {
          this.originUrl = window.location.origin + "/knowledgebase/";
          this.dialogVisible = !0;
          this.isAdd = !0;
          this.isEdit = !1;
          this.formData.title = "";
          this.formData.id = void 0;
        },
        onOpen: function () {},
        onClose: function (e) {
          this.dialogVisible = !1, this.formData.alias = "", this.isUsed = null, this.$refs[e].clearValidate(), this.bmVerifyLoding = !1;
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVisible = !1;
        },
        handelConfirm: function () {
          const mode = this.isAdd ? "isAdd" : this.isEdit ? "isEdit" : null;
          if (!mode) return;

          this.$refs.elForm.validate(async valid => {
            if (!valid) return;

            this.btnLoading = !0;
            const { data } = await Object(s["a"])(this.formData);
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getData();
              this[mode] = !1;
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = !1;
            this.close();
          });
        },
        editCategory: async function (category) {
          this.originUrl = window.location.origin + "/knowledgebase/";
          this.formData.alias = category.alias;
          this.isEdit = !0;
          this.isAdd = !1;
          this.formData.id = category.id;
          this.formData.parent_id = category.parent_id;
          this.formData.hidden = category.hidden ? "1" : "0";
          this.formData.title = category.title;
          this.dialogVisible = !0;
        },
        delCategory: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_classify_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(s["d"])(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.getData());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = l,
    c = a("2877"),
    u = Object(c["a"])(o, n, r, !1, null, null, null);
  t["default"] = u.exports;
}
</script>
