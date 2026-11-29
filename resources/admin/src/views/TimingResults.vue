<template>
<div style="padding: 0px 10px">
  <h2 class="mb-10">{{ $lang.timed_task_statistics }}</h2>
  <div class="mb-20 flexc-v">
    <span class="fz-12" style="color: #999999">{{ $lang.current_scheduled_task_status }}：</span>
    <span v-if='"success" == status'>
      <i class="el-icon-success" style="color: #03A93A"></i>
      <span class="fz-14" style="color: #03A93A">&#32;{{ $lang.normal }}</span>
    </span>
    <span v-if='"error" == status'>
      <i class="el-icon-warning" style="color: #FF450A"></i>
      <span class="fz-14" style="color: #FF450A">&#32;{{ $lang.abnormity }}</span>
    </span>
  </div>
  <div>
    <div class="flex-between">
      <div>{{ $lang.number_of_task_failures }}</div>
      <div>
        <el-select style="width: 130px" :placeholder="$lang.project_type" size="mini" @change="timeChange" v-model="time">
          <el-option value="1" :label='"7" + $lang.day'></el-option>
          <el-option value="2" :label='"15" + $lang.day'></el-option>
          <el-option value="3" :label='"30" + $lang.day'></el-option>
          <el-option value="4" :label='"90" + $lang.day'></el-option>
        </el-select>
      </div>
    </div>
    <div v-loading="loading" class="chart-limit">
      <div class="chart" style="height: 400px" id="myCanvas"></div>
    </div>
  </div>
  <div>
    <div style="margin: 10px 0px">{{ $lang.timed_task_results }}</div>
    <div>
      <el-row :gutter="10">
        <el-col :xs="24" :sm="24" :md="18">
          <div v-loading="resultLoadig" style="height: 510px; overflow-y: auto; overflow-x: hidden">
            <el-row :gutter="20">
              <el-col v-for="(e, n) in resultList" :key="n" :xs="24" :sm="12" :md="8">
                <div class="autoDiv">
                  <div class="autoDivfirst">
                    <div class="autoDivFont" style="font-weight: 600">
                      <span>{{ e.name }}</span>
                    </div>
                    <div style="width: 30px; height: 30px">
                      <img style="max-width: 100%" :src="e.img" alt="">
                    </div>
                  </div>
                  <div class="autoDivfirstTwo">
                    <div class="autoDivFontNum">
                      <span style="font-size: 30px; color: #2E52E9">{{ e.counts.all }}&#32;</span>
                      <span style="margin-left: 10px; color: #666666">{{ $lang.total_number }}</span>
                    </div>
                    <div class="autoDivFontNum cursor-pointer" @click="pushTaskQueue(e)">
                      <span v-if="e.counts.fail &gt; 0" style="color: red">{{ e.counts.fail }}&#32;{{ $lang.fail }}</span>
                    </div>
                  </div>
                </div>
              </el-col>
            </el-row>
          </div>
        </el-col>
        <el-col :xs="24" :sm="24" :md="6">
          <div>
            <div>
              <el-calendar v-model="valueDate">
                <template slot="dateCell" slot-scope="{ date: __slotField0, data: n }">
                  <div class="dateDiv" :style='$moment(n.day).startOf("day").unix() &gt; $moment(new Date()).startOf("day").unix() ? "cursor:not-allowed;background:#fff" : ""' date-date="data.day" @click="deteClick(n.day)">{{ n.day.split("-").slice(2).join() }}</div>
                </template>
              </el-calendar>
            </div>
          </div>
        </el-col>
      </el-row>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module 1185 in js/TimingResults~31ecd969.f95ca4fb.js:1:4423
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("d3b7"), a("ac1f"), a("25f0"), a("5319"), a("1276"), a("96cf"), a("1da1")),
    A = a("b85c"),
    s = a("684a"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.scheduled_task_status
      },
      data: function () {
        return {
          loading: !1,
          dateValue: [],
          pickerOptions: {
            disabledDate: function (t) {
              return t.getTime() > Date.now() - 864e5;
            }
          },
          valueDate: new Date(),
          time: "1",
          resultList: [],
          resultLoadig: !1,
          autoDelete: a("b925"),
          autoPause: a("250a"),
          generateBills: a("61d9"),
          billReminder: a("03ed"),
          closethebill: a("f0f8"),
          flow: a("03ca"),
          flowReset: a("453d"),
          delete: a("3f7e"),
          Unnamed: a("f46e"),
          Outofservice: a("9cb8"),
          bill: a("fe7b"),
          repaymentReminder: a("edfb"),
          productSuspension: a("8455"),
          status: ""
        };
      },
      created: function () {
        var t = this,
          e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.time = JSON.parse(e).time), this.$nextTick(function () {
          var e = document.querySelector(".el-calendar__button-group .el-button-group>button:nth-child(1)");
          e.addEventListener("click", function (e) {
            var a,
              n = document.querySelector(".el-calendar-table__row").children,
              r = Object(A["a"])(n);
            try {
              for (r.s(); !(a = r.n()).done;) {
                var i = a.value;
                i.style.background = "#fff";
              }
            } catch (s) {
              r.e(s);
            } finally {
              r.f();
            }
            t.$moment(t.valueDate).startOf("day").unix() <= t.$moment(new Date()).startOf("day").unix() && t.getListTwo(t.valueDate);
          });
          var a = document.querySelector(".el-calendar__button-group .el-button-group>button:nth-child(3)");
          a.addEventListener("click", function () {
            var e,
              a = document.querySelector(".el-calendar-table__row").children,
              n = Object(A["a"])(a);
            try {
              for (n.s(); !(e = n.n()).done;) {
                var r = e.value;
                r.style.background = "#fff";
              }
            } catch (i) {
              n.e(i);
            } finally {
              n.f();
            }
            t.$moment(t.valueDate).startOf("day").unix() <= t.$moment(new Date()).startOf("day").unix() && t.getListTwo(t.valueDate);
          });
          var n = document.querySelector(".el-calendar__button-group .el-button-group>button:nth-child(2)");
          n.addEventListener("click", function () {
            t.getListTwo(new Date());
          });
        });
      },
      mounted: function () {
        this.autoTasksInit(), this.getList(), this.getListTwo(this.valueDate), window.addEventListener("resize", this.resize);
      },
      methods: {
        autoTasksInit: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["b"])();
                case 2:
                  a = e.sent, n = a.data.data, n.cron_last_run_time_over && n.diff_run_time <= 300 && n.diff_run_time >= 0 ? t.status = "success" : t.status = "error";
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        pushTaskQueue: function (t) {
          var e = "";
          switch (t.type) {
            case 1:
              e = 2;
              break;
            case 4:
              e = 4;
              break;
            case 7:
              e = 7;
              break;
            case 8:
              e = 8;
              break;
          }
          e && this.$router.push({
            path: "/statistics-taskQueue",
            query: {
              type: e
            }
          });
        },
        resize: function () {
          this.myChart.resize();
        },
        timeChange: function () {
          this.getList();
        },
        deteClick: function (t) {
          var e,
            a = document.querySelector(".el-calendar-table__row").children,
            n = Object(A["a"])(a);
          try {
            for (n.s(); !(e = n.n()).done;) {
              var r = e.value;
              r.removeAttribute("style");
            }
          } catch (i) {
            n.e(i);
          } finally {
            n.f();
          }
          this.$moment(t).startOf("day").unix() <= this.$moment(new Date()).startOf("day").unix() && this.getListTwo(t);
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
        getList: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r, i, o, c, l;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.loading = !0, a = [], n = [], t.$urlUpdate({
                    time: t.time
                  }, location.href, t.$route.query), e.next = 6, Object(s["d"])({
                    time_type: t.time
                  });
                case 6:
                  if (r = e.sent, t.loading = !1, 200 == r.data.status) {
                    e.next = 10;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(r.data.msg));
                case 10:
                  i = Object(A["a"])(r.data.data);
                  try {
                    for (i.s(); !(o = i.n()).done;) c = o.value, l = c.datetime.toString().substr(0, 4) + "-" + c.datetime.toString().substr(4, 2) + "-" + c.datetime.toString().substr(6, 8), n.push(l), a.push(c.sum);
                  } catch (u) {
                    i.e(u);
                  } finally {
                    i.f();
                  }
                  t.chartFunc(a, n);
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getListTwo: function (t) {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.resultLoadig = !0, e.resultList = [], a.next = 4, Object(s["c"])({
                    datetime: e.$moment(new Date(t)).format("YYYY-MM-DD").replace(/-/g, "")
                  });
                case 4:
                  if (n = a.sent, 200 == n.data.status) {
                    a.next = 7;
                    break;
                  }
                  return a.abrupt("return", e.$message.error(n.data.msg));
                case 7:
                  for (r in n.data.data) 1 == n.data.data[r].type ? n.data.data[r].img = e.autoPause : 2 == n.data.data[r].type ? n.data.data[r].img = e.Unnamed : 3 == n.data.data[r].type ? n.data.data[r].img = e.productSuspension : 4 == n.data.data[r].type ? n.data.data[r].img = e.autoDelete : 6 == n.data.data[r].type ? n.data.data[r].img = e.delete : 7 == n.data.data[r].type ? n.data.data[r].img = e.flow : 8 == n.data.data[r].type ? n.data.data[r].img = e.flowReset : 9 == n.data.data[r].type ? n.data.data[r].img = e.closethebill : 10 == n.data.data[r].type ? n.data.data[r].img = e.bill : 11 == n.data.data[r].type ? n.data.data[r].img = e.repaymentReminder : 12 == n.data.data[r].type ? n.data.data[r].img = e.billReminder : 13 == n.data.data[r].type && (n.data.data[r].img = e.generateBills), e.resultList.push(n.data.data[r]);
                  e.resultLoadig = !1;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      }
    },
    c = o,
    l = (a("3c5d0"), a("2877")),
    u = Object(l["a"])(c, n, r, !1, null, "7983bc9c", null);
  e["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-7983bc9c">
::v-deep .el-calendar-table .el-calendar-day {
  padding: 0;
  height: 60px;
}
.dateDiv {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  height: 100%;
}
.autoDiv {
  height: 80px;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  border: 1px solid #efefef;
  border-radius: 4px;
  margin-bottom: 20px;
  padding: 15px 30px;
}
.autoDiv .autoDivfirst,.autoDiv {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.autoDiv .autoDivfirst {
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.autoDiv .autoDivfirst .autoDivFont {
  font-size: 14px;
  color: #666;
}
.autoDiv .autoDivfirstTwo {
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.autoDiv .autoDivfirstTwo .autoDivFontNum,.autoDiv .autoDivfirstTwo {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
::v-deep .el-calendar-table td.is-selected {
  background-color: #d7e7f7 !important;
}
</style>
