<template>
<div>
  <el-row>
    <el-col :span="24">
      <el-select class="mr-10" style="width: 160px" size="small" multiple="" clearable="" @change="getData" v-model="search.status">
        <el-option v-for="(t, e) in statusOptions" :key="e" :value="t.value" :label="t.label"></el-option>
      </el-select>
      <span class="search-mobile">
        <el-input class="mr-10" style="width: 200px" size="small" @keyup.enter.native="getData" v-model="search.keywords">
          <el-button slot="append" icon="el-icon-search" @click="getData"></el-button>
        </el-input>
      </span>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i> 正在加载 ... </span>
      <span v-if="!(tableData.length || tableLoading)">暂无数据</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="70" align="center"></el-table-column>
    <el-table-column prop="uuid" label="应用标识" sortable="" width="120"></el-table-column>
    <el-table-column prop="nickname" label="昵称" sortable="">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/developer",   query: {     id: r.uid   } }'>
          <el-link type="primary">{{ r.nickname }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="name" label="应用名称" sortable="" width="120">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "application-detail",   query: {     id: r.id,     appstatus: $route.query.appstatus   } }'>
          <el-link type="primary">{{ r.name }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="info" label="应用简述" sortable=""></el-table-column>
    <el-table-column prop="type_zh" label="应用类型" sortable="" width="110"></el-table-column>
    <el-table-column prop="status_zh" label="状态" sortable="" width="80" align="center">
      <template slot-scope="{ row: r }">
        <el-popover v-if="2 === r.status" placement="top" title="" width="auto" trigger="hover" content="">
          <span> 驳回原因: {{ r.reason }}&#32;</span>
          <span slot="reference">{{ r.status_zh }}</span>
        </el-popover>
        <span v-else>{{ r.status_zh }}</span>
      </template>
    </el-table-column>
    <el-table-column v-if='"1" === $route.query.appstatus' prop="unretired_time" label="上架时间" sortable="" width="135" align="center">
      <template slot-scope="{ row: r }">
        <span>{{ r.unretired_time ? $moment(1e3 * r.unretired_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column v-if='"2" === $route.query.appstatus' prop="update_time" label="提交时间" sortable="">
      <template slot-scope="{ row: r }">
        <span>{{ r.update_time ? $moment(1e3 * r.update_time).format("YYYY-MM-DD HH:mm") : $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="pay_type_zh" label="出售价格/方式" sortable="">
      <template slot-scope="{ row: r }">
        <div v-if='"onetime" === r.pay_type'>&#32;{{ r.currency.prefix }}{{ r.pricing[r.pay_type] }}{{ r.currency.suffix }}</div>
        <div v-if='"recurring" === r.pay_type'>
          <div v-if="r.pricing.annually">年付:{{ r.currency.prefix }}{{ r.pricing.annually }}{{ r.currency.suffix }}&#32;</div>
          <div v-if="r.pricing.monthly">月付:{{ r.currency.prefix }}{{ r.pricing.monthly }}{{ r.currency.suffix }}&#32;</div>
        </div>
        <div class="second-row">{{ r.pay_type_zh }}</div>
      </template>
    </el-table-column>
    <el-table-column v-if='"1" === $route.query.appstatus' prop="count" label="收入/销量" sortable="">
      <template slot-scope="{ row: r }">
        <div>{{ r.currency.prefix }}{{ r.total_price }}{{ r.currency.suffix }}</div>
        <div class="second-row">{{ r.count }}笔</div>
      </template>
    </el-table-column>
    <el-table-column label="操作" :width='"1" === $route.query.appstatus ? "80" : "135"' align="center">
      <template slot-scope="{ row: r }">
        <el-button v-if="1 === r.status" class="span-primary" size="small" type="text" @click="toggleRetired(r)"> 上架</el-button>
        <el-button v-if="0 === r.status" class="span-danger" size="small" type="text" @click="toggleRetired(r)">下架 </el-button>
        <el-button v-if="3 === r.status" class="span-primary" size="small" type="text" @click="checkDeveloperApp(r, 1)">通过 </el-button>
        <el-button v-if="3 === r.status" class="span-danger" size="small" type="text" @click="checkDeveloperApp(r, 2)">驳回 </el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 6d7d in js/appCheckList~31ecd969.179127dd.js:1:192
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    u = a("8bd6"),
    o = {
      metaInfo: function () {
        return {
          title: "1" === this.$route.query.appstatus ? window.zjmf_cw_lang.application_list : window.zjmf_cw_lang.application_audit
        };
      },
      data: function () {
        return {
          tableLoading: !1,
          statusOptions: [{
            value: 0,
            label: "已上架"
          }, {
            value: 1,
            label: "已下架"
          }],
          search: {
            keywords: "",
            developer_status: [],
            status: [],
            app_status: this.$route.query.appstatus,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0
        };
      },
      methods: {
        init: function () {
          "1" === this.$route.query.appstatus ? this.statusOptions = [{
            value: 0,
            label: "已上架"
          }, {
            value: 1,
            label: "已下架"
          }] : "2" === this.$route.query.appstatus && (this.statusOptions = [{
            value: 2,
            label: "已驳回"
          }, {
            value: 0,
            label: "审核中"
          }]);
        },
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(u["i"])(t.search);
                case 3:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.tableData = r.data.products, t.total = r.data.count), t.tableLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (t, e, a) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        toggleRetired: function (t) {
          var e = this,
            a = 0,
            r = "";
          0 === t.status ? (a = 1, r = "确定下架？") : 1 === t.status && (a = 0, r = "确定上架？"), this.$confirm(r, "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(u["s"])({
                    id: t.id,
                    retired: a
                  });
                case 2:
                  n = r.sent, s = n.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        checkDeveloperApp: function (t, e) {
          var a = this;
          1 === e ? this.$confirm("确定是否审核通过？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            a.checkApp(t.id, e);
          }).catch(function () {}) : 2 === e && this.$prompt("请输入驳回原因", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            inputPattern: /^[\s\S]*.*[^\s][\s\S]*$/,
            inputErrorMessage: "请输入原因"
          }).then(function (r) {
            a.checkApp(t.id, e, r.value);
          }).catch(function () {
            a.$message.info("取消输入");
          });
        },
        checkApp: function (t, e, a) {
          var r = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            var s, o;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(u["d"])({
                    id: t,
                    app_status: e,
                    reason: a
                  });
                case 2:
                  s = n.sent, o = s.data, 200 !== o.status ? r.$message.error(o.msg) : (r.$message.success(o.msg), r.getData());
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      created: function () {
        this.init(), this.getData();
      }
    },
    i = o,
    c = (a("8d1a"), a("2877")),
    l = Object(c["a"])(i, r, n, !1, null, "09bd50f6", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-09bd50f6">
@media screen and (max-width:768px) {
  .search-mobile {
    margin-top: 10px;
    display: inline-block;
  }
}
</style>
