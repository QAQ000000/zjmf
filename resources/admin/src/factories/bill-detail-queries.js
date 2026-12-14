export default function (module, exports, requireModule) {
  const {
    g: fetchInvoiceSummary, d: fetchManualPaymentDetails, r: fetchInvoiceOptions,
    e: fetchInvoiceBalance, t: fetchRefundTransactions, v: fetchInvoiceNotes,
    n: fetchInvoiceLog,
  } = requireModule('8879');
  const {
    c: fetchEmailTemplates, d: fetchPaymentGateways,
  } = requireModule('6a8e');
  module.exports = {
    async getBilldSummary() {
      const {data} = await fetchInvoiceSummary(this.id);
      if (data.status !== 200) return this.$message.error(data.msg);
      const invoice = data.invoices;
      if (invoice.type === 'recharge') {
        this.refundTypeOptions = this.refundTypeOptions.filter(option => option.value !== 'addascredit');
        this.refundFormData.type = 'only';
      }
      const dateTime = timestamp => this.$moment(timestamp * 1000).format('YYYY-MM-DD HH:mm:ss');
      invoice.create_time = dateTime(invoice.create_time);
      invoice.due_time = dateTime(invoice.due_time);
      invoice.paid_time = invoice.paid_time ? dateTime(invoice.paid_time) : '-';
      this.billInfo = invoice;
      this.invoiceSummaryData = data;
      this.syncManualPaymentAmount(invoice.surplus);
      this.billItemTableData = (data.invoice_items || []).map(item => ({...item, taxed: Boolean(item.taxed)}));
      this.billItemTableData.push({id: undefined, description: '', amount: '0.00', taxed: false, isLast: true});
      this.transactionDetailTableData = Array.isArray(data.accounts) ? data.accounts.slice().reverse() : [];
      this.uid = invoice.uid;
    },
    async addpayPage() {
      const {data} = await fetchManualPaymentDetails(this.id);
      if (data.status !== 200) return this.$message.error(data.msg);
      this.getLogListData();
      if (!this.manualPosting) this.newPayFormData.pay_time = Math.floor(Date.now() / 1000) * 1000;
      this.syncManualPaymentAmount(data.surplus);
      this.setDefaultPayGateway();
    },
    async optionPage() {
      const {data} = await fetchInvoiceOptions(this.id);
      if (data.status !== 200) return this.$message.error(data.msg);
      this.payStatusOptions = data.pay_status;
      this.optionsFormData = {...data.invoice, id: data.id, notes: '',
        create_time: this.$moment(data.invoice.create_time * 1000),
        due_time: this.$moment(data.invoice.due_time * 1000)};
    },
    async balancePage() {
      const {data} = await fetchInvoiceBalance(this.id);
      if (data.status === 200) {
        this.getLogListData();
        this.addPayMoney = data.client_credit;
        this.deletePayMoney = data.invoice_credit;
        this.addPayAmount = data.surplus;
      } else this.$message.error(data.msg);
      this.refundDelShow = false;
    },
    async refundPage() {
      const {data} = await fetchRefundTransactions({id: this.id});
      if (data.status !== 200) return this.$message.error(data.msg);
      this.getLogListData();
      this.transOptions = data.accounts;
    },
    async remarkPage() {
      const {data} = await fetchInvoiceNotes({id: this.id});
      if (data.status !== 200) return this.$message.error(data.msg);
      this.getLogListData();
      this.remarks = data.notes;
    },
    async getEmailList() {
      const {data} = await fetchEmailTemplates('invoice');
      if (data.status !== 200) return this.$message.error(data.msg);
      this.emailId = data.email[0]?.id ?? '';
      this.emailOptions = data.email;
    },
    async getGetways() {
      const {data} = await fetchPaymentGateways();
      this.paymentOptions = Array.isArray(data.gateway) ? data.gateway : [];
      this.setDefaultPayGateway();
    },
    async getLogListData() {
      return this.withBillLoading(['tableLoading'], async () => {
        try {
          const {status, data} = await fetchInvoiceLog({invoice_id: this.$route.query.id, uid: this.$route.query.uid});
          if (status === 200) this.tableData = data.data;
          else this.$message.error(data.msg);
        } catch (error) {
          if (!error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
        }
      });
    }
  };
}
