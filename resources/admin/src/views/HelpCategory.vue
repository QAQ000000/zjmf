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
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("4de4"), a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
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
        bmVerify: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.formData.alias) {
                    t.next = 10;
                    break;
                  }
                  return e.bmVerifyLoding = !0, a = {}, a = e.isEdit ? {
                    alias: e.formData.alias,
                    id: e.formData.id
                  } : {
                    alias: e.formData.alias
                  }, t.next = 6, Object(s["c"])(a);
                case 6:
                  n = t.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.isUsed = r.data, e.bmVerifyLoding = !1), e.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["h"])(e.search);
                case 3:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.tableData = n.data.list.filter(function (e) {
                    return 2 === e.parent_id;
                  }), e.total = n.data.meta.total), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.search.page = 1, t.getData();
                case 2:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.getData();
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toAdd: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.originUrl = window.location.origin + "/knowledgebase/", e.dialogVisible = !0, e.isAdd = !0, e.isEdit = !1, e.formData.title = "", e.formData.id = void 0;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onOpen: function () {},
        onClose: function (e) {
          this.dialogVisible = !1, this.formData.alias = "", this.isUsed = null, this.$refs[e].clearValidate(), this.bmVerifyLoding = !1;
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVisible = !1;
        },
        handelConfirm: function () {
          var e = this;
          this.isAdd ? this.$refs.elForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(s["a"])(e.formData);
                  case 5:
                    n = t.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData(), e.isAdd = !1), e.btnLoading = !1, e.close();
                  case 10:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isEdit && this.$refs.elForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(s["a"])(e.formData);
                  case 5:
                    n = t.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData(), e.isEdit = !1), e.btnLoading = !1, e.close();
                  case 10:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        editCategory: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.originUrl = window.location.origin + "/knowledgebase/", t.formData.alias = e.alias, t.isEdit = !0, t.isAdd = !1, t.formData.id = e.id, t.formData.parent_id = e.parent_id, t.formData.hidden = e.hidden ? "1" : "0", t.formData.title = e.title, t.dialogVisible = !0;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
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
