<template>
<div class="news">
  <h5 class="mt-0">{{ $lang.help_classify_list_hint }}</h5>
  <el-button size="small" type="success" @click="toAdd">{{ $lang.add_help }}</el-button>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="70" sortable="" align="center">
      <template slot-scope="{ row: a }">
        <router-link :to='{   name: "addHelp",   query: {     id: a.id   } }'>
          <el-link>{{ a.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="title" :label="$lang.title">
      <template slot-scope="{ row: a }">
        <router-link :to='{   name: "addHelp",   query: {     id: a.id   } }'>
          <el-link>{{ a.title }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="parent.title" :label="$lang.classify" width="300"></el-table-column>
    <el-table-column prop="push_time" :label="$lang.publish_time" sortable="" width="135" align="center">
      <template slot-scope="{ row: a }">
        <span>&#32;{{ false === Boolean(a.push_time) ? "-" : $moment(1e3 * a.push_time).format("YYYY-MM-DD HH:mm") }}&#32;</span>
      </template>
    </el-table-column>
    <el-table-column prop="hidden" :label="$lang.conceal" width="70" align="center">
      <template slot-scope="{ row: e }">
        <i v-if='"1" === e.hidden' class="el-icon-circle-check yes-icon "></i>
        <i v-else class="el-icon-circle-close no-icon"></i>
      </template>
    </el-table-column>
    <el-table-column prop="hidden" :label="$lang.manage" width="120" align="center">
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
// Baseline module 5839 in js/HelpList~f71cff67.50f882d7.js:1:87
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (n("a9e3"), n("96cf"), n("1da1")),
    l = n("94ca2"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.help_list
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          hiddenSwitch: void 0,
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          orderby: "id",
          sorting: "desc"
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(l["i"])(t.currentPage, t.limit, 2, t.orderby, t.sorting);
                case 3:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.tableData = a.data.list, t.total = a.data.count), t.tableLoading = !1;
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
        sortChange: function (t, e, n) {
          this.orderby = t.prop, "ascending" === t.order ? this.sorting = "asc" : this.sorting = "desc", this.getData();
        },
        toAdd: function () {
          this.$router.push({
            name: "addHelp"
          });
        },
        toEdit: function (t) {
          this.$router.push({
            name: "addHelp",
            query: {
              id: t.id
            }
          });
        },
        delNews: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_help_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(l["e"])(t.id).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getData());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = s,
    c = n("2877"),
    u = Object(c["a"])(o, a, r, !1, null, null, null);
  e["default"] = u.exports;
}
</script>
