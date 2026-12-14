<template>
<div class="customerbill">
  <el-button class="mt-20" size="small" type="success" icon="el-icon-plus" @click="newBillHandleClick">{{ $lang.add_bill }}</el-button>
  <el-button size="small" @click="showSearchArea = !showSearchArea">{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}</el-button>
  <transition name="el-zoom-in-top">
    <el-row v-if="showSearchArea">
      <el-form ref=" elForm" class="mt-10 mb-20 unfold-search" inline="" :model="search" label-width="100px" size="small">
        <el-form-item :label="$lang.bill_generation_day" prop="">
          <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" v-model="search.create_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.bill_overdue_date" prop="">
          <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" v-model="search.due_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.payment_term" prop="">
          <el-select :style='{   width: "160px" }' :placeholder="$lang.select_payment_term" clearable="" v-model="search.payment">
            <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.bills_day" prop="">
          <el-date-picker :style='{   width: "160px" }' value-format="timestamp" type="date" :placeholder="$lang.option_date" v-model="search.paid_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.payment_status" prop="">
          <el-select :style='{   width: "160px" }' :placeholder="$lang.select_payment_status" clearable="" v-model="search.status">
            <el-option v-for="(e, t) in pay_statusOptions" :key="t" :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.total" prop="">&#32;{{ $lang.to }}&#32;<el-input-number :style='{   width: "42%" }' :controls="false" :precision="2" clearable="" @keyup.enter.native="getData" v-model="search.subtotal_small"></el-input-number>&#32;{{ $lang.go }}&#32;<el-input-number :style='{   width: "42%" }' :controls="false" :precision="2" clearable="" @keyup.enter.native="getData" v-model="search.subtotal_big"></el-input-number></el-form-item>
        <el-form-item :label="$lang.bill_content" prop="">
          <el-input size="small" :placeholder="$lang.enter_bill_content" clearable="" v-model="search.lineitem_desc"></el-input>
        </el-form-item>
        <el-form-item label=" ">
          <el-button size="mini" type="primary" :loading="btnLoading" @click="getData">{{ $lang.search }}</el-button>
          <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </el-row>
  </transition>
  <div class="customerbill_table">
    <el-table style="width: 100%" :data="billList" border="" @selection-change="handleSelectionChange" @sort-change="changeSort">
      <div slot="empty">
        <span v-if="!billList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
        <span v-if="!(billList.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column type="selection" width="50"></el-table-column>
      <el-table-column prop="id" :label="$lang.bill_id" sortable="" width="90" align="center">
        <template slot-scope="{ row: a }">
          <router-link :to='{   path: "/bill-detail",   query: {     id: a.id,     uid: id   } }'>
            <el-link @click="editBillHandleClick(a.id)">{{ a.id }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="create_time" :label="$lang.bill_generation_day" sortable="" min-width="150px">
        <template slot-scope="{ row: n }">&#32;{{ n.create_time ? $moment(1e3 * n.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="due_time" :label="$lang.bill_overdue_date" sortable="" width="135" align="center">
        <template slot-scope="{ row: n }">&#32;{{ n.due_time ? $moment(1e3 * n.due_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="paid_time" :label="$lang.bills_day" sortable="" width="135" align="center">
        <template slot-scope="{ row: n }">&#32;{{ n.paid_time ? $moment(1e3 * n.paid_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="subtotal" :label="$lang.total" sortable="" width="150">
        <template slot-scope="{ row: n }">&#32;{{ n.subtotal }}&#32;</template>
      </el-table-column>
      <el-table-column prop="payment" :label="$lang.payment_mode" sortable="" width="200">
        <template slot-scope="{ row: n }">&#32;{{ n.payment }}&#32;</template>
      </el-table-column>
      <el-table-column prop="status" :label="$lang.state" sortable="" width="100" align="center">
        <template slot-scope="{ row: a }">
          <span v-if="invoice_status[a.status]" :style="{   color: invoice_status[a.status].color }">{{ invoice_status[a.status].name }}</span>
          <div v-if="a.partially_refunded === true">部分退款 {{ a.refunded_amount }}</div>
        </template>
      </el-table-column>
      <el-table-column prop="type" :label="$lang.bill_type" sortable="" width="110"></el-table-column>
      <el-table-column :label="$lang.operation" width="120" align="center">
        <template slot-scope="{ row: a }">
          <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editBillHandleClick(a.id)">{{ $lang.to_view }}</el-button>
          <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteBillHandleClick(a.id)">{{ $lang.delete }}&#32;</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-row class="mt-10 mb-10">
    <el-col :md="24">
      <div>&#32;{{ $lang.selected_item }}: <el-button size="small" type="success" @click="markPaidHandleClick">{{ $lang.mark_paid }}</el-button><el-button size="small" type="primary" :disabled="combineInvoice.count &lt; 2 || !invoiceIds.length" @click="combineDialogVis = true">{{ $lang.merge_bill }}</el-button><el-button size="small" @click="markCancelledHandleClick">{{ $lang.marked_cancell }}</el-button><el-button size="small" @click="copyBillHandleClick">{{ $lang.copy_bill }}</el-button><el-button size="small" type="danger" @click="deleteOrderHandleClick">{{ $lang.delete }}</el-button></div>
    </el-col>
  </el-row>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="combineDialogVis" :title="$lang.merge_bill" width="500px" @update:visible="combineDialogVis = $event">
    <el-collapse accordion="" v-model="activeName">
      <el-collapse-item v-for="(t, a) in combineInvoice.invoices" :key='a + "combine"' title="">
        <div class="fz-12 color-333 font-bold w-100 flex-between" slot="title">
          <div>{{ $lang.bill + "#" + t.id }}</div>
          <div>{{ combineInvoice.currency.prefix }}{{ parseFloat(t.total).toFixed(2) }}{{ combineInvoice.currency.suffix }}</div>
        </div>
        <div v-for="(t, a) in t.items" :key='a + "sub"' class="flex-between">
          <div class="fz-12 color-999" style="width: 70%">
            <pre style="white-space: pre-wrap; word-break: break-word">{{ t.description }}</pre>
          </div>
          <div class="fz-12 color-999 tar" style="width: 30%">{{ combineInvoice.currency.prefix }}{{ parseFloat(t.amount).toFixed(2) }}{{ combineInvoice.currency.suffix }}</div>
        </div>
      </el-collapse-item>
    </el-collapse>
    <div slot="footer">
      <div class="flex-between">
        <div class="fz-14 color-333 font-bold">&#32;{{ $lang.total }}： {{ combineInvoice.currency.prefix }}{{ parseFloat(combineInvoice.total).toFixed(2) }}&#32;</div>
        <div>
          <el-button size="small" @click="combineDialogVis = false">{{ $lang.cancel }}</el-button>
          <el-button size="small" type="primary" :loading="btnLoading" @click="combineSubmit">{{ $lang.confirm }}</el-button>
        </div>
      </div>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 3d9c in js/CustomerBill~31ecd969.d789c6a3.js:1:192
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("4160"), requireModule("d81d"), requireModule("a9e3"), requireModule("ac1f"), requireModule("841c"), requireModule("1276"), requireModule("159b");
  const customerBillingApi = requireModule("f6b0");
  const {c: getCustomerBillSearch, k: getCustomerInvoices, p: previewCombinedInvoices, j: combineInvoices} = customerBillingApi;
  const {x: getInvoiceSearchOptions, j: deleteInvoices, p: markInvoicesPaid, q: markInvoicesUnpaid, o: cancelInvoices, l: copyInvoices} = requireModule("8879");
  const component = {
      data: function () {
        return {
          invoice_status: {},
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 1300 ? "200px" : "100px",
          id: this.$route.query.id || this.$route.query.uid,
          billList: [],
          total: 0,
          showSearchArea: !1,
          usernameOptions: [],
          pay_statusOptions: [],
          paymentOptions: [],
          search: {
            uid: Number(this.$route.query.id || this.$route.query.uid),
            hid: this.$route.query.hid || undefined,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            payment: void 0,
            status: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            subtotal_small: void 0,
            subtotal_big: void 0,
            lineitem_desc: void 0
          },
          selectedTableDataIds: [],
          btnLoading: !1,
          invoiceIds: [],
          combineInvoice: {
            currency: {},
            invoices: []
          },
          combineDialogVis: !1,
          activeName: ""
        };
      },
      methods: {
        async searchPage() {
          const { data } = await getInvoiceSearchOptions();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.usernameOptions = data.user;
          this.paymentOptions = data.gateway;
          this.pay_statusOptions = data.invoice_payment_status;
        },
        async newBillHandleClick() {
          const { data } = await getCustomerBillSearch({ uid: this.id });
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          setTimeout(() => {
            this.$router.push({
              path: "/bill-detail",
              query: { id: data.invoice_id, uid: this.id }
            });
          }, 500);
        },
        async getData() {
          for (const field of ["create_time", "due_time", "paid_time", "lineitem_desc"]) {
            this.search[field] = this.search[field] || undefined;
          }
          const {uid, hid, ...filters} = this.search;
          const query = {...this.$route.query, searchObj: null};
          for (const [field, value] of Object.entries(filters)) {
            if (value === undefined || value === null || value === "") {
              delete query[field];
            } else {
              query[field] = value;
            }
          }
          const {href} = this.$router.resolve({path: this.$route.path, query});
          history.replaceState(history.state, "", href);
          const cached = this.$store.state.billList;
          if (Object.keys(cached).length) {
            this.billList = cached.invocies;
            this.total = cached.count;
            this.invoice_status = cached.invoice_status;
            return;
          }
          this.tableLoading = true;
          this.btnLoading = true;
          try {
            const {data} = await getCustomerInvoices.call(customerBillingApi, this.search);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return false;
            }
            this.billList = data.invocies;
            this.total = data.count;
            this.invoice_status = data.invoice_status;
          } catch (error) {
            this.$message.error(error.response?.data?.msg || this.$lang.request_failed);
            return false;
          } finally {
            this.tableLoading = false;
            this.btnLoading = false;
          }
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function () {
          this.getData();
        },
        handleSelectionChange: function (selectedBills) {
          this.selectedTableDataIds = [];
          (selectedBills || []).forEach(bill => this.selectedTableDataIds.push(bill.id));
          this.invoiceIds = selectedBills.map(bill => bill.id);
          this.getCombineInvoices();
        },
        changeSort: function ({order, prop}) {
          if (!order) {
            this.getData();
            return false;
          }
          this.search.order = prop;
          this.search.sort = order === "descending" ? "desc" : "asc";
          this.getData();
        },
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.page = 1, this.search.limit = 10, this.search.payment = void 0, this.search.status = void 0, this.search.create_time = void 0, this.search.due_time = void 0, this.search.paid_time = void 0, this.search.subtotal_small = void 0, this.search.subtotal_big = void 0, this.search.lineitem_desc = void 0;
        },
        editBillHandleClick: function (invoiceId) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: invoiceId,
              uid: this.id
            }
          });
        },
        deleteBillHandleClick(id) {
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await deleteInvoices({ ids: [id] });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
          }).catch(() => {});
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
            const { data } = await markInvoicesPaid({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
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
            const { data } = await cancelInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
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
            const { data } = await copyInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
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
            const { data } = await deleteInvoices({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
          }).catch(() => {});
        },
        async getCombineInvoices() {
          const { data } = await previewCombinedInvoices({ uid: this.id, ids: this.invoiceIds });
          if (data.status !== 200) return false;
          this.combineInvoice = data.data;
        },
        async combineSubmit() {
          this.btnLoading = true;
          const { data } = await combineInvoices({ uid: this.id, ids: this.invoiceIds });
          this.btnLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.combineDialogVis = false;
          this.$message.success(data.msg);
          this.getData();
        }
      },
      created: function () {
        const query = this.$route.query;
        if (Object.prototype.hasOwnProperty.call(query, "searchObj")) {
          const numeric = ["page", "limit", "create_time", "due_time", "paid_time", "subtotal_small", "subtotal_big"];
          const {uid, hid, ...filters} = this.search;
          for (const field of Object.keys(filters)) {
            if (typeof query[field] === "string" && query[field] !== "") {
              this.search[field] = numeric.includes(field) ? Number(query[field]) : query[field];
            }
          }
        }
        this.searchPage(), this.getData(), this.$store.commit("setBill", {});
      }
    };
  requireModule("c3b2");
  const {a: normalizeComponent} = requireModule("2877");
  exports.default = normalizeComponent(component, __adminRender0, __adminStaticRenderFns0, false, null, "56c95a36", null).exports;
}
</script>

<style scoped data-scope="data-v-56c95a36">
.customerbill_table {
  margin: 10px 0;
}
::v-deep .el-collapse-item__arrow {
  position: absolute;
  left: 100px;
  top: 18px;
}
::v-deep .el-collapse,::v-deep .el-collapse-item__header,::v-deep .el-collapse-item__wrap {
  border: none;
}
::v-deep .el-collapse-item__header {
  position: relative;
}
::v-deep .el-dialog__body {
  max-height: 500px;
  overflow: auto;
}
</style>
