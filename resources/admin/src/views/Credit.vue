<template>
<div>
  <div v-if="!creditLimitData &amp;&amp; pageloding" style="text-align: center; line-height: 500px" slot="empty">
    <span><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
  </div>
  <div v-if="!(creditLimitData || pageloding)" style="text-align: center; line-height: 500px" slot="empty">
    <span>&#32;{{ $lang.no_data }}&#32;</span>
  </div>
  <div v-if="0 == creditLimitData.is_open_credit_limit" class="creadit_main">
    <div class="creadit_content_wrapper">
      <section class="creadit_main_info">
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.real_name }}</span>
          <span class="main_info_certification">{{ creditLimitData.certify ? $lang.individual_certified : $lang.unverified }}</span>
        </div>
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.mobile_bind }}</span>
          <span class="fz-12 color-333">{{ creditLimitData.phonenumber ? creditLimitData.phonenumber : $lang.no_bind }}</span>
        </div>
        <div class="main_info_item">
          <span class="fz-12 color-999">{{ $lang.email_address }}</span>
          <span class="fz-12 color-333">{{ creditLimitData.email ? creditLimitData.email : $lang.no_bind }}</span>
        </div>
        <div class="main_info_btn">
          <el-button type="primary w-100 h-100" :loading="enableLoading" @click="enableCredit">{{ $lang.enable_credit }}</el-button>
        </div>
      </section>
      <section class="creadit_img">
        <img src="img/credit.70f14354.png" alt="">
      </section>
    </div>
  </div>
  <el-dialog title="启用信用额" :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event">
    <div style="padding-bottom: 10px">{{ $lang.enter_credit_date }}</div>
    <div style="padding-bottom: 15px">{{ $lang.line_credit }}<el-input style="width: 180px" value="" placeholder="" v-model="form.credit_line"></el-input></div>
    <div style="padding-bottom: 15px">{{ $lang.month_bill_date }}&#32;<el-select style="width: 90px" placeholder="" v-model="form.days"><el-option v-for="(e, t) in days" :key="t" :label="e.label" :value="e.value"></el-option></el-select></div>
    <div>{{ $lang.bill_repayment_period }}&#32;<el-input style="width: 60px" value="5" placeholder="" v-model="form.term"></el-input>{{ $lang.day }}</div>
    <div class="dialog-footer" slot="footer">
      <el-button type="primary" @click="showdialogFormVisible">{{ $lang.submit }}</el-button>
      <el-button @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <customerUserCredit v-if="1 == creditLimitData.is_open_credit_limit" :creditLimitData="creditLimitData" :certifiInfo="certifiInfo" @childClik="childClik"></customerUserCredit>
</div>
</template>

<legacy-template index="1">
<div>
  <el-dialog :title="$lang.adjust_amount" :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event">
    <div style="padding-bottom: 10px">{{ $lang.current_total_amount }}：￥{{ creditLimitData.credit_limit }}{{ $lang.yuan }}</div>
    <div style="padding-bottom: 15px">{{ $lang.enter_adjusted_amount }}: <el-input style="width: 180px" type="number" :value="creditForm.credit_limit" placeholder="" v-model="creditForm.credit_limit"></el-input></div>
    <div class="dialog-footer" slot="footer">
      <el-button type="primary" @click='putCreditLimit("edu")'>{{ $lang.confirm }}</el-button>
      <el-button @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.adjust_time" :visible="dialogTime" width="500px" @update:visible="dialogTime = $event">
    <div>{{ $lang.a_month }}&#32;<el-select style="width: 90px" placeholder="" v-model="creditForm.bill_generation_date"><el-option v-for="(e, t) in days" :key="t" :label="e.label" :value="e.value"></el-option></el-select>{{ $lang.daily_generating_bill }}</div>
    <div class="mt-10">{{ $lang.bill_repayment_period }}&#32;<el-input style="width: 60px" value="5" type="number" min="1" max="31" placeholder="" v-model="creditForm.bill_repayment_period"></el-input>&#32;{{ $lang.day }}</div>
    <div class="dialog-footer" slot="footer">
      <el-button type="primary" @click='putCreditLimit("time")'>{{ $lang.confirm_the_change }}</el-button>
      <el-button @click="dialogTime = false">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <div class="title" style="padding: 20px 0">{{ $lang.information }}</div>
  <div class="info_cerdit_box">
    <ul class="info_cerdit">
      <li>{{ $lang.remain_available_amount }}：{{ creditLimitData.prefix }}{{ creditLimitData.credit_limit_balance }}{{ creditLimitData.suffix }}</li>
      <li>{{ $lang.name_authentication }}：{{ creditLimitData.certify ? $lang.individual_has_realname : $lang.unverified }}</li>
      <li>{{ $lang.have_used_limit }}：{{ creditLimitData.prefix }}{{ creditLimitData.credit_limit_used }}{{ creditLimitData.suffix }}</li>
      <li>{{ $lang.mobile_bind }}：{{ creditLimitData.phonenumber ? $lang.is_bind : $lang.no_bind }}</li>
      <li>{{ $lang.total_amount }}：{{ creditLimitData.prefix }}{{ creditLimitData.credit_limit }}{{ creditLimitData.suffix }}&#32;<el-button style="margin-left: 10px" type="primary" size="mini" @click="dialogFormVisible = true">{{ $lang.adjust_amount }}</el-button>&#32;<span class="zhushi" @click="dialogTableVisible = true">{{ $lang.view_adjustment_record }}</span></li>
      <li>{{ $lang.email_address }}：{{ creditLimitData.email ? $lang.is_bind : $lang.no_bind }}</li>
    </ul>
    <div class="cerdit_cierfix cierfix">
      <div class="left" style="margin: 0"><span v-if="!creditLimitData.this_month_bill">{{ $lang.bill_of_month }}</span><span v-if='creditLimitData.this_month_bill &amp;&amp; "Unpaid" == creditLimitData.this_month_bill.status'>{{ $lang.bill_of_month }}</span><span v-if='creditLimitData.this_month_bill &amp;&amp; "Paid" == creditLimitData.this_month_bill.status'>{{ $lang.bill_paid_month }}</span>&#32;{{ creditLimitData.prefix }}{{ creditLimitData.this_month_bill ? creditLimitData.this_month_bill.total : "0" }}&#32;<span v-if='creditLimitData.this_month_bill &amp;&amp; "Unpaid" == creditLimitData.this_month_bill.status'> （{{ $lang.reimbursement }}：{{ creditLimitData.this_month_bill ? creditLimitData.this_month_bill.due_time : "" }}） </span><br>{{ $lang.amount_to_liquidat }}{{ creditLimitData.prefix }}{{ creditLimitData.amount_to_be_settled }}{{ creditLimitData.suffix }}&#32;</div>
      <div class="left">
        <el-button size="mini" @click="deleteCreditLimit">{{ $lang.close_credit }}</el-button>
      </div>
    </div>
    <div class="tishi">{{ $lang.a_month }}{{ creditLimitData.bill_generation_date }}{{ $lang.daily_bill_generation }}{{ creditLimitData.bill_repayment_period }}{{ $lang.day }}&#32;<el-button style="margin-left: 10px" type="primary" size="mini" @click="dialogTime = true">{{ $lang.adjust_date }}</el-button></div>
  </div>
  <div class="title" style="padding: 20px 0">{{ $lang.credit_bill }}</div>
  <div class="content custom-tabs">
    <transition name="el-zoom-in-top">
      <el-form ref="elForm" inline="" :model="search" label-width="85px" size="small">
        <el-form-item :label="$lang.bill_generation_day" prop="">
          <el-date-picker :style='{   width: "350px" }' type="datetimerange" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" v-model="chuyicreate_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.bill_overdue_date" prop="">
          <el-date-picker :style='{   width: "350px" }' type="datetimerange" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" v-model="chuyidue_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.payment_term" prop="">
          <el-select :style='{   width: "160px" }' :placeholder="$lang.select_payment_term" v-model="search.payment">
            <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.payment_status" prop="">
          <el-select :style='{   width: "160px" }' :placeholder="$lang.select_payment_status" v-model="search.status">
            <el-option v-for="(e, t) in invoice_status" :key="t" :label="e.label" :value="e.value"></el-option>
          </el-select>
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
      <el-table-column prop="id" :label='$lang.bill + "#"' sortable="" width="105" align="center">
        <template slot-scope="t">
          <router-link :to='{   path: "/bill-detail",   query: {     id: t.row.id,     uid: t.row.uid   } }'>
            <el-link @click="function (i) {   editBillHandleClick(t.row.id, t.row.uid); }">{{ t.row.id }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="subtotal" width="160" :label="$lang.sum"></el-table-column>
      <el-table-column prop="create_time" :label="$lang.bill_generation_day" sortable="" align="center">
        <template slot-scope="t">
          <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="due_time" :label="$lang.bill_overdue_date" sortable="" align="center">
        <template slot-scope="t">
          <span>{{ t.row.due_time ? $moment(1e3 * t.row.due_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="type" :label="$lang.payment_term" align="center"></el-table-column>
      <el-table-column prop="status" :label="$lang.state" sortable="" width="180" align="center">
        <template slot-scope="t">
          <span v-if='"Cancelled" == t.row.status' style="color: #808080">{{ $lang.be_cancelled }}</span>
          <span v-if='"Collections" == t.row.status' style="color: #808080">{{ $lang.already_collected }}</span>
          <span v-if='"Draft" == t.row.status' style="color: #808080">{{ $lang.draft_have }}</span>
          <span v-if='"Overdue" == t.row.status' style="color: #FFA500">{{ $lang.overdue }}</span>
          <span v-if='"Paid" == t.row.status' style="color: #008000">{{ $lang.pay_have }}</span>
          <span v-if='"Refunded" == t.row.status' style="color: #000000">{{ $lang.refund_have }}</span>
          <span v-if='"Unpaid" == t.row.status' style="color: #FF0000">{{ $lang.pay_not }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="" label="操作" width="160" align="center">
        <template slot-scope="t">
          <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="function (i) {   editBillHandleClick(t.row.id, t.row.uid); }">{{ $lang.edit }}</el-button>
          <el-button class="span-primary" size="small" type="text" @click="showDialogOrderVisible(t.row.id)">{{ $lang.to_view }}</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-row class="mt-10">
      <el-col :sm="12" :xs="24">&#32;{{ $lang.selected_item }}: <div class="mulBtns"><el-button size="small" type="success" :loading="paidLoading" @click="markPaidHandleClick">{{ $lang.mark_paid }}</el-button><el-button size="small" :loading="cancelLoading" @click="markCancelledHandleClick">{{ $lang.marked_cancell }}</el-button><el-button size="small" :loading="copyLoading" @click="copyBillHandleClick">{{ $lang.copy_bill }}</el-button><el-button size="small" type="danger" :loading="deleteLoading" @click="deleteOrderHandleClick">{{ $lang.delete }}</el-button></div></el-col>
    </el-row>
    <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    <el-pagination v-else class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  </div>
  <el-dialog :title="$lang.adjust_record" :visible="dialogTableVisible" @update:visible="dialogTableVisible = $event">
    <transition name="el-zoom-in-top">
      <el-form ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="search" label-width="68px" size="small">
        <el-form-item :label="$lang.type" label-width="40px">
          <el-select :style='{   width: "160px" }' :placeholder="$lang.select_bill_type" v-model="logSearch.type">
            <el-option v-for="(e, t) in logType" :key="t" :label="e.label" :value="e.value"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.operating_time">
          <el-date-picker :style='{   width: "230px" }' type="datetimerange" :range-separator="$lang.to" :clearable="false" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="logSearch.selectTime"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.description_information" prop="">
          <el-input :style='{   width: "160px" }' :placeholder="$lang.enter_content" v-model="logSearch.keywords"></el-input>
        </el-form-item>
        <el-form-item label="">
          <el-button size="mini" type="primary" :loading="btnLoading" @click="searchLog">{{ $lang.search }}</el-button>
          <el-button size="mini" @click="clearLog">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </transition>
    <el-table :data="limitLogData.data">
      <div slot="empty">
        <span v-if="!limitLogData.data &amp;&amp; limitLogLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(limitLogData.data || limitLogLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column property="id" label="ID" align="center" width="50"></el-table-column>
      <el-table-column property="description" align="center" :label="$lang.describe" width="240"></el-table-column>
      <el-table-column property="type" align="center" :label="$lang.type" width="160"></el-table-column>
      <el-table-column :label="$lang.operating_time" align="center" property="create_time"></el-table-column>
      <el-table-column property="user_nickname" :label="$lang.operator" align="center" width="100"></el-table-column>
      <el-table-column property="ip" :label="$lang.operation_of_IP" align="center" width="160"></el-table-column>
    </el-table>
    <el-pagination class="mt-10" :current-page="logpage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="logsize" :total="limitLogData.count" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChangeAr" @current-change="handleCurrentChangeAr"></el-pagination>
  </el-dialog>
  <el-dialog :title="$lang.credit_bill_detail" :visible="dialogOrderVisible" @update:visible="dialogOrderVisible = $event">
    <transition name="el-zoom-in-top">
      <el-form ref="elForm" inline="" :model="search" label-width="85px" size="small">
        <el-form-item :label="$lang.bill_generation_day" prop="">
          <el-date-picker :style='{   width: "350px" }' type="datetimerange" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="invoicedetail.create_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.bill_overdue_date" prop="">
          <el-date-picker :style='{   width: "350px" }' type="datetimerange" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" value-format="timestamp" v-model="invoicedetail.due_time"></el-date-picker>
        </el-form-item>
        <el-form-item :label="$lang.payment_status" prop="">
          <el-select :style='{   width: "150px" }' :placeholder="$lang.select_payment" clearable="" v-model="invoicedetail.status">
            <el-option v-for="(e, t) in invoice_status" :key="t" :label="e.label" :value="e.value"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item label=" ">
          <el-button size="mini" type="primary" :loading="btnLoading" @click="showDialogOrderVisible(invoicedetail.invoice_id)">{{ $lang.search }}</el-button>
          <el-button size="mini" @click="searchinvoicedetailClick">{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </transition>
    <el-table ref="dataTable" class="mt-10" style="width: 100%" :data="orderDetail.invoices" border="" @sort-change="orderSortChange">
      <div slot="empty">
        <span v-if="!orderDetail.length &amp;&amp; orderDetailLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(orderDetail.length || orderDetailLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column property="id" sortable="" :label="$lang.bill_id" width="150" align="center">
        <template slot-scope="t">
          <span>#{{ t.row.id }}</span>
        </template>
      </el-table-column>
      <el-table-column property="subtotal" sortable="" :label="$lang.sum" width="200" align="center"></el-table-column>
      <el-table-column property="name" sortable="" :label="$lang.product" align="center"></el-table-column>
      <el-table-column property="type" sortable="" :label="$lang.type" align="center"></el-table-column>
      <el-table-column property="create_time" sortable="" :label="$lang.bill_generation_day" align="center"></el-table-column>
    </el-table>
    <el-pagination class="mt-10" :current-page="orderpage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="ordersize" :total="orderDetail.count" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange1" @current-change="handleCurrentChange1"></el-pagination>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module 6334 in js/CustomerCredit~31ecd969.d065358f.js:1:817
export default function (e, t, i) {
  "use strict";

  i.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    r = (i("a9e3"), i("96cf"), i("1da1")),
    l = i("c600"),
    s = __adminRender1,
    o = __adminStaticRenderFns1,
    c = (i("4160"), i("d81d"), i("b0c0"), i("b680"), i("ac1f"), i("5319"), i("841c"), i("4c53"), i("159b"), i("dd77")),
    d = i("af9c"),
    u = i("8879"),
    m = {
      metaInfo: {
        title: window.zjmf_cw_lang.bill_management
      },
      props: ["creditLimitData", "certifiInfo"],
      data: function () {
        return {
          chuyidue_time: [],
          chuyicreate_time: [],
          invoice_status: [{
            value: "Cancelled",
            label: this.$lang.be_cancelled
          }, {
            value: "Paid",
            label: this.$lang.pay_have
          }, {
            value: "Unpaid",
            label: this.$lang.pay_not
          }],
          orderDetail: [],
          logType: [{
            value: "Change Credit Limit",
            label: this.$lang.quota_adjustment
          }, {
            value: "Change Bill Time",
            label: this.$lang.bill_time_adjustment
          }],
          logSearch: {
            type: "",
            keywords: "",
            selectTime: "",
            end_time: "",
            start_time: ""
          },
          orderpage: 1,
          ordersize: 10,
          logpage: 1,
          logsize: 10,
          limitLogData: "",
          creditForm: {
            uid: this.$parent.uid,
            credit_limit: 2e3,
            bill_generation_date: 7,
            bill_repayment_period: 15
          },
          dialogOrderVisible: !1,
          dialogTime: !1,
          dialogTableVisible: !1,
          orderDetailLoading: !1,
          dialogFormVisible: !1,
          tableLoading: !1,
          limitLogLoading: !1,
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
          paymentOptions: [],
          search: {
            page: 1,
            uid: this.$parent.uid,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            payment: void 0,
            status: void 0,
            total_small: void 0,
            total_big: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            subtotal_small: void 0,
            subtotal_big: void 0
          },
          total: 0,
          billTableData: [],
          selectedTableDataIds: [],
          incomeArr: [],
          btnLoading: !1,
          price: 0,
          totalPrice: 0,
          selectedPrice: 0,
          invoicedetail: {
            invoice_id: "",
            sort: "desc",
            payment: void 0,
            order: "",
            status: "",
            create_time: [],
            due_time: [],
            subtotal_small: "",
            subtotal_big: ""
          },
          days: []
        };
      },
      filters: {},
      methods: {
        init: function () {
          var e = new Date(),
            t = e.getDate();
          this.initSelectYear(t);
        },
        initSelectYear: function (e) {
          this.days = [];
          for (var t = new Date(), i = t.getFullYear(), a = t.getMonth() + 1, n = new Date(i, a, 0), r = n.getDate(), l = 0; l < r; l++) this.days.push({
            value: l + 1,
            label: l + 1 + "日"
          });
        },
        orderSortChange: function (e, t, i) {
          this.invoicedetail.order = e.prop, "ascending" === e.order ? this.invoicedetail.sort = "asc" : this.invoicedetail.sort = "desc", this.showDialogOrderVisible(this.invoicedetail.invoice_id);
        },
        searchinvoicedetailClick: function () {
          this.invoicedetail.sort = "desc", this.invoicedetail.payment = void 0, this.invoicedetail.order = void 0, this.invoicedetail.status = void 0, this.invoicedetail.create_time = [], this.invoicedetail.due_time = [], this.invoicedetail.subtotal_small = void 0, this.invoicedetail.subtotal_big = void 0, this.showDialogOrderVisible(this.invoicedetail.invoice_id);
        },
        showDialogOrderVisible: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r, s;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return t.orderDetail = "", t.orderDetailLoading = !0, t.dialogOrderVisible = !0, t.invoicedetail.invoice_id = e, a = [], n = [], t.invoicedetail.create_time && (a = t.invoicedetail.create_time.map(function (e) {
                    return e / 1e3;
                  })), t.invoicedetail.due_time && (n = t.invoicedetail.due_time.map(function (e) {
                    return e / 1e3;
                  })), i.next = 10, Object(l["h"])({
                    invoice_id: t.invoicedetail.invoice_id,
                    page: t.orderpage,
                    limit: t.ordersize,
                    sort: t.invoicedetail.sort,
                    order: t.invoicedetail.order,
                    payment: t.invoicedetail.payment,
                    status: t.invoicedetail.status,
                    create_time: a,
                    due_time: n
                  });
                case 10:
                  r = i.sent, s = r.data, s.invoices.length <= 0 && (t.orderDetailLoading = !1), s.invoices.map(function (e) {
                    e.create_time = t.formatDate(1e3 * e.create_time);
                  }), t.orderDetail = s;
                case 15:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        creditLimitLog: function (e, t) {
          var i = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var t, a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return i.limitLogLoading = !0, t = [], t.push(i.logSearch.type), e.next = 5, Object(l["d"])({
                    uid: i.$parent.uid,
                    page: i.logpage,
                    size: i.logsize,
                    type: t,
                    keywords: i.logSearch.keywords,
                    start_time: i.logSearch.start_time ? i.logSearch.start_time : "",
                    end_time: i.logSearch.end_time ? i.logSearch.end_time : ""
                  });
                case 5:
                  a = e.sent, n = a.data, 200 !== n.status ? i.limitLogLoading = !1 : i.limitLogLoading = !0, n.data.length <= 1 && (i.limitLogLoading = !1), n.data.map(function (e) {
                    e.create_time = i.formatDate(1e3 * e.create_time);
                  }), i.limitLogData = n, i.$emit("childClik");
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        putCreditLimit: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return t.dialogFormVisible = !1, t.dialogTime = !1, a = {}, a = "time" === e ? {
                    uid: t.$parent.uid,
                    bill_generation_date: t.creditForm.bill_generation_date,
                    bill_repayment_period: t.creditForm.bill_repayment_period
                  } : {
                    uid: t.$parent.uid,
                    credit_limit: t.creditForm.credit_limit
                  }, i.next = 6, Object(l["f"])(a);
                case 6:
                  n = i.sent, r = n.data, 200 === r.status ? t.$message({
                    message: r.msg,
                    type: "success"
                  }) : t.$message({
                    message: r.msg,
                    type: "error"
                  }), t.creditLimitLog(1, 10);
                case 10:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        deleteCreditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["e"])(e.$parent.uid);
                case 2:
                  i = t.sent, a = i.data, 200 === a.status ? e.$message({
                    message: a.msg,
                    type: "success"
                  }) : e.$message.error(a.msg), e.$emit("childClik");
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goProduct: function (e) {
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: e.uid,
              hid: e.hostid
            }
          });
        },
        adSearch: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var a, n, r, l;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return a = {}, Object.assign(a, t.$route.query), a.page = e, a.table = t.$route.query.type, a.limit = Number(localStorage.getItem("limit")) || 50, i.next = 7, Object(c["a"])(a);
                case 7:
                  n = i.sent, r = n.data, t.billTableData = r.data, t.vuexTotal = r.count, t.btnLoading = !1, l = JSON.parse(JSON.stringify(t.$route.query)), l.page = e, delete l.request_time, t.$router.replace({
                    query: l
                  });
                case 16:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        adSizeChange: function (e) {
          this.adSearch(e);
        },
        clearUid: function () {
          this.search.uid = "";
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.search.username = e.username, this.search.uid = e.id);
        },
        querySearchAsync: function (e, t) {
          var i = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var n, r, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(d["f"])(e);
                case 2:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 7;
                    break;
                  }
                  return i.$message.error(r.msg), a.abrupt("return");
                case 7:
                  r.data.length ? t(r.data) : (l = [{
                    username: i.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(l));
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        searchPage: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a, n, r, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["x"])();
                case 2:
                  if (i = t.sent, a = i.data, 200 === a.status) {
                    for (r in n = [], a.type_arr) l = {}, l.name = a.type_arr[r], l.value = r, n.push(l);
                    e.typeOptions = n, e.usernameOptions = a.user, e.saleOptions = a.salelist, e.paymentOptions = a.gateway, e.pay_statusOptions = a.invoice_payment_status;
                  }
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        searchLog: function () {
          this.limitLogData = "", this.limitLogLoading = !0, this.logSearch.start_time = this.logSearch.selectTime[0] / 1e3, this.logSearch.end_time = this.logSearch.selectTime[1] / 1e3, this.showSearchArea = !1, this.creditLimitLog();
        },
        clearLog: function () {
          this.limitLogData = "", this.limitLogLoading = !0, this.logSearch.type = "", this.logSearch.keywords = "", this.logSearch.start_time = "", this.logSearch.end_time = "", this.logSearch.selectTime = "", this.showSearchArea = !1, this.creditLimitLog();
        },
        formatDate: function (e) {
          if ("undefined" === typeof e) return "";
          var t = new Date(parseInt(e)),
            i = t.getFullYear(),
            a = t.getMonth() + 1;
          a = a < 10 ? "0" + a : a;
          var n = t.getDate();
          return n = n < 10 ? "0" + n : n, i + "-" + a + "-" + n;
        },
        searchHandeClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.btnLoading = !0, this.search.page = 1, this.search.due_time = [], this.search.create_time = [], this.chuyicreate_time && (this.search.create_time = this.chuyicreate_time.map(function (e) {
            return e / 1e3;
          })), this.chuyidue_time && (this.search.due_time = this.chuyidue_time.map(function (e) {
            return e / 1e3;
          })), this.showSearchArea = !1, this.getData();
        },
        cleardeilsSearchClick: function () {},
        clearSearchHandleClick: function () {
          this.search.page = 1, this.search.uid = this.$parent.uid, this.search.limit = 50, this.search.order = "id", this.search.sort = "desc", this.search.payment = void 0, this.search.status = void 0, this.search.total_small = void 0, this.search.total_big = void 0, this.search.create_time = void 0, this.chuyicreate_time = [], this.chuyidue_time = [], this.search.due_time = void 0, this.search.paid_time = void 0, this.search.subtotal_small = void 0, this.search.subtotal_big = void 0, this.getData();
        },
        getData: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.billTableData = [], e.tableLoading = !0, e.search.payment = e.search.payment || void 0, e.search.status = e.search.status || void 0, e.search.total_small = e.search.total_small || void 0, e.search.total_big = e.search.total_big || void 0, e.search.create_time = e.search.create_time || void 0, e.search.due_time = e.search.due_time || void 0, e.search.paid_time = e.search.paid_time || void 0, t.next = 11, Object(l["g"])(e.search);
                case 11:
                  i = t.sent, a = i.data, 200 === a.status && (e.total = a.count, e.billTableData = a.invoices, e.incomeArr = a.income, e.price = a.price ? Number(a.price).toFixed(2) : 0, e.totalPrice = a.totalprice ? Number(a.totalprice).toFixed(2) : 0), e.btnLoading = !1, e.tableLoading = !1;
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        editBillHandleClick: function (e, t) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: e,
              uid: t
            }
          });
        },
        handleSelectionChange: function (e) {
          var t = this;
          this.selectedPrice = 0, this.selectedTableDataIds = [], (e || []).forEach(function (e) {
            t.selectedTableDataIds.push(e.id), t.selectedPrice += Number(e.sub);
          }), this.selectedPrice = this.selectedPrice.toFixed(2);
        },
        sortChange: function (e, t, i) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        markPaidHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_paid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.paidLoading = !0, t.next = 3, Object(u["p"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  i = t.sent, a = i.data, 200 === a.status ? (e.getData(), e.$message.success(a.msg)) : e.$message.warning(a.msg), e.paidLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        markUnpaidHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_unpaid, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["q"])({
                    ids: e.selectedTableDataIds
                  });
                case 2:
                  i = t.sent, a = i.data, 200 === a.status ? (e.getData(), e.$message.success(a.msg)) : e.$message.warning(a.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        markCancelledHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_mark_cancelled, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.cancelLoading = !0, t.next = 3, Object(u["o"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  i = t.sent, a = i.data, 200 === a.status ? (e.getData(), e.$message.success(a.msg)) : e.$message.warning(a.msg), e.cancelLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        copyBillHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.make_sure_copy, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.copyLoading = !0, t.next = 3, Object(u["l"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  i = t.sent, a = i.data, 200 === a.status ? (e.getData(), e.$message.success(a.msg)) : e.$message.warning(a.msg), e.copyLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        deleteOrderHandleClick: function () {
          var e = this;
          0 === this.selectedTableDataIds.length ? this.$message.warning(this.$lang.select_operate_data) : this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.deleteLoading = !0, t.next = 3, Object(u["j"])({
                    ids: e.selectedTableDataIds
                  });
                case 3:
                  i = t.sent, a = i.data, 200 === a.status ? (e.getData(), e.$message.success(a.msg)) : e.$message.warning(a.msg), e.deleteLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.search.limit = e, t.getData();
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleSizeChangeAr: function (e) {
          this.logsize = e, this.creditLimitLog();
        },
        handleCurrentChangeAr: function (e) {
          this.logpage = e, this.creditLimitLog();
        },
        handleSizeChange1: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.ordersize = e, t.showDialogOrderVisible(t.invoicedetail.invoice_id);
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleCurrentChange: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.search.page = e, t.getData();
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        handleCurrentChange1: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  t.orderpage = e, t.showDialogOrderVisible(t.invoicedetail.invoice_id);
                case 2:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        }
      },
      beforeDestroy: function () {
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        vuexData: function (e) {
          this.adPageFlag = !0, this.vuexTotal = e.count, this.billTableData = e.data, this.incomeArr = e.income, this.price = e.price ? Number(e.price).toFixed(2) : 0, this.totalPrice = e.totalprice ? Number(e.totalprice).toFixed(2) : 0, this.$store.commit("setAdFlag", !1), this.first = !1;
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      },
      created: function () {
        this.searchPage(), this.getData(), this.creditLimitLog(this.logpage, this.logsize), this.init();
      }
    },
    g = m,
    _ = (i("2c2e"), i("2877")),
    p = Object(_["a"])(g, s, o, !1, null, "0236ef30", null),
    h = p.exports,
    f = {
      components: {
        customerUserCredit: h
      },
      data: function () {
        return {
          pageloding: !1,
          uid: this.$route.query.id,
          creditLimitData: "",
          certifiInfo: "",
          dialogFormVisible: !1,
          enableLoading: !1,
          form: {
            credit_line: "",
            term: "",
            days: ""
          },
          days: [],
          credit_limit_config: {}
        };
      },
      created: function () {
        this.getPersonDetail(), this.creditLimit(), this.init();
      },
      mounted: function () {},
      methods: {
        enableCredit: function () {
          "1" == this.credit_limit_config.shd_credit_limit ? this.dialogFormVisible = !0 : this.$message.error(this.$lang.xye_switch_credit);
        },
        init: function () {
          var e = new Date(),
            t = e.getDate();
          this.initSelectYear(t);
        },
        initSelectYear: function (e) {
          this.days = [];
          for (var t = new Date(), i = t.getFullYear(), a = t.getMonth() + 1, n = new Date(i, a, 0), r = n.getDate(), l = 0; l < r; l++) this.days.push({
            value: l + 1,
            label: l + 1 + this.$lang.day
          });
        },
        childClik: function () {
          this.creditLimit();
        },
        creditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.pageloding = !0, t.next = 3, Object(l["c"])(Number(e.$route.query.id));
                case 3:
                  if (i = t.sent, a = i.data, 200 === a.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message({
                    type: "error",
                    message: a.msg
                  }), e.pageloding = !1, t.abrupt("return");
                case 9:
                  a.user.this_month_bill && (a.user.this_month_bill.due_time = e.formatDate(1e3 * a.user.this_month_bill.due_time), a.user.this_month_bill.create_time = e.formatDate(1e3 * a.user.this_month_bill.create_time)), a.user && (e.pageloding = !1), e.creditLimitData = a.user, e.credit_limit_config = a.credit_limit_config, e.form.credit_line = a.credit_limit_config.shd_credit_limit_amount, e.form.term = a.credit_limit_config.shd_credit_limit_bill_repayment_period, e.form.days = Number(a.credit_limit_config.shd_credit_limit_bill_generation_date);
                case 16:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getPersonDetail: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["b"])(Number(e.$route.query.id));
                case 2:
                  i = t.sent, a = i.data, 400 === a.status && e.$message({
                    type: "error",
                    message: a.msg
                  }), e.certifiInfo = a.certifi_message;
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        showdialogFormVisible: function () {
          this.dialogFormVisible = !1, this.open();
        },
        MsgCreditLimit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var i, a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return i = e, a = {
                    id: e.$route.query.id
                  }, t.next = 4, Object(l["a"])({
                    uid: a.id,
                    credit_limit: e.form.credit_line,
                    bill_generation_date: e.form.days,
                    bill_repayment_period: e.form.term
                  });
                case 4:
                  n = t.sent, r = n.data, 200 === r.status ? e.$message({
                    type: "success",
                    message: e.$lang.credit_enable_success
                  }) : e.$message({
                    type: "error",
                    message: r.msg
                  }), i.creditLimit();
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        open: function () {
          var e = this;
          this.$confirm(this.$lang.click_enable_credit, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            e.MsgCreditLimit();
          }).catch(function () {});
        },
        formatDate: function (e) {
          if ("undefined" === typeof e) return "";
          var t = new Date(parseInt(e)),
            i = t.getFullYear(),
            a = t.getMonth() + 1;
          a = a < 10 ? "0" + a : a;
          var n = t.getDate();
          return n = n < 10 ? "0" + n : n, i + "-" + a + "-" + n;
        }
      },
      computed: {},
      watch: {}
    },
    b = f,
    v = (i("8e94"), Object(_["a"])(b, a, n, !1, null, "46bdf582", null));
  t["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-0236ef30">
.content::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.content::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.content::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.income::v-deep .el-card__body {
  padding: 10px;
  line-height: 20px;
}
.Paid {
  color: green;
}
.Unpaid {
  color: red;
}
.Overdue {
  color: #000;
}
.font-600 {
  font-weight: 600;
}
.mulBtns {
  display: inline-block;
}
.mulBtns .el-button {
  margin-left: 5px;
}
.total-label {
  font-size: 12px;
}
.info_cerdit_box {
  padding: 30px 60px 30px 60px;
  font-size: 13px;
  line-height: 28px;
}
.info_cerdit {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -ms-flex-wrap: wrap;
  flex-wrap: wrap;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  padding: 0;
  margin: 0 0 40px 0;
}
.info_cerdit li {
  width: 50%;
}
.zhushi {
  color: #409eff;
  text-decoration: underline;
  margin: 0 10px;
  cursor: pointer;
}
.cerdit_cierfix .left {
  width: 360px;
  float: left;
  margin-left: 30px;
}
.tishi {
  font-size: 12px;
  color: #f56c6c;
}
@media screen and (max-width:768px) {
  .mulBtns {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
  }
  .mulBtns .el-button {
    margin-left: 0;
    margin-top: 8px;
  }
}
</style>

<style scoped data-scope="data-v-46bdf582">
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.creadit_main {
  max-width: 1200px;
  height: 500px;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  margin: 90px auto 0;
}
.creadit_main .creadit_content_wrapper,.creadit_main {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.creadit_main .creadit_content_wrapper {
  width: 80%;
  max-width: 850px;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.creadit_main .creadit_main_info .main_info_item {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 360px;
  height: 60px;
  padding-left: 25px;
  border-bottom: thin solid #ced1e2;
}
.creadit_main .creadit_main_info .main_info_item .main_info_certification {
  width: 81px;
  height: 21px;
  background-color: #ffa800;
  border-radius: 4px;
  font-size: 12px;
  color: #fff;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
}
.creadit_main .creadit_main_info .main_info_item span:first-child {
  width: 115px;
}
.creadit_main .creadit_main_info .main_info_btn {
  width: 360px;
  height: 48px;
  margin-top: 40px;
  -webkit-box-shadow: 0 16px 25px 5px #cdd8ff;
  box-shadow: 0 16px 25px 5px #cdd8ff;
}
@media screen and (max-width:1050px) {
  .creadit_img {
    display: none !important;
  }
  .creadit_content_wrapper {
    -webkit-box-pack: center !important;
    -ms-flex-pack: center !important;
    justify-content: center !important;
  }
}
</style>
