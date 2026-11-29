<template>
<div class="emaillist">
  <h2>{{ $lang.default_reply }}</h2>
  <el-tabs @tab-click="tabChange" v-model="activeName">
    <el-tab-pane :label="$lang.add_classify" name="addType">
      <el-row>
        <el-col :span="12" :offset="6">
          <el-form ref="addTypeForm" :model="addTypeFormData" :rules="addTypeFormRules" label-width="200px">
            <el-form-item label="分类名称" prop="name">
              <el-input :style='{   width: "80%" }' size="small" placeholder="请输入分类名称" clearable="" v-model="addTypeFormData.name"></el-input>
            </el-form-item>
            <el-form-item>
              <el-button size="small" type="primary" @click="addTypeSubmit">{{ $lang.add_classify }}</el-button>
            </el-form-item>
          </el-form>
        </el-col>
      </el-row>
      <el-row :gutter="20">
        <el-col v-for="(t, n) in preReplyTypeList" :key="n" :span="12">
          <el-row :gutter="20">
            <el-col :span="12">
              <h5>{{ t.name }}</h5>
            </el-col>
            <el-col :span="12">
              <h5 class="tar">
                <el-button size="small" @click="editTypeHandleClick(t)">{{ $lang.edit_classify }}</el-button>
                <el-button size="small" @click="deleteTypeHandleClick(t.id)">{{ $lang.delete_classify }}</el-button>
                <el-button size="small" @click="addPreReplyHanleClick(t.id)">{{ $lang.add_default_reply }}</el-button>
              </h5>
            </el-col>
          </el-row>
          <el-table style="width: 100%" :data="t.child" height="400" border="">
            <el-table-column prop="id" label="ID" width="80"></el-table-column>
            <el-table-column prop="title" :label="$lang.title"></el-table-column>
            <el-table-column prop="content" :label="$lang.content"></el-table-column>
            <el-table-column label="操作" width="180">
              <template slot-scope="n">
                <el-button size="small" type="primary" icon="el-icon-edit" @click="editPreReplyHanleClick(t.id, n.row.id)">{{ $lang.edit }}</el-button>
                <el-button size="small" type="danger" icon="el-icon-delete" :disabled='"0" === n.row.custom' @click="deleteHandleClick(n.row.id)">{{ $lang.delete }}</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-col>
      </el-row>
    </el-tab-pane>
    <el-tab-pane :label="$lang.search" name="search">
      <el-row>
        <el-col :span="12" :offset="6">
          <el-form label-width="200px">
            <el-form-item :label="$lang.title_article">
              <el-input :style='{   width: "80%" }' size="small" :placeholder="$lang.enter_title_article" clearable="" v-model="search.title"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.info">
              <el-input :style='{   width: "80%" }' size="small" :placeholder="$lang.enter_info_article" clearable="" v-model="search.content"></el-input>
            </el-form-item>
            <el-form-item>
              <el-button size="small" type="primary" @click="searchHanleClick">{{ $lang.search }}</el-button>
            </el-form-item>
          </el-form>
        </el-col>
      </el-row>
      <el-row>
        <el-col :span="24">
          <el-table style="width: 100%" :data="preReplyList" border="">
            <el-table-column prop="id" label="ID" width="80"></el-table-column>
            <el-table-column prop="title" :label="$lang.title"></el-table-column>
            <el-table-column prop="content" :label="$lang.content"></el-table-column>
            <el-table-column :label="$lang.operation" width="180">
              <template slot-scope="t">
                <el-button size="small" type="danger" icon="el-icon-delete" :disabled='"0" === t.row.custom' @click="deleteHandleClick(t.row.id)">{{ $lang.delete }}</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-col>
      </el-row>
    </el-tab-pane>
  </el-tabs>
  <el-dialog :title="$lang.edit_default_category" :visible="editTypeDialogVisiable" @update:visible="editTypeDialogVisiable = $event">
    <el-form ref="editTypeForm" :model="editTypeFormData" :rules="editTypeFormRules" label-width="200px">
      <el-form-item :label="$lang.classify_name" prop="name">
        <el-input :style='{   width: "80%" }' size="small" :placeholder="$lang.enter_classify_name" clearable="" v-model="editTypeFormData.name"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="editTypeDialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="editTypeSubmit">{{ $lang.save_the_changes }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module d874 in js/PresetReply~31ecd969.1433578b.js:1:1854
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    l = (a("b0c0"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    i = a("6336"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.default_reply
      },
      data: function () {
        return {
          activeName: "addType",
          preReplyTypeList: [],
          addTypeFormData: {
            name: ""
          },
          editTypeFormData: {
            id: 0,
            name: ""
          },
          addTypeFormRules: {
            name: [{
              required: !0,
              message: this.$lang.enter_type_name,
              trigger: "blur"
            }]
          },
          editTypeFormRules: {
            name: [{
              required: !0,
              message: this.$lang.enter_type_name,
              trigger: "blur"
            }]
          },
          search: {
            title: "",
            content: ""
          },
          preReplyList: [],
          editTypeDialogVisiable: !1
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["i"])();
                case 2:
                  a = t.sent, n = a.data, 200 === n.status && (e.preReplyTypeList = n.prereply);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addTypeSubmit: function () {
          var e = this;
          this.$refs.addTypeForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 3;
                      break;
                    }
                    t.next = 8;
                    break;
                  case 3:
                    return t.next = 5, Object(i["b"])(e.addTypeFormData);
                  case 5:
                    n = t.sent, r = n.data, 200 === r.status ? (e.addTypeFormData.name = "", e.$message({
                      message: r.msg,
                      type: "success"
                    }), e.getData()) : e.$message({
                      message: r.msg,
                      type: "error"
                    });
                  case 8:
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
        deleteTypeHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(l["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["d"])(e);
                case 2:
                  n = a.sent, r = n.data, 200 === r.status && (t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), t.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        editTypeHandleClick: function (e) {
          this.editTypeFormData.id = e.id, this.editTypeFormData.name = e.name, this.editTypeDialogVisiable = !0;
        },
        editTypeSubmit: function () {
          var e = this;
          this.$refs.editTypeForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 3;
                      break;
                    }
                    t.next = 8;
                    break;
                  case 3:
                    return t.next = 5, Object(i["f"])(e.editTypeFormData);
                  case 5:
                    n = t.sent, r = n.data, 200 === r.status ? (e.editTypeFormData.id = 0, e.editTypeFormData.name = "", e.$message({
                      message: r.msg,
                      type: "success"
                    }), e.getData(), e.editTypeDialogVisiable = !1) : e.$message({
                      message: r.msg,
                      type: "error"
                    });
                  case 8:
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
        addPreReplyHanleClick: function (e) {
          this.$router.push({
            path: "/addedit-pre-reply",
            query: {
              typeId: e
            }
          });
        },
        editPreReplyHanleClick: function (e, t) {
          this.$router.push({
            path: "/addedit-pre-reply",
            query: {
              typeId: e,
              id: t
            }
          });
        },
        deleteHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(l["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["c"])(e);
                case 2:
                  n = a.sent, r = n.data, 200 === r.status && (t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), "addType" === t.activeName ? t.getData() : "search" === t.activeName && t.searchHanleClick());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        searchHanleClick: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["j"])(e.search);
                case 2:
                  a = t.sent, n = a.data, 200 === n.status && (e.preReplyList = n.data);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        tabChange: function () {
          "addType" === this.activeName ? this.getData() : "search" === this.activeName && this.searchHanleClick();
        }
      },
      created: function () {
        this.getData();
      }
    },
    c = s,
    o = a("2877"),
    u = Object(o["a"])(c, n, r, !1, null, "0a5150a6", null);
  t["default"] = u.exports;
}
</script>
