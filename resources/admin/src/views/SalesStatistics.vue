<template>
<div class="sales">
  <el-row>
    <el-col>
      <h2 :style='{   display: "inline",   marginRight: "20px" }'>{{ $lang.my_performance }}</h2>
      <h5 class="mt-10">{{ $lang.view_sale_performance }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
      <el-select v-if="flag" :style="{   width: selectWidth }" size="small" :placeholder="$lang.select_personnel" @change="changeSelect" v-model="id">
        <el-option v-for="(t, e) in userOptions" :key="e" :label="t.user_nickname" :value="t.id" :disabled="t.disabled"></el-option>
      </el-select>
      <el-select class="ml-10 mr-10" :style='{   width: "200px" }' size="small" :placeholder="$lang.select_time" @change="clearTime" v-model="timetype">
        <el-option v-for="(t, e) in timeTypeOptions" :key="e" :label="t.name" :value="t.nextduedate"></el-option>
      </el-select>
      <el-date-picker v-if="4 === timetype" class="mr-10" size="small" type="datetimerange" range-separator="-" :start-placeholder="$lang.start_time" :end-placeholder="$lang.end_time" value-format="timestamp" v-model="start_time"></el-date-picker>
      <el-button size="small" type="primary" @click="topSearch">{{ $lang.search }}</el-button>
    </el-col>
  </el-row>
  <el-divider></el-divider>
  <div v-if="false === topDataReady &amp;&amp; false === tableDataReady" class="loading_wrapper">
    <Loading></Loading>
  </div>
  <div v-else class="msg">
    <div class="msg_item">
      <div class="msg_item_text">&#32;{{ cycleContent }}{{ $lang.results }}：<br><br><span style="font-weight: bold">{{ month_sale_total ? parseFloat(month_sale_total).toFixed(2) : "-" }}{{ ladder.turnover.suffix }}</span></div>
      <div class="msg_item_text">
        <div>{{ cycleContent }}{{ $lang.order_form }}：<br><br>{{ month.ordercountsum }}{{ $lang.an }}</div>
      </div>
      <div class="msg_item_text">
        <div>{{ $lang.to_be_paid }}：<br><br>{{ month.ordercountun }}{{ $lang.an }}</div>
      </div>
      <div class="msg_item_text">
        <div>{{ $lang.pay_have }}：<br><br>{{ month.ordercount }}{{ $lang.an }}</div>
      </div>
      <div class="msg_item_text">{{ $lang.last_month_performance }}：<br><br>&#32;{{ last_month.total }}{{ ladder.turnover.suffix }}&#32;</div>
      <div class="msg_item_text">{{ $lang.last_month_order }}：<br><br>&#32;{{ last_month.ordercount }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.to_be_paid }}：<br><br>&#32;{{ last_month.ordercountun }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.pay_have }}：<br><br>&#32;{{ last_month.ordercount }}{{ $lang.an }}&#32;</div>
    </div>
    <div class="msg_item">
      <div class="msg_item_text">{{ $lang.today_order }}：<br><br>&#32;{{ today.ordercountsum }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.to_be_paid }}：<br><br>&#32;{{ today.ordercountun }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.pay_have }}：<br><br>&#32;{{ today.ordercount }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.today_result }}：<br><br>&#32;{{ today.total }}{{ ladder.turnover.suffix }}&#32;</div>
      <div class="msg_item_text">{{ $lang.week_order }}：<br><br>&#32;{{ week.ordercountsum }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.to_be_paid }}：<br><br>&#32;{{ week.ordercountun }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.pay_have }}：<br><br>&#32;{{ week.ordercount }}{{ $lang.an }}&#32;</div>
      <div class="msg_item_text">{{ $lang.week_result }}：<br><br>&#32;{{ week.total }}{{ ladder.turnover.suffix }}&#32;</div>
    </div>
    <div class="msg_item_sp">
      <div class="msg_item_text">&#32;{{ $lang.at_present }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.sale_have_reached_X_turnover }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/sales-management" }' target="_blank"><el-link type="primary">{{ $lang.head_sale_management }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover> ：<br><br>&#32;{{ Boolean(ladder.turnover) ? null === ladder.turnover.bates ? $lang.the_default : ladder.turnover.turnover + $lang.turnover + "," + $lang.add + ladder.turnover.bates + "%" : "" }}&#32;</div>
      <div class="msg_item_text">&#32;{{ cycleContent }}{{ $lang.commission_total }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.month_commission_amount }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover> ：<br><br><span>{{ Boolean(month_commission_total) ? month_commission_total + ladder.turnover.suffix : $lang.no }}</span></div>
      <div class="msg_item_text">&#32;{{ $lang.next_level }}：<br><br>&#32;{{ Boolean(last.bates) ? last.turnover + $lang.turnover + "," + $lang.add + last.bates + "%" : $lang.no }}&#32;</div>
      <div></div>
    </div>
  </div>
  <div class="chart-limit">
    <div class="chart" id="myCanvas"></div>
  </div>
  <div class="tcTitle">
    <div class="tcLimit" style="margin-bottom: 15px">
      <span class="tcH2">{{ $lang.commission_subsidiary }}</span>
      <el-popover placement="top-start" title="" width="200" trigger="hover">
        <el-row>
          <el-col :span="24">{{ $lang.statistic_commission_amount }}</el-col>
        </el-row>
        <i class="el-icon-question blue_qus" slot="reference"></i>
      </el-popover>
    </div>
    <div>
      <el-row class="tcRow" style="max-width: 380px">
        <el-col :style='{   height: "32px",   display: "flex",   alignItems: "center",   visibility: loading }' :span="2">
          <el-tooltip class="item" effect="light" :content="$lang.load_data" placement="top">
            <div class="loading_box">
              <div class="loading_inner">
                <div></div>
                <div></div>
                <div>
                  <div></div>
                </div>
                <div>
                  <div></div>
                </div>
              </div>
            </div>
          </el-tooltip>
        </el-col>
        <el-col :span="12">
          <el-select :style='{   width: "100%",   marginRight: "15px" }' size="small" :placeholder="$lang.please_select_a_condition" clearable="" @change="searchChangeType" v-model="searchType">
            <el-option v-for="(t, e) in selectOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
          </el-select>
        </el-col>
        <el-col :style='{   opacity: "0" }' :span="1">.</el-col>
        <el-col v-if='"type" === searchType' :span="11">
          <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_type" clearable="" @change="changeSearch" v-model="type">
            <el-option v-for="(t, e) in typeOptions" :key="e" :label="t.label" :value="t.name" :disabled="t.disabled"></el-option>
          </el-select>
        </el-col>
        <el-col v-else :span="9">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_search" clearable="" v-model="search.input"></el-input>
        </el-col>
      </el-row>
    </div>
  </div>
  <el-table style="width: 100%" :data="tableData">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="username" :label="$lang.client">
      <template slot-scope="{ row: s }">
        <div>
          <router-link :to="s.username.to" class="el-link el-link--primary is-underline">
            <span class="el-link--inner" style="display: block; height: 24px; line-height: 24px">{{ s.username.text }}</span>
          </router-link>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="name" :label="$lang.product" width="400px">
      <template slot-scope="scope">
        <span v-show="!scope.row.child.length"></span>
        <el-popover v-if="scope.row.child.length" trigger="hover" placement="right" width="400">
          <table style="border-spacing: 0">
            <thead>
              <tr>
                <th class="popover_table_th1">{{ $lang.name_designation }}</th>
                <th class="popover_table_th2">{{ $lang.sum }}</th>
                <th class="popover_table_th3">{{ $lang.commission }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(e, s) in scope.row.child" :key="s" class="popover_table_tr">
                <td class="popover_table_th1">
                  <div>
                    <router-link v-if="e.type.to" :to="e.type.to" class="el-link el-link--primary is-underline">
                      <span class="el-link--inner" style="display: block; height: 24px; line-height: 24px">{{ e.type.text }}</span>
                    </router-link>
                    <span v-else>{{ e.type.text }}</span>
                  </div>
                </td>
                <td class="popover_table_th2">{{ e.amount }}</td>
                <td class="popover_table_th3">{{ e.batesamount }}{{ e.suffix }}</td>
              </tr>
            </tbody>
          </table>
          <div class="name-wrapper" slot="reference">
            <div>
              <router-link :to="scope.row.name.to" class="el-link el-link--primary is-underline">
                <span class="el-link--inner" style="display: block; height: 24px; line-height: 24px">{{ scope.row.name.text }}</span>
              </router-link>
            </div>
          </div>
        </el-popover>
        <div v-else class="name-wrapper">
          <div>
            <router-link :to="scope.row.name.to" class="el-link el-link--primary is-underline">
              <span class="el-link--inner" style="display: block; height: 24px; line-height: 24px">{{ scope.row.name.text }}</span>
            </router-link>
          </div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="amount" :label="$lang.sum">
      <template slot-scope="{ row: s }">
        <span v-if="s.refound">&#32;{{ s.amount }}&#32;<el-tooltip class="item" effect="light" placement="right"><div slot="content">{{ $lang.have_a_refund }}<br>{{ $lang.sum }}{{ s.refound }}{{ s.suffix }}</div><span class="red"><i class="el-icon-error"></i></span></el-tooltip></span>
        <span v-else>&#32;{{ s.amount }}&#32;</span>
      </template>
    </el-table-column>
    <el-table-column prop="invoice_id" :label="$lang.bill_number"></el-table-column>
    <el-table-column prop="pay_time" :label="$lang.Bill_time"></el-table-column>
    <el-table-column prop="batesamount" :label="$lang.commission"></el-table-column>
    <el-table-column prop="type" :label="$lang.type" width="140" align="center"></el-table-column>
  </el-table>
  <el-pagination :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 27cf in js/SalesStatistics~31ecd969.2f3070b2.js:1:261
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var s = __adminRender0,
    r = __adminStaticRenderFns0,
    n = (a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    i = a("7ac2"),
    l = a("a27e");
  function o(t, e, a, s) {
    return Object(l["a"])({
      url: "sale/sale_statistics",
      params: {
        id: t,
        type: e,
        time: a,
        start_time: s
      }
    });
  }
  function c(t) {
    return Object(l["a"])({
      url: "sale/sale_records",
      method: "post",
      data: t
    });
  }
  function m() {
    return Object(l["a"])({
      url: "sale/sale_users"
    });
  }
  function u() {
    return Object(l["a"])({
      url: "sale/get_timetype"
    });
  }
  var d = {
      metaInfo: {
        title: window.zjmf_cw_lang.my_performance
      },
      components: {
        Loading: i["a"]
      },
      data: function () {
        return {
          topDataReady: !1,
          tableDataReady: !1,
          cycleContent: this.$lang.this_month,
          tableLoading: !1,
          month_commission_total: void 0,
          month_sale_total: void 0,
          loading: "hidden",
          search: {
            input: "",
            timer: null
          },
          searchType: "",
          type: "",
          typeOptions: [],
          selectOptions: [{
            label: this.$lang.name,
            value: "name"
          }, {
            label: this.$lang.goods,
            value: "pname"
          }, {
            label: this.$lang.type,
            value: "type"
          }],
          obj: {},
          selectWidth: window.document.body.clientWidth > 768 ? "13%" : "60%",
          array: [],
          variant: "primary",
          value: 75,
          xNameArray: [],
          inValArray: [],
          outValArray: [],
          flag: !1,
          id: void 0,
          userID: void 0,
          today: {},
          week: {},
          month: {},
          last: {},
          last_month: {},
          ladder: {
            turnover: {
              bates: 0,
              turnover: 0
            }
          },
          tableData: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          userOptions: [],
          timeTypeOptions: [],
          timetype: void 0,
          start_time: []
        };
      },
      methods: {
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/660.html");
        },
        clearTime: function () {
          this.start_time = [];
        },
        topSearch: function () {
          this.last = {}, this.flag ? (this.getTopData(this.id, 1, this.timetype, this.start_time), this.getTableData(this.id), this.getCharts(this.id)) : (this.getTopData(), this.getTableData(), this.getCharts());
        },
        getTimetype: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, u();
                case 2:
                  if (a = e.sent, s = a.data, 200 === s.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(s.msg), e.abrupt("return");
                case 7:
                  t.timeTypeOptions = s.data.time_type;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        chartFunc: function (t, e, s, r) {
          var n = a("313e"),
            i = n.init(document.getElementById("myCanvas")),
            l = {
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
                left: "3%",
                right: "3%",
                bottom: "10%",
                top: "20%",
                containLabel: !0
              },
              color: ["#007bfc", "#3fbf70"],
              xAxis: {
                splitLine: {
                  show: !1
                },
                axisLine: {
                  lineStyle: {
                    color: "#1e1e2d"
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
                name: this.$lang.order_form,
                type: "value",
                axisTick: {
                  show: !1
                }
              }, {
                name: this.$lang.turnover,
                type: "value",
                splitLine: {
                  show: !1
                }
              }],
              series: [{
                name: this.$lang.order_form,
                type: "line",
                smooth: !0,
                data: s
              }, {
                name: this.$lang.turnover,
                type: "line",
                smooth: !0,
                data: r,
                yAxisIndex: 1
              }]
            };
          i.setOption(l, !0), window.onresize = function () {
            i.resize();
          };
        },
        testFunc: function () {
          this.chartFunc(1, this.xNameArray, this.inValArray, this.outValArray);
        },
        changeSelect: function () {
          this.last = {}, this.flag ? (this.getTopData(this.id), this.getTableData(this.id), this.getCharts(this.id)) : (this.getTopData(), this.getTableData(), this.getCharts());
        },
        getTopData: function (t, e, a, s) {
          var r = this;
          return Object(n["a"])(regeneratorRuntime.mark(function s() {
            var n, i, l;
            return regeneratorRuntime.wrap(function (s) {
              while (1) switch (s.prev = s.next) {
                case 0:
                  return r.$urlUpdate({
                    id: r.id,
                    timetype: r.timetype,
                    start_time: r.start_time
                  }, location.href, r.$route.query), r.topDataReady = !1, n = [], r.start_time.forEach(function (t) {
                    n.push(t);
                  }), s.next = 6, o(t, e, a, n);
                case 6:
                  if (i = s.sent, l = i.data, 200 === l.status) {
                    s.next = 11;
                    break;
                  }
                  return r.$message.error(l.msg), s.abrupt("return");
                case 11:
                  r.today = l.today, r.week = l.week, r.month = l.month, r.last_month = l.last_month, r.topDataReady = !0, r.changeText();
                case 17:
                case "end":
                  return s.stop();
              }
            }, s);
          }))();
        },
        getCharts: function (t) {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var s, r, n, i, l, c, m;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return s = [], e.start_time.forEach(function (t) {
                    s.push(Number(e.$moment(t).format("X")));
                  }), a.next = 4, o(t, 2, e.timetype, s);
                case 4:
                  if (r = a.sent, n = r.data, 200 === n.status) {
                    a.next = 9;
                    break;
                  }
                  return e.$message.error(n.msg), a.abrupt("return");
                case 9:
                  for (m in e.array = n.array, i = [], l = [], c = [], e.array) i.push(m), c.push(e.array[m].total), l.push(e.array[m].ordercount);
                  e.chartFunc(1, i, l, c);
                case 15:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getTableData: function (t) {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var s, r, n, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.tableDataReady = !1, e.tableLoading = !0, s = {
                    id: t,
                    page: e.currentPage,
                    limit: e.limit,
                    name: e.obj.name,
                    pname: e.obj.pname,
                    type: e.obj.type,
                    start_time: e.start_time,
                    time: e.timetype
                  }, r = [], e.start_time.forEach(function (t) {
                    r.push(t);
                  }), s.start_time = r, 0 != s.start_time.length && (s.start_time[0] = Number(e.$moment(s.start_time[0]).format("X")), s.start_time[1] = Number(e.$moment(s.start_time[1]).format("X"))), a.next = 9, c(s);
                case 9:
                  if (n = a.sent, i = n.data, 200 === i.status) {
                    a.next = 15;
                    break;
                  }
                  return e.$message.error(i.msg), e.tableLoading = !1, a.abrupt("return");
                case 15:
                  e.tableLoading = !1, e.month_commission_total = i.this_month_commission_total, e.month_sale_total = i.this_month_sale_total, e.last = i.last, e.ladder.turnover = i.now_ladder, e.tableData = i.record, e.total = i.total, e.typeOptions = i.type, e.tableDataReady = !0, e.changeText();
                case 25:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getUser: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, m();
                case 2:
                  a = e.sent, s = a.data, 0 === s.is_sale || 1 === s.is_sale && 1 === s.all_sale ? t.flag = !0 : 1 === s.is_sale && 0 === s.all_sale && (t.flag = !1), t.userOptions = s.list, t.id = t.userOptions.length ? t.userOptions[0].id : 0;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  e.limit = t, s = e.id, e.getTableData(s);
                case 3:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange: function (t) {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  s = e.id, e.currentPage = t, e.getTableData(s);
                case 3:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        searchChangeType: function () {
          this.search.input = "";
        },
        changeSearch: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.obj = {
                    id: t.id,
                    page: t.currentPage,
                    limit: t.limit,
                    type: t.type
                  }, t.loading = "visible", e.next = 4, c(t.obj);
                case 4:
                  a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : (t.tableData = s.record, t.total = s.total, t.typeOptions = s.type, t.loading = "hidden");
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        changeText: function () {
          this.tableDataReady && this.topDataReady && (1 !== this.timetype && this.timetype ? 2 === this.timetype ? this.cycleContent = this.$lang.three_months : 3 === this.timetype ? this.cycleContent = this.$lang.all : 4 === this.timetype && (this.cycleContent = this.$lang.custom) : this.cycleContent = this.$lang.this_month);
        }
      },
      created: function () {
        var t = this;
        return Object(n["a"])(regeneratorRuntime.mark(function e() {
          var a;
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                return e.next = 2, t.getUser();
              case 2:
                a = location.href.split("searchObj")[1] ? t.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0, a && (t.id = JSON.parse(a).id, t.timetype = JSON.parse(a).timetype, t.start_time = JSON.parse(a).start_time), t.flag ? (t.getTopData(t.id), t.getTableData(t.id), t.getCharts(t.id)) : (t.getTopData(), t.getTableData(), t.getCharts()), t.getTimetype();
              case 6:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      },
      mounted: function () {
        this.testFunc();
      },
      watch: {
        "search.input": {
          handler: function () {
            var t = this;
            this.search.timer && clearTimeout(this.search.timer), this.search.timer = setTimeout(Object(n["a"])(regeneratorRuntime.mark(function e() {
              var a, s;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    return "" === t.searchType ? t.obj = {
                      id: t.id,
                      page: t.currentPage,
                      limit: t.limit
                    } : "name" === t.searchType ? t.obj = {
                      id: t.id,
                      page: t.currentPage,
                      limit: t.limit,
                      name: t.search.input
                    } : "pname" === t.searchType && (t.obj = {
                      id: t.id,
                      page: t.currentPage,
                      limit: t.limit,
                      pname: t.search.input
                    }), t.loading = "visible", e.next = 4, c(t.obj);
                  case 4:
                    a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : (t.tableData = s.record, t.total = s.total, t.typeOptions = s.type, t.loading = "hidden");
                  case 7:
                  case "end":
                    return e.stop();
                }
              }, e);
            })), 200);
          },
          deep: !0
        }
      }
    },
    p = d,
    _ = (a("10f8"), a("2877")),
    h = Object(_["a"])(p, s, r, !1, null, "7445c629", null);
  e["default"] = h.exports;
}
</script>

<style scoped data-scope="data-v-7445c629">
.loading_wrapper {
  width: 100%;
  height: auto;
  -webkit-box-shadow: 0 2px 12px rgba(0,0,0,.2);
  box-shadow: 0 2px 12px rgba(0,0,0,.2);
}
.name-wrapper {
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.tcLimit {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.msg {
  margin-top: 20px;
  display: grid;
  grid-template-columns: repeat(auto-fit,minmax(330px,1fr));
  gap: 0 40px;
  font-size: 14px;
  overflow: auto;
}
.msg .msg_item {
  height: 250px;
  -webkit-box-shadow: 0 2px 12px rgba(0,0,0,.2);
  box-shadow: 0 2px 12px rgba(0,0,0,.2);
  border-radius: 8px;
  display: grid;
  grid-template-columns: 1fr 1fr 1fr 1fr;
  gap: 20px 20px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 30px 20px;
  position: relative;
  margin-bottom: 25px;
}
.msg .msg_item:after {
  content: "";
  width: 95%;
  height: 1px;
  position: absolute;
  left: 50%;
  top: 47%;
  -webkit-transform: translateX(-50%);
  transform: translateX(-50%);
  background-color: #d5d5d5;
}
.msg .msg_item_sp {
  height: 250px;
  -webkit-box-shadow: 0 2px 12px rgba(0,0,0,.2);
  box-shadow: 0 2px 12px rgba(0,0,0,.2);
  border-radius: 8px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px 20px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 30px 20px;
  position: relative;
}
.msg .msg_item_sp:after {
  content: "";
  width: 95%;
  height: 1px;
  position: absolute;
  left: 50%;
  top: 47%;
  -webkit-transform: translateX(-50%);
  transform: translateX(-50%);
  background-color: #d5d5d5;
}
.sales::v-deep .el-table__indent {
  padding: 10px !important;
}
.sales::v-deep .cell {
  padding-left: 10 !important;
}
.sales .cell>div {
  display: inline-block;
}
.chart {
  height: 400px;
}
.chart-limit {
  margin: 30px 0;
  -webkit-box-shadow: 0 2px 12px rgba(0,0,0,.2);
  box-shadow: 0 2px 12px rgba(0,0,0,.2);
  border-radius: 2px;
}
.red {
  color: #f56c6c;
}
.popover_table_th1 {
  width: 400px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_th2,.popover_table_th3 {
  width: 100px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_tr:hover {
  background-color: #f5f7fa !important;
}
.tcH2 {
  font-size: 24px;
  color: #333;
  font-weight: 700;
}
.tcTitle {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
@-webkit-keyframes loading_inner {
  0% {
    -webkit-transform: rotate(0);
    transform: rotate(0);
  }
  to {
    -webkit-transform: rotate(1turn);
    transform: rotate(1turn);
  }
}
@keyframes loading_inner {
  0% {
    -webkit-transform: rotate(0);
    transform: rotate(0);
  }
  to {
    -webkit-transform: rotate(1turn);
    transform: rotate(1turn);
  }
}
.loading_inner div {
  -webkit-box-sizing: border-box !important;
  box-sizing: border-box !important;
}
.loading_inner>div {
  position: absolute;
  width: 72px;
  height: 72px;
  top: 14px;
  left: 14px;
  border-radius: 50%;
  border: 8px solid #000;
  border-color: #007bfc transparent #007bfc transparent;
  -webkit-animation: loading_inner 1s linear infinite;
  animation: loading_inner 1s linear infinite;
}
.loading_inner>div:nth-child(2),.loading_inner>div:nth-child(4) {
  width: 54px;
  height: 54px;
  top: 23px;
  left: 23px;
  animation: loading_inner 1s linear infinite reverse;
}
.loading_inner>div:nth-child(2) {
  border-color: transparent #3fbf70 transparent #3fbf70;
}
.loading_inner>div:nth-child(3) {
  border-color: transparent;
}
.loading_inner>div:nth-child(3) div {
  position: absolute;
  width: 100%;
  height: 100%;
  -webkit-transform: rotate(45deg);
  transform: rotate(45deg);
}
.loading_inner>div:nth-child(3) div:after,.loading_inner>div:nth-child(3) div:before {
  content: "";
  display: block;
  position: absolute;
  width: 8px;
  height: 8px;
  top: -8px;
  left: 24px;
  background: #ddbcbe;
  border-radius: 50%;
  -webkit-box-shadow: 0 64px 0 0 #007bfc;
  box-shadow: 0 64px 0 0 #007bfc;
}
.loading_inner>div:nth-child(3) div:after {
  left: -8px;
  top: 24px;
  -webkit-box-shadow: 64px 0 0 0 #007bfc;
  box-shadow: 64px 0 0 0 #007bfc;
}
.loading_inner>div:nth-child(4) {
  border-color: transparent;
}
.loading_inner>div:nth-child(4) div {
  position: absolute;
  width: 100%;
  height: 100%;
  -webkit-transform: rotate(45deg);
  transform: rotate(45deg);
}
.loading_inner>div:nth-child(4) div:after,.loading_inner>div:nth-child(4) div:before {
  content: "";
  display: block;
  position: absolute;
  width: 8px;
  height: 8px;
  top: -8px;
  left: 15px;
  background: #3fbf70;
  border-radius: 50%;
  -webkit-box-shadow: 0 46px 0 0 #3fbf70;
  box-shadow: 0 46px 0 0 #3fbf70;
}
.loading_inner>div:nth-child(4) div:after {
  left: -8px;
  top: 15px;
  -webkit-box-shadow: 46px 0 0 0 #3fbf70;
  box-shadow: 46px 0 0 0 #3fbf70;
}
.loading_box {
  width: 24px;
  height: 24px;
  display: inline-block;
  overflow: hidden;
  background: #fff;
}
.loading_inner {
  width: 100%;
  height: 100%;
  position: relative;
  -webkit-transform: translateZ(0) scale(.24);
  transform: translateZ(0) scale(.24);
  -webkit-backface-visibility: hidden;
  backface-visibility: hidden;
  -webkit-transform-origin: 0 0;
  transform-origin: 0 0;
}
.loading_inner div {
  -webkit-box-sizing: content-box;
  box-sizing: content-box;
}
@media screen and (max-width:600px) {
  .tcRow {
    width: 100%;
  }
  .tcLimit {
    margin-bottom: 15px;
  }
  .tcTitle {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
  }
}
</style>
