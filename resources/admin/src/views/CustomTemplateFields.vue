<template>
<div class="news">
  <h2>{{ $lang.official_website_custom_field }}</h2>
  <div class="oauth_msg pl-10">&#32;{{ $lang.official_website_custom_field_hint }}&#32;</div>
  <el-button size="small" type="success" @click="toAdd">{{ $lang.add_fields }}</el-button>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="fieldname" :label="$lang.fields_name">
      <template slot-scope="{ row: a }">&#32;{{ a.fieldname }}&#32;</template>
    </el-table-column>
    <el-table-column prop="value" :label="$lang.fields_content">
      <template slot-scope="{ row: a }">&#32;{{ a.value }}&#32;</template>
    </el-table-column>
    <el-table-column prop="hidden" :label="$lang.management" width="120" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="toEdit(e.row)">{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="delNews(e.row)">{{ $lang.delete }}&#32;</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 0f2a in js/CustomTemplateFields~f71cff67.463bf7d4.js:1:101
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    i = __adminStaticRenderFns0,
    s = (a("a9e3"), a("96cf"), a("1da1")),
    l = a("113a"),
    r = {
      metaInfo: {
        title: window.zjmf_cw_lang.official_website_custom_field
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          hiddenSwitch: void 0,
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(l["c"])({
                    page: t.currentPage,
                    limit: t.limit
                  });
                case 3:
                  a = e.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.tableData = n.data.list, t.total = n.data.count), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.limit = t, this.getData();
        },
        handleCurrentChange: function (t) {
          this.currentPage = t, this.getData();
        },
        toAdd: function () {
          this.$router.push({
            name: "addCustomTemplateFields"
          });
        },
        toEdit: function (t) {
          this.$router.push({
            name: "addCustomTemplateFields",
            query: {
              id: t.id
            }
          });
        },
        delNews: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_fields_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(l["b"])({
              id: t.id
            }).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getData());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = r,
    c = (a("3538"), a("2877")),
    u = Object(c["a"])(o, n, i, !1, null, "12c53f03", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-12c53f03">
.oauth_msg {
  margin-left: 10px;
  margin-bottom: 20px;
  background-color: rgba(255,160,0,.1);
  color: #798494;
  border-left: 4px solid #ffa000;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
}
</style>
