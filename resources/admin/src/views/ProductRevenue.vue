<template>
<div>
  <h5 class="mt-0">{{ $lang.products_hint }}&#32;</h5>
  <el-row :style='{   marginBottom: "10px" }'>
    <div class="my--col">
      <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_year" clearable="" @change="getMonth" v-model="query.year">
        <el-option v-for="(e, t) in yearOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
      </el-select>
    </div>
    <div class="my--col">
      <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_month" clearable="" v-model="query.month">
        <el-option v-for="(e, t) in monthOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
      </el-select>
    </div>
    <div class="my--col my--col_btn">
      <el-button :disabled="!query.month || !query.year" type="primary" size="small" @click="getProduct">{{ $lang.search }}</el-button>
    </div>
  </el-row>
  <el-table class="productserver_sTable" style="width: 100%" :row-class-name="tableRowClassName" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="name" :label="$lang.product"></el-table-column>
    <el-table-column prop="new_order_amount" :label="$lang.new_subscription_revenue">
      <template slot-scope="{ row: n }">
        <div>&#32;{{ n.renew_order_prefix }}{{ n.new_order_amount }}{{ n.renew_order_suffix }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="new_order_num" :label="$lang.new_order_quantity"></el-table-column>
    <el-table-column prop="renew_order_amount" :label="$lang.renewal_fee_income">
      <template slot-scope="{ row: n }">
        <div>&#32;{{ n.renew_order_prefix }}{{ n.renew_order_amount }}{{ n.renew_order_suffix }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="renew_order_num" :label="$lang.number_renewal"></el-table-column>
    <el-table-column prop="total_amount" :label="$lang.total_money">
      <template slot-scope="{ row: n }">
        <div>&#32;{{ n.renew_order_prefix }}{{ n.total_amount }}{{ n.renew_order_suffix }}&#32;</div>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="query.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="query.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module e46f in js/ProductRevenue~f71cff67.1ea88e0a.js:1:977
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("4160"), a("159b"), a("96cf"), a("1da1")),
    l = a("2118"),
    s = a("48fb"),
    u = {
      metaInfo: {
        title: window.zjmf_cw_lang.product_revenue
      },
      data: function () {
        return {
          tableLoading: !1,
          monthNum: 0,
          tableData: [],
          monthList: [this.$lang.january, this.$lang.february, this.$lang.march, this.$lang.april, this.$lang.may, this.$lang.june, this.$lang.july, this.$lang.august, this.$lang.september, this.$lang.october, this.$lang.november, this.$lang.december],
          monthOptions: [],
          yearOptions: [{
            label: "2019年",
            value: 2019
          }, {
            label: "2020年",
            value: 2020
          }],
          query: {
            year: void 0,
            month: parseInt(this.$moment().format("MM")),
            search_type: void 0,
            limit: 50,
            page: void 0
          },
          total: void 0
        };
      },
      created: function () {
        this.getProduct(), this.getMonth();
      },
      mounted: function () {},
      methods: {
        tableRowClassName: function (e) {
          var t = e.row;
          e.rowIndex;
          return t.products ? "group-row" : "product-row";
        },
        getMonth: function () {
          this.monthNum = parseInt(this.query.year) === parseInt(this.$moment().format("YYYY")) ? parseInt(this.$moment().format("MM")) : 12, this.monthOptions = [];
          for (var e = 0; e < this.monthNum; e++) {
            var t = this.monthList[e],
              a = {
                value: e + 1,
                label: t
              };
            this.monthOptions.push(a);
          }
        },
        currentChange: function (e) {
          this.query.page = e, this.getProduct();
        },
        handleSizeChange: function (e) {
          this.query.limit = e, this.getProduct();
        },
        getProduct: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["c"])(e.query);
                case 3:
                  if (a = t.sent, n = a.data, e.total = n.total, r = [], 200 === n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.tableLoading = !1, t.abrupt("return", !1);
                case 9:
                  (n.data || []).forEach(function (e) {
                    e.uid = Object(l["a"])(), r.push(e), e.products ? (e.products || []).forEach(function (e) {
                      e.uid = Object(l["a"])(), r.push(e);
                    }) : e.products = [];
                  });
                  e.total = n.groups_count;
                  e.yearOptions = n.years || [];
                  if (!e.query.year && e.yearOptions.length) {
                    e.query.year = e.yearOptions[e.yearOptions.length - 1].value;
                    e.getMonth();
                  }
                  e.tableData = r;
                  e.tableLoading = !1;
                case 15:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    i = u,
    c = (a("773a"), a("2877")),
    d = Object(c["a"])(i, n, r, !1, null, "35cfbc5a", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-35cfbc5a">
.productserver_sTable::v-deep .el-table__row {
  background-color: #fff;
}
::v-deep .el-table .group-row {
  background: #f3f3f3;
}
::v-deep .el-table .group-row td {
  padding: 0 !important;
}
.my--col {
  width: 150px;
  display: inline-block;
  margin-right: 10px;
}
@media screen and (max-width:600px) {
  .my--col {
    display: block;
    margin-right: 0;
    margin-bottom: 5px;
  }
  .my--col_btn {
    text-align: right;
  }
}
</style>
