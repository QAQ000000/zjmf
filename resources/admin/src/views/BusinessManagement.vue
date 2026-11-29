<template>
<div>
  <h2>业务管理</h2>
  <div class="mb-20 list_header">
    <div>
      <el-input class="mr-10" style="width: 200px" size="small" placeholder="请输入关键字" @keyup.enter.native="getData" v-model="search.keywords"></el-input>
      <el-button size="small" type="primary" icon="el-icon-search" @click="getData">搜索</el-button>
    </div>
    <div>
      <span>状态筛选：</span>
      <el-select :style='{   width: "200px" }' size="small" placeholder="请选择" clearable="" @change="getData" v-model="search.status">
        <el-option v-for="(t, e) in searchOptions" :key="e" :label="t.obj.name" :value="t.type"></el-option>
      </el-select>
    </div>
  </div>
  <el-table :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column label="商品名称/主机名">
      <template slot-scope="{ row: a }">
        <div>
          <div>
            <router-link :to='{   name: "productInnerpage",   query: {     id: a.local_uid,     hid: a.local_hostid   } }'>
              <el-link>&#32;{{ a.name }}&#32;</el-link>
            </router-link>
          </div>
          <div>{{ a.domain }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="dedicatedip" label="IP"></el-table-column>
    <el-table-column prop="shop_name" label="店铺名称"></el-table-column>
    <el-table-column prop="active_type" label="状态/订购时间">
      <template slot-scope="{ row: a }">
        <div>
          <div :style='"color:" + a.order_status.color'>{{ a.order_status.name }}</div>
          <div>{{ 0 === a.create_time ? "-" : $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm:ss") }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="active_type" label="金额/周期">
      <template slot-scope="{ row: a }">
        <div>
          <div v-if='"onetime" == a.billingcycle'>{{ a.firstpaymentamount }}</div>
          <div v-else>{{ a.amount }}</div>
          <div>{{ a.billingcycle_zh }}</div>
        </div>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 1e1f in js/businessManagement~31ecd969.46ceb176.js:1:198
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    u = (n("a9e3"), n("ac1f"), n("841c"), n("96cf"), n("1da1")),
    o = n("db75"),
    i = {
      data: function () {
        return {
          search: {
            status: "",
            keywords: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          searchOptions: [{
            type: "",
            obj: {
              name: "全部"
            }
          }],
          total: 0,
          tableList: [],
          tableLoading: !1
        };
      },
      mounted: function () {
        this.getData(1);
      },
      methods: {
        getData: function (t) {
          var e = this;
          return Object(u["a"])(regeneratorRuntime.mark(function n() {
            var a, r, u;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return e.tableLoading = !0, a = {
                    page: e.search.page,
                    limit: e.search.limit,
                    order: "",
                    sort: "",
                    keywords: e.search.keywords,
                    status: e.search.status
                  }, n.next = 4, Object(o["y"])(a);
                case 4:
                  if (r = n.sent, e.tableLoading = !1, 200 == r.data.status) {
                    n.next = 8;
                    break;
                  }
                  return n.abrupt("return", e.$message.error(r.data.msg));
                case 8:
                  if (1 == t) for (u in r.data.data.status) e.searchOptions.push({
                    type: u,
                    obj: r.data.data.status[u]
                  });
                  e.tableList = r.data.data.rows, e.total = r.data.data.count;
                case 11:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        }
      }
    },
    c = i,
    s = (n("1ee9"), n("2877")),
    l = Object(s["a"])(c, a, r, !1, null, "23d8385b", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-23d8385b">
.list_header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
@media screen and (max-width:768px) {
  .list_header {
    display: block;
  }
  .list_header div {
    margin-bottom: 5px;
  }
}
</style>
