<template>
<div class="box">
  <template v-if="!(showNoOpen || apiLoading || 2 == api_open)">
    <el-row v-for="(e, a) in productList" :key="a" class="mb-20" :gutter="15">
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <el-card>
          <div>
            <div class="keyOpeningTime">
              <div class="mb-10">{{ $lang.api_secret_key }}：{{ client.api_password }}</div>
              <el-tag style="margin-left: 10px" size="small pointer" @click="resetSecritKey">{{ $lang.reset_key }}</el-tag>
              <el-tag class="ml-10 pointer" type="danger" size="small" @click="lockApi">{{ $lang.lock_API }}</el-tag>
            </div>
            <div>
              <div style="margin-bottom: 7px">
                <span v-if='"" != client.api_create_time &amp;&amp; 0 != client.api_create_time'>{{ $lang.open_time }}：{{ $moment(1e3 * client.api_create_time).format("YYYY-MM-DD HH:mm:ss") }}</span>
                <span v-else>-</span>
              </div>
            </div>
          </div>
        </el-card>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <el-card class="tac mtxs-20">
          <div class="mb-10">{{ $lang.API_products_number }}</div>
          <div class="fz-22">{{ client.active_count }}/{{ client.host_count }}</div>
        </el-card>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <el-card class="tac mtsm-20">
          <div class="mb-10">{{ $lang.commodity_number }}</div>
          <div class="fz-22">{{ client.agent_count }}</div>
        </el-card>
      </el-col>
      <el-col :span="6" :xs="24" :sm="12" :md="6">
        <el-card class="tac mtsm-20">
          <div class="mb-10">{{ $lang.req_API_number_today }}</div>
          <div>
            <span class="fz-22 mr-5">{{ client.api_count }}</span>
            <span>&#32;{{ $lang.day_from }}&#32;<i v-if="1 == client.up" class="el-icon-caret-top" style="color: #34c38f; font-size: 18px"></i><i v-else class="el-icon-caret-bottom" style="color: #e64a19; font-size: 18px"></i>&#32;{{ client.ratio }}&#32;</span>
          </div>
        </el-card>
      </el-col>
    </el-row>
    <el-row class="mb-20">
      <el-col :xs="24" :sm="6" :md="12">
        <div>&#32;{{ $lang.req_API_number }}&#32;</div>
      </el-col>
      <el-col :xs="24" :sm="18" :md="12">
        <div class="tar">
          <el-tag class="cursor-pointer selectTag">{{ $lang.nearly_7 }}</el-tag>
        </div>
      </el-col>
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
      <div class="chart" style="height: 400px" id="myCanvas"></div>
    </div>
    <div>
      <div>{{ $lang.exempted_product }}</div>
      <div>
        <el-button style="float: right; margin-bottom: 10px" size="small" type="primary" @click="addExemptionProduct">{{ $lang.new_add }}</el-button>
        <el-table class="mt-20" style="width: 100%" :data="freeProducts" border="" @sort-change="sortChange">
          <div slot="empty">
            <span v-if="!freeProducts.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
            <span v-if="!(freeProducts.length || tableLoading)">{{ $lang.no_data }}</span>
          </div>
          <el-table-column prop="name" :label="$lang.product_name"></el-table-column>
          <el-table-column prop="ontrial" :label="$lang.trial_number" sortable=""></el-table-column>
          <el-table-column prop="qty" :label="$lang.max_pay_number" sortable=""></el-table-column>
          <el-table-column :label="$lang.operate" align="center">
            <template slot-scope="{ row: a }">
              <el-button class="span-primary" :disabled="0 == zjmf_cw_license_type" size="small" type="text" icon="el-icon-edit" @click="editHandleClick(a)">&#32;{{ $lang.edit }}&#32;</el-button>
              <el-button class="span-danger" :disabled="0 == zjmf_cw_license_type" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(a.id)">{{ $lang.delete }}</el-button>
            </template>
          </el-table-column>
        </el-table>
      </div>
    </div>
  </template>
  <template v-if="showNoOpen &amp;&amp; !apiLoading &amp;&amp; 2 != api_open">
    <div class="center">
      <div class="no-open-box">
        <div style="text-align: center">
          <p style="font-size: 20px; color: #333">{{ $lang.not_turnon_API }}</p>
          <img src="img/no-open.84519a82.png" alt="">
          <p>
            <el-button type="primary" size="small" @click="openApi">{{ $lang.immediate_open }}</el-button>
          </p>
        </div>
      </div>
    </div>
  </template>
  <template v-if="!(showNoOpen || apiLoading || 2 != api_open)">
    <div class="center">
      <div class="locked-box">
        <div>
          <p style="font-size: 20px; color: #333">{{ $lang.customer_lock_API }}</p>
          <p style="font-size: 12px; color: #999">{{ $lang.lock_time }}：{{ $moment(1e3 * client.api_lock_time).format("YYYY-MM-DD HH:mm:ss") }}</p>
          <p style="font-size: 12px; color: #999">{{ $lang.lock_reason }}：{{ client.lock_reason }}</p>
          <p>
            <el-button type="primary" icon="el-icon-lock" @click="unlockApi">{{ $lang.unlocked }}</el-button>
          </p>
        </div>
        <div>
          <img src="img/locked.389a0d50.png" alt="">
        </div>
      </div>
    </div>
  </template>
  <el-dialog :title="formData.id ? $lang.edit_exemption : $lang.add_exemption" :visible="DialogVisiable" width="500px" @update:visible="DialogVisiable = $event" @closed="resetForm">
    <el-form ref="addForm" :model="formData" :rules="rules" label-width="110px">
      <el-row :gutter="15">
        <template>
          <el-col :xs="24">
            <el-form-item :label="$lang.product_group" prop="groupId">
              <el-select v-if='"add" === type' :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_group" filterable="" clearable="" @change="changeProductGroup" v-model="formData.groupId">
                <el-option v-for="(t, e) in productGroup" :key="e" :label="t.name" :value="t.id"></el-option>
              </el-select>
              <span v-else>{{ groupName }}</span>
            </el-form-item>
          </el-col>
          <el-col :xs="24">
            <el-form-item :label="$lang.product_name" :prop='"add" === type ? "pid" : ""'>
              <el-select v-if='"add" === type' :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_name" multiple="" collapse-tags="" filterable="" clearable="" v-model="formData.pid">
                <el-option v-for="(t, e) in products" :key="e" :label="t.name" :value="t.id"></el-option>
              </el-select>
              <span v-else>{{ productName }}</span>
            </el-form-item>
          </el-col>
        </template>
        <el-col :xs="24">
          <el-form-item :label="$lang.max_pay_number" prop="qty">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_max_pay_number" v-model.number="formData.qty"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item :label="$lang.trial_number" prop="ontrial">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_trial_number" v-model.number="formData.ontrial"></el-input>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="DialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.lock_reason" :visible="showReasonModal" width="500px" @update:visible="showReasonModal = $event" @closed="resetForm">
    <el-form ref="reasonForm" :model="reasonFormData" label-width="110px">
      <el-row :gutter="15">
        <el-col :xs="24">
          <el-form-item :label="$lang.lock_reason" prop="lock_reason">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_lock_reason" v-model.number="reasonFormData.lock_reason"></el-input>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="showReasonModal = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitLockApi">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module fe5e in js/CustomerAdd~31ecd969.16507cba.js:1:23116
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4de4"), a("4160"), a("d81d"), a("b0c0"), a("159b"), a("a27e"));
  function o(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/summary",
      params: t
    });
  }
  function i(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/reset",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/toggle",
      method: "post",
      data: t
    });
  }
  function c(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/freepage",
      params: t
    });
  }
  function u(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/freepage",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/freepage",
      method: "delete",
      data: t
    });
  }
  function m(t) {
    return Object(n["a"])({
      url: "zjmf_finance_api/open",
      method: "post",
      data: t
    });
  }
  var p = {
      data: function () {
        return {
          reasonFormData: {
            lock_reason: ""
          },
          showReasonModal: !1,
          api_open: "",
          apiLoading: !1,
          showNoOpen: !1,
          type: "add",
          productName: "",
          groupName: "",
          client: {
            api_password: "",
            api_create_time: "",
            agent_count: "",
            host_count: "",
            active_count: "",
            api_count: "",
            ratio: "",
            up: "",
            api_lock_time: "",
            lock_reason: ""
          },
          formApi: [],
          freeProducts: [],
          productGroup: [],
          products: [],
          productList: [1],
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
          pickerOptions: {
            disabledDate: function (t) {
              return t.getTime() > Date.now() - 864e5;
            }
          },
          loading: !1,
          tableLoading: !1,
          DialogVisiable: !1,
          formData: {
            id: "",
            groupId: "",
            pid: [],
            qty: "",
            ontrial: ""
          },
          rules: {
            groupId: [{
              required: !0,
              message: this.$lang.select_product_group,
              trigger: "change"
            }],
            pid: [{
              type: "array",
              required: !0,
              message: this.$lang.select_product_name,
              trigger: "change"
            }],
            qty: [{
              required: !0,
              message: this.$lang.enter_max_pay_number,
              trigger: "blur"
            }, {
              type: "number",
              message: this.$lang.must_numeric,
              trigger: "blur"
            }],
            ontrial: [{
              required: !0,
              message: this.$lang.enter_trial_number,
              trigger: "blur"
            }, {
              type: "number",
              message: this.$lang.must_numeric,
              trigger: "blur"
            }]
          },
          producGrouptList: [],
          zjmf_cw_license_type: 1
        };
      },
      mounted: function () {
        this.getApiData(), window.addEventListener("resize", this.resize), this.zjmf_cw_license_type = sessionStorage.getItem("zjmf_cw_license_type");
      },
      methods: {
        openApi: function () {
          var t = this,
            e = {
              uid: this.$route.query.id,
              api_open: 1
            };
          m(e).then(function (e) {
            200 === e.data.status ? (t.$message.success(e.data.msg), t.showNoOpen = !1, t.getApiData()) : t.$message.error(e.data.msg);
          });
        },
        changeProductGroup: function () {
          var t = this;
          this.products = this.productGroup.filter(function (e) {
            return e.id == t.formData.groupId;
          })[0].products;
        },
        getProductInfo: function (t) {
          var e = this;
          void 0 != this.$refs.addForm && this.$refs.addForm.resetFields(), "add" === this.type && c().then(function (t) {
            200 === t.data.status && (e.productGroup = t.data.data.groups, e.DialogVisiable = !0);
          }), "edit" === this.type && c({
            id: t
          }).then(function (t) {
            200 === t.data.status && (e.formData = t.data.data.free_product, e.productGroup = t.data.data.groups, e.formData.groupId = "1s", t.data.data.groups.forEach(function (a) {
              a.products.forEach(function (r) {
                r.id === t.data.data.free_product.pid && (e.productName = r.name, e.groupName = a.name);
              });
            }), e.DialogVisiable = !0);
          });
        },
        unlockApi: function () {
          var t = this;
          l({
            uid: this.$route.query.id,
            api_open: 1
          }).then(function (e) {
            200 === e.data.status ? (t.$message.success(e.data.msg), t.getApiData()) : t.$message.error(e.data.msg);
          });
        },
        lockApi: function () {
          var t = this;
          this.$confirm(this.$lang.lock_not_use, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            t.showReasonModal = !0;
          }).catch(function () {});
        },
        submitLockApi: function () {
          var t = this;
          l({
            uid: this.$route.query.id,
            api_open: 2,
            lock_reason: this.reasonFormData.lock_reason
          }).then(function (e) {
            200 === e.data.status ? (t.showReasonModal = !1, t.$message.success(e.data.msg), t.getApiData()) : (t.showReasonModal = !1, t.$message.error(e.data.msg));
          });
        },
        resetSecritKey: function () {
          var t = this;
          this.$confirm(this.$lang.confirm_reset_key, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            i({
              uid: t.$route.query.id
            }).then(function (e) {
              200 === e.data.status ? (t.$message.success(e.data.msg), t.getApiData()) : t.$message.error(e.data.msg);
            });
          }).catch(function () {});
        },
        getApiData: function () {
          var t = this;
          this.apiLoading = !0, o({
            uid: this.$route.query.id
          }).then(function (e) {
            200 === e.data.status && (t.client = e.data.data.client, t.formApi = e.data.data.form_api, t.freeProducts = e.data.data.free_products, t.api_open = e.data.data.client.api_open, t.apiLoading = !1, t.$nextTick(function () {
              t.chartFunc(t.formApi);
            })), 400 === e.data.status && (t.showNoOpen = !0, t.apiLoading = !1);
          });
        },
        dateChange: function (t) {
          t && (this.tags = this.tags.map(function (t) {
            return t.select = !1, t;
          })), this.dateValue || (this.dateValue = []), this.dateValue.length;
        },
        getDate: function (t) {
          var e = this.$moment(new Date()).add(-1, "days").format("YYYY-MM-DD 23:59");
          this.tags = this.tags.map(function (e) {
            return t == e.title ? e.select = !e.select : e.select = !1, e;
          }), t == this.$lang.this_week ? (this.dateValue = [this.$moment().startOf("week"), this.$moment(e)], this.dateChange(!1)) : t == this.$lang.this_month ? (this.dateValue = [this.$moment().startOf("month"), this.$moment(e)], this.dateChange(!1)) : t == this.$lang.annual && (this.dateValue = [this.$moment().startOf("year"), this.$moment(e)], this.dateChange(!1));
        },
        resize: function () {
          this.myChart.resize();
        },
        chartFunc: function (t) {
          this.myChart = this.$echarts.init(document.getElementById("myCanvas"));
          var e = {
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
              name: this.$lang.req_API_number,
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
          this.myChart.setOption(e, !0);
        },
        addExemptionProduct: function () {
          0 != sessionStorage.getItem("zjmf_cw_license_type") ? (this.type = "add", this.getProductInfo()) : this.$message.warning(this.$lang.free_version_not_use);
        },
        sortChange: function () {},
        resetForm: function () {
          this.formData = {
            id: "",
            groupId: "",
            pid: "",
            qty: "",
            ontrial: ""
          }, this.products = [];
        },
        editHandleClick: function (t) {
          this.type = "edit", this.getProductInfo(t.id);
        },
        submitForm: function () {
          var t = this;
          this.$refs.addForm.validate(function (e) {
            if (e) {
              var a = {};
              "add" === t.type && (a = {
                uid: t.$route.query.id,
                pids: t.formData.pid,
                ontrial: t.formData.ontrial,
                qty: t.formData.qty
              }), "edit" === t.type && (a = {
                id: t.formData.id,
                ontrial: t.formData.ontrial,
                qty: t.formData.qty
              }), u(t.$qs.stringify(a)).then(function (e) {
                200 === e.data.status ? (t.$message.success(e.data.msg), t.DialogVisiable = !1, t.getApiData()) : t.$message.error(e.data.msg);
              });
            }
          });
        },
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.overview_tips, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            d({
              id: t
            }).then(function (t) {
              200 === t.data.status ? (e.$message.success(t.data.msg), e.getApiData()) : e.$message.error(t.data.msg);
            });
          }).catch(function () {
            e.$message({
              type: "info",
              message: e.$lang.cancel_delete
            });
          });
        }
      }
    },
    g = p,
    f = (a("88e8"), a("2877")),
    _ = Object(f["a"])(g, r, s, !1, null, "74d74acd", null);
  e["default"] = _.exports;
}
</script>
