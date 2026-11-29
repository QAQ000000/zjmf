<template>
<div class="box">
  <el-row class="header-box">
    <el-col :xs="24" :sm="12">{{ $lang.howdy }}，{{ userInfo.user_nickname || "" }}！{{ $lang.today }}，{{ nowTime }}，{{ nowWeek }}</el-col>
    <el-col v-if="!dataLoading" class="tar" :xs="24" :sm="12">
      <span>{{ $lang.current_version }}：{{ pageData.install_version }} （{{ $lang.latest_version }}：{{ pageData.last_version }}）</span>
      <router-link v-if="!hideUpdate" :to='{   name: "systemMessage" }'>
        <el-button class="header-box-updata" type="text">{{ $lang.update }}</el-button>
      </router-link>
      <el-popover placement="bottom" width="150" trigger="hover">
        <div class="tac cursor-pointer" style="background: #ebf1ff; padding: 5px 0; border-radius: 2px" @click="defaultModules">{{ $lang.restore_default }}</div>
        <el-checkbox-group @change="toolChange" v-model="checkTools">
          <el-checkbox v-for="(e, a) in modules" :key="a" class="mt-5 mb-5" style="margin-right: 0" :label="e.id">{{ e.desc }}</el-checkbox>
        </el-checkbox-group>
        <i class="el-icon-s-tools tool ml-20" slot="reference"></i>
      </el-popover>
    </el-col>
  </el-row>
  <el-row v-if="pageData.diff_run_time &gt; 300" class="header-tips mb-20">
    <el-col class="tips pl-20" :span="24">{{ $lang.automatic_task_state }}&#32;<span style="color: red">{{ $lang.abnormity }}</span>&#32;{{ $lang.last_mission_end_time }}：{{ $moment(1e3 * pageData.cron_last_run_time_over).format("lll") }}&#32;</el-col>
  </el-row>
  <el-row class="content" style="margin: 0" :gutter="20">
    <el-col v-for="(e, n) in showModules" :key='"modules" + n' class="mb-20" :xs="24" :sm='"trade" === e.name ? 16 : 8'>
      <el-card style="min-height: 206px">
        <el-row>
          <el-col class="content-module-title" :span="12">
            <router-link v-if='"system_log" === e.name' style="color: #333" :to='{   name: "systemLog" }'>&#32;{{ e.desc }}&#32;</router-link>
            <span v-else>{{ e.desc }}</span>
          </el-col>
          <el-col class="tar" :span="12">
            <span style="font-size: 16px" @mouseleave="e.show_more = false">
              <i v-if="e.show_more" class="el-icon-refresh cursor-pointer mr-5" @click="getBaseInfo(e.name)"></i>
              <i v-if="e.show_more" class="el-icon-rank cursor-grabbing mr-5"></i>
              <i v-if="e.show_more" class="el-icon-delete cursor-pointer mr-20" @click="removeModule(e.id)"></i>
              <i v-if="!e.show_more" class="el-icon-more cursor-pointer" @click="e.show_more = true"></i>
            </span>
          </el-col>
        </el-row>
        <el-row v-if='"income" === e.name' class="content-module-income">
          <el-col class="module-body-today mt-20" :xs="24" :md="12">
            <div class="income">&#32;{{ pageData.modules.income.todaytotal ? Number(pageData.modules.income.todaytotal).toFixed(2) : 0 }}</div>
            <div class="label">{{ $lang.today_income }}</div>
          </el-col>
          <el-col class="module-body-7days mt-20" :xs="24" :md="12">
            <div class="income">&#32;{{ pageData.modules.income.thismonth ? Number(pageData.modules.income.thismonth).toFixed(2) : 0 }}</div>
            <div class="label">{{ $lang.month_income }}</div>
          </el-col>
          <el-col class="module-body-month mt-20 mb-10" :xs="24" :md="12">
            <div class="income">&#32;{{ pageData.modules.income.toyear ? Number(pageData.modules.income.toyear).toFixed(2) : 0 }}</div>
            <div class="label">{{ $lang.year_income }}</div>
          </el-col>
          <el-col class="module-body-total mt-20 mb-10" :xs="24" :md="12">
            <div class="income">&#32;{{ pageData.modules.income.amounts ? Number(pageData.modules.income.amounts).toFixed(2) : 0 }}</div>
            <div class="label">{{ $lang.total_income }}</div>
          </el-col>
        </el-row>
        <el-row v-if='"order" === e.name' class="content-module-order">
          <el-col class="module-body-order mt-20" :xs="12" :md="6">
            <div class="order-view" @click='toOrder("day", "Paid")'>
              <div class="label">{{ $lang.order_paid_today }}</div>
              <div class="num mt-10">{{ pageData.modules.order.today_paid_order_count }}</div>
              <div class="total mt-10">{{ $lang.blanket_order }}: {{ pageData.modules.order.today_total_order_count }}{{ $lang.every }}</div>
            </div>
          </el-col>
          <el-col class="module-body-order mt-20" :xs="12" :md="6">
            <div class="order-view" @click='toOrder("month", "Paid")'>
              <div class="label">{{ $lang.order_has_been_paid_month }}</div>
              <div class="num mt-10">{{ pageData.modules.order.tomonth_paid_order_count }}</div>
              <div class="total mt-10">{{ $lang.blanket_order }}: {{ pageData.modules.order.tomonth_total_order_count }}{{ $lang.every }}</div>
            </div>
          </el-col>
          <el-col class="module-body-order mt-20" :xs="12" :md="6">
            <div class="order-view" @click='toOrder("sevenDay", "Paid")'>
              <div class="label">{{ $lang.paid_order_last_seven_days }}</div>
              <div class="num mt-10">{{ pageData.modules.order.latest_7_paid_order_count }}</div>
              <div class="total mt-10">{{ $lang.blanket_order }}: {{ pageData.modules.order.latest_7_total_order_count }}{{ $lang.every }}</div>
            </div>
          </el-col>
          <el-col class="module-body-order mt-20" :xs="12" :md="6">
            <div class="order-view" @click='toOrder("sevenDay", "Unpaid")'>
              <div class="label">{{ $lang.pending_orders_nearly_seven_days }}</div>
              <div class="num mt-10">{{ pageData.modules.order.latest_7_waiting_paid_order_count }}</div>
              <div class="total mt-10">{{ $lang.blanket_order }}: {{ pageData.modules.order.latest_7_total_order_count }}{{ $lang.every }}</div>
            </div>
          </el-col>
        </el-row>
        <el-row v-if='"todo" === e.name' class="content-module-commission">
          <el-col class="module-body-commission mt-20" :xs="24" :md="12">
            <router-link :to='{   name: "supportTicket" }'>
              <div class="commission-box mr-10">
                <div class="label" :style='{   backgroundColor: "#0089f0" }'>
                  <i class="custom el-icon-s-order"></i>
                </div>
                <div class="ml-20 cont">
                  <div class="num ">{{ pageData.modules.todo.waiting_ticket_count }}</div>
                  <div class="total ">{{ $lang.pending_work_order }}</div>
                </div>
              </div>
            </router-link>
          </el-col>
          <el-col class="module-body-commission mt-20" :xs="24" :md="12">
            <router-link :to='{   name: "orderList",   query: {     status: "Pending"   } }'>
              <div class="commission-box mr-10">
                <div class="label" :style='{   backgroundColor: "#64b524" }'>
                  <i class="custom el-icon-s-order"></i>
                </div>
                <div class="ml-20 cont">
                  <div class="num ">{{ pageData.modules.todo.waiting_check_order_count }}</div>
                  <div class="total ">{{ $lang.orders_verified }}</div>
                </div>
              </div>
            </router-link>
          </el-col>
          <el-col class="module-body-commission mt-20" :xs="24" :md="12">
            <router-link :to='{   name: "CustomerAuthentication" }'>
              <div class="commission-box mr-10">
                <div class="label" :style='{   backgroundColor: "#f38900" }'>
                  <i class="custom el-icon-s-custom"></i>
                </div>
                <div class="ml-20 cont">
                  <div class="num ">{{ pageData.modules.todo.verified_count }}</div>
                  <div class="total ">{{ $lang.name_authentication }}</div>
                </div>
              </div>
            </router-link>
          </el-col>
          <el-col class="module-body-commission mt-20" :xs="24" :md="12">
            <router-link :to='{   name: "WithdrawalAudit" }'>
              <div class="commission-box mr-10">
                <div class="label" :style='{   backgroundColor: "#40c9c6" }'>
                  <i class="custom el-icon-s-finance"></i>
                </div>
                <div class="ml-20 cont">
                  <div class="num ">{{ pageData.modules.todo.withdraw_count }}</div>
                  <div class="total ">{{ $lang.application_withdrawal }}</div>
                </div>
              </div>
            </router-link>
          </el-col>
        </el-row>
        <el-row v-if='"client" === e.name' class="content-module-custom">
          <div class="custom-box">
            <div class="custom-box-head mt-20">
              <div class="custom-box-type"><span class="num">{{ pageData.modules.client.today_add_client_count }}</span>{{ $lang.today_new }}</div>
              <div class="custom-box-type"><span class="num now">{{ pageData.modules.client.now_online_count }}</span>{{ $lang.number_current_online }}</div>
              <div class="custom-box-type"><span class="num">{{ pageData.modules.client.total_client_count }}</span>{{ $lang.total_system_quantity }}</div>
            </div>
            <div class="custom-box-content mt-20">
              <div v-if="!pageData.modules.client.latest_online_clinet.length" class="tac" style="margin-top: 100px">&#32;{{ $lang.no_data }}</div>
              <div v-for="(e, a) in pageData.modules.client.latest_online_clinet" :key="a" class="custom-cont-item mt-20">
                <div class="item-left">
                  <div class="item-left-name">
                    <router-link :to='{   path: "/customer-view/abstract",   query: {     id: e.id   } }'>
                      <el-link>{{ e.username }}</el-link>
                    </router-link>
                  </div>
                  <div class="item-left-ip mt-10">{{ e.lastloginip }}</div>
                </div>
                <div class="item-right item-left-ip">{{ $timeDiff(1e3 * e.lastlogin) }}</div>
              </div>
            </div>
          </div>
        </el-row>
        <el-row v-if='"expiring" === e.name' class="content-module-expire">
          <div class="expire-list ">
            <div v-for="(e, a) in pageData.modules.expiring" :key="a" class="expire-item mt-20 tac">
              <router-link :to='{   name: "customerProduct",   query: {     from: "home-page",     productType: e.type   } }'>
                <div class="expire-item-num">{{ e.expiring_count }}</div>
                <div class="expire-item-desc ">{{ e.name }}</div>
              </router-link>
            </div>
          </div>
        </el-row>
        <el-row v-if='"system_log" === e.name' class="content-module-log">
          <div class="log-list">
            <div v-if="!pageData.modules.system_log.length" class="tac" style="margin-top: 140px">{{ $lang.no_data }}</div>
            <div v-for="(e, a) in pageData.modules.system_log" :key="a" class="log-item mt-20">
              <div class="log-title"><log-description :parts="e.description_parts" :text="e.new_desc"></log-description></div>
              <div class="log-ip mt-10">
                <span>{{ e.ipaddr }}</span>
                <span>{{ e.create_time }}</span>
              </div>
            </div>
          </div>
        </el-row>
        <el-row v-if='"online_admin" === e.name' class="content-module-management">
          <div class="management-person mt-20">{{ $lang.online_number }}: {{ pageData.modules.online_admin.length }}</div>
          <div class="management-list  mt-20">
            <div v-for="(e, a) in pageData.modules.online_admin" :key="a" class="management-item">
              <div class="label">&#32;{{ e.admin_name.charAt(0).toUpperCase() }}&#32;</div>
              <div class="ml-10 cont">
                <div class="name">{{ e.admin_name }}</div>
                <div class="minite">{{ $lang.recently }}: {{ e.last_act_time }}</div>
              </div>
            </div>
          </div>
        </el-row>
        <el-row v-if='"waiting_ticket" === e.name' class="content-module-workOrder">
          <div class="mt-30">
            <div v-if="!pageData.modules.waiting_ticket.length" class="tac" style="margin-top: 140px">{{ $lang.no_data }}</div>
            <div v-for="(e, a) in pageData.modules.waiting_ticket" :key="a" class="workOrder-cont-item mt-20">
              <div class="item-left">
                <div class="label mr-10">
                  <span class="text">{{ $lang.the_open }}</span>
                </div>
                <router-link style="color: #333" :to='{   path: "support-ticket-detail",   query: {     id: e.id,     tid: e.tid   } }'>
                  <div class="item-left-name">#{{ e.tid }}-{{ e.title }}</div>
                  <div class="item-left-ip mt-10">{{ e.username }}</div>
                </router-link>
              </div>
              <div class="item-right item-left-ip">{{ e.create_time || "-" }}</div>
            </div>
          </div>
        </el-row>
        <el-row v-if='"trade" === e.name' class="content-module-trade">
          <el-col class="flexc" style="height: 300px" :span="24">
            <img v-if="tradeEmpty" src="img/empty.777b990e.svg" height="100" width="100" :alt="$lang.no_data" :title="$lang.no_data">
            <div v-if="!tradeEmpty" class="w-100 h-100" style="height: 300px" id="tradeChartBox"></div>
          </el-col>
        </el-row>
        <el-row v-if='"sales_ranking" === e.name' class="content-module-trade">
          <el-col class="flexc" style="height: 300px" :span="24">
            <img v-if="salesRankingEmpty" src="img/empty.777b990e.svg" height="100" width="100" :alt="$lang.no_data" :title="$lang.no_data">
            <div v-if="!salesRankingEmpty" class="w-100" style="height: 300px" id="monthRankChartBox"></div>
          </el-col>
        </el-row>
        <el-row v-if='"staff_sales_ranking" === e.name' class="content-module-trade">
          <el-col class="flexc" style="height: 300px" :span="24">
            <img v-if="staffSalesRankingEmpty" src="img/empty.777b990e.svg" height="100" width="100" :alt="$lang.no_data" :title="$lang.no_data">
            <div v-if="!staffSalesRankingEmpty" class="w-100" style="height: 300px" id="monthStaffRankChartBox"></div>
          </el-col>
        </el-row>
      </el-card>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 0537 in js/homePage~31ecd969.31a8658b.js:1:89
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var s = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (requireModule("a623"), requireModule("4de4"), requireModule("7db0"), requireModule("4160"), requireModule("caad"), requireModule("d81d"), requireModule("a434"), requireModule("b0c0"), requireModule("a9e3"), requireModule("dca8"), requireModule("ac1f"), requireModule("2532"), requireModule("1276"), requireModule("159b"), requireModule("96cf"), requireModule("1da1")),
    i = requireModule("a27e");
  function r(t) {
    return Object(i["a"])({
      url: "report/base_info",
      params: t
    });
  }
  function l() {
    return Object(i["a"])({
      url: "report/get_base_module"
    });
  }
  function c(t) {
    return Object(i["a"])({
      url: "report/update_base_module",
      method: "post",
      data: t
    });
  }
  var d = requireModule("aa47"),
    m = {
      inject: ["reload"],
      data: function () {
        return {
          modules: [{
            id: 1,
            name: "income",
            desc: this.$lang.revenue_overview,
            show_more: !1
          }, {
            id: 2,
            name: "order",
            desc: this.$lang.order_overview,
            show_more: !1
          }, {
            id: 3,
            desc: this.$lang.backlog,
            show_more: !1
          }, {
            id: 4,
            name: "todo",
            desc: this.$lang.trade_statistics,
            show_more: !1
          }, {
            id: 5,
            name: "client",
            desc: this.$lang.customer_profiling,
            show_more: !1
          }, {
            id: 6,
            name: "expiring",
            desc: this.$lang.about_to_expire,
            show_more: !1
          }, {
            id: 7,
            name: "sales_ranking",
            desc: this.$lang.sales_the_month,
            show_more: !1
          }, {
            id: 8,
            name: "system_log",
            desc: this.$lang.system_log,
            show_more: !1
          }, {
            id: 9,
            name: "online_admin",
            desc: this.$lang.online_admin,
            show_more: !1
          }, {
            id: 10,
            name: "staff_sales_ranking",
            desc: this.$lang.staff_sales_ranking,
            show_more: !1
          }, {
            id: 11,
            name: "waiting_ticket",
            desc: this.$lang.pending_work_order,
            show_more: !1
          }],
          checkTools: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11],
          showModules: [],
          tradeChart: null,
          monthRankChart: null,
          monthStaffRankChart: null,
          pageData: {
            modules: {
              client: {
                latest_online_clinet: []
              },
              expiring: [],
              income: {},
              online_admin: [],
              order: {},
              sales_ranking: [],
              staff_sales_ranking: [],
              system_log: [],
              todo: {},
              trade: {
                pre_month: [],
                tomonth: []
              },
              waiting_ticket: []
            }
          },
          userInfo: Object.freeze(JSON.parse(localStorage.getItem("userInfo"))),
          pickerOptions: {
            shortcuts: [{
              text: this.$lang.latest_week,
              onClick: function (t) {
                var e = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 6048e5), t.$emit("pick", [a, e]);
              }
            }, {
              text: this.$lang.last_month,
              onClick: function (t) {
                var e = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 2592e6), t.$emit("pick", [a, e]);
              }
            }, {
              text: this.$lang.last_three_month,
              onClick: function (t) {
                var e = new Date(),
                  a = new Date();
                a.setTime(a.getTime() - 7776e6), t.$emit("pick", [a, e]);
              }
            }]
          },
          selectedDate: [new Date().setTime(new Date().getTime() - 6048e5), new Date()],
          start_time: void 0,
          end_time: void 0,
          salesRankingEmpty: !1,
          staffSalesRankingEmpty: !1,
          tradeEmpty: !1,
          dataLoading: !0,
          hideUpdate: !1
        };
      },
      methods: {
        toolChange: function (t, e) {
          var a = this;
          this.showModules = [], (this.modules || []).forEach(function (e) {
            t.includes(e.id) && a.showModules.push(e);
          }), e || this.updateBaseModule(), this.chartChange();
        },
        removeModule: function (t) {
          this.showModules = this.showModules.filter(function (e) {
            return e.id !== t;
          }), this.checkTools = this.checkTools.filter(function (e) {
            return e !== t;
          }), this.updateBaseModule(), this.chartChange();
        },
        chartChange: function () {
          var t = this;
          setTimeout(function () {
            null !== t.tradeChart && t.tradeChart.dispose(), null !== t.monthRankChart && t.monthRankChart.dispose(), null !== t.monthStaffRankChart && t.monthStaffRankChart.dispose(), t.chartOption(), t.tradeChartDataSet(t.pageData.modules.trade), t.monthChartDataSet(t.pageData.modules.sales_ranking), t.monthStaffChartDataSet(t.pageData.modules.staff_sales_ranking);
          }, 200);
        },
        moduleDrag: function () {
          var t = this,
            e = document.querySelector(".content");
          setTimeout(function () {
            d["a"].create(e, {
              animation: 500,
              handle: ".cursor-grabbing",
              onEnd: function () {
                var e = Object(o["a"])(regeneratorRuntime.mark(function e(a) {
                  var s;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        a.oldIndex !== a.newIndex && (s = t.modules[a.oldIndex], t.modules.splice(a.oldIndex, 1), t.modules.splice(a.newIndex, 0, s), t.updateBaseModule());
                      case 1:
                      case "end":
                        return e.stop();
                    }
                  }, e);
                }));
                function a(t) {
                  return e.apply(this, arguments);
                }
                return a;
              }()
            });
          }, 500);
        },
        chartOption: function () {
          try {
            this.tradeChart = this.$echarts.init(document.getElementById("tradeChartBox")), this.tradeChart.setOption({
              backgroundColor: "#fff",
              color: ["#3275FB", "#3fbf70", "#047dfc"],
              grid: {
                top: "100",
                right: "40",
                left: "60",
                bottom: "40"
              },
              tooltip: {
                trigger: "axis"
              },
              legend: {
                top: 20,
                left: "10%",
                itemHeight: 7,
                textStyle: {
                  color: "#7c7c7c"
                },
                data: [this.$lang.sum_yuan, this.$lang.order_every, this.$lang.last_month_order_every]
              },
              xAxis: [{
                type: "category",
                color: "#59588D",
                name: "8月",
                nameLocation: "start",
                nameTextStyle: {
                  color: "#000",
                  padding: [40, 0, 0, 120]
                },
                data: [],
                axisLabel: {
                  margin: 10,
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                },
                axisTick: {
                  show: !1
                }
              }],
              yAxis: [{
                name: this.$lang.yuan,
                nameTextStyle: {
                  padding: [0, 20, 0, 0]
                },
                axisLabel: {
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  show: !1
                },
                axisTick: {
                  show: !1
                },
                splitLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                }
              }, {
                name: this.$lang.every,
                nameTextStyle: {
                  padding: [0, 0, 0, 30]
                },
                axisLabel: {
                  color: "#999",
                  textStyle: {
                    fontSize: 12
                  }
                },
                axisLine: {
                  show: !1
                },
                axisTick: {
                  show: !1
                },
                splitLine: {
                  lineStyle: {
                    color: "#f5f4f8"
                  }
                }
              }],
              series: [{
                type: "bar",
                name: this.$lang.sum_yuan,
                data: [],
                barWidth: "16px",
                itemStyle: {
                  normal: {
                    color: "#047dfc",
                    barBorderRadius: [3, 3, 0, 0]
                  }
                },
                label: {
                  normal: {
                    show: !1,
                    fontSize: 16,
                    fontWeight: "bold",
                    color: "#333",
                    position: "top"
                  }
                }
              }, {
                data: [],
                type: "line",
                yAxisIndex: 1,
                smooth: !0,
                name: this.$lang.order_every,
                symbol: "none",
                lineStyle: {
                  color: "#3275FB",
                  shadowColor: "rgba(0, 0, 0, 0.3)",
                  shadowBlur: 15,
                  shadowOffsetY: 20
                }
              }, {
                data: [],
                type: "line",
                yAxisIndex: 1,
                smooth: !0,
                name: this.$lang.last_month_order_every,
                symbol: "none",
                lineStyle: {
                  type: "dotted",
                  color: "rgba(74, 195, 120, 1)",
                  shadowColor: "rgba(0, 0, 0, 0.3)",
                  shadowBlur: 15,
                  shadowOffsetY: 20
                }
              }]
            });
          } catch (t) {}
          try {
            this.monthRankChart = this.$echarts.init(document.getElementById("monthRankChartBox")), this.monthRankChart.setOption({
              color: ["#2ec7c9", "#b6a2de", "#5ab1ef", "#ffb980", "#d87a80"],
              legend: {
                orient: "vertical",
                right: "2%",
                top: "middle",
                icon: "circle",
                itemWidth: 9,
                itemHeight: 9,
                textStyle: {
                  color: "#999999"
                }
              },
              tooltip: {
                trigger: "item",
                formatter: "{a} <br/>{b} : {c} ({d}%)"
              },
              series: [{
                name: this.$lang.sales_the_month,
                type: "pie",
                radius: ["15%", "70%"],
                center: ["30%", "50%"],
                roseType: "radius",
                label: {
                  show: !1,
                  formatter: "{b}: {c}元"
                },
                labelLine: {
                  show: !0,
                  length: 5,
                  length2: 15
                },
                data: [{
                  value: 25,
                  name: "rose1"
                }, {
                  value: 20,
                  name: "rose2"
                }, {
                  value: 15,
                  name: "rose3"
                }, {
                  value: 10,
                  name: "rose4"
                }, {
                  value: 8,
                  name: "rose5"
                }]
              }]
            }, !0);
          } catch (t) {}
          try {
            this.monthStaffRankChart = this.$echarts.init(document.getElementById("monthStaffRankChartBox")), this.monthStaffRankChart.setOption({
              color: ["#2ec7c9", "#b6a2de", "#5ab1ef", "#ffb980", "#d87a80"],
              legend: {
                orient: "vertical",
                right: "2%",
                top: "middle",
                icon: "circle",
                itemWidth: 9,
                itemHeight: 9,
                textStyle: {
                  color: "#999999"
                }
              },
              tooltip: {
                trigger: "item",
                formatter: "{a} <br/>{b} : {c} ({d}%)"
              },
              series: [{
                name: this.$lang.staff_sales_ranking,
                type: "pie",
                radius: ["15%", "70%"],
                center: ["40%", "50%"],
                roseType: "radius",
                label: {
                  show: !1,
                  formatter: "{b}: {c}元"
                },
                labelLine: {
                  show: !0,
                  length: 5,
                  length2: 15
                },
                data: [{
                  value: 25,
                  name: "rose1"
                }, {
                  value: 20,
                  name: "rose2"
                }, {
                  value: 15,
                  name: "rose3"
                }, {
                  value: 10,
                  name: "rose4"
                }, {
                  value: 8,
                  name: "rose5"
                }]
              }]
            }, !0);
          } catch (t) {}
        },
        toOrder: function (t, e) {
          var a = "";
          switch (t) {
            case "day":
              a = new Date(new Date().toLocaleDateString()).getTime();
              break;
            case "sevenDay":
              a = new Date(new Date().toLocaleDateString()).getTime() - 5184e5;
              break;
            case "month":
              var s = new Date();
              s.setDate(1), s.setHours(0), s.setSeconds(0), s.setMinutes(0), a = s.getTime();
              break;
            default:
              break;
          }
          a = Math.floor(a / 1e3), this.$router.push({
            name: "orderList",
            query: {
              st: a,
              pay_status: e
            }
          });
        },
        getBaseInfo: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var s, n, o, i, l, c;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.dataLoading = !0, a.next = 3, r({
                    start_time: e.start_time,
                    end_time: e.end_time
                  });
                case 3:
                  if (s = a.sent, n = s.data, 200 === n.status) {
                    a.next = 9;
                    break;
                  }
                  return e.$$message.error(n.msg), e.dataLoading = !1, a.abrupt("return", !1);
                case 9:
                  n.data.modules = n.data.modules || {}, n.data.modules.trade = n.data.modules.trade || [], n.data.modules.sales_ranking = n.data.modules.sales_ranking || [], n.data.modules.staff_sales_ranking = n.data.modules.staff_sales_ranking || [], "init" === t ? (e.pageData = n.data, e.tradeChartDataSet(n.data.modules.trade), e.monthChartDataSet(n.data.modules.sales_ranking), e.monthStaffChartDataSet(n.data.modules.staff_sales_ranking), e.salesRankingEmpty = Boolean(0 === n.data.modules.sales_ranking.length), e.staffSalesRankingEmpty = Boolean(0 === n.data.modules.staff_sales_ranking.length), e.tradeEmpty = Boolean(0 === n.data.modules.trade.length)) : "income" === t ? (e.pageData.modules.income = n.data.modules.income, e.$message.success(n.msg)) : "order" === t ? (e.pageData.modules.order = n.data.modules.order, e.$message.success(n.msg)) : "todo" === t ? (e.pageData.modules.todo = n.data.modules.todo, e.$message.success(n.msg)) : "trade" === t ? (e.pageData.modules.trade = n.data.modules.trade, e.tradeChartDataSet(n.data.modules.trade), e.tradeEmpty = Boolean(0 === n.data.modules.trade.length), e.$message.success(n.msg)) : "client" === t ? (e.pageData.modules.client = n.data.modules.client, e.$message.success(n.msg)) : "expiring" === t ? (e.pageData.modules.expiring = n.data.modules.expiring, e.$message.success(n.msg)) : "sales_ranking" === t ? (e.pageData.modules.sales_ranking = n.data.modules.sales_ranking, e.monthChartDataSet(n.data.modules.sales_ranking), e.salesRankingEmpty = Boolean(0 === n.data.modules.sales_ranking.length), e.$message.success(n.msg)) : "system_log" === t ? (e.pageData.modules.system_log = n.data.modules.system_log, e.$message.success(n.msg)) : "online_admin" === t ? (e.pageData.modules.online_admin = n.data.modules.online_admin, e.$message.success(n.msg)) : "staff_sales_ranking" === t ? (e.pageData.modules.staff_sales_ranking = n.data.modules.staff_sales_ranking, e.monthStaffChartDataSet(n.data.modules.staff_sales_ranking), e.staffSalesRankingEmpty = Boolean(0 === n.data.modules.staff_sales_ranking.length), e.$message.success(n.msg)) : "waiting_ticket" === t && (e.pageData.modules.waiting_ticket = n.data.modules.waiting_ticket, e.$message.success(n.msg)), e.dataLoading = !1, o = n.data.install_version.split("."), i = n.data.last_version.split("."), l = "", c = "", o.forEach(function (t) {
                    l += t;
                  }), i.forEach(function (t) {
                    c += t;
                  }), l === c && (e.hideUpdate = !0);
                case 18:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getBaseModule: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return n = function (t) {
                    return function (e, a) {
                      var s = e[t],
                        n = a[t];
                      return s - n;
                    };
                  }, e.next = 3, l();
                case 3:
                  a = e.sent, s = a.data, t.checkTools = s.data.filter(function (t) {
                    return 1 === t.enable;
                  }).map(function (t) {
                    return t.id;
                  }), t.modules = s.data.sort(n("sort")).map(function (e) {
                    var a = t.modules.find(function (t) {
                      return t.id === e.id;
                    });
                    return a && (e.desc = a.desc), e.show_more = !1, e;
                  });
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        updateBaseModule: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return (t.modules || []).map(function (e, a) {
                    return e.sort = a, t.checkTools.includes(e.id) ? e.enable = 1 : e.enable = 0, e;
                  }), e.next = 3, c({
                    modules: t.modules
                  });
                case 3:
                  a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.getBaseModule());
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        tradeChartDataSet: function (t) {
          var e = [],
            a = [],
            s = [],
            n = [];
          (t.tomonth || []).forEach(function (t) {
            e.push(String(t.date).split("-")[2]), a.push(Number(t.amount_total)), s.push(Number(t.count));
          }), (t.pre_month || []).forEach(function (t) {
            n.push(Number(t.count));
          });
          try {
            this.tradeChart.setOption({
              xAxis: [{
                name: String(t.tomonth[0].date).split("-")[1] + this.$lang.month,
                data: e
              }],
              series: [{
                data: a
              }, {
                data: s
              }, {
                data: n
              }]
            });
          } catch (o) {}
        },
        monthChartDataSet: function (t) {
          var e = [];
          (t || []).forEach(function (t) {
            e.push({
              value: Number(t.total_amount),
              name: t.name
            });
          });
          try {
            this.monthRankChart.setOption({
              series: [{
                data: e
              }]
            });
          } catch (a) {}
        },
        monthStaffChartDataSet: function (t) {
          var e = [];
          (t || []).forEach(function (t) {
            e.push({
              value: Number(t.total_amount),
              name: t.sale_username
            });
          });
          try {
            this.monthStaffRankChart.setOption({
              series: [{
                data: e
              }]
            });
          } catch (a) {}
        },
        resize: function () {
          this.tradeChart && this.tradeChart.resize(), this.monthRankChart && this.monthRankChart.resize(), this.monthStaffRankChart && this.monthStaffRankChart.resize();
        },
        defaultModules: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return (t.modules || []).forEach(function (t) {
                    t.enable = 1, t.sort = 0;
                  }), e.next = 3, c({
                    modules: t.modules
                  });
                case 3:
                  a = e.sent, s = a.data, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.reload());
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      computed: {
        nowTime: function () {
          return this.$moment(new Date()).format("ll");
        },
        nowWeek: function () {
          return this.$moment(new Date()).format("dddd");
        }
      },
      created: function () {
        var t = this;
        return Object(o["a"])(regeneratorRuntime.mark(function e() {
          return regeneratorRuntime.wrap(function (e) {
            while (1) switch (e.prev = e.next) {
              case 0:
                return localStorage.removeItem("navIndex"), t.showModules = t.modules, e.next = 4, t.getBaseModule();
              case 4:
                return t.toolChange(t.checkTools, "init"), e.next = 7, t.getBaseInfo("init");
              case 7:
              case "end":
                return e.stop();
            }
          }, e);
        }))();
      },
      mounted: function () {
        var t = this;
        this.moduleDrag(), window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", t.resize);
        });
      }
    },
    u = m,
    _ = (requireModule("f59b"), requireModule("2877")),
    g = Object(_["a"])(u, s, n, !1, null, "705f13ea", null);
  exports["default"] = g.exports;
}
</script>

<style scoped data-scope="data-v-705f13ea">
.box {
  font-size: 12px;
}
.box .header-box {
  line-height: 40px;
  padding: 0 49px;
  color: #666;
}
.box .header-box .header-box-updata {
  font-size: 12px;
}
.box .header-box .tool {
  font-size: 16px;
  cursor: pointer;
}
.box .header-tips {
  padding: 0 28px;
}
.box .header-tips .tips {
  height: 30px;
  line-height: 30px;
  background-color: rgba(246,78,96,.1);
  border-radius: 2px;
  color: #666;
  border-left: 2px solid #f64e60;
}
.box .content {
  padding: 0 28px;
}
.box .content::v-deep .el-card__body {
  padding: 20px !important;
}
.box .content .content-module-title {
  font-size: 14px;
  font-weight: 600;
}
.box .content .content-module-income {
  padding-left: 39px;
  height: 150px;
}
.box .content .content-module-income .label {
  color: #999;
}
.box .content .content-module-income .income {
  font-size: 24px;
  margin-bottom: 10px;
}
.box .content .content-module-income .module-body-today .income {
  color: #f38900;
}
.box .content .content-module-income .module-body-7days .income {
  color: #0089f0;
}
.box .content .content-module-income .module-body-month .income,.box .content .content-module-income .module-body-total .income {
  color: #333;
}
.box .content .content-module-order {
  height: 150px;
}
.box .content .content-module-order .module-body-order:last-child .num {
  border: none;
}
.box .content .content-module-order .order-view {
  cursor: pointer;
  text-align: center;
}
.box .content .content-module-order .order-view .label {
  color: #999;
}
.box .content .content-module-order .order-view .num {
  height: 50px;
  line-height: 50px;
  font-size: 24px;
  color: #316eea;
  border-right: 1px solid #f3f3f3;
}
.box .content .content-module-order .order-view .total {
  color: #666;
}
.box .content .content-module-commission {
  height: 150px;
}
.box .content .content-module-commission .module-body-commission:nth-child(2n) .commission-box {
  margin-right: 0;
}
.box .content .content-module-commission .commission-box {
  height: 60px;
  background-color: #f9f9f9;
  border-radius: 4px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  padding: 12px 20px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.box .content .content-module-commission .commission-box .label {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  text-align: center;
  line-height: 40px;
  font-size: 24px;
  color: #fff;
  background: #0089f0;
}
.box .content .content-module-commission .commission-box .cont {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -ms-flex-pack: distribute;
  justify-content: space-around;
}
.box .content .content-module-commission .commission-box .cont .num {
  font-size: 24px;
}
.box .content .content-module-commission .commission-box .cont .total {
  color: #999;
}
.box .content .content-module-custom .custom-box {
  height: 280px;
}
.box .content .content-module-custom .custom-box .custom-box-head {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.box .content .content-module-custom .custom-box .custom-box-head .num {
  font-size: 24px;
  margin-right: 5px;
  color: #333;
}
.box .content .content-module-custom .custom-box .custom-box-head .now {
  color: #f38900;
}
.box .content .content-module-custom .custom-box .custom-box-head .custom-box-type {
  color: #999;
}
.box .content .content-module-custom .custom-box .custom-box-content {
  background-color: #f9f9f9;
  border-radius: 2px;
  height: 200px;
  overflow: hidden auto;
  padding: 20px;
}
.box .content .content-module-custom .custom-box .custom-box-content .custom-cont-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.box .content .content-module-custom .custom-box .custom-box-content .custom-cont-item:first-child {
  margin-top: 0;
}
.box .content .content-module-custom .custom-box .custom-box-content .custom-cont-item .item-left-name {
  color: #333;
  font-size: 16px;
}
.box .content .content-module-custom .custom-box .custom-box-content .custom-cont-item .item-left-ip {
  color: #999;
}
.box .content .content-module-expire {
  height: 300px;
  padding: 20px;
}
.box .content .content-module-expire .expire-list {
  display: grid;
  grid-template-columns: repeat(4,25%);
}
.box .content .content-module-expire .expire-list .expire-item {
  margin-top: 30px;
}
.box .content .content-module-expire .expire-list .expire-item .expire-item-num {
  color: #333;
  font-size: 28px;
}
.box .content .content-module-expire .expire-list .expire-item .expire-item-desc {
  margin-top: 15px;
  color: #999;
}
.box .content .content-module-log {
  height: 300px;
  overflow-y: auto;
}
.box .content .content-module-log .log-list .log-item .log-title {
  color: #333;
  font-size: 14px;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.box .content .content-module-log .log-list .log-item .log-ip {
  color: #999;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.box .content .content-module-management {
  height: 300px;
  overflow-y: auto;
}
.box .content .content-module-management .management-person {
  font-size: 14px;
}
.box .content .content-module-management .management-list {
  display: grid;
  grid-template-columns: repeat(3,33.33%);
  row-gap: 40px;
}
.box .content .content-module-management .management-list .management-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.box .content .content-module-management .management-list .management-item .label {
  width: 38px;
  height: 38px;
  line-height: 38px;
  border-radius: 50%;
  text-align: center;
  font-size: 18px;
  color: #666;
  background-color: hsla(0,0%,60%,.1);
}
.box .content .content-module-management .management-list .management-item .cont {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -ms-flex-pack: distribute;
  justify-content: space-around;
}
.box .content .content-module-management .management-list .management-item .cont .minite {
  color: #999;
}
.box .content .content-module-workOrder {
  height: 300px;
  overflow-y: auto;
}
.box .content .content-module-workOrder .workOrder-cont-item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.box .content .content-module-workOrder .workOrder-cont-item .item-left {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.box .content .content-module-workOrder .workOrder-cont-item .item-left .label {
  width: auto;
  height: 16px;
  text-align: center;
  line-height: 16px;
  background-color: rgba(24,129,235,.1);
  border-radius: 2px;
  font-size: 10px;
  color: #1881eb;
}
.box .content .content-module-workOrder .workOrder-cont-item .item-left .label .text {
  display: inline-block;
  -webkit-transform: scale(.8);
  transform: scale(.8);
}
.box .content .content-module-workOrder .workOrder-cont-item .item-left-name {
  font-size: 14px;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.box .content .content-module-workOrder .workOrder-cont-item .item-left-ip {
  color: #999;
}
.box .content .content-module-trade {
  position: relative;
}
.box .content .content-module-trade .module-trade-date {
  position: absolute;
  right: 0;
  top: 10px;
}
@media screen and (max-width:768px) {
  .content-module-commission,.content-module-order,.module-body-today {
    height: auto !important;
  }
  .management-list {
    grid-template-columns: repeat(1,100%) !important;
  }
  .workOrder-cont-item {
    display: block !important;
  }
  .item-right {
    margin-left: 50px !important;
    margin-top: 10px !important;
  }
  .expire-list {
    grid-template-columns: repeat(2,50%) !important;
  }
  .content {
    padding: 0 !important;
  }
}
</style>
