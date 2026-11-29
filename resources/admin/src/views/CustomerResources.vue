<template>
<div>
  <el-input class="mr-10" :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="getData" v-model="search.username"></el-input>
  <el-button size="small" type="primary" icon="el-icon-search" :loading="tableLoading" @click="getData">{{ $lang.search }}</el-button>
  <el-table class="mt-20 mb-10" :data="tableData" @sort-change="changeSort">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" sortable="" width="80">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.id   } }'>
          <el-link type="primary">{{ r.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.client_name">
      <template slot-scope="{ row: r }">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: r.id   } }'>
          <el-link :style="{   color: r.group_colour }" type="primary">{{ r.username }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="amount_in" :label="$lang.income" sortable=""></el-table-column>
    <el-table-column prop="credit" :label="$lang.remain_sum" sortable=""></el-table-column>
    <el-table-column prop="create_time" :label="$lang.create_time" sortable="">
      <template slot-scope="{ row: r }">
        <span>{{ $moment(1e3 * r.create_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="" :label="$lang.add_sale" align="center" width="100">
      <template slot-scope="{ row: r }">
        <el-button class="span-primary" size="mini" type="text" @click="addSale(r)">{{ $lang.add }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :title="$lang.add_sale" :visible="addSaleVis" width="450px" @update:visible="addSaleVis = $event" @open="getSaleList" @close="addSaleClose">
    <el-form ref="addSaleFormRef" :model="addSaleForm" label-width="120px">
      <el-form-item prop="sale_id" :label="$lang.sale_represent" :rules='{   required: true,   message: $lang.select_sale_represent,   trigger: "change" }'>
        <el-select size="small" filterable="" :placeholder="$lang.please_choose" v-model="addSaleForm.sale_id">
          <el-option v-for="(e, t) in saleList" :key='t + "sale"' :value="e.value" :label="e.label"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="addSaleSubmit">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="addSaleVis = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 3f74 in js/CustomerResources~31ecd969.c1138a66.js:1:197
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    l = a("a2e7"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.customer_resource_pool
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          total: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            username: void 0
          },
          addSaleVis: !1,
          addSaleForm: {
            uid: void 0,
            sale_id: void 0
          },
          btnLoading: !1,
          saleList: []
        };
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      mounted: function () {},
      methods: {
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.tableLoading = !0, t.next = 4, Object(l["d"])(e.search);
                case 4:
                  a = t.sent, r = a.data, e.tableLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData = r.list, e.total = r.total);
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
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
        changeSort: function (e) {
          "amount_in" !== e.prop && ("descending" === e.order ? (this.search.order = e.prop, this.search.sort = "DESC") : (this.search.order = e.prop, this.search.sort = "AESC"), this.getData());
        },
        getSaleList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["e"])();
                case 2:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : e.saleList = r.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addSale: function (e) {
          this.addSaleVis = !0, this.addSaleForm.uid = e.id;
        },
        addSaleSubmit: function () {
          var e = this;
          this.$refs.addSaleFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(l["c"])(e.addSaleForm);
                  case 5:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData(), e.addSaleVis = !1);
                  case 9:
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
        addSaleClose: function () {
          this.$refs.addSaleFormRef.clearValidate(), this.$refs.addSaleFormRef.resetFields();
        }
      },
      computed: {},
      watch: {}
    },
    o = i,
    c = a("2877"),
    u = Object(c["a"])(o, r, n, !1, null, "5f51ab36", null);
  t["default"] = u.exports;
}
</script>
