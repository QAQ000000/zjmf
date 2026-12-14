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
    i = (requireModule("a623"), requireModule("4de4"), requireModule("7db0"), requireModule("4160"), requireModule("caad"), requireModule("d81d"), requireModule("a434"), requireModule("b0c0"), requireModule("a9e3"), requireModule("dca8"), requireModule("ac1f"), requireModule("2532"), requireModule("1276"), requireModule("159b"), requireModule("a27e"));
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
              onEnd: async function (event) {
                if (event.oldIndex !== event.newIndex) {
                  const moved = t.modules[event.oldIndex];
                  t.modules.splice(event.oldIndex, 1);
                  t.modules.splice(event.newIndex, 0, moved);
                  t.updateBaseModule();
                }
              }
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
        getBaseInfo: async function (section) {
          this.dataLoading = true;
          const response = await r({
            start_time: this.start_time,
            end_time: this.end_time
          });
          const result = response.data;
          if (result.status !== 200) {
            this.$$message.error(result.msg);
            this.dataLoading = false;
            return false;
          }
          const data = result.data;
          const modules = data.modules = data.modules || {};
          modules.trade = modules.trade || [];
          modules.sales_ranking = modules.sales_ranking || [];
          modules.staff_sales_ranking = modules.staff_sales_ranking || [];
          if (section === "init") {
            this.pageData = data;
            this.tradeChartDataSet(modules.trade);
            this.monthChartDataSet(modules.sales_ranking);
            this.monthStaffChartDataSet(modules.staff_sales_ranking);
            this.salesRankingEmpty = modules.sales_ranking.length === 0;
            this.staffSalesRankingEmpty = modules.staff_sales_ranking.length === 0;
            this.tradeEmpty = modules.trade.length === 0;
          } else if (["income", "order", "todo", "trade", "client", "expiring", "sales_ranking", "system_log", "online_admin", "staff_sales_ranking", "waiting_ticket"].includes(section)) {
            this.pageData.modules[section] = modules[section];
            if (section === "trade") {
              this.tradeChartDataSet(modules.trade);
              this.tradeEmpty = modules.trade.length === 0;
            } else if (section === "sales_ranking") {
              this.monthChartDataSet(modules.sales_ranking);
              this.salesRankingEmpty = modules.sales_ranking.length === 0;
            } else if (section === "staff_sales_ranking") {
              this.monthStaffChartDataSet(modules.staff_sales_ranking);
              this.staffSalesRankingEmpty = modules.staff_sales_ranking.length === 0;
            }
            this.$message.success(result.msg);
          }
          this.dataLoading = false;
          const installedVersion = data.install_version.split(".");
          const latestVersion = data.last_version.split(".");
          if (installedVersion.join("") === latestVersion.join("")) this.hideUpdate = true;
        },
        getBaseModule: async function () {
          const response = await l();
          const modules = response.data.data;
          this.checkTools = modules.filter(module => module.enable === 1).map(module => module.id);
          this.modules = modules.sort((left, right) => left.sort - right.sort).map(module => {
            const previous = this.modules.find(item => item.id === module.id);
            if (previous) module.desc = previous.desc;
            module.show_more = false;
            return module;
          });
        },
        updateBaseModule: async function () {
          (this.modules || []).forEach((module, index) => {
            module.sort = index;
            module.enable = this.checkTools.includes(module.id) ? 1 : 0;
          });
          const response = await c({ modules: this.modules });
          const result = response.data;
          if (result.status !== 200) {
            this.$message.error(result.msg);
          } else {
            this.$message.success(result.msg);
            this.getBaseModule();
          }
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
        defaultModules: async function () {
          (this.modules || []).forEach(module => {
            module.enable = 1;
            module.sort = 0;
          });
          const response = await c({ modules: this.modules });
          const result = response.data;
          if (result.status !== 200) {
            this.$message.error(result.msg);
          } else {
            this.$message.success(result.msg);
            this.reload();
          }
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
