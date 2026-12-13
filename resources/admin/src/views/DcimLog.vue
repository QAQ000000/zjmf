<template>
<div class="dcimLog">
  <h5 class="mt-0">{{ $lang.view_traffic_pack_orders }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <div class="dcimLog_title">
    <el-row>
      <el-col :xs="24" :sm="8" :md="7" :lg="5" :xl="4">
        <el-input size="small" :placeholder="$lang.search" clearable="" v-model="search">
          <el-button slot="append" size="small" icon="el-icon-search" @click="searchData"></el-button>
        </el-input>
      </el-col>
    </el-row>
  </div>
  <div class="dcimLog_box">
    <el-table :data="tableData" border="" @sort-change="changeSort">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="id" label="ID" width="80" sortable="custom"></el-table-column>
      <el-table-column prop="username" :label="$lang.client_name">
        <template slot-scope="t">
          <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
            <el-link>{{ t.row.username }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="name" :label="$lang.product"></el-table-column>
      <el-table-column prop="create_time" :label="$lang.time" sortable="custom" align="center" width="135">
        <template slot-scope="{ row: a }">&#32;{{ a.create_time ? $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="price" :label="$lang.sum" sortable="custom"></el-table-column>
      <el-table-column prop="status" :label="$lang.payment_status" sortable="custom" align="center" width="125">
        <template slot-scope="{ row: n }">
          <span :style='{   color: n.invoice_status ? n.invoice_status.color : "#000" }'>{{ n.invoice_status ? n.invoice_status.name : "-" }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="payment" :label="$lang.payment_mode"></el-table-column>
      <el-table-column :label="$lang.operation" width="80" align="center">
        <template slot-scope="{ row: n }">
          <el-button v-if="n.removable" class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteLog(n.id)">{{ $lang.delete }}&#32;</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-pagination :current-page="page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 71f4 in js/DcimLog~31ecd969.2a4b0127.js:1:212
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("1276")),
    l = a("a27e");
  function o(e, t, a, n, r) {
    return Object(l["a"])({
      url: "dcim/buy_record",
      params: {
        page: e,
        limit: t,
        orderby: a,
        sort: n,
        search: r
      }
    });
  }
  function i(e) {
    return Object(l["a"])({
      url: "dcim/buy_record",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  var c = {
      metaInfo: {
        title: window.zjmf_cw_lang.flow_package_order
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          total: 0,
          orderby: "id",
          sort: "desc",
          search: ""
        };
      },
      methods: {
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/654.html");
        },
        getData: async function () {
          this.$urlUpdate({
            search: this.search
          }, location.href, this.$route.query);
          this.tableLoading = !0;
          var a = await o(this.page, this.limit, this.orderby, this.sort, this.search), n = a.data;
          if (200 !== n.status) return !1;
          this.tableData = n.data.list;
          this.total = n.data.sum;
          this.tableLoading = !1;
        },
        handleSizeChange: function (e) {
          this.limit = e, this.getData();
        },
        handleCurrentChange: function (e) {
          this.page = e, this.getData();
        },
        changeSort: function (e) {
          "descending" === e.order ? (this.orderby = e.prop, this.sort = "desc") : (this.orderby = e.prop, this.sort = "asc"), this.getData();
        },
        searchData: function () {
          this.page = 1, this.getData();
        },
        deleteLog: function (e) {
          this.$confirm(this.$lang.deletion_record_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            var n = await i(e), r = n.data;
            if (200 !== r.status) {
              this.$message({
                type: "error",
                message: r.msg
              });
              return !1;
            }
            this.$message({
              type: "success",
              message: this.$lang.successfully_delete
            });
            this.getData();
          }).catch(() => {
            this.$message({
              type: "info",
              message: this.$lang.cancel_operation
            });
          });
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.search = JSON.parse(e)["search"]), this.getData();
      },
      watch: {
        search: function (e) {
          "" === e && this.getData();
        }
      }
    },
    u = c,
    d = (a("ad52"), a("2877")),
    p = Object(d["a"])(u, n, r, !1, null, "394e4117", null);
  t["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-394e4117">
.fr {
  float: right;
}
.dcimLog_box {
  margin: 20px 0;
}
</style>
