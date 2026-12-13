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
  <!-- @include ./HomePage/dashboard-modules.html -->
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
        // @include ./HomePage/chart-options.js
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
      async created() {
        localStorage.removeItem("navIndex");
        this.showModules = this.modules;
        try {
          await this.getBaseModule();
          this.toolChange(this.checkTools, "init");
          await this.getBaseInfo("init");
        } catch (error) {
          if (!this.$axios.isCancel(error)) throw error;
        }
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

<style scoped data-scope="data-v-705f13ea" src="./HomePage/dashboard.css"></style>
