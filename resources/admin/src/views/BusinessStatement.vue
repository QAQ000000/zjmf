<template>
<div class="statement custom-tabs">
  <el-tabs @tab-click="tabsSearch" v-model="typeTabActive">
    <el-tab-pane v-for="(e, t) in typeOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
  </el-tabs>
  <h5 class="mt-0">{{ $lang.transaction_stream_water_hint }}</h5>
  <div class="features_warpper">
    <el-button size="small" :loading="flowloading" @click="changeFlowArea">{{ $lang.add_transaction_stream_water }}</el-button>
    <el-button size="small" @click="changeSearchArea">&#32;{{ searchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
  </div>
  <div style="margin-top: 15px">
    <transition name="el-zoom-in-top">
      <template v-if="searchArea">
        <el-form ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="search" label-width="100px">
          <el-form-item :label="$lang.show" prop="show">
            <el-select :style='{   width: "160px" }' size="small" clearable="" v-model="search.show">
              <el-option v-for="(e, t) in showOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.enter_describe" clearable="" @keyup.enter.native="getTableData" v-model="search.description"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.sum" prop="amount">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter_sum" clearable="" @keyup.enter.native="getTableData" v-model="search.amount"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.payment_account_number" prop="trans_id">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter_payment_account_number" clearable="" @keyup.enter.native="getTableData" v-model="search.trans_id"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.start_time" prop="start_time">
            <el-date-picker :style='{   width: "180px" }' size="small" type="datetime" :placeholder="$lang.select_start_time" clearable="" v-model="search.start_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.end_time" prop="end_time">
            <el-date-picker :style='{   width: "180px" }' size="small" type="datetime" :placeholder="$lang.select_end_time" clearable="" v-model="search.end_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.payment_mode" prop="gateway">
            <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="search.gateway">
              <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.sell" prop="sale_id">
            <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.select_sell" clearable="" v-model="search.sale_id">
              <el-option v-for="(e, t) in saleOptions" :key="t" :label="e.label" :value="e.value"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label=" ">
            <el-button size="mini" type="primary" :loading="btnLoading" @click="getTableData">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="resetSearchForm">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </template>
    </transition>
    <template v-if="flowArea">
      <el-row :gutter="100">
        <el-form ref="addForm" :model="addformData" :rules="addrules" label-width="85px">
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.associated_with_user" :rules="[{   required: true }]">
              <el-autocomplete :style='{   width: "100%" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="addformData.username">
                <template slot-scope="{ item: r }">
                  <el-row>
                    <el-col :span="24">
                      <span style="font-size: 14px">{{ r.username }}</span>
                      <span>{{ r.companyname ? " (" + r.companyname + ")" : "" }}</span>
                      <span>{{ r.id ? " - #" + r.id : "" }}</span>
                    </el-col>
                    <el-col style="margin-top: -10px" :span="24">
                      <span style="font-size: 12px; color: #999">{{ r.email }}</span>
                    </el-col>
                  </el-row>
                </template>
              </el-autocomplete>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.time" prop="pay_time">
              <el-date-picker :style='{   width: "100%" }' size="small" type="datetime" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="addformData.pay_time"></el-date-picker>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.describe" prop="description">
              <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="addformData.description"></el-input>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.payment_account_number" prop="trans_id">
              <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_payment_account_number" clearable="" v-model="addformData.trans_id"></el-input>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.bill_serial_number" prop="invoice_id">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_serial_number" filterable="" clearable="" v-model="addformData.invoice_id">
                <el-option v-for="(e, t) in invoiceOptions" :key="t" :label="e" :value="e"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.payment_term" prop="gateway">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="addformData.gateway">
                <el-option v-for="(e, t) in gatewayOptions" :key="t" :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.income" prop="amount_in">
              <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="addformData.amount_in"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.expenditure" prop="amount_out">
              <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_expenditure" clearable="" v-model="addformData.amount_out"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.currency_type" prop="currency">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_currency_type" clearable="" v-model="addformData.currency">
                <el-option v-for="(e, t) in currencyOptions" :key="t" :label="e.code" :value="e.code" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.advance" prop="refund">
              <el-checkbox true-label="1" false-label="0" v-model="addformData.refund">{{ $lang.add_to_user_balance }}&#32;</el-checkbox>
            </el-form-item>
          </el-col>
          <el-col class="tac" :span="24">
            <el-button size="small" type="primary" :loading="btnLoading" @click="addSubmitForm">{{ $lang.submit }}</el-button>
            <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
          </el-col>
        </el-form>
      </el-row>
    </template>
  </div>
  <el-table class="mt-20" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column :label="$lang.client_name" prop="username">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          <div :style='{   color: "#798494" }'>{{ t.row.companyname }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.time" prop="create_time" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.pay_time ? $moment(1e3 * t.row.pay_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.payment_term" prop="gateway"></el-table-column>
    <el-table-column :label="$lang.describe" prop="description"></el-table-column>
    <el-table-column :label="$lang.sum" prop="amount_in" sortable="">
      <template slot-scope="{ row: r }">
        <el-row>
          <el-col v-if="parseFloat(r.amount_in - r.amount_out) &gt; 0 || parseFloat(r.amount_in - r.amount_out) &lt; 0">&#32;{{ r.prefix }}{{ parseFloat(r.amount_in - r.amount_out).toFixed(2) }}{{ r.suffix }}&#32;</el-col>
          <el-col v-else-if="0 === parseFloat(r.amount_in - r.amount_out)">&#32;{{ r.prefix }}{{ parseFloat(r.amount_in).toFixed(2) }}{{ r.suffix }}&#32;</el-col>
        </el-row>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.sell" prop="sale_id" width="110"></el-table-column>
    <el-table-column :label="$lang.serial_number" prop="trans_id" width="280">
      <template slot-scope="{ row: r }">
        <div class="flowtd">
          <div class="flowtd-top">{{ $lang.bill }}: <router-link :to='{   path: "/bill-detail",   query: {     id: r.invoice_id,     uid: r.uid   } }' tag="div"><el-link>({{ "#" + r.invoice_id }})</el-link></router-link></div>
          <div class="flowtd-bottom">{{ $lang.serial_number }}:{{ r.trans_id || "-" }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.type" prop="type_zh" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editStatement(t.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="handleDelete(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <div class="clearfix">
    <span class="mr-20 fr">
      <span class="total-label">{{ $lang.this_page_in_total }}: </span>
      <span>{{ price }}</span>
    </span>
  </div>
  <el-pagination class="mt-10 mb-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="$lang.edit_flow_record" @open="onOpen" @close="onClose">
    <el-row :gutter="100">
      <el-form ref="editForm" :model="editformData" :rules="editrules" label-width="80px">
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.running_water_id" prop="id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_running_water_id" readonly="" clearable="" v-model="editformData.id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.payment_mode" prop="gateway">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="editformData.gateway">
              <el-option v-for="(e, t) in gatewayDiaOptions" :key="t" :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.time" prop="pay_time">
            <el-date-picker :style='{   width: "100%" }' size="small" type="date" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="editformData.pay_time"></el-date-picker>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.income" prop="amount_in">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="editformData.amount_in"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.expenditure" prop="amount_out">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_expenditure" clearable="" v-model="editformData.amount_out"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.bill_id" prop="invoice_id">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_serial_number" filterable="" clearable="" v-model="editformData.invoice_id">
              <el-option v-for="(e, t) in invoiceOptions" :key="t" :label="e" :value="e"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <div class="summary">
    <h2>{{ $lang.summation }}</h2>
    <el-table :data="summary" border="">
      <div slot="empty">
        <span v-if="!summary.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(summary.length || tableLoading02)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="code" :label="$lang.currency"></el-table-column>
      <el-table-column prop="info.amount_in" :label="$lang.total_income">
        <template slot-scope="t">&#32;{{ t.row.info.amount_in }}&#32;</template>
      </el-table-column>
      <el-table-column prop="info.amount_out" :label="$lang.total_spend">
        <template slot-scope="t">&#32;{{ t.row.info.amount_out }}&#32;</template>
      </el-table-column>
      <el-table-column prop="info.surplus" :label="$lang.total_surplus">
        <template slot-scope="t">&#32;{{ t.row.info.surplus }}&#32;</template>
      </el-table-column>
    </el-table>
  </div>
</div>
</template>

<script>
// Baseline module c9e0 in js/BusinessStatement~31ecd969.8107ebee.js:1:3555
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("4160"), a("b0c0"), a("a9e3"), a("d3b7"), a("ac1f"), a("25f0"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("af9c"),
    i = a("19d6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.deal_flow
      },
      filters: {
        typeFilter: function (e) {
          switch (e) {
            case "recharge":
              return "充值";
            case "host":
              return "产品";
            case "renew":
              return "续费";
            case "all":
              return "全部";
            case "combine":
              return "合并账单";
          }
        }
      },
      data: function () {
        return {
          price: "",
          flowloading: !1,
          searchArea: !1,
          flowArea: !1,
          tableLoading02: !1,
          tableLoading: !1,
          saleOptions: [],
          activeName: "",
          tableData: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          temp: {},
          dialogVisible: !1,
          summary: [],
          search: {
            username: "",
            sale_id: "",
            uid: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            show: void 0,
            description: void 0,
            trans_id: void 0,
            start_time: void 0,
            end_time: void 0,
            amount: void 0,
            gateway: void 0,
            type: ""
          },
          showOptions: [{
            label: this.$lang.payment_has_been_received,
            value: "amount_in"
          }, {
            label: this.$lang.payment_has_been_sent,
            value: "amount_out"
          }],
          paymentOptions: [],
          addformData: {
            refund: 0,
            uid: void 0,
            pay_time: null,
            description: void 0,
            trans_id: void 0,
            invoice_id: void 0,
            gateway: void 0,
            amount_in: 0,
            amount_out: 0,
            fees: 0,
            currency: void 0
          },
          addrules: {
            uid: [{
              required: !0,
              message: this.$lang.select_the_associated_user,
              trigger: "change"
            }],
            pay_time: [{
              required: !0,
              message: this.$lang.select_time,
              trigger: "change"
            }],
            description: [{
              required: !0,
              message: this.$lang.enter_describe,
              trigger: "change"
            }],
            trans_id: [],
            invoice_id: [],
            gateway: [],
            amount_in: [],
            amount_out: [],
            currency: [],
            fees: []
          },
          uidOptions: [],
          invoiceOptions: [],
          gatewayOptions: [],
          currencyOptions: [],
          editformData: {
            id: void 0,
            currency: 1,
            gateway: void 0,
            pay_time: null,
            amount_in: void 0,
            amount_out: void 0,
            fees: void 0,
            invoice_id: void 0
          },
          editrules: {
            id: [{
              required: !0,
              message: this.$lang.enter_running_water_id,
              trigger: "blur"
            }],
            currency: [],
            gateway: [],
            pay_time: [],
            amount_in: [],
            amount_out: [],
            fees: [],
            invoice_id: []
          },
          gatewayDiaOptions: [],
          btnLoading: !1,
          typeTabActive: "",
          typeOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.recharge,
            value: "recharge"
          }, {
            label: this.$lang.product,
            value: "host"
          }, {
            label: this.$lang.renew,
            value: "renew"
          }]
        };
      },
      methods: {
        tabsSearch: function (e) {
          window.cancel(), this.search.type = e.name, this.getTableData();
        },
        changeSearchArea: function () {
          this.flowArea = !1, this.searchArea = !this.searchArea;
        },
        changeFlowArea: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.flowloading = !0, t.next = 3, e.handleClick();
                case 3:
                  e.searchArea = !1, e.flowArea = !e.flowArea, e.flowloading = !1;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        clearUid: function () {
          this.addformData.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.addformData.username = e.username, this.addformData.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function r() {
            var n, l, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(s["f"])(e);
                case 2:
                  if (n = r.sent, l = n.data, 200 === l.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(l.msg), r.abrupt("return");
                case 7:
                  l.data.length ? t(l.data) : (i = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getTableData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.search, location.href, e.$route.query), e.tableLoading = !0, e.activeName = "", e.btnLoading = !0, e.tableLoading02 = !0, t.next = 7, Object(i["g"])(e.search);
                case 7:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 14;
                    break;
                  }
                  return e.$message.error(e.$lang.request_failed), t.abrupt("return", !1);
                case 14:
                  e.tableData = r.data, e.total = r.page.total, e.summary = e.objToArr(r.count), e.price = r.amount_in_totals;
                case 18:
                  e.btnLoading = !1, e.tableLoading = !1, e.tableLoading02 = !1;
                case 21:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "AESC" : this.search.sort = "DESC", this.getTableData();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        getPaymentData: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["f"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.paymentOptions = r.gateway, e.saleOptions = r.salelist;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleClick: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["e"])();
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.gatewayOptions = r.data.gateways, e.currencyOptions = r.data.currency, e.addformData.currency = e.currencyOptions.length ? e.currencyOptions[0].code : void 0, e.addformData.pay_time = Number(new Date().getTime().toString().substr(0, 10) + "000");
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        userSelectChange: function (e) {
          var t = this;
          (this.uidOptions || []).forEach(function (a) {
            a.id === e && (t.invoiceOptions = a.invoices);
          });
        },
        handleDelete: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.$confirm(t.$lang.delete_flow_record_hint, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    Object(i["b"])(e.id).then(function (e) {
                      200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.stream_has_been_deleted), t.getTableData());
                    });
                  }).catch(function () {});
                case 1:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editStatement: function (e) {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.dialogVisible = !0, t.editformData.id = e.id, a.next = 4, Object(i["c"])(e.id);
                case 4:
                  r = a.sent, t.gatewayDiaOptions = r.data.gateway, t.invoiceOptions = r.data.invoices, r.data.list.pay_time = r.data.list.pay_time ? 1e3 * r.data.list.pay_time : new Date().getTime(), t.editformData = r.data.list;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        resetSearchForm: function () {
          this.$refs.elForm.resetFields(), this.search.show = void 0;
        },
        addSubmitForm: function () {
          var e = this;
          this.$refs.addForm.validate(function () {
            var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
              var r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (e.addformData.uid) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.error(e.$lang.enter_associated_user), t.abrupt("return");
                  case 5:
                    return e.btnLoading = !0, t.next = 8, Object(i["a"])(e.addformData);
                  case 8:
                    r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getTableData(), e.$refs.addForm.resetFields(), Object.assign(e.addformData, e.$options.data().addformData), e.$nextTick(function () {
                      e.$refs.addForm.clearValidate(), e.addformData.username = "";
                    })) : e.$message.error(r.data.msg), e.btnLoading = !1;
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.addForm.resetFields();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getTableData();
        },
        currentChange: function (e) {
          this.getTableData();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.editForm.resetFields(), this.dialogVisible = !1;
        },
        close: function () {
          this.dialogVisible = !1, this.$emit("update:visible", !1);
        },
        handelConfirm: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.$refs.editForm.validate(function () {
                    var t = Object(l["a"])(regeneratorRuntime.mark(function t(a) {
                      var r;
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (a) {
                              t.next = 2;
                              break;
                            }
                            return t.abrupt("return", !1);
                          case 2:
                            return e.btnLoading = !0, t.next = 5, Object(i["d"])(e.editformData.id, e.editformData);
                          case 5:
                            r = t.sent, 200 !== r.data.status ? e.$message.error(r.data.msg) : (e.close(), e.$message.success(r.data.msg), e.summary = [], e.getTableData()), e.btnLoading = !1;
                          case 8:
                          case "end":
                            return t.stop();
                        }
                      }, t);
                    }));
                    return function (e) {
                      return t.apply(this, arguments);
                    };
                  }());
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        objToArr: function (e) {
          var t = [];
          for (var a in e) {
            var r = {
              code: a,
              info: e[a]
            };
            t.push(r);
          }
          return t;
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getPaymentData(), this.getTableData();
      }
    },
    c = o,
    u = (a("10c2"), a("2877")),
    d = Object(u["a"])(c, r, n, !1, null, "4b621598", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-4b621598">
.statement::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.statement::v-deep .el-table td {
  height: 50px !important;
  padding: 0 !important;
}
.statement::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.cli_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.flowtd .flowtd-top {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  line-height: 22px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  position: relative;
}
.flowtd .flowtd-top:after {
  -webkit-transition: all .2s;
  transition: all .2s;
  content: "";
  display: block;
  position: absolute;
  left: -10px;
  bottom: 0;
  background-color: #ebeef5;
  width: 110%;
  height: 1px;
}
.flowtd .flowtd-bottpm {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  line-height: 22px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.total-label {
  font-size: 12px;
}
</style>
