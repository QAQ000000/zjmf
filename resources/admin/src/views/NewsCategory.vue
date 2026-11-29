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
    <el-table-column prop="hidden" :label="$lang.conceal" width="70" align="center">
      <template slot-scope="{ row: e }">
        <i v-if="1 === e.hidden" class="el-icon-circle-check yes-icon "></i>
        <i v-else class="el-icon-circle-close no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operate" width="120">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" :disabled="1 === e.row.id || 2 === e.row.id" @click="editCategory(e.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="1 === e.row.id || 2 === e.row.id" @click="delCategory(e.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="isAdd ? $lang.add_news_confirm : $lang.edit_news_confirm" width="600px" @update:visible="dialogVisible = $event" @open="onOpen" @close='onClose("elForm")'>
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
          <el-form-item prop="bm">
            <span slot="label">
              <span class="span-box">
                <span>&#32;{{ $lang.access_to_the_alias }}&#32;</span>
              </span>
              <el-popover placement="top-start" title="" width="200" trigger="hover">
                <el-row>
                  <el-col :span="24">{{ $lang.help_classify_hint }}</el-col>
                </el-row>
                <i class="el-icon-question blue_qus" slot="reference"></i>
              </el-popover>
            </span>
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
// Baseline module 52a5 in js/NewsCategory~31ecd969.aefed11b.js:1:437
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    i = __adminStaticRenderFns0,
    r = (a("4de4"), a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    s = a("94ca2"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.news_classification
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
            parent_id: 1
          },
          total: 0,
          formData: {
            id: void 0,
            title: "",
            parent_id: 1,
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
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (!t.formData.alias) {
                    e.next = 10;
                    break;
                  }
                  return t.bmVerifyLoding = !0, a = {}, a = t.isEdit ? {
                    alias: t.formData.alias,
                    id: t.formData.id
                  } : {
                    alias: t.formData.alias
                  }, e.next = 6, Object(s["c"])(a);
                case 6:
                  n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.isUsed = i.data, t.bmVerifyLoding = !1), t.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(s["h"])(t.search);
                case 3:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.tableData = n.data.list.filter(function (t) {
                    return 1 === t.parent_id;
                  }), t.total = n.data.meta.total), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.search.page = 1, e.getData();
                case 2:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleCurrentChange: function (t) {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.getData();
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toAdd: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  t.dialogVisible = !0, t.isAdd = !0, t.isEdit = !1, t.formData.title = "", t.formData.id = void 0, t.originUrl = window.location.origin + "/news/";
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onOpen: function () {},
        onClose: function (t) {
          this.dialogVisible = !1, this.$refs[t].clearValidate("title"), this.bmVerifyLoding = !1;
        },
        close: function () {
          this.dialogVisible = !1;
        },
        handelConfirm: function () {
          var t = this;
          this.isAdd ? this.$refs.elForm.validate(function () {
            var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
              var n, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.btnLoading = !0, e.next = 5, Object(s["a"])(t.formData);
                  case 5:
                    n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.getData(), t.isAdd = !1), t.btnLoading = !1, t.close();
                  case 10:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }()) : this.isEdit && this.$refs.elForm.validate(function () {
            var e = Object(r["a"])(regeneratorRuntime.mark(function e(a) {
              var n, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.btnLoading = !0, e.next = 5, Object(s["a"])(t.formData);
                  case 5:
                    n = e.sent, i = n.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.getData(), t.isEdit = !1), t.btnLoading = !1, t.close();
                  case 10:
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
        editCategory: function (t) {
          this.originUrl = window.location.origin + "/news/", this.formData.alias = t.alias, this.isEdit = !0, this.isAdd = !1, this.formData.id = t.id, this.formData.parent_id = t.parent_id, this.formData.hidden = t.hidden ? "1" : "0", this.formData.title = t.title, this.dialogVisible = !0;
        },
        delCategory: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_classify_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(s["d"])(t.id).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getData());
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
    u = Object(c["a"])(o, n, i, !1, null, null, null);
  e["default"] = u.exports;
}
</script>
