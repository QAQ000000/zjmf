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
  <el-dialog :title="$lang.refund" :visible="refundDelShow" width="30%" @update:visible="refundDelShow = $event">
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
      <el-button @click="refundDelShow = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="deletePay">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.use + payText + $lang.payment" :visible="payShow" width="30%" @update:visible="payShow = $event">
    <p>
      <span>{{ $lang.usable }}{{ payText }}：</span>
      <span v-if="!($valIsNull(invoiceSummaryData) || $valIsNull(invoiceSummaryData.exists_pay))">{{ "余额" == payText ? invoiceSummaryData.exists_pay.credit.money : invoiceSummaryData.exists_pay.credit_limit.money }}</span>
    </p>
    <p>
      <span>{{ "余额" == payText ? $lang.enter_the_payment_amount : $lang.credit_is_paid_full }}：</span>
      <el-input-number :style='{   width: "50%" }' size="small" :disabled='"信用额" == payText' placeholder="" :controls="false" :precision="2" :max="billInfo.surplus" v-model="addPayAmount"></el-input-number>
    </p>
    <span class="dialog-footer" slot="footer">
      <el-button @click="payShow = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="tabBtnLoading" @click="addPayInvoice(payText)">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 9e24 in js/BillDetail~31ecd969.01f940b0.js:1:5774
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("a4d3"), a("e01a"), a("a623"), a("4de4"), a("4160"), a("d81d"), a("13d5"), a("b0c0"), a("a9e3"), a("d3b7"), a("ac1f"), a("25f0"), a("1276"), a("4c53"), a("159b"), a("5530")),
    s = (a("96cf"), a("1da1")),
    o = a("8879"),
    l = a("6a8e"),
    c = {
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
        validateManualPaymentAmount(value, done) {
          const amount = Number(value);
          if (!Number.isFinite(amount) || amount <= 0) return done(new Error("入账金额必须大于0"));
          if (this.manualPaymentLimit <= 0) return done(new Error("该账单当前无待入账金额，请先核对账单项目与金额。"));
          if (amount > this.manualPaymentLimit) return done(new Error("入账金额不能超过待入账金额 " + this.manualPaymentLimit.toFixed(2)));
          done();
        },
        syncManualPaymentAmount(surplus) {
          if (!this.manualPosting) {
            const amount = Number(surplus);
            this.newPayFormData.amount = Number.isFinite(amount) && amount > 0 ? amount : undefined;
          }
        },
        rzClick: function () {
          this.syncManualPaymentAmount(this.billInfo.surplus);
          this.manualPosting = true;
          this.newPayFormData.pay_time = this.optionsFormData.create_time?.valueOf() || Math.floor(Date.now() / 1000) * 1000;
          this.setDefaultPayGateway();
        },
        setDefaultPayGateway() {
          if (!this.newPayFormData.gateway) {
            this.newPayFormData.gateway = this.paymentOptions[0]?.name || "";
          }
        },
        goList: function () {
          this.$router.back();
        },
        tabHandleClick: function (t) {
          "second" === t.name ? this.addpayPage() : "third" === t.name ? this.optionPage() : "fourth" === t.name ? this.balancePage() : "fifth" === t.name ? this.refundPage() : "sixth" === t.name && this.remarkPage();
        },
        getBilldSummary: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["g"])(t.id);
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? ("recharge" === n.invoices.type && (t.refundTypeOptions = t.refundTypeOptions.filter(function (t) {
                    return "addascredit" !== t.value;
                  }), t.refundFormData.type = "only"), n.invoices.create_time = t.$moment(1e3 * n.invoices.create_time).format("YYYY-MM-DD HH:mm:ss"), n.invoices.due_time = t.$moment(1e3 * n.invoices.due_time).format("YYYY-MM-DD HH:mm:ss"), n.invoices.paid_time ? n.invoices.paid_time = t.$moment(1e3 * n.invoices.paid_time).format("YYYY-MM-DD HH:mm:ss") : n.invoices.paid_time = "-", t.billInfo = n.invoices, t.invoiceSummaryData = n, t.syncManualPaymentAmount(n.invoices.surplus), (n.invoice_items || []).forEach(function (t, e) {
                    t.taxed = Boolean(t.taxed);
                  }), t.billItemTableData = n.invoice_items, t.billItemTableData.push({
                    id: void 0,
                    description: "",
                    amount: "0.00",
                    taxed: !1,
                    isLast: !0
                  }), t.transactionDetailTableData = n.accounts.length ? n.accounts.reverse() : [], t.uid = n.invoices.uid) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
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
        sendEmailHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.sendLoading = !0, e.next = 3, Object(o["y"])({
                    invoice_id: Number(t.id),
                    email_id: t.emailId
                  });
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.sendEmail = !1, t.$message.success(n.msg)) : (t.sendEmail = !1, t.$message.warning(n.msg)), t.sendLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        markCancelledHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["o"])({
                    ids: [t.id]
                  });
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.getBilldSummary(), t.$message.success(n.msg)) : t.$message.warning(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        markUnpaidHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["q"])({
                    ids: [t.id]
                  });
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.getBilldSummary(), t.$message.success(n.msg)) : t.$message.warning(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        markPaidHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["p"])({
                    ids: [t.id]
                  });
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.getBilldSummary(), t.$message.success(n.msg)) : t.$message.warning(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addpayPage: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["d"])(t.id);
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), !t.manualPosting && (t.newPayFormData.pay_time = Math.floor(Date.now() / 1000) * 1000), t.syncManualPaymentAmount(n.surplus), t.setDefaultPayGateway()) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        async newPayHandleClick() {
          if (this.tabBtnLoading) return;
          this.tabBtnLoading = true;
          try {
            const valid = await this.$refs.newPayForm.validate().catch(() => false);
            if (!valid) return;
            // Keep the submitted values independent of later summary/page refreshes.
            const payload = {...this.newPayFormData};
            const {data} = await Object(o["c"])(payload);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.manualPosting = false;
            this.$refs.newPayForm.resetFields();
            this.getLogListData();
            this.getBilldSummary();
            this.$message.success(data.msg);
          } catch (error) {
            if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          } finally {
            this.tabBtnLoading = false;
          }
        },
        optionPage: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["r"])(t.id);
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.payStatusOptions = n.pay_status, n.invoice.create_time = t.$moment(1e3 * n.invoice.create_time), n.invoice.due_time = t.$moment(1e3 * n.invoice.due_time), t.optionsFormData = Object(i["a"])({}, n.invoice, {
                    notes: ""
                  }), t.optionsFormData.id = n.id) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        saveChangesHandleClick: function () {
          var t = this;
          this.$refs.optionsForm.validate(function () {
            var e = Object(s["a"])(regeneratorRuntime.mark(function e(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 4;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 4:
                    return t.optionsFormData.create_time = new Date(t.optionsFormData.create_time).getTime(), t.optionsFormData.due_time = new Date(t.optionsFormData.due_time).getTime(), t.optionsFormData.gateway = t.optionsFormData.payment, t.tabBtnLoading = !0, e.next = 10, Object(o["s"])(t.optionsFormData);
                  case 10:
                    n = e.sent, r = n.data, 200 === r.status ? (t.getLogListData(), t.getBilldSummary(), t.optionPage(), t.$message.success(r.msg)) : t.$message.error(r.msg), t.tabBtnLoading = !1, t.updateInfo = !0;
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        balancePage: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["e"])(t.id);
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.addPayMoney = n.client_credit, t.deletePayMoney = n.invoice_credit, t.addPayAmount = n.surplus) : t.$message.error(n.msg), t.refundDelShow = !1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addPayInvoice: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, i, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  if (e.tabBtnLoading = !0, "余额" != t) {
                    a.next = 9;
                    break;
                  }
                  return a.next = 4, Object(o["b"])({
                    id: e.id,
                    amount: e.addPayAmount
                  });
                case 4:
                  n = a.sent, r = n.data, 200 === r.status ? (e.getLogListData(), e.balancePage(), e.addPayAmount = void 0, e.$message.success(r.msg), e.getBilldSummary()) : e.$message.error(r.msg), a.next = 14;
                  break;
                case 9:
                  return a.next = 11, Object(o["a"])({
                    id: e.id,
                    amount: e.addPayAmount
                  });
                case 11:
                  i = a.sent, s = i.data, 200 === s.status ? (e.getLogListData(), e.balancePage(), e.addPayAmount = void 0, e.$message.success(s.msg), e.getBilldSummary()) : e.$message.error(s.msg);
                case 14:
                  e.tabBtnLoading = !1, e.payShow = !1;
                case 16:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deletePay: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tabBtnLoading = !0, e.next = 3, Object(o["k"])({
                    id: t.id,
                    amount: t.deletePayAmount
                  });
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.optionPage(), t.getLogListData(), t.balancePage(), t.deletePayAmount = void 0, t.$message.success(n.msg), t.getBilldSummary()) : t.$message.error(n.msg), t.tabBtnLoading = !1, t.refundDelShow = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        async refundPage() {
          const {data} = await o.t({id: this.id});
          if (data.status !== 200) return this.$message.error(data.msg);
          this.getLogListData();
          this.transOptions = data.accounts;
        },
        async refundHandleClick() {
          if (this.tabBtnLoading) return;
          this.tabBtnLoading = true;
          try {
            const payload = {...this.refundFormData};
            const signature = JSON.stringify(payload);
            if (this.refundRequest?.signature !== signature) {
              const crypto = window.crypto;
              const id = crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, '0')).join('');
              this.refundRequest = {signature, id};
            }
            payload.request_id = this.refundRequest.id;
            const {data} = await o.u(payload);
            if (data.status !== 200) return this.$message.error(data.msg);
            this.refundRequest = null;
            this.refundShow = false;
            this.$refs.refundForm.resetFields();
            this.$message.success(data.msg);
          } catch (error) {
            if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          } finally {
            await Promise.allSettled([this.getBilldSummary(), this.getLogListData(), this.optionPage()]);
            this.tabBtnLoading = false;
          }
        },
        remarkPage: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["v"])({
                    id: t.id
                  });
                case 2:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.remarks = n.notes) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        remarksSave: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tabBtnLoading = !0, e.next = 3, Object(o["w"])({
                    id: t.id,
                    notes: t.remarks
                  });
                case 3:
                  a = e.sent, n = a.data, 200 === n.status ? (t.getLogListData(), t.remarkPage(), t.$message.success(n.msg)) : t.$message.error(n.msg), t.tabBtnLoading = !1;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getSummaries: function (t) {
          var e = this,
            a = t.columns,
            n = t.data,
            r = [];
          return a.forEach(function (t, a) {
            if (0 !== a) {
              if ("amount" === t.property) {
                var i = n.map(function (e) {
                  return Number(e[t.property]);
                });
                i.every(function (t) {
                  return isNaN(t);
                }) ? r[a] = "N/A" : (r[a] = i.reduce(function (t, e) {
                  var a = Number(e);
                  return isNaN(a) ? t : t + e;
                }, 0), r[a] += e.$lang.yuan);
              }
            } else r[a] = "总计";
          }), r;
        },
        deleteBillItemHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["i"])({
                    id: t
                  });
                case 2:
                  n = a.sent, r = n.data, 200 === r.status ? (e.getLogListData(), e.getBilldSummary(), e.$message.success(r.msg)) : e.$message.warning(r.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        handleSelectionChange: function (t) {
          var e = this;
          this.selectedBillItemIds = [], (t || []).forEach(function (t) {
            e.selectedBillItemIds.push(t.id);
          });
        },
        billEditSaveHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return a = {}, a.id = t.id, a.uid = t.uid, a.items = t.selectedBillItemIds, a.description = [], a.amount = [], a.taxed = [], a.split = t.isSplit ? 1 : 0, a.add_description = "", a.add_amount = "", a.add_taxed = !1, t.billItemTableData.forEach(function (e, n) {
                    n !== t.billItemTableData.length - 1 ? (a.description[e.id] = e.description, a.amount[e.id] = e.amount, a.taxed[e.id] = e.taxed ? 1 : 0) : (a.add_description = e.description, a.add_amount = e.amount, a.add_taxed = e.taxed ? 1 : 0);
                  }), t.billEditLoading = !0, e.next = 15, Object(o["m"])(t.$qs.stringify(a));
                case 15:
                  n = e.sent, r = n.data, 200 === r.status ? (t.getLogListData(), t.getBilldSummary(), t.isSplit = !1, t.$message.success(r.msg)) : t.$message.error(r.msg), t.billEditLoading = !1;
                case 19:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        deleteTransactionDetailsHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(o["h"])(t || 0);
                case 2:
                  n = a.sent, r = n.data, 200 === r.status ? (e.getLogListData(), e.getBilldSummary(), e.$message.success(r.msg)) : e.$message.warning(r.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        getEmailList: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])("invoice");
                case 2:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 7:
                  t.emailId = n.email.length ? n.email[0].id : "", t.emailOptions = n.email;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getGetways: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["d"])();
                case 2:
                  a = e.sent;
                  n = a.data;
                  t.paymentOptions = Array.isArray(n.gateway) ? n.gateway : [];
                  t.setDefaultPayGateway();
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        closeRefund() {
          if (this.tabBtnLoading) return;
          this.refundRequest = null;
          this.refundShow = false;
        },
        refund: function (t) {
          if (this.tabBtnLoading) return;
          this.refundFormData.id = t.id, this.diff_amount = t.diff_amount, t.id ? (this.refundShow = !0, this.refundFormData.amount = t.diff_amount) : this.refundDelShow = !0;
        },
        showPayModal: function (t) {
          this.payText = t, this.payShow = !0, this.addPayAmount = "信用额" == t ? this.billInfo.sub : void 0;
        },
        async getLogListData() {
          this.tableLoading = true;
          try {
            const {status, data} = await o.n({
              invoice_id: this.$route.query.id,
              uid: this.$route.query.uid
            });
            if (status === 200) this.tableData = data.data;
            else this.$message.error(data.msg);
          } catch (error) {
            if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
          } finally {
            this.tableLoading = false;
          }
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
    },
    u = c,
    m = (a("6808"), a("c145"), a("2877")),
    d = Object(m["a"])(u, n, r, !1, null, "be31a696", null);
  e["default"] = d.exports;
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
