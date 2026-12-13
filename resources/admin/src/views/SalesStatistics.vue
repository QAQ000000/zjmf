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
    i = (a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("7ac2")),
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
  function applySearchResult(page, data) {
    if (data.status !== 200) {
      page.$message.error(data.msg);
      return;
    }
    page.tableData = data.record;
    page.total = data.total;
    page.typeOptions = data.type;
    page.loading = "hidden";
  }
  function searchParameters(page, field) {
    const parameters = { id: page.id, page: page.currentPage, limit: page.limit };
    if (field) {
      parameters[field] = page.search.input;
    }
    return parameters;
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
        async getTimetype() {
          const { data } = await u();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.timeTypeOptions = data.data.time_type;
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
        async getTopData(id, type, time, startTime) {
          this.$urlUpdate({
            id: this.id,
            timetype: this.timetype,
            start_time: this.start_time
          }, location.href, this.$route.query);
          this.topDataReady = false;
          const dates = [];
          this.start_time.forEach(date => {
            dates.push(date);
          });
          const { data } = await o(id, type, time, dates);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.today = data.today;
          this.week = data.week;
          this.month = data.month;
          this.last_month = data.last_month;
          this.topDataReady = true;
          this.changeText();
        },
        async getCharts(id) {
          const dates = [];
          this.start_time.forEach(date => {
            dates.push(Number(this.$moment(date).format("X")));
          });
          const { data } = await o(id, 2, this.timetype, dates);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.array = data.array;
          const labels = [];
          const orders = [];
          const totals = [];
          for (const label in this.array) {
            labels.push(label);
            totals.push(this.array[label].total);
            orders.push(this.array[label].ordercount);
          }
          this.chartFunc(1, labels, orders, totals);
        },
        async getTableData(id) {
          this.tableDataReady = false;
          this.tableLoading = true;
          const params = {
            id,
            page: this.currentPage,
            limit: this.limit,
            name: this.obj.name,
            pname: this.obj.pname,
            type: this.obj.type,
            start_time: this.start_time,
            time: this.timetype
          };
          const dates = [];
          this.start_time.forEach(date => {
            dates.push(date);
          });
          params.start_time = dates;
          if (dates.length) {
            dates[0] = Number(this.$moment(dates[0]).format("X"));
            dates[1] = Number(this.$moment(dates[1]).format("X"));
          }
          const { data } = await c(params);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.tableLoading = false;
            return;
          }
          this.tableLoading = false;
          this.month_commission_total = data.this_month_commission_total;
          this.month_sale_total = data.this_month_sale_total;
          this.last = data.last;
          this.ladder.turnover = data.now_ladder;
          this.tableData = data.record;
          this.total = data.total;
          this.typeOptions = data.type;
          this.tableDataReady = true;
          this.changeText();
        },
        async getUser() {
          const { data } = await m();
          if (data.is_sale === 0 || (data.is_sale === 1 && data.all_sale === 1)) {
            this.flag = true;
          } else if (data.is_sale === 1 && data.all_sale === 0) {
            this.flag = false;
          }
          this.userOptions = data.list;
          this.id = this.userOptions.length ? this.userOptions[0].id : 0;
        },
        async handleSizeChange(limit) {
          this.limit = limit;
          const id = this.id;
          this.getTableData(id);
        },
        async currentChange(page) {
          const id = this.id;
          this.currentPage = page;
          this.getTableData(id);
        },
        searchChangeType: function () {
          this.search.input = "";
        },
        async changeSearch() {
          this.obj = { id: this.id, page: this.currentPage, limit: this.limit, type: this.type };
          this.loading = "visible";
          const response = await c(this.obj);
          applySearchResult(this, response.data);
        },
        changeText: function () {
          this.tableDataReady && this.topDataReady && (1 !== this.timetype && this.timetype ? 2 === this.timetype ? this.cycleContent = this.$lang.three_months : 3 === this.timetype ? this.cycleContent = this.$lang.all : 4 === this.timetype && (this.cycleContent = this.$lang.custom) : this.cycleContent = this.$lang.this_month);
        }
      },
      async created() {
        await this.getUser();
        const search = location.href.split("searchObj")[1]
          ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1]))
          : undefined;
        if (search) {
          this.id = JSON.parse(search).id;
          this.timetype = JSON.parse(search).timetype;
          this.start_time = JSON.parse(search).start_time;
        }
        if (this.flag) {
          this.getTopData(this.id);
          this.getTableData(this.id);
          this.getCharts(this.id);
        } else {
          this.getTopData();
          this.getTableData();
          this.getCharts();
        }
        this.getTimetype();
      },
      mounted: function () {
        this.testFunc();
      },
      watch: {
        "search.input": {
          handler: function () {
            if (this.search.timer) {
              clearTimeout(this.search.timer);
            }
            this.search.timer = setTimeout(async () => {
              if (this.searchType === "") {
                this.obj = searchParameters(this);
              } else if (this.searchType === "name") {
                this.obj = searchParameters(this, "name");
              } else if (this.searchType === "pname") {
                this.obj = searchParameters(this, "pname");
              }
              this.loading = "visible";
              const response = await c(this.obj);
              applySearchResult(this, response.data);
            }, 200);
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

<style scoped data-scope="data-v-7445c629" src="./SalesStatistics/sales-statistics.css"></style>
