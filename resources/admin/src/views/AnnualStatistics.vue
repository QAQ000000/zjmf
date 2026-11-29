<template>
<div>
  <h5 class="mt-0">{{ $lang.statistics_income_hint }}&#32;</h5>
  <div>
    <div class="chart-limit">
      <div v-if="loading" class="charts_loading clearfix">
        <div class="limit">
          <svg style="margin: auto; background: #fff; display: block" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="200px" height="200px" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid">
            <circle cx="27.5" cy="51.2574" r="5" fill="#fe718d">
              <animate attributeName="cy" calcMode="spline" keySplines="0 0.5 0.5 1;0.5 0 1 0.5;0.5 0.5 0.5 0.5" repeatCount="indefinite" values="57.5;42.5;57.5;57.5" keyTimes="0;0.3;0.6;1" dur="1s" begin="-0.6s"></animate>
            </circle>
            <circle cx="42.5" cy="43.951" r="5" fill="#f47e60">
              <animate attributeName="cy" calcMode="spline" keySplines="0 0.5 0.5 1;0.5 0 1 0.5;0.5 0.5 0.5 0.5" repeatCount="indefinite" values="57.5;42.5;57.5;57.5" keyTimes="0;0.3;0.6;1" dur="1s" begin="-0.44999999999999996s"></animate>
            </circle>
            <circle cx="57.5" cy="42.6193" r="5" fill="#f8b26a">
              <animate attributeName="cy" calcMode="spline" keySplines="0 0.5 0.5 1;0.5 0 1 0.5;0.5 0.5 0.5 0.5" repeatCount="indefinite" values="57.5;42.5;57.5;57.5" keyTimes="0;0.3;0.6;1" dur="1s" begin="-0.3s"></animate>
            </circle>
            <circle cx="72.5" cy="46.1283" r="5" fill="#abbd81">
              <animate attributeName="cy" calcMode="spline" keySplines="0 0.5 0.5 1;0.5 0 1 0.5;0.5 0.5 0.5 0.5" repeatCount="indefinite" values="57.5;42.5;57.5;57.5" keyTimes="0;0.3;0.6;1" dur="1s" begin="-0.15s"></animate>
            </circle>
          </svg>
          <span>{{ $lang.load_data }}</span>
        </div>
      </div>
      <div v-else-if="chartError" style="padding: 16px; color: #f56c6c" role="alert">{{ chartError }}</div>
      <div class="myChartR clearfix">
        <div class="chart" style="height: 500px" id="yearsChart"></div>
      </div>
    </div>
    <el-table style="width: 100%" :data="tableData" border="">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ tableError || $lang.no_data }}</span>
      </div>
      <el-table-column prop="date" :label="$lang.time"></el-table-column>
      <el-table-column prop="income" :label="$lang.income">
        <template slot-scope="{ row: r }">
          <div>&#32;{{ all.currency_prefix }}{{ r.income }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="expenses" :label="$lang.spend">
        <template slot-scope="{ row: r }">
          <div>&#32;{{ all.currency_prefix }}{{ r.expenses }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="last" :label="$lang.surplus">
        <template slot-scope="{ row: r }">
          <div>&#32;{{ all.currency_prefix }}{{ r.last }}&#32;</div>
        </template>
      </el-table-column>
    </el-table>
    <div class="total_box">
      <span style="margin-right: 10px">{{ $lang.total_receipts }}{{ all.currency_prefix }}{{ all.income ? all.income : "- " }}</span>
      <span style="margin-right: 10px">{{ $lang.aggregate_spending }}{{ all.currency_prefix }}{{ all.expenses ? all.expenses : "- " }}</span>
      <span>{{ $lang.surplus }}：{{ all.currency_prefix }}{{ all.last ? all.last : "- " }}</span>
    </div>
    <el-pagination :current-page="query.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="query.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
  </div>
</div>
</template>

<script>
// Baseline module 4ce9 in js/AnnualStatistics~31ecd969.07ecd9f1.js:1:654
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (requireModule("99af"), requireModule("b0c0"), requireModule("96cf"), requireModule("1da1")),
    s = requireModule("48fb"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.annual_income_statistics
      },
      data: function () {
        return {
          tableLoading: !1,
          tableError: "",
          chartError: "",
          total: 0,
          monthList: [this.$lang.january, this.$lang.february, this.$lang.march, this.$lang.april, this.$lang.may, this.$lang.june, this.$lang.july, this.$lang.august, this.$lang.september, this.$lang.october, this.$lang.november, this.$lang.december],
          loading: !0,
          text: "",
          currentPage: 1,
          query: {
            page: void 0,
            limit: 50
          },
          tableData: [],
          all: {},
          arrX: [],
          arrIncome: [],
          arrExpenses: [],
          myChart: void 0,
          yearOptions: []
        };
      },
      created: function () {
        this.getYearDataChart();
      },
      mounted: function () {
        var t = this;
        this.getYearData(), window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", t.resize);
        });
      },
      methods: {
        resize: function () {
          this.myChart && this.myChart.resize();
        },
        handleSizeChange: function (t) {
          this.query.limit = t, this.getYearData();
        },
        currentChange: function (t) {
          this.query.page = t, this.getYearData();
        },
        getYearDataChart: function () {
          var page = this;
          page.loading = true;
          page.chartError = '';
          return Promise.resolve().then(function () {
            return Object(s['d'])();
          }).then(function (response) {
            var payload = response && response.data,
              data = payload && payload.data;
            if (!payload || payload.status !== 200 || !data || !data.all || !data.chart || !Array.isArray(data.chart.list) || !Array.isArray(data.chart.years)) {
              throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.all = data.all;
            var series = data.chart.list.map(function (year) {
              return {
                type: 'bar',
                barGap: '0%',
                barWidth: 20,
                label: {
                  show: true,
                  position: 'top',
                  textStyle: {
                    color: '#666',
                    fontSize: 10
                  }
                },
                name: year.year + page.$lang.year,
                data: year.data,
                prefix: year.prefix
              };
            });
            page.chartFunc(1, data.chart.years, page.monthList, series);
          }).catch(function (error) {
            page.chartError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.$message.error(page.chartError);
          }).finally(function () {
            page.loading = false;
          });
        },
        chartFunc: function (t, e, a, r) {
          var n = this;
          this.myChart = this.$echarts.init(document.getElementById("yearsChart"));
          var i = {
            color: ["#3673ff", "#ff9065", "#ffcb41", "#43cb7f"],
            tooltip: {
              trigger: "axis",
              axisPointer: {
                type: "shadow"
              },
              formatter: function (t) {
                for (var e = "".concat(t[0].name, "<br>"), a = 0; a < t.length; a++) {
                  var r = t[a];
                  e += "\n                  ".concat(r.seriesName, "：").concat(n.all.currency_prefix).concat(r.data, "<br>\n                ");
                }
                return e;
              }
            },
            legend: {
              x: "100px",
              y: "30px",
              data: e
            },
            grid: {
              left: "3%",
              right: "4%",
              bottom: "3%",
              containLabel: !0
            },
            xAxis: {
              type: "category",
              data: a
            },
            yAxis: {
              type: "value",
              boundaryGap: [0, .01]
            },
            series: r
          };
          this.myChart.setOption(i, !0);
        },
        getYearData: function () {
          var page = this;
          page.tableLoading = true;
          page.tableError = '';
          return Promise.resolve().then(function () {
            return Object(s['e'])(page.query);
          }).then(function (response) {
            var payload = response && response.data,
              data = payload && payload.data;
            if (!payload || payload.status !== 200 || !data || !Array.isArray(data.year_count) || data.year_count_num == null) {
              throw new Error(payload && payload.msg || page.$lang.request_failed || '请求失败，请重试');
            }
            page.total = data.year_count_num;
            page.tableData = data.year_count;
          }).catch(function (error) {
            page.tableError = error && error.message || page.$lang.request_failed || '请求失败，请重试';
            page.tableData = [];
            page.total = 0;
            page.$message.error(page.tableError);
          }).finally(function () {
            page.tableLoading = false;
          });
        }
      },
      computed: {},
      watch: {}
    },
    c = l,
    o = (requireModule("bece"), requireModule("2877")),
    u = Object(o["a"])(c, r, n, !1, null, "6753f37b", null);
  exports["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-6753f37b">
.total_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
  font-size: 14px;
  margin-top: 15px;
}
.select_year {
  margin-bottom: 15px;
}
.charts_loading {
  height: 500px;
  -ms-flex-pack: distribute;
  justify-content: space-around;
}
.charts_loading .limit,.charts_loading {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.chart-limit {
  height: 500px;
  position: relative;
}
.chart-limit .charts_loading,.chart-limit .myChartR {
  position: absolute;
  width: 100%;
  top: 0;
}
</style>
