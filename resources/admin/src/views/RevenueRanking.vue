<template>
<div>
  <h5 class="mt-0">{{ $lang.income_ranked_hint }}&#32;</h5>
  <div v-if="currencies.length" style="margin-bottom: 16px">
    <span>{{ $lang.currency || "币种" }}：</span>
    <el-select :value="currencyCode" :disabled="tableLoading" size="small" @change="changeCurrency">
      <el-option v-for="currency in currencies" :key="currency.code" :value="currency.code" :label='currency.code + " " + currency.prefix + " " + currency.suffix'></el-option>
    </el-select>
  </div>
  <el-table style="width: 100%" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ tableError || $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column prop="username" :label="$lang.customer_name2">
      <template slot-scope="{ row: a }">
        <div>
          <el-link @click="goAbstract(a)">{{ a.username }}</el-link>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="income_sum" :label="$lang.income">
      <template slot-scope="{ row: a }">
        <div>&#32;{{ a.prefix }}{{ a.income_sum }}{{ a.suffix }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="expense_sum" :label="$lang.expenditure">
      <template slot-scope="{ row: a }">
        <div>&#32;{{ a.prefix }}{{ a.expense_sum }}{{ a.suffix }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="last" :label="$lang.surplus">
      <template slot-scope="{ row: a }">
        <div>&#32;{{ a.prefix }}{{ a.last }}{{ a.suffix }}&#32;</div>
      </template>
    </el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module 4c2b in js/RevenueRanking~f71cff67.dead7d98.js:1:652
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    u = (requireModule("96cf"), requireModule("1da1")),
    s = requireModule("48fb"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.revenue_ranking
      },
      data: function () {
        return {
          tableLoading: !1,
          tableError: "",
          tableData: [],
          currencies: [],
          currencyCode: ""
        };
      },
      created: function () {
        this.getForwardt();
      },
      mounted: function () {},
      methods: {
        goAbstract: function (t) {
          this.$router.push({
            name: "abstract",
            query: {
              id: t.id
            }
          });
        },
        changeCurrency: function (code) {
          this.currencyCode = code;
          return this.getForwardt();
        },
        getForwardt: function () {
          var page = this;
          page.tableLoading = true;
          page.tableError = '';
          // A currency change must never display the preceding currency's rows.
          page.tableData = [];
          return Promise.resolve().then(function () {
            return Object(s['a'])(page.currencyCode ? {
              currency: page.currencyCode
            } : undefined);
          }).then(function (response) {
            var payload = response && response.data;
            if (!payload || payload.status !== 200 || !Array.isArray(payload.data) || !Array.isArray(payload.currencies) || typeof payload.currency_code !== 'string') {
              throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.tableData = payload.data;
            page.currencies = payload.currencies;
            page.currencyCode = payload.currency_code;
          }).catch(function (error) {
            page.tableError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.tableData = [];
            page.$message.error(page.tableError);
          }).finally(function () {
            page.tableLoading = false;
          });
        }
      },
      computed: {},
      watch: {}
    },
    l = o,
    i = requireModule("2877"),
    c = Object(i["a"])(l, a, r, !1, null, "ab649ee2", null);
  exports["default"] = c.exports;
}
</script>
