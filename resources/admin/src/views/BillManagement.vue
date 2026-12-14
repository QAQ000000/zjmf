<template>
<div class="content custom-tabs">
  <el-tabs @tab-click="tabsSearch" v-model="typeTabActive">
    <el-tab-pane v-for="(e, t) in pay_statusCustomOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
  </el-tabs>
  <el-row>
    <el-col :span="24">
      <el-button size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
    </el-col>
  </el-row>
  <transition name="el-zoom-in-top">
    <el-form v-show="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="search" label-width="85px" size="small">
      <el-form-item :label="$lang.client" prop="">
        <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="search.username">
          <template slot-scope="{ item: n }">
            <el-row>
              <el-col :span="24">
                <span style="font-size: 14px">{{ n.username }}</span>
                <span>{{ n.companyname ? " (" + n.companyname + ")" : "" }}</span>
                <span>{{ n.id ? " - #" + n.id : "" }}</span>
              </el-col>
              <el-col style="margin-top: -10px" :span="24">
                <span style="font-size: 12px; color: #999">{{ n.email }}</span>
              </el-col>
            </el-row>
          </template>
        </el-autocomplete>
      </el-form-item>
      <el-form-item :label="$lang.bill_generation_day" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.create_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.bill_overdue_date" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.due_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.payment_term" prop="">
        <el-select :style='{   width: "230px" }' :placeholder="$lang.select_payment_term" v-model="search.payment">
          <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.bills_day" prop="">
        <el-date-picker :style='{   width: "350px" }' type="datetimerange" :range-separator="$lang.go" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="search.paid_time_bak"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.bill_type">
        <el-select :style='{   width: "200px" }' :placeholder="$lang.select_bill_type" v-model="search.type">
          <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.name" :value="e.value" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.sell">
        <el-select :style='{   width: "160px" }' :placeholder="$lang.select_sell" v-model="search.sale_id">
          <el-option v-for="(e, t) in saleOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.order_no" prop="">
        <el-input :style='{   width: "210px" }' size="small" :placeholder="$lang.enter_bill_no" clearable="" v-model="search.invoice_id"></el-input>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchHandeClick">{{ $lang.search }}</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
  </transition>
  <el-table ref="dataTable" class="mt-10" style="width: 100%" :data="billTableData" border="" @selection-change="handleSelectionChange" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!billTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(billTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="55"></el-table-column>
    <el-table-column prop="id" :label='$lang.bill + "#"' width="105" align="center">
      <template slot-scope="t">
        <router-link :to='{   path: "/bill-detail",   query: {     id: t.row.id,     uid: t.row.uid   } }'>
          <el-link @click="editBillHandleClick(t.row.id, t.row.uid)">{{ t.row.id }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="username" :label="$lang.client_name">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          <div :style='{   color: "#798494" }'>{{ t.row.companyname }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.bill_generation_day" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="paid_time" :label="$lang.bills_day" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.paid_time ? $moment(1e3 * t.row.paid_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="due_time" :label="$lang.bill_overdue_date" sortable="" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.due_time ? $moment(1e3 * t.row.due_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="subtotal" :label="$lang.total" sortable=""></el-table-column>
    <el-table-column prop="payment" :label="$lang.payment_term">
      <template slot-scope="{ row: n }">
        <span>{{ parseFloat(n.sub) &gt; 0 ? n.payment : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="sale_id" :label="$lang.sell" width="120"></el-table-column>
    <el-table-column prop="status" :label="$lang.state" sortable="" width="80" align="center">
      <template slot-scope="t">
        <span :style="{   color: t.row.status.color }">{{ t.row.status.name }}</span>
        <div v-if="t.row.partially_refunded === true">部分退款 {{ t.row.refunded_amount }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="type" :label="$lang.bill_type" width="90" align="center"></el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="80" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editBillHandleClick(t.row.id, t.row.uid)">{{ $lang.edit }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-row class="mt-10">
    <el-col :sm="12" :xs="24">&#32;{{ $lang.selected_item }}: <div class="mulBtns"><el-button size="small" type="success" :loading="paidLoading" @click="markPaidHandleClick">{{ $lang.mark_paid }}</el-button><el-button size="small" :loading="cancelLoading" @click="markCancelledHandleClick">{{ $lang.marked_cancell }}</el-button><el-button size="small" :loading="copyLoading" @click="copyBillHandleClick">{{ $lang.copy_bill }}</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteOrderHandleClick">{{ $lang.delete }}</el-button></div></el-col>
    <el-col class="tar" :sm="12" :xs="24">
      <span class="mr-20">
        <span class="total-label">{{ $lang.total }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ totalPrice }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span class="mr-20">
        <span class="total-label">{{ $lang.this_page_in_total }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ price }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
      <span>
        <span class="total-label">{{ $lang.total_is_checked }}: </span>
        <span>{{ billTableData.length ? billTableData[0].prefix : "¥" }}{{ selectedPrice }}{{ billTableData.length ? billTableData[0].suffix : $lang.yuan }}</span>
      </span>
    </el-col>
  </el-row>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
</div>
</template>

<script>
// Baseline module 6dec in js/BillManagement~31ecd969.d37d8269.js:1:753
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("4160"), requireModule("b0c0"), requireModule("a9e3"), requireModule("b680"), requireModule("ac1f"), requireModule("5319"), requireModule("841c"), requireModule("1276"), requireModule("4c53"), requireModule("159b");
  const {a: advancedInvoiceSearch} = requireModule("dd77");
  const {f: searchCustomers} = requireModule("af9c");
  const {x: getInvoiceSearchOptions, f: getInvoices, j: deleteInvoices, p: markInvoicesPaid, q: markInvoicesUnpaid, o: cancelInvoices, l: copyInvoices} = requireModule("8879");
  const component = {
      metaInfo: {
        title: window.zjmf_cw_lang.bill_management
      },
      data: function () {
        return {
          typeTabActive: "",
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          paidLoading: !1,
          cancelLoading: !1,
          copyLoading: !1,
          deleteLoading: !1,
          showSearchArea: !1,
          usernameOptions: [],
          typeOptions: [],
          saleOptions: [],
          pay_statusOptions: {},
          pay_statusCustomOptions: [{
            label: this.$lang.all,
            value: ""
          }, {
            label: this.$lang.recharge,
            value: "recharge"
          }, {
            label: this.$lang.product,
            value: "product"
          }, {
            label: this.$lang.renew,
            value: "renew"
          }, {
            label: this.$lang.line_of_credit,
            value: "credit_limit"
          }],
          paymentOptions: [],
          search: {
            page: 1,
            sale_id: "",
            type: "",
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            username: void 0,
            payment: void 0,
            status: void 0,
            total_small: void 0,
            total_big: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            invoice_id: void 0,
            create_time_bak: [],
            due_time_bak: [],
            paid_time_bak: []
          },
          total: 0,
          billTableData: [],
          selectedTableDataIds: [],
          incomeArr: [],
          btnLoading: !1,
          price: 0,
          totalPrice: 0,
          selectedPrice: 0
        };
      },
      filters: {},
      methods: {
        tabsSearch: function (tab) {
          window.cancel(), this.search.type = tab.name, this.getData();
        },
        goProduct: function (invoiceRow) {
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: invoiceRow.uid,
              hid: invoiceRow.hostid
            }
          });
        },
        async adSearch(page) {
          const params = Object.assign({}, this.$route.query);
          params.page = page;
          params.table = this.$route.query.type;
          params.limit = Number(localStorage.getItem("limit")) || 50;
          const { data } = await advancedInvoiceSearch(params);
          this.billTableData = data.data;
          this.vuexTotal = data.count;
          this.btnLoading = false;
          const query = JSON.parse(JSON.stringify(this.$route.query));
          query.page = page;
          delete query.request_time;
          this.$router.replace({ query });
        },
        adSizeChange: function (page) {
          this.adSearch(page);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (customer) {
          "notFound" !== customer.type && (this.search.username = customer.username, this.search.uid = customer.id);
        },
        async querySearchAsync(query, callback) {
          const { data } = await searchCustomers(query);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          callback(data.data.length ? data.data : [{
            username: this.$lang.no_relevant_data_could_be_found,
            type: "notFound"
          }]);
        },
        async searchPage() {
          const { data } = await getInvoiceSearchOptions();
          if (data.status !== 200) return;
          const typeOptions = [];
          for (const value in data.type_arr) {
            typeOptions.push({ name: data.type_arr[value], value });
          }
          this.typeOptions = typeOptions;
          this.usernameOptions = data.user;
          this.saleOptions = data.salelist;
          this.paymentOptions = data.gateway;
          this.pay_statusOptions = data.invoice_payment_status;
        },
        searchHandeClick: function () {
          this.adPageFlag = false;
          this.OriginalSearch = true;
          this.btnLoading = true;
          this.search.page = 1;
          for (const field of ['create_time', 'due_time', 'paid_time']) this.search[field] = [];
          for (const field of ['create_time', 'due_time', 'paid_time']) {
            this.search[field + '_bak'].forEach(timestamp => this.search[field].push(timestamp / 1000));
          }
          this.getData();
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.limit = 50, this.search.order = "id", this.search.sort = "desc", this.search.username = void 0, this.search.payment = void 0, this.search.status = void 0, this.search.total_small = void 0, this.search.total_big = void 0, this.search.create_time = [], this.search.due_time = [], this.search.paid_time = [], this.search.create_time_bak = [], this.search.due_time_bak = [], this.search.paid_time_bak = [], this.search.type = void 0, this.search.uid = void 0, this.search.sale_id = void 0, this.search.invoice_id = void 0;
        },
        async getData() {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          if (this.$route.query.type && !this.OriginalSearch) {
            this.tableLoading = true;
            this.adPageFlag = true;
            const params = Object.assign({}, this.$route.query);
            params.table = this.$route.query.type;
            params.limit = Number(localStorage.getItem("limit")) || 50;
            this.search.page = this.$route.query.page || 1;
            delete params.type;
            const { data } = await advancedInvoiceSearch(params);
            this.vuexTotal = data.count;
            this.billTableData = data.data;
            this.incomeArr = data.income;
            this.price = data.price ? Number(data.price).toFixed(2) : 0;
            this.totalPrice = data.totalprice ? Number(data.totalprice).toFixed(2) : 0;
            this.tableLoading = false;
            return;
          }
          if (this.$store.state.adFlag && this.first) {
            this.adPageFlag = this.$store.state.adFlag;
            this.vuexTotal = this.$store.state.searchObj.count;
            this.billTableData = this.$store.state.searchObj.data;
            this.incomeArr = this.$store.state.searchObj.income;
            this.price = this.$store.state.searchObj.price ? Number(this.$store.state.searchObj.price).toFixed(2) : 0;
            this.totalPrice = this.$store.state.searchObj.totalprice ? Number(this.$store.state.searchObj.totalprice).toFixed(2) : 0;
            this.first = false;
            this.$store.commit("setAdFlag", false);
            return;
          }
          this.billTableData = [];
          this.tableLoading = true;
          for (const field of ["username", "payment", "status", "total_small", "total_big", "create_time", "due_time", "paid_time", "invoice_id"]) {
            this.search[field] = this.search[field] || undefined;
          }
          const { data } = await getInvoices(this.search);
          if (data.status === 200) {
            this.total = data.page.total;
            this.billTableData = data.data;
            this.incomeArr = data.income;
            this.price = data.price ? Number(data.price).toFixed(2) : 0;
            this.totalPrice = data.totalprice ? Number(data.totalprice).toFixed(2) : 0;
          }
          this.btnLoading = false;
          this.tableLoading = false;
        },
        goToView: function (customerId) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: customerId
            }
          });
        },
        editBillHandleClick: function (invoiceId, customerId) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: invoiceId,
              uid: customerId
            }
          });
        },
        handleSelectionChange: function (selectedBills) {
          this.selectedPrice = 0;
          this.selectedTableDataIds = [];
          (selectedBills || []).forEach(bill => {
            this.selectedTableDataIds.push(bill.id);
            this.selectedPrice += Number(bill.sub);
          });
          this.selectedPrice = this.selectedPrice.toFixed(2);
        },
        sortChange: function ({prop, order}) {
          this.search.order = prop;
          this.search.sort = order === 'ascending' ? 'asc' : 'desc';
          this.getData();
        },
        markPaidHandleClick() {
          if (this.selectedTableDataIds.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.make_sure_mark_paid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.paidLoading = true;
            const { data } = await markInvoicesPaid({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.paidLoading = false;
          }).catch(() => {});
        },
        markUnpaidHandleClick() {
          if (this.selectedTableDataIds.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.make_sure_mark_unpaid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await markInvoicesUnpaid({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
          }).catch(() => {});
        },
        markCancelledHandleClick() {
          if (this.selectedTableDataIds.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.make_sure_mark_cancelled, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.cancelLoading = true;
            const { data } = await cancelInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.cancelLoading = false;
          }).catch(() => {});
        },
        copyBillHandleClick() {
          if (this.selectedTableDataIds.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.make_sure_copy, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.copyLoading = true;
            const { data } = await copyInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.copyLoading = false;
          }).catch(() => {});
        },
        deleteOrderHandleClick() {
          if (this.selectedTableDataIds.length === 0) {
            this.$message.warning(this.$lang.select_operate_data);
            return;
          }
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.deleteLoading = true;
            const { data } = await deleteInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.deleteLoading = false;
          }).catch(() => {});
        },
        sendMessageHandleClick: function () {},
        async handleSizeChange(limit) {
          this.search.limit = limit;
          this.getData();
        },
        async handleCurrentChange(page) {
          this.search.page = page;
          this.getData();
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        vuexData: function (searchResult) {
          this.adPageFlag = !0, this.vuexTotal = searchResult.count, this.billTableData = searchResult.data, this.incomeArr = searchResult.income, this.price = searchResult.price ? Number(searchResult.price).toFixed(2) : 0, this.totalPrice = searchResult.totalprice ? Number(searchResult.totalprice).toFixed(2) : 0, this.$store.commit("setAdFlag", !1), this.first = !1;
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      created: function () {
        const searchFragment = location.href.split("searchObj")[1];
        const encodedSearch = searchFragment ? this.$arrangeUrl(encodeURI(searchFragment)) : undefined;
        if (encodedSearch) {
          const savedSearch = JSON.parse(encodedSearch);
          for (const field in savedSearch) this.search[field] = savedSearch[field];
        }
        this.searchPage(), this.getData();
      }
    };
  requireModule("af3c");
  const {a: normalizeComponent} = requireModule("2877");
  exports.default = normalizeComponent(component, __adminRender0, __adminStaticRenderFns0, false, null, "615a6870", null).exports;
}
</script>

<style scoped data-scope="data-v-615a6870" src="./BillManagement/bill-list.css"></style>
