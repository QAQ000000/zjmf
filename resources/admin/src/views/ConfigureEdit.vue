<template>
<div>
  <i class="el-icon-arrow-left cursor-pointer" @click="$router.go(-1)"></i>
  <span class="ml-10" style="font-weight: 600">{{ name }}</span>
  <el-tabs class="mt-10" @tab-click="handleClick" v-model="activeName">
    <el-tab-pane :label="$lang.overview" name="first"></el-tab-pane>
    <el-tab-pane :label="$lang.commodity_list" name="second"></el-tab-pane>
    <el-tab-pane :label="$lang.product_list" name="third"></el-tab-pane>
    <el-tab-pane v-if='"manual" == $route.query.type' :label="$lang.server_list" name="theServer"></el-tab-pane>
    <el-tab-pane :label="$lang.task_queue" name="fourth"></el-tab-pane>
    <el-tab-pane :label="$lang.order_form_list" name="orderList"></el-tab-pane>
  </el-tabs>
  <div>
    <overview v-if='"first" == activeName'></overview>
    <commodityList v-if='"second" == activeName'></commodityList>
    <productList v-if='"third" == activeName'></productList>
    <taskQueueList v-if='"fourth" == activeName'></taskQueueList>
    <theServer v-if='"theServer" == activeName'></theServer>
    <orderList v-if='"orderList" == activeName'></orderList>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="box">
  <el-row class="mb-20" :gutter="15">
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtxs-20">
        <div class="mb-10">{{ $lang.number_of_api_roducts }}</div>
        <div class="fz-24">{{ client.active_count || 0 }}/{{ client.host_count || 0 }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="mb-10">{{ $lang.have_set_quantity_of_commodity }}</div>
        <div class="fz-24">{{ client.agent_count || 0 }}</div>
      </el-card>
    </el-col>
    <el-col v-if='"zjmf_api" == overview_query.type' :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="mb-10">{{ $lang.number_of_api_requests_yesterday }}</div>
        <div class="fz-24">{{ client.api_count }}&#32;<span class="fz-14">{{ $lang.days_from }}&#32;<i :class='1 == client.up ? "el-icon-caret-top" : "el-icon-caret-bottom"' style="font-size: 18px; color: #00a854"></i>&#32;{{ client.ratio }}</span></div>
      </el-card>
    </el-col>
  </el-row>
  <el-row v-if='"zjmf_api" == overview_query.type' class="mb-20">
    <el-col :xs="24" :sm="6" :md="12">
      <div>&#32;{{ "zjmf_api" == overview_query.type ? $lang.number_of_api_requests : $lang.sales_volume }}&#32;</div>
    </el-col>
    <el-col :xs="24" :sm="18" :md="12">
      <div style="text-align: right">
        <el-tag>{{ $lang.in_seven_days }}</el-tag>
      </div>
    </el-col>
  </el-row>
  <div v-if='"zjmf_api" == overview_query.type' class="chart-limit">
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
        <span>{{ $lang.loading }}...</span>
      </div>
    </div>
    <div class="chart" style="height: 400px" id="myCanvas"></div>
  </div>
  <div v-if='"zjmf_api" == overview_query.type'>
    <div>{{ $lang.list_of_exempted_products }}</div>
    <div>
      <el-table class="mt-20" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="name" :label="$lang.product_name" align="center"></el-table-column>
        <el-table-column prop="ontrial" :label="$lang.trial_number" sortable="" align="center"></el-table-column>
        <el-table-column prop="qty" :label="$lang.maximum_purchase_quantity" sortable="" align="center"></el-table-column>
      </el-table>
    </div>
  </div>
  <el-dialog :title="formData.id ? $lang.edit_exemption : $lang.add_exemption" :visible="DialogVisiable" width="500px" @update:visible="DialogVisiable = $event" @closed="resetForm">
    <el-form ref="addForm" :model="formData" :rules="rules" label-width="110px">
      <el-row :gutter="15">
        <template v-if="formData.id">
          <el-col :xs="24">
            <el-form-item :label='$lang.product_group + "："' prop="description">
              <span>呵呵哒</span>
            </el-form-item>
          </el-col>
          <el-col :xs="24">
            <el-form-item :label='$lang.product_name + "："' prop="description">
              <span>呵呵哒</span>
            </el-form-item>
          </el-col>
        </template>
        <template v-else>
          <el-col :xs="24">
            <el-form-item :label='$lang.product_group + "："' prop="productGroup">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_group" filterable="" clearable="" v-model="formData.productGroup">
                <el-option v-for="(e, t) in producGrouptList" :key="t" :label="e" :value="e"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24">
            <el-form-item :label='$lang.product_name + "："' prop="productName">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_name" filterable="" clearable="" v-model="formData.productName">
                <el-option v-for="(e, t) in producGrouptList" :key="t" :label="e" :value="e"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
        </template>
        <el-col :xs="24">
          <el-form-item :label='$lang.maximum_purchase_quantity + "："' prop="num">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_max_pay_number" v-model.number="formData.num"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item :label='$lang.trial_number + "："' prop="numTwo">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_trial_number" v-model.number="formData.numTwo"></el-input>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="DialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</legacy-template>

<legacy-template index="2">
<div>
  <munualResource></munualResource>
</div>
</legacy-template>

<script>
// Baseline module e04a in js/ConfigureEdit~f71cff67.689ec9c8.js:1:16988
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var i = __adminRender0,
    l = __adminStaticRenderFns0,
    s = (a("b0c0"), __adminRender1),
    r = __adminStaticRenderFns1,
    n = (a("d81d"), a("96cf"), a("1da1")),
    o = a("0085"),
    c = {
      data: function () {
        return {
          client: {},
          tags: [{
            select: !1,
            title: this.$lang.this_week
          }, {
            select: !1,
            title: this.$lang.this_month
          }, {
            select: !1,
            title: this.$lang.annual
          }],
          dateValue: [],
          overview_query: {},
          loading: !1,
          tableData: [1],
          tableLoading: !1,
          DialogVisiable: !1,
          formData: {
            id: "",
            productGroup: "",
            productName: "",
            num: "",
            numTwo: ""
          },
          pickerOptions: {
            disabledDate: function (e) {
              return e.getTime() > Date.now() - 864e5;
            }
          },
          rules: {
            productGroup: [{
              required: !0,
              message: this.$lang.select_product_group,
              trigger: "change"
            }],
            productName: [{
              required: !0,
              message: this.$lang.select_product_name,
              trigger: "change"
            }],
            num: [{
              required: !0,
              message: this.$lang.enter_max_pay_number,
              trigger: "blur"
            }, {
              type: "number",
              message: this.$lang.must_numeric,
              trigger: "blur"
            }],
            numTwo: [{
              required: !0,
              message: this.$lang.enter_trial_number,
              trigger: "blur"
            }, {
              type: "number",
              message: this.$lang.must_numeric,
              trigger: "blur"
            }]
          },
          producGrouptList: []
        };
      },
      mounted: function () {
        this.overview_query = JSON.parse(sessionStorage.getItem("overview_query")), window.addEventListener("resize", this.resize), this.getList();
      },
      methods: {
        getList: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, i;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, e.tableLoading = !0, a = {
                    id: e.overview_query.id
                  }, t.next = 5, Object(o["a"])(a);
                case 5:
                  if (i = t.sent, e.tableLoading = !1, 200 == i.data.status) {
                    t.next = 9;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(i.data.msg));
                case 9:
                  e.client = i.data.data.client, e.tableData = i.data.data.free_products, "zjmf_api" == e.overview_query.type && e.chartFunc(i.data.data.form_api);
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dateChange: function (e) {
          e && (this.tags = this.tags.map(function (e) {
            return e.select = !1, e;
          })), this.dateValue || (this.dateValue = []), this.dateValue.length;
        },
        getDate: function (e) {
          this.tags = this.tags.map(function (t) {
            return e == t.title ? t.select = !t.select : t.select = !1, t;
          }), e == this.$lang.today ? (this.dateValue = [this.$moment().startOf("day"), this.$moment(new Date())], this.dateChange(!1)) : e == this.$lang.this_week ? (this.dateValue = [this.$moment().startOf("week"), this.$moment(new Date())], this.dateChange(!1)) : e == this.$lang.this_month ? (this.dateValue = [this.$moment().startOf("month"), this.$moment(new Date())], this.dateChange(!1)) : e == this.$lang.annual && (this.dateValue = [this.$moment().startOf("year"), this.$moment(new Date())], this.dateChange(!1));
        },
        resize: function () {
          this.myChart.resize();
        },
        chartFunc: function (e) {
          this.myChart = this.$echarts.init(document.getElementById("myCanvas"));
          var t = {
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
              data: [this.$moment(new Date()).add(-6, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(-5, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(-4, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(-3, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(-2, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(-1, "days").format("YYYY-MM-DD"), this.$moment(new Date()).add(0, "days").format("YYYY-MM-DD")]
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
              name: this.$lang.number_of_api_requests,
              type: "line",
              smooth: !0,
              data: e,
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
          this.myChart.setOption(t, !0);
        },
        addExemptionProduct: function () {
          this.DialogVisiable = !0;
        },
        sortChange: function () {},
        resetForm: function () {
          this.formData.id = "", this.$refs.addForm.clearValidate();
        },
        editHandleClick: function (e) {
          this.formData.id = e, this.DialogVisiable = !0;
        },
        submitForm: function () {
          this.$refs.addForm.validate(function (e) {});
        },
        deleteHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.overview_tips, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            t.$message({
              type: "success",
              message: t.$lang.successfully_delete
            });
          }).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.clear_del_tips
            });
          });
        }
      },
      watch: {
        overview_query: function () {
          this.$forceUpdate();
        }
      }
    },
    u = c,
    d = (a("efb2"), a("2877")),
    m = Object(d["a"])(u, s, r, !1, null, "7762f26e", null),
    p = m.exports,
    h = a("d1c8"),
    g = a("81e2"),
    f = a("1789"),
    b = __adminRender2,
    _ = __adminStaticRenderFns2,
    v = a("7179"),
    y = {
      components: {
        munualResource: v["default"]
      }
    },
    $ = y,
    w = Object(d["a"])($, b, _, !1, null, null, null),
    x = w.exports,
    D = a("fb63"),
    k = {
      components: {
        overview: p,
        commodityList: h["a"],
        productList: g["a"],
        taskQueueList: f["a"],
        theServer: x,
        orderList: D["default"]
      },
      data: function () {
        return {
          activeName: "first",
          name: this.$route.query.name
        };
      },
      created: function () {
        if (this.$route.query.id) {
          var e = this.$route.query;
          sessionStorage.setItem("overview_query", JSON.stringify(e));
        }
      },
      methods: {
        handleClick: function () {}
      }
    },
    j = k,
    C = (a("b316"), Object(d["a"])(j, i, l, !1, null, "fee1c8d6", null));
  t["default"] = C.exports;
}
</script>

<style scoped data-scope="data-v-7762f26e">
.box::v-deep .el-input__inner {
  text-align: left;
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
  height: 400px;
  position: relative;
}
.chart-limit .charts_loading {
  position: absolute;
  width: 100%;
  top: 0;
}
.keyOpeningTime {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  height: 55px;
}
@media screen and (max-width:768px) {
  .keyOpeningTime {
    display: block;
  }
}
</style>

<style scoped data-scope="data-v-fee1c8d6">
::v-deep .el-tabs__item {
  padding: 0;
  width: 100px;
  text-align: center;
}
::v-deep .el-tabs__active-bar {
  width: 100px;
}
</style>
