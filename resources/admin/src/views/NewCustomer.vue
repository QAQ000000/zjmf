<template>
<div>
  <h5>{{ $lang.new_customer_hint }}&#32;</h5>
  <el-row :style='{   marginBottom: "10px" }'>
    <div class="my--col">
      <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_year" clearable="" @change="getMonth" v-model="query.year">
        <el-option v-for="(t, e) in yearOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
      </el-select>
    </div>
    <div class="my--col">
      <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_month" clearable="" v-model="query.month">
        <el-option v-for="(t, e) in monthOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
      </el-select>
    </div>
    <div class="my--col my--col_btn">
      <el-button :disabled="!query.month || !query.year" type="primary" size="small" @click="getNewClient">{{ $lang.search }}&#32;</el-button>
    </div>
  </el-row>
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
    <div class="mayChartR clearfix"></div>
    <div class="chart" style="height: 500px" id="myCanvas"></div>
  </div>
  <el-table style="width: 100%" :data="tableData" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="day_string" :label="$lang.date"></el-table-column>
    <el-table-column prop="new_clients_count" :label="$lang.new_client"></el-table-column>
    <el-table-column prop="new_order_count" :label="$lang.new_order_form"></el-table-column>
    <el-table-column prop="complete_order_count" :label="$lang.accomplish_order_form"></el-table-column>
    <el-table-column prop="new_ticket_count" :label="$lang.new_work_order"></el-table-column>
    <el-table-column prop="reply_ticket_count" :label="$lang.replied_work_order"></el-table-column>
    <el-table-column prop="cancel_requests_count" :label="$lang.cancel_request"></el-table-column>
  </el-table>
</div>
</template>

<script>
// Baseline module 6e88 in js/NewCustomer~f71cff67.a3ae389e.js:1:649
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("96cf"), a("1da1")),
    l = a("48fb"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.new_client
      },
      data: function () {
        return {
          tableLoading: !1,
          monthNum: 0,
          loading: !0,
          timeSelect: {
            multiple: !1,
            label: "name",
            children: "months"
          },
          tableData: [],
          query: {
            year: "",
            month: parseInt(this.$moment().format("MM")),
            data: []
          },
          monthList: [this.$lang.january, this.$lang.february, this.$lang.march, this.$lang.april, this.$lang.may, this.$lang.june, this.$lang.july, this.$lang.august, this.$lang.september, this.$lang.october, this.$lang.november, this.$lang.december],
          yearOptions: [],
          monthOptions: []
        };
      },
      created: function () {},
      mounted: function () {
        var t = this;
        this.chartFunc(1, [], [], []), this.getNewClient(), this.getMonth(), window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", t.resize);
        });
      },
      methods: {
        getMonth: function () {
          this.monthNum = parseInt(this.query.year) === parseInt(this.$moment().format("YYYY")) ? parseInt(this.$moment().format("MM")) : 12, this.monthOptions = [];
          for (var t = 0; t < this.monthNum; t++) {
            var e = this.monthList[t],
              a = {
                value: t + 1,
                label: e
              };
            this.monthOptions.push(a);
          }
        },
        resize: function () {
          this.myChart.resize();
        },
        chartFunc: function (t, e, a, n) {
          this.myChart = this.$echarts.init(document.getElementById("myCanvas"));
          var r = {
            tooltip: {
              show: !0,
              backgroundColor: "#fff",
              borderColor: "#eee",
              showContent: !0,
              extraCssText: "box-shadow: 0 1px 9px rgba(0, 0, 0, 0.1);",
              textStyle: {
                color: "#1e1e2d",
                textBorderWidth: 1
              },
              trigger: "axis",
              axisPointer: {
                color: "#D9DAEA"
              }
            },
            grid: {
              left: "2%",
              right: "2%",
              bottom: "10%",
              top: "10%",
              containLabel: !0
            },
            color: ["#007bfc", "#3fbf70"],
            xAxis: {
              splitLine: {
                show: !1
              },
              axisLine: {
                lineStyle: {
                  color: "#333"
                }
              },
              axisTick: {
                show: !1
              },
              type: "category",
              boundaryGap: !1,
              data: e
            },
            yAxis: [{
              name: this.$lang.new_client,
              type: "value",
              axisTick: {
                show: !1
              },
              axisLine: {
                lineStyle: {
                  color: "#999"
                }
              }
            }, {
              name: this.$lang.accomplish_order_form,
              type: "value",
              splitLine: {
                show: !1
              },
              axisLine: {
                lineStyle: {
                  color: "#999"
                }
              }
            }],
            series: [{
              name: this.$lang.new_client,
              type: "line",
              smooth: !0,
              data: a
            }, {
              name: this.$lang.accomplish_order_form,
              type: "line",
              smooth: !0,
              data: n,
              yAxisIndex: 1
            }]
          };
          this.myChart.setOption(r, !0);
        },
        getNewClient: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, t.loading = !0, e.next = 4, Object(l["b"])(t.query);
                case 4:
                  a = e.sent, n = a.data, t.query.year = n.data.new_client_years_group[n.data.new_client_years_group.length - 1].value, t.tableData = n.data.client_data, t.yearOptions = n.data.new_client_years_group, t.tableLoading = !1, t.creatEchart();
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatEchart: function () {
          var t = [],
            e = [],
            a = [];
          for (var n in this.tableData) t.push(this.tableData[n].day_string), e.push(this.tableData[n].new_clients_count), a.push(this.tableData[n].complete_order_count);
          this.loading = !1, this.chartFunc(1, t, e, a);
        }
      },
      computed: {},
      watch: {
        "query.year": {
          handler: function (t, e) {
            this.getMonth();
          },
          deep: !0
        }
      }
    },
    o = s,
    c = (a("7f7c"), a("2877")),
    u = Object(c["a"])(o, n, r, !1, null, "49cc0dc0", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-49cc0dc0">
.select {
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
.my--col {
  width: 150px;
  display: inline-block;
  margin-right: 10px;
}
@media screen and (max-width:680px) {
  .my--col {
    width: 130px;
    margin-right: 10px;
    margin-bottom: 5px;
  }
  .my--col_btn {
    text-align: left;
  }
}
</style>
