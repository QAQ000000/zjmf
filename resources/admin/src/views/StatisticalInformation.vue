<template>
<div>
  <h2>统计信息</h2>
  <el-tabs v-model="activeName">
    <el-tab-pane label="信息概览" name="first">
      <informationOverview></informationOverview>
    </el-tab-pane>
    <el-tab-pane label="收入概览" name="second">
      <revenueOverview v-if='"second" == activeName'></revenueOverview>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="2">
<div style="margin: 20px">
  <el-row class="mb-20">
    <el-col :xs="24" :sm="6" :md="12">
      <div> 近一年收入概览 </div>
    </el-col>
    <el-col :xs="24" :sm="18" :md="12">
      <div class="tar">
        <el-tag v-for="(e, n) in tags" :key="n" class="cursor-pointer dateTag" :class='e.select ? "selectTag" : ""' @click="getDate(e.value, n)">{{ e.title }}</el-tag>
      </div>
    </el-col>
  </el-row>
  <div class="chart-limit">
    <div v-loading="loading" class="chart" style="height: 400px" id="myCanvas"></div>
  </div>
</div>
</legacy-template>

<script>
// Baseline module 167c in js/statisticalInformation~31ecd969.757f14f4.js:1:1735
// Render 1 provenance: Recompiled render differs from baseline at component.render[3][1].elements[1][3][1].elements[0][3][1].elements[6][3][1].elements[0][3][1].elements[0][3][1].elements[1][3][1].elements[0][1].consequent[2][1].properties[0][2][1].properties[0][2][1].callee[1].callee
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = function () {
      var t = this,
        e = t.$createElement,
        n = t._self._c || e;
      return n("div", [n("div", {
        staticClass: "overview_title"
      }, [t._v(" 基础信息 ")]), n("div", {
        staticStyle: {
          margin: "30px 20px 20px"
        }
      }, [n("el-row", {
        attrs: {
          gutter: 30
        }
      }, [n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("总利润")]), n("div", [t._v(t._s(t.currency.prefix) + t._s(t.basicInfo.total))])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("本月利润")]), n("div", [t._v(t._s(t.currency.prefix) + t._s(t.basicInfo.month))])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("账户余额")]), n("div", [t._v(t._s(t.client.prefix) + t._s(t.client.credit))])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", {
        staticClass: "overview_info_card"
      }, [n("div", {
        staticClass: "overview_info_t"
      }, [n("div", [t._v("信用额余额")]), n("div", [t._v(t._s(t.client.prefix) + t._s(t.client.credit_limit_balance))]), n("div", {
        staticClass: "overview_info_r"
      }, [n("div", [n("span", [t._v("本月应还")]), n("span", [t._v(" " + t._s(t.client.prefix) + t._s(t.client.this_month_bill))])]), n("div", [n("el-popover", {
        attrs: {
          placement: "top-start",
          width: "200",
          trigger: "hover",
          content: "请前往资源池-会员中心-信用额管理界面"
        }
      }, [n("el-link", {
        attrs: {
          slot: "reference",
          href: t.basicInfo.resource_url
        },
        slot: "reference"
      }, [t._v("我要还款")])], 1)], 1)])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("激活产品数/产品总数")]), n("div", [t._v(t._s(t.basicInfo.host_active) + " / " + t._s(t.basicInfo.host_total))])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("已退款")]), n("div", [t._v(t._s(t.currency.prefix) + t._s(t.basicInfo.refunded))])])])], 1), n("el-col", {
        attrs: {
          sm: 24,
          md: 8,
          lg: 6
        }
      }, [n("el-card", [n("div", {
        staticClass: "overview_info"
      }, [n("div", [t._v("账户等级")]), n("div", [t.basicInfo.grade ? n("img", {
        attrs: {
          src: a("6e9e")("./lv" + t.basicInfo.grade + ".png")
        }
      }) : t._e()])])])], 1)], 1)], 1)]);
    },
    s = [],
    o = (a("d81d"), a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    c = a("db75"),
    u = {
      data: function () {
        return {
          tags: [{
            title: "本周",
            value: "1",
            select: !1
          }, {
            title: "本月",
            value: "2",
            select: !1
          }, {
            title: "本年",
            value: "3",
            select: !1
          }],
          options: [],
          gatewayOptions: [],
          search: {
            value: "",
            gateway: "",
            dateValue: null,
            type: "all",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          total: 0,
          tableList: [],
          tableLoading: !1,
          basicInfo: {},
          currency: {},
          client: {}
        };
      },
      mounted: function () {
        this.getData(), this.getList(1);
      },
      methods: {
        toDetailPage: function (t, e) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: t,
              uid: e
            }
          });
        },
        getList: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.tableLoading = !0, n = {
                    page: e.search.page,
                    limit: e.search.limit,
                    order: "",
                    sort: "",
                    start: e.search.dateValue ? e.$moment(e.search.dateValue[0]).unix() : "",
                    end: e.search.dateValue ? e.$moment(e.search.dateValue[1]).unix() : "",
                    gateway: e.search.gateway,
                    type: e.search.type
                  }, a.next = 4, Object(c["i"])(n);
                case 4:
                  if (r = a.sent, e.tableLoading = !1, 200 == r.data.status) {
                    a.next = 8;
                    break;
                  }
                  return a.abrupt("return", e.$message.error(r.data.msg));
                case 8:
                  if (1 == t) {
                    for (i in r.data.data.type) e.options.push({
                      label: r.data.data.type[i],
                      value: i
                    });
                    e.gatewayOptions = r.data.data.gateways, e.gatewayOptions.unshift({
                      title: "全部",
                      name: ""
                    });
                  }
                  e.total = r.data.data.count, e.tableList = r.data.data.rows;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getDate: function (t) {
          var e = this;
          this.tags = this.tags.map(function (a) {
            return t == a.title ? (a.select = !a.select, a.select ? "1" == a.value ? e.search.dateValue = [e.$moment().day(1).startOf("day"), e.$moment(new Date())] : "2" == a.value ? e.search.dateValue = [e.$moment().startOf("month"), e.$moment(new Date())] : e.search.dateValue = [e.$moment().startOf("year"), e.$moment(new Date())] : e.search.dateValue = null, e.getList()) : a.select = !1, a;
          });
        },
        dateChange: function (t) {
          t && (this.tags = this.tags.map(function (t) {
            return t.select = !1, t;
          })), this.search.dateValue || (this.search.dateValue = null), this.getList();
        },
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["h"])();
                case 2:
                  if (a = e.sent, 200 == a.data.status) {
                    e.next = 5;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(a.data.msg));
                case 5:
                  t.basicInfo = a.data.data, t.currency = a.data.data.currency, t.client = a.data.data.client;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getList();
        }
      }
    },
    l = u,
    d = (a("a478"), a("2877")),
    f = Object(d["a"])(l, i, s, !1, null, "54d29c10", null),
    g = f.exports,
    m = __adminRender2,
    v = __adminStaticRenderFns2,
    h = (a("4160"), a("159b"), {
      data: function () {
        return {
          tags: [{
            title: "本周",
            value: "week",
            select: !0
          }, {
            title: "本月",
            value: "month",
            select: !1
          }, {
            title: "全年",
            value: "year",
            select: !1
          }],
          gatewayOptions: [],
          options: [],
          search: {
            dateValue: null,
            value: "",
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          total: 0,
          loading: !1,
          tableList: [],
          tableLoading: !1,
          myChart: void 0
        };
      },
      mounted: function () {
        this.getData("week"), window.addEventListener("resize", this.resize);
      },
      methods: {
        getDate: function (t, e) {
          var a = this;
          this.tags[e].select = !0, this.tags.forEach(function (t, n) {
            e == n ? (t.select = !0, a.getData(t.value)) : t.select = !1;
          });
        },
        dateChange: function (t) {
          t && (this.tags = this.tags.map(function (t) {
            return t.select = !1, t;
          })), this.search.dateValue || (this.search.dateValue = null);
        },
        getData: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r, i, s, o, u, l, d;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.loading = !0, a.next = 3, Object(c["k"])({
                    type: t
                  });
                case 3:
                  if (n = a.sent, e.loading = !1, 200 == n.data.status) {
                    a.next = 7;
                    break;
                  }
                  return a.abrupt("return", e.$message.error(n.data.msg));
                case 7:
                  if (r = [], i = [], "week" == t) for (s in n.data.data.arr) i.push(n.data.data.arr[s]), r.push(s);else if ("month" == t) for (o in n.data.data.arr) u = Number(o) + 1, r.push(e.$moment().year() + "-" + (e.$moment().month() + 1) + "-" + u), i.push(n.data.data.arr[o]);else for (l in n.data.data.arr) d = Number(l) + 1, r.push(e.$moment().year() + "-" + d), i.push(n.data.data.arr[l]);
                  e.chartFunc(i, r);
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        chartFunc: function (t, e) {
          this.myChart = this.$echarts.init(document.getElementById("myCanvas"));
          var a = {
            tooltip: {
              show: !0,
              backgroundColor: "#fff",
              borderColor: "#eee",
              showContent: !0,
              extraCssText: "box-shadow: 0 1px 9px rgba(0, 0, 0, 0.1);",
              textStyle: {
                color: "#409eff",
                textBorderWidth: 1
              },
              trigger: "axis",
              axisPointer: {
                color: "#409eff"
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
              name: "",
              type: "value",
              axisTick: {
                show: !1
              },
              axisLine: {
                show: !1
              },
              splitLine: {
                lineStyle: {
                  type: "dashed"
                }
              }
            }],
            series: [{
              name: "",
              type: "line",
              smooth: !0,
              data: t,
              areaStyle: {
                opacity: .8,
                color: new this.$echarts.graphic.LinearGradient(0, 0, 0, 1, [{
                  offset: 0,
                  color: "rgba(0,123,252,0.2)"
                }, {
                  offset: 1,
                  color: "rgba(0,123,252,0.2)"
                }])
              }
            }]
          };
          this.myChart.setOption(a, !0);
        },
        resize: function () {
          this.myChart.resize();
        }
      }
    }),
    p = h,
    A = (a("8019"), Object(d["a"])(p, m, v, !1, null, "661f5fb9", null)),
    b = A.exports,
    w = {
      data: function () {
        return {
          activeName: "first"
        };
      },
      components: {
        informationOverview: g,
        revenueOverview: b
      }
    },
    C = w,
    O = Object(d["a"])(C, n, r, !1, null, null, null);
  e["default"] = O.exports;
}
</script>

<style scoped data-scope="data-v-54d29c10">
.overview_title {
  padding: 10px;
  font-size: 18px;
  border-left: 2px solid #2e53e9;
  margin: 10px 0;
}
.overview_info {
  height: 80px;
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
.overview_info::v-deep :first-child {
  font-size: 16px;
}
.overview_info::v-deep :last-child {
  font-size: 18px;
  font-weight: 700;
  color: #2f54ea;
}
.overview_info_t {
  height: 80px;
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
.overview_info_t::v-deep :first-child {
  font-size: 16px;
}
.overview_info_t .overview_info_r {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.overview_info_t>div:nth-child(2) {
  font-size: 18px;
  font-weight: 700;
  color: #2f54ea;
}
.overview_search {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.el-col {
  margin-bottom: 20px;
}
@media screen and (max-width:768px) {
  .overview_search {
    display: block;
  }
}
.dateTag {
  background: #fff;
  border: none;
  color: #000;
}
.selectTag {
  color: #fff !important;
  background-color: #409eff !important;
}
</style>

<style scoped data-scope="data-v-661f5fb9">
.dateTag {
  background: #fff;
  border: none;
  color: #000;
}
.selectTag {
  color: #fff !important;
  background-color: #409eff !important;
}
.overview_title {
  padding: 10px;
  font-size: 18px;
  border-left: 2px solid #2e53e9;
  margin: 10px 0;
}
.overview_search {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
</style>
