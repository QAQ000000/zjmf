<template>
<div>
  <h5 class="mt-0">{{ $lang.configurable_option_tips_text }}</h5>
  <el-row class="mt-10">
    <el-col :xs="24" :sm="8" :md="8" :lg="12" :xl="12">
      <el-button style="margin-right: 10px" size="small" type="success" icon="el-icon-plus" @click="creatGroupHandleClick">{{ $lang.add_group }}&#32;</el-button>
      <el-button style="margin-right: 10px; margin-bottom: 10px" size="small" type="success" @click="duplicateGroupHandleClick">{{ $lang.copy_group }}</el-button>
      <el-input v-if='"dcim" !== $route.query.type &amp;&amp; "dcimcloud" !== $route.query.type' :style='{   width: "200px" }' size="small" :placeholder="$lang.please_input_group_name" @keyup.enter.native="getData" v-model="search.keywords">
        <el-button slot="append" size="small" icon="el-icon-search" @click="getData"></el-button>
      </el-input>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="groupTableData" border="">
    <div slot="empty">
      <span v-if="!groupTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(groupTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
    <el-table-column prop="name" :label="$lang.group_name1"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column prop="products" :label="$lang.product">
      <template slot-scope="{ row: r }">
        <span v-html="r.products"></span>
      </template>
    </el-table-column>
    <el-table-column prop="title" :label="$lang.operate" width="135" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editGroupHandleClick(e.row.id)">{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteGroupHandleClick(e.row.id)">{{ $lang.delete }}&#32;</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title="$lang.copy_group" :visible="dialogFormVisible" width="30%" @update:visible="dialogFormVisible = $event" @closed='handleCopyClosed("elForm")'>
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="100px">
      <el-form-item :label="$lang.configuration_item_group" prop="gid">
        <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.configuration_item_group_pla" clearable="" v-model="formData.gid">
          <el-option v-for="(t, e) in groupOptions" :key="e" :label="t.name" :value="t.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.new_group_name" prop="newname">
        <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.new_group_name_pla" clearable="" v-model="formData.newname"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 14c2 in js/ConfigurableOption~31ecd969.f8368c3a.js:1:223
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("ac1f"), n("841c"), n("1276"), n("96cf"), n("1da1")),
    i = n("33e2"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.global_configurable_item
      },
      data: function () {
        return {
          tableLoading: !1,
          search: {
            keywords: void 0
          },
          groupTableData: [],
          total: 0,
          groupOptions: [],
          dialogFormVisible: !1,
          formData: {
            gid: void 0,
            newname: ""
          },
          rules: {
            gid: [{
              required: !0,
              message: this.$lang.please_select_group,
              trigger: "change"
            }],
            newname: [{
              required: !0,
              message: this.$lang.new_group_name_pla,
              trigger: "blur"
            }]
          },
          typeOptions: []
        };
      },
      watch: {},
      methods: {
        handleCopyClosed: function (t) {
          this.$refs[t].resetFields();
        },
        getSearchDate: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["s"])();
                case 2:
                  if (n = e.sent, r = n.data, 200 !== r.status) t.$message.error(r.msg);else {
                    for (a in t.typeOptions = r.type, t.search.type = [], r.type) "dcim" !== a && "dcimcloud" !== a && t.search.type.push(a);
                    t.getData();
                  }
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableLoading = !0, e.next = 4, Object(i["m"])(t.search);
                case 4:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 10;
                    break;
                  }
                  return t.$message.error(r.msg), t.tableLoading = !1, e.abrupt("return");
                case 10:
                  t.groupTableData = r.list, t.total = r.total, t.tableLoading = !1;
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.search.limit = t, this.getData();
        },
        handleCurrentChange: function (t) {
          this.search.page = t, this.getData();
        },
        creatGroupHandleClick: function () {
          this.$router.push({
            path: "/edit-configurable-option-group",
            query: {
              prePage: this.$route.query.type
            }
          });
        },
        duplicateGroupHandleClick: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["g"])();
                case 2:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : t.groupOptions = r.groups, t.dialogFormVisible = !0;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        editGroupHandleClick: function (t) {
          this.$router.push({
            path: "/edit-configurable-option-group",
            query: {
              groupId: t,
              prePage: this.$route.query.type
            }
          });
        },
        deleteGroupHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["d"])(t).then(function (t) {
              200 === t.status ? (e.getData(), e.$message.success(t.data.msg)) : e.$message.warning(t.data.msg);
            });
          }).catch(function () {});
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (n) {
                      e.next = 4;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 4:
                    return e.next = 6, Object(i["h"])(t.formData);
                  case 6:
                    r = e.sent, a = r.data, 200 !== a.status ? t.$message.error(a.msg) : (t.$message.success(a.msg), t.getData(), t.dialogFormVisible = !1);
                  case 9:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        }
      },
      created: function () {
        var t = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (t) for (var e in JSON.parse(t)) this.search[e] = JSON.parse(t)[e];
        this.getData();
      }
    },
    l = s,
    u = (n("2613"), n("2877")),
    c = Object(u["a"])(l, r, a, !1, null, "43189f15", null);
  e["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-43189f15">
.fr {
  float: right;
}
@media screen and (max-width:767px) {
  ::v-deep .el-dialog {
    width: 90% !important;
  }
  .search {
    margin-top: 20px;
  }
}
.el-button {
  margin-left: 0;
}
</style>
