<template>
<div class="content">
  <h2>{{ $lang.bill }}#{{ id }}<el-button class="btn-all-width" style="float: right" size="small" type="primary" @click="sendEmail = true">{{ $lang.sendmail }}</el-button></h2>
  <el-divider></el-divider>
  <h3>{{ $lang.billing_info }}</h3>
  <div class="order-info">
    <el-button v-if="updateInfo" class="update-order-info btn-all-width" type="primary" size="small" @click="update">{{ $lang.edit }}&#32;</el-button>
    <el-row :gutter="100">
      <el-col class="mb-10" :xs="24" :md="12" :lg="6">
        <el-form ref="optionsForm" :model="optionsFormData" :rules="optionsRuls" label-width="85px">
          <el-form-item class="mb-0" :label="$lang.customer_name" prop="">
            <span class="bill-info">
              <router-link :to='{   path: "customer-view/abstract",   query: {     id: uid   } }'>
                <el-link :underline="false" @click="goUserAbstract">{{ billInfo.username }}</el-link>
              </router-link>
              <router-link :to='{   path: "customer-view/bill",   query: {     id: uid   } }'>
                <el-link type="primary" :underline="false" @click="showCustomerBill">({{ $lang.look_at_the_bill }}) </el-link>
              </router-link>
            </span>
          </el-form-item>
          <el-form-item class="mb-0" :label="$lang.bill_number" prop="">
            <span class="bill-info">&#32;{{ id }}&#32;</span>
          </el-form-item>
          <el-form-item v-if="updateInfo" class="mb-0" :label="$lang.bill_generation_day" prop="">
            <div class="bill-info">{{ billInfo.create_time }}</div>
          </el-form-item>
          <el-form v-else class="mb-10" :xs="24" :md="12" :lg="6" label-width="85px">
            <el-form-item :label="$lang.bill_generation_day" prop="create_time">
              <el-date-picker :style='{   width: "100%" }' size="small" value-format="timestamp" type="datetime" :placeholder="$lang.option_date" v-model="optionsFormData.create_time"></el-date-picker>
            </el-form-item>
          </el-form>
          <el-form-item v-if="updateInfo" class="mb-0" :label="$lang.bill_overdue_date" prop="">
            <span class="bill-info">{{ billInfo.due_time }}</span>
          </el-form-item>
          <el-form v-else class="mb-10" :xs="24" :md="12" :lg="6" label-width="85px">
            <el-form-item :label="$lang.bill_overdue_date" prop="due_time">
              <el-date-picker :style='{   width: "100%" }' size="small" value-format="timestamp" type="datetime" :placeholder="$lang.option_date" v-model="optionsFormData.due_time"></el-date-picker>
            </el-form-item>
          </el-form>
        </el-form>
      </el-col>
      <el-col class="mb-10" :xs="24" :md="12" :lg="6">
        <el-form label-width="85px">
          <el-form-item class="mb-0" :label="$lang.bill_money" prop="">
            <span class="bill-info">&#32;{{ billInfo.subtotal }}&#32;</span>
          </el-form-item>
          <el-form-item class="mb-0" :label="$lang.balance_payment" prop="">
            <div class="bill-info">{{ billInfo.credit_zh }}</div>
          </el-form-item>
          <el-form-item class="mb-0" :label="$lang.interface_to_pay" prop="">
            <span class="bill-info">{{ billInfo.pay_amount }}</span>
          </el-form-item>
          <el-form-item class="mb-0" :label="$lang.pay_time" prop="">
            <span class="bill-info">{{ billInfo.paid_time }}</span>
          </el-form-item>
          <el-form-item v-if="1 == billInfo.use_credit_limit" class="mb-0" :label="$lang.credit_payment" prop="">
            <span class="bill-info">{{ billInfo.subtotal }}</span>
          </el-form-item>
          <div v-if="!($valIsNull(invoiceSummaryData) || $valIsNull(invoiceSummaryData.exists_pay))" class="pay-button">
            <div v-if="0 != parseFloat(billInfo.sub)" style="margin-left: auto; margin-right: 10px">
              <el-button v-if='1 == invoiceSummaryData.exists_pay.credit.is_pay &amp;&amp; "recharge" != billInfo.type &amp;&amp; parseFloat(billInfo.surplus) &gt; 0' size="small" @click='showPayModal("余额")'>{{ $lang.balance_payment }}&#32;</el-button>
              <el-button v-if='1 == invoiceSummaryData.exists_pay.credit_limit.is_pay &amp;&amp; "recharge" != billInfo.type &amp;&amp; "credit_limit" != billInfo.type &amp;&amp; parseFloat(billInfo.surplus) &gt; 0' size="small" @click='showPayModal("信用额")'>{{ $lang.credit_payment }}&#32;</el-button>
            </div>
          </div>
        </el-form>
      </el-col>
      <el-col class="mb-10" :xs="24" :md="12" :lg="6">
        <el-form label-width="85px">
          <el-form-item v-if="updateInfo" class="mb-0" :label="$lang.remark" prop="">
            <span class="bill-info" style="max-height: 120px; height: auto">&#32;{{ billInfo.notes }}&#32;</span>
          </el-form-item>
          <el-form-item v-else class="mb-0" :label="$lang.remark" prop="">
            <el-input size="small" type="textarea" :rows="3" :placeholder="$lang.enter_content" v-model="optionsFormData.notes"></el-input>
          </el-form-item>
        </el-form>
      </el-col>
      <el-col v-if="updateInfo" :xs="24" :md="12" :lg="6">
        <div class="tac pay-status" :style="{   color: billInfo.status_zh.color }">&#32;{{ billInfo.status_zh.name }}</div>
        <div v-if="billInfo.partially_refunded === true" class="tac">部分退款 {{ billInfo.refunded_amount }}</div>
        <div class="tac mt-10">&#32;{{ $lang.payment_term }}: <span>{{ billInfo.payment }}</span></div>
      </el-col>
      <el-col v-if="!updateInfo" class="mb-10" :xs="24" :md="12" :lg="6">
        <el-form label-width="85px">
          <el-form-item :label="$lang.state" prop="status">
            <el-select :class="optionsFormData.status" :style='{   width: "100%" }' size="small" :placeholder="$lang.select_state" clearable="" v-model="optionsFormData.status">
              <el-option v-for="(t, e) in payStatusOptions" :key="e" :style="{   color: t.color }" :label="t.name" :value="e"></el-option>
            </el-select>
          </el-form-item>
        </el-form>
      </el-col>
      <el-col v-if="!updateInfo" class="mb-10" :xs="24" :md="12" :lg="6">
        <el-form label-width="85px">
          <el-form-item :label="$lang.payment_term" prop="payment">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="optionsFormData.payment">
              <el-option v-for="(t, e) in paymentOptions" :key="e" :label="t.title" :value="t.name"></el-option>
            </el-select>
          </el-form-item>
        </el-form>
      </el-col>
    </el-row>
    <el-row v-if="!updateInfo" class="order-info-btn">
      <div>
        <el-button size="small" type="primary" :loading="tabBtnLoading" @click="saveChangesHandleClick">{{ $lang.save }}&#32;</el-button>
        <el-button size="small" @click="updateInfo = true">{{ $lang.cancel }}</el-button>
      </div>
    </el-row>
  </div>
  <h3>{{ $lang.transaction_detail }}<el-button class="btn-all-width" style="float: right" size="small" type="primary" @click="rzClick">{{ $lang.manually_enter_item_account }}</el-button></h3>
  <el-table :data="transactionDetailTableData" :default-sort='{   prop: "id" }'>
    <el-table-column prop="pay_time" :label="$lang.time" sortable="">
      <template slot-scope="e">
        <span>{{ 0 === e.row.pay_time ? "-" : $moment(1e3 * e.row.pay_time).format("YYYY-MM-DD HH:mm") }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="gateway" :label="$lang.payment_term" sortable=""></el-table-column>
    <el-table-column prop="trans_id" :label="$lang.payment_account_number" sortable=""></el-table-column>
    <el-table-column prop="amount_in" :label="$lang.sum" sortable=""></el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="120">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-refresh-left" :disabled="0 == e.row.is_refund" @click="refund(e.row)">{{ $lang.refund }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="!e.row.id" @click="deleteTransactionDetailsHandleClick(e.row.id)">{{ $lang.delete }}&#32;</el-button>
      </template>
    </el-table-column>
  </el-table>
  <h3>{{ $lang.bill_project }}</h3>
  <el-table style="width: 100%" :data="billItemTableData" :summary-method="getSummaries" @selection-change="handleSelectionChange">
    <el-table-column prop="id" label="ID" width="100"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe">
      <template slot-scope="scope">
        <el-input size="small" type="textarea" autosize="" :rows="2" :placeholder="$lang.enter_content" v-model="scope.row.description"></el-input>
      </template>
    </el-table-column>
    <el-table-column prop="amount" sortable="" :label="$lang.sum" width="200">
      <template slot-scope="scope">
        <el-input-number size="small" :controls="false" :precision="2" v-model="scope.row.amount"></el-input-number>
      </template>
    </el-table-column>
    <el-table-column prop="" :label="$lang.operation" width="100">
      <template slot-scope="e">
        <el-button v-if="!e.row.isLast" class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteBillItemHandleClick(e.row.id)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-row>
    <el-col class="tar subtotal" :span="24">{{ $lang.summation }}: {{ billInfo.subtotal }}</el-col>
  </el-row>
  <el-row class="mt-20">
    <el-col class="tac" :span="24">
      <el-button size="small" type="primary" :loading="billEditLoading" @click="billEditSaveHandleClick">&#32;{{ $lang.save_the_changes }}&#32;</el-button>
      <el-button size="small" @click="getBilldSummary">{{ $lang.cancel_changes }}</el-button>
      <el-button size="small" @click="goList">{{ $lang.get_back }}</el-button>
    </el-col>
  </el-row>
  <h3>{{ $lang.operation_log }}</h3>
  <el-row>
    <el-col :span="24">
      <el-table class="mt-10" stripe="" :data="tableData" border="">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="80" align="center"></el-table-column>
        <el-table-column :label="$lang.time" prop="create_time" sortable="" width="150" align="center">
          <template slot-scope="e">&#32;{{ e.row.create_time ? e.row.create_time : "-" }}&#32;</template>
        </el-table-column>
        <el-table-column prop="new_desc" :label="$lang.describe" show-overflow-tooltip="">
          <template slot-scope="{ row: n }">
            <log-description :parts="n.description_parts" :text="n.new_desc"></log-description>
          </template>
        </el-table-column>
        <el-table-column prop="user" :label="$lang.user_name" width="120"></el-table-column>
        <el-table-column :label="$lang.ip_address" prop="ipaddr" width="180"></el-table-column>
      </el-table>
    </el-col>
  </el-row>
  <el-dialog :title="$lang.sendmail" :visible="sendEmail" width="30%" @update:visible="sendEmail = $event">
    <p>
      <span>{{ $lang.select_message_type }}：</span>
      <el-select size="small" :placeholder="$lang.please_choose" clearable="" v-model="emailId">
        <el-option v-for="(t, e) in emailOptions" :key="e" :label="t.name" :value="t.id"></el-option>
      </el-select>
    </p>
    <span class="dialog-footer" slot="footer">
      <el-button @click="sendEmail = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="sendLoading" @click="sendEmailHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.manually_enter_item_account" :visible="manualPosting" width="30%" @update:visible="manualPosting = $event">
    <el-form ref="newPayForm" :disabled="tabBtnLoading" :model="newPayFormData" :rules="newPayRules" label-width="85px">
      <el-row :gutter="100">
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.sum" prop="amount">
            <el-input size="small" inputmode="decimal" :placeholder="$lang.please_enter_sum" v-model="newPayFormData.amount"></el-input>
            <div style="font-size:12px;line-height:20px;color:#909399">{{ manualPaymentLimit > 0 ? '待入账金额：' + manualPaymentLimit.toFixed(2) : '该账单当前无待入账金额，请先核对账单项目与金额。' }}</div>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.time" prop="pay_time">
            <el-date-picker :style='{   width: "100%" }' size="small" value-format="timestamp" type="date" :placeholder="$lang.option_date" :clearable="false" v-model="newPayFormData.pay_time"></el-date-picker>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.payment_term" prop="gateway">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" v-model="newPayFormData.gateway">
              <el-option v-for="(t, e) in paymentOptions" :key="e" :label="t.title" :value="t.name"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.payment_account_number" prop="trans_id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_payment_account_number" v-model="newPayFormData.trans_id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.sendmail" prop="email">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.select_send_confirmation" v-model="newPayFormData.email"></el-switch>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button @click="manualPosting = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="newPayHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.refund" :visible="refundShow" width="30%" @update:visible="closeRefund">
    <el-form ref="refundForm" :model="refundFormData" :disabled="tabBtnLoading" label-width="80px">
      <el-row :gutter="100">
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.refund_type" prop="type">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_refund_type" clearable="" v-model="refundFormData.type">
              <el-option v-for="(t, e) in refundTypeOptions" :key="e" :label="t.label" :value="t.value"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.sum" prop="amount">
            <el-row>
              <el-col :md="24" :lg="18">
                <el-input-number :style='{   width: "100%" }' size="small" :placeholder="$lang.refundable_and_exchangeable_at_most + diff_amount" :controls="false" :precision="2" :max="parseFloat(diff_amount)" v-model="refundFormData.amount"></el-input-number>
              </el-col>
            </el-row>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.sendmail" prop="email">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.select_send_confirmation" v-model="refundFormData.email"></el-switch>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button :disabled="tabBtnLoading" @click="closeRefund">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="refundHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.refund" :visible="refundDelShow" width="30%" @update:visible="!tabBtnLoading && (refundDelShow = $event)">
    <el-form :model="refundFormData" label-width="80px">
      <el-row :gutter="100">
        <el-col :xs="24" :span="24">
          <el-form-item :label="$lang.sum" prop="amount">
            <el-row>
              <el-col :md="24" :lg="18">
                <el-input-number :style='{   width: "100%" }' size="small" :placeholder="$lang.refundable_and_exchangeable_at_most + diff_amount" :controls="false" :precision="2" :max="parseFloat(diff_amount)" v-model="deletePayAmount"></el-input-number>
              </el-col>
            </el-row>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button :disabled="tabBtnLoading" @click="refundDelShow = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="deletePay">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.use + payText + $lang.payment" :visible="payShow" width="30%" @update:visible="!tabBtnLoading && (payShow = $event)">
    <p>
      <span>{{ $lang.usable }}{{ payText }}：</span>
      <span v-if="!($valIsNull(invoiceSummaryData) || $valIsNull(invoiceSummaryData.exists_pay))">{{ "余额" == payText ? invoiceSummaryData.exists_pay.credit.money : invoiceSummaryData.exists_pay.credit_limit.money }}</span>
    </p>
    <p>
      <span>{{ "余额" == payText ? $lang.enter_the_payment_amount : $lang.credit_is_paid_full }}：</span>
      <el-input-number :style='{   width: "50%" }' size="small" :disabled='"信用额" == payText' placeholder="" :controls="false" :precision="2" :max="billInfo.surplus" v-model="addPayAmount"></el-input-number>
    </p>
    <span class="dialog-footer" slot="footer">
      <el-button :disabled="tabBtnLoading" @click="payShow = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="addPayInvoice(payText)">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>
<script>
// Baseline module 9e24 in js/BillDetail~31ecd969.01f940b0.js:1:5774
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("a4d3"), requireModule("e01a"), requireModule("a623"), requireModule("4de4"), requireModule("4160"), requireModule("d81d"), requireModule("13d5"), requireModule("b0c0"), requireModule("a9e3"), requireModule("d3b7"), requireModule("ac1f"), requireModule("25f0"), requireModule("1276"), requireModule("4c53"), requireModule("159b");
  // @include ./bill-request-state.js
  const component = {
      metaInfo: {
        title: window.zjmf_cw_lang.bill
      },
      data: function () {
        return {
          tableLoading: !1,
          tableData: [],
          id: this.$route.query.id,
          uid: this.$route.query.uid,
          activeName: "first",
          sendLoading: !1,
          billInfo: {
            credit_zh: "",
            username: "",
            create_time: "",
            due_time: "",
            subtotal: "",
            surplus: "",
            status: "",
            status_zh: {
              name: "",
              color: ""
            },
            pay_amount: "",
            credit: "",
            notes: ""
          },
          emailOptions: [],
          emailId: void 0,
          newPayFormData: {
            id: this.$route.query.id,
            pay_time: void 0,
            gateway: void 0,
            trans_id: void 0,
            amount: void 0,
            fees: void 0,
            email: !1
          },
          newPayRules: {
            pay_time: [{
              type: "number",
              required: !0,
              message: this.$lang.option_date,
              trigger: "change"
            }],
            amount: [{
              required: !0,
              message: this.$lang.please_enter_sum,
              trigger: "blur"
            }, {
              validator: (rule, value, done) => this.validateManualPaymentAmount(value, done),
              trigger: "blur"
            }],
            gateway: [{
              required: !0,
              message: this.$lang.select_payment_term,
              trigger: "change"
            }]
          },
          paymentOptions: [],
          optionsFormData: {
            id: this.$route.query.id,
            create_time: void 0,
            invoice_num: void 0,
            due_time: void 0,
            payment: void 0,
            taxrate: void 0,
            taxrate2: void 0,
            status: void 0,
            notes: ""
          },
          optionsRuls: {
            gateway: [{
              required: !0,
              message: this.$lang.select_payment_term,
              trigger: "change"
            }]
          },
          payStatusOptions: [],
          addPayMoney: 0,
          addPayAmount: void 0,
          deletePayMoney: 0,
          deletePayAmount: void 0,
          refundFormData: {
            id: void 0,
            amount: void 0,
            type: "addascredit",
            email: !1
          },
          refundRequest: null,
          walletRequest: null,
          transOptions: [],
          refundTypeOptions: [{
            label: this.$lang.refund_to_balance,
            value: "addascredit"
          }, {
            label: this.$lang.refund_to_interface,
            value: "only"
          }],
          remarks: "",
          billItemTableData: [],
          isSplit: !1,
          selectedBillItemIds: [],
          transactionDetailTableData: [],
          billEditLoading: !1,
          tabBtnLoading: !1,
          sendEmail: !1,
          manualPosting: !1,
          refundDelShow: !1,
          refundShow: !1,
          updateInfo: !0,
          invoiceSummaryData: {},
          payText: "余额",
          payShow: !1,
          diff_amount: 0
        };
      },
      computed: {
        manualPaymentLimit() {
          const amount = Number(this.billInfo.surplus);
          return Number.isFinite(amount) ? Math.max(0, amount) : 0;
        }
      },
      methods: {
        withBillLoading(fields, request) { return withBillLoading(this, fields, request); },
        ...requireModule('bill-detail-queries'),
        ...requireModule('bill-detail-actions'),
        goList: function () {
          this.$router.back();
        },
        tabHandleClick: function (tab) {
          "second" === tab.name ? this.addpayPage() : "third" === tab.name ? this.optionPage() : "fourth" === tab.name ? this.balancePage() : "fifth" === tab.name ? this.refundPage() : "sixth" === tab.name && this.remarkPage();
        },
        showCustomerBill: function () {
          this.$router.push({
            path: "customer-view/bill",
            query: {
              id: this.uid
            }
          });
        },
        goUserAbstract: function () {
          this.$router.push({
            path: "customer-view/abstract",
            query: {
              id: this.uid
            }
          });
        },
        update: function () {
          this.optionsFormData.notes = this.billInfo.notes, this.updateInfo = !1;
        },
        getSummaries: function ({columns, data}) {
          const totals = [];
          columns.forEach(({property}, index) => {
            if (index === 0) totals[index] = "总计";
            else if (property === "amount") {
              const amounts = data.map(item => Number(item[property]));
              totals[index] = amounts.every(Number.isNaN) ? "N/A" :
                amounts.reduce((total, amount) => Number.isNaN(amount) ? total : total + amount, 0) + this.$lang.yuan;
            }
          });
          return totals;
        },
        handleSelectionChange: function (selectedItems) {
          this.selectedBillItemIds = [];
          (selectedItems || []).forEach(item => this.selectedBillItemIds.push(item.id));
        }
      },
      created: function () {
        document.getElementsByTagName("body")[0].style.overflow = "hidden";
        return Promise.all([
          this.getBilldSummary(), this.getEmailList(), this.getGetways(), this.optionPage(), this.getLogListData()
        ].map(request => request.catch(error => {
          if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
        })));
      },
      beforeDestroy: function () {
        document.getElementsByTagName("body")[0].style.overflow = "";
      }
    };
  requireModule("6808");
  requireModule("c145");
  const {a: normalizeComponent} = requireModule("2877");
  exports.default = normalizeComponent(component, __adminRender0, __adminStaticRenderFns0, false, null, "be31a696", null).exports;
}
</script>

<style scoped data-scope="data-v-be31a696">
::v-deep .el-table th>.cell {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
.mb-0 {
  margin-bottom: 0;
}
.content::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.pay-status {
  color: red;
  font-size: 1.3rem;
  font-weight: 600;
}
.bill-info {
  display: inline-block;
  width: 90%;
  background: #f4f4f4;
  padding: 0 10px;
  line-height: 30px;
  min-width: 200px;
  height: 30px;
  overflow: auto;
}
.subtotal {
  height: 49px;
  line-height: 49px;
  background-color: #f5f7fa;
  color: #606266;
  padding-right: 10%;
}
.Cancelled::v-deep .el-input__inner,.Collections::v-deep .el-input__inner,.Draft::v-deep .el-input__inner {
  color: grey !important;
}
.Overdue::v-deep .el-input__inner {
  color: orange !important;
}
.Paid::v-deep .el-input__inner {
  color: green !important;
}
.Refunded::v-deep .el-input__inner {
  color: #999 !important;
}
.Unpaid::v-deep .el-input__inner {
  color: red !important;
}
.order-info {
  width: 100%;
  height: auto;
  padding-top: 10px;
  -webkit-box-shadow: 0 2px 4px 0 #ddd;
  box-shadow: 0 2px 4px 0 #ddd;
  position: relative;
}
.order-info .update-order-info {
  position: absolute;
  right: 0;
  top: -46px;
}
.order-info .order-info-btn,.order-info .pay-button {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.order-info .order-info-btn {
  width: 100%;
  padding-bottom: 20px;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
.btn-all-width {
  min-width: 80px;
}
</style>

<style>
.popper-width {
  max-width: 60%;
}
.el-tooltip__popper,.is_dark {
  max-width: 60%;
  background: #fff !important;
  color: #666 !important;
  -webkit-box-shadow: 0 2px 12px 0 rgb(0 0 0/10%);
  box-shadow: 0 2px 12px 0 rgb(0 0 0/10%);
}
.el-tooltip__popper[x-placement^=top] .popper__arrow,.el-tooltip__popper[x-placement^=top] .popper__arrow:after {
  border-top-color: #fff;
}
</style>
