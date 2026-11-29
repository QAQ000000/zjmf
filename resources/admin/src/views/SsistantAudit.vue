<template>
<div>
  <h2>协查审核</h2>
  <div>
    <el-button style="margin-bottom: 10px" size="small" type="primary" @click="assistApply">协查申请</el-button>
    <el-input class="mr-10 ml-20" style="width: 200px" size="small" :placeholder="$lang.please_enter_product_keyword" @keyup.enter.native="getData" v-model="search.keywords"></el-input>
    <el-button size="small" icon="el-icon-search" type="primary" :loading="tableLoading" @click="getData">搜索</el-button>
  </div>
  <el-table class="mt-10" :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" align="center"></el-table-column>
    <el-table-column prop="username" label="买家" align="center"></el-table-column>
    <el-table-column prop="assignedips" label="IP" align="center"></el-table-column>
    <el-table-column prop="active_type" label="提交时间" align="center">
      <template slot-scope="e">
        <span>{{ 0 === e.row.create_time ? "-" : $moment(1e3 * e.row.create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="status_zh" label="状态" align="center">
      <template slot-scope="{ row: a }">
        <div>&#32;{{ a.status_zh }}&#32;</div>
        <div v-if='"Cancelled" == a.status' class="second-row">&#32;{{ a.reason }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="管理" align="center">
      <template slot-scope="{ row: a }">
        <el-button size="small" type="text" @click="toDetail(a.id)">查看</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 7e95 in js/ssistantAudit~31ecd969.d18d0085.js:1:193
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    u = (n("a9e3"), n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    i = n("db75"),
    o = {
      data: function () {
        return {
          search: {
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "ASC"
          },
          total: 0,
          tableList: [],
          tableLoading: !1
        };
      },
      mounted: function () {
        this.getData();
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(u["a"])(regeneratorRuntime.mark(function e() {
            var n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(i["d"])(t.search);
                case 3:
                  if (n = e.sent, t.tableLoading = !1, 200 == n.data.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(n.data.msg));
                case 7:
                  t.tableList = n.data.data.lists, t.total = n.data.data.count;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        assistApply: function () {
          this.$router.push({
            path: "/assist-apply"
          });
        },
        toDetail: function (t) {
          this.$router.push({
            path: "/assist-detail",
            query: {
              id: t
            }
          });
        }
      }
    },
    c = o,
    s = n("2877"),
    l = Object(s["a"])(c, a, r, !1, null, null, null);
  e["default"] = l.exports;
}
</script>
