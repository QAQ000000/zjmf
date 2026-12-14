export default function (module, exports, requireModule) {
  const {
    y: sendInvoiceEmail, o: cancelInvoices, q: markInvoicesUnpaid,
    p: markInvoicesPaid, c: postManualPayment, s: saveInvoiceOptions,
    b: applyWalletBalance, a: applyCreditLimit, k: removeWalletBalance,
    u: refundInvoice, w: saveInvoiceNotes, i: deleteInvoiceItem,
    m: saveInvoiceItems, h: deleteTransaction,
  } = requireModule('8879');

  function reportFailure(page, error) {
    if (!error?.__CANCEL__) page.$message.error(page.$lang.request_failed);
  }

  async function refresh(page, ...methods) {
    await Promise.allSettled(methods.map(async name => page[name]()));
  }

  function withRequestId(page, field, payload, operation = '') {
    const signature = JSON.stringify([operation, payload]);
    if (page[field]?.signature !== signature) {
      const crypto = window.crypto;
      const id = crypto.randomUUID?.() ?? Array.from(crypto.getRandomValues(new Uint8Array(16)),
        byte => byte.toString(16).padStart(2, '0')).join('');
      page[field] = {signature, id};
    }
    return {...payload, request_id: page[field].id};
  }

  async function changeStatus(page, action, payload) {
    try {
      const {data} = await action(payload);
      if (data.status !== 200) return page.$message.warning(data.msg);
      page.$message.success(data.msg);
      await refresh(page, 'getLogListData', 'getBilldSummary');
    } catch (error) {
      reportFailure(page, error);
    }
  }

  async function confirmDeletion(page) {
    try {
      await page.$confirm(page.$lang.will_delete_data, page.$lang.hint, {
        confirmButtonText: page.$lang.confirm, cancelButtonText: page.$lang.cancel, type: 'warning',
      });
      return true;
    } catch {
      return false;
    }
  }

  module.exports = {
    validateManualPaymentAmount(value, done) {
      const amount = Number(value);
      if (!Number.isFinite(amount) || amount <= 0) return done(new Error('入账金额必须大于0'));
      if (this.manualPaymentLimit <= 0) return done(new Error('该账单当前无待入账金额，请先核对账单项目与金额。'));
      if (amount > this.manualPaymentLimit) return done(new Error('入账金额不能超过待入账金额 ' + this.manualPaymentLimit.toFixed(2)));
      done();
    },
    syncManualPaymentAmount(surplus) {
      if (!this.manualPosting) {
        const amount = Number(surplus);
        this.newPayFormData.amount = Number.isFinite(amount) && amount > 0 ? amount : undefined;
      }
    },
    rzClick() {
      this.syncManualPaymentAmount(this.billInfo.surplus);
      this.manualPosting = true;
      this.newPayFormData.pay_time = this.optionsFormData.create_time?.valueOf() || Math.floor(Date.now() / 1000) * 1000;
      this.setDefaultPayGateway();
    },
    setDefaultPayGateway() {
      if (!this.newPayFormData.gateway) this.newPayFormData.gateway = this.paymentOptions[0]?.name || '';
    },
    async sendEmailHandleClick() {
      if (this.sendLoading) return;
      return this.withBillLoading(['sendLoading'], async () => {
        try {
          const {data} = await sendInvoiceEmail({invoice_id: Number(this.id), email_id: this.emailId});
          this.sendEmail = false;
          if (data.status !== 200) return this.$message.warning(data.msg);
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    markCancelledHandleClick() { return changeStatus(this, cancelInvoices, {ids: [this.id]}); },
    markUnpaidHandleClick() { return changeStatus(this, markInvoicesUnpaid, {ids: [this.id]}); },
    markPaidHandleClick() { return changeStatus(this, markInvoicesPaid, {ids: [this.id]}); },
    async newPayHandleClick() {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          if (!await this.$refs.newPayForm.validate().catch(() => false)) return;
          const {data} = await postManualPayment({...this.newPayFormData});
          if (data.status !== 200) return this.$message.error(data.msg);
          this.manualPosting = false;
          this.$refs.newPayForm.resetFields();
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData', 'getBilldSummary');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async saveChangesHandleClick() {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          if (!await this.$refs.optionsForm.validate().catch(() => false)) return;
          const form = this.optionsFormData;
          const {data} = await saveInvoiceOptions({...form, gateway: form.payment,
            create_time: new Date(form.create_time).getTime(), due_time: new Date(form.due_time).getTime()});
          this.updateInfo = true;
          if (data.status !== 200) return this.$message.error(data.msg);
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData', 'getBilldSummary', 'optionPage');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async addPayInvoice(type) {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          const submit = type === '余额' ? applyWalletBalance : applyCreditLimit;
          const payload = {id: this.id, amount: this.addPayAmount};
          const {data} = await submit(type === '余额' && Number(payload.amount) > 0
            ? withRequestId(this, 'walletRequest', payload, 'apply') : payload);
          if (data.status !== 200) return this.$message.error(data.msg);
          this.walletRequest = null;
          this.payShow = false;
          this.addPayAmount = undefined;
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData', 'balancePage', 'getBilldSummary');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async deletePay() {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          const payload = {id: this.id, amount: this.deletePayAmount};
          const {data} = await removeWalletBalance(withRequestId(this, 'walletRequest', payload, 'remove'));
          if (data.status !== 200) return this.$message.error(data.msg);
          this.walletRequest = null;
          this.refundDelShow = false;
          this.deletePayAmount = undefined;
          this.$message.success(data.msg);
          await refresh(this, 'optionPage', 'getLogListData', 'balancePage', 'getBilldSummary');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async refundHandleClick() {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          const {data} = await refundInvoice(withRequestId(this, 'refundRequest', this.refundFormData));
          if (data.status !== 200) return this.$message.error(data.msg);
          this.refundRequest = null;
          this.refundShow = false;
          this.$refs.refundForm.resetFields();
          this.$message.success(data.msg);
        } catch (error) {
          reportFailure(this, error);
        } finally {
          await refresh(this, 'getBilldSummary', 'getLogListData', 'optionPage');
        }
      });
    },
    async remarksSave() {
      if (this.tabBtnLoading) return;
      return this.withBillLoading(['tabBtnLoading'], async () => {
        try {
          const {data} = await saveInvoiceNotes({id: this.id, notes: this.remarks});
          if (data.status !== 200) return this.$message.error(data.msg);
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData', 'remarkPage');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async deleteBillItemHandleClick(id) {
      if (await confirmDeletion(this)) await changeStatus(this, deleteInvoiceItem, {id});
    },
    async billEditSaveHandleClick() {
      if (this.billEditLoading) return;
      return this.withBillLoading(['billEditLoading'], async () => {
        try {
          const payload = {id: this.id, uid: this.uid, items: this.selectedBillItemIds,
            description: [], amount: [], taxed: [], split: this.isSplit ? 1 : 0,
            add_description: '', add_amount: '', add_taxed: false};
          this.billItemTableData.forEach((item, index) => {
            const taxed = item.taxed ? 1 : 0;
            if (index === this.billItemTableData.length - 1) {
              payload.add_description = item.description;
              payload.add_amount = item.amount;
              payload.add_taxed = taxed;
            } else {
              payload.description[item.id] = item.description;
              payload.amount[item.id] = item.amount;
              payload.taxed[item.id] = taxed;
            }
          });
          const {data} = await saveInvoiceItems(this.$qs.stringify(payload));
          if (data.status !== 200) return this.$message.error(data.msg);
          this.isSplit = false;
          this.$message.success(data.msg);
          await refresh(this, 'getLogListData', 'getBilldSummary');
        } catch (error) {
          reportFailure(this, error);
        }
      });
    },
    async deleteTransactionDetailsHandleClick(id) {
      if (await confirmDeletion(this)) await changeStatus(this, deleteTransaction, id || 0);
    },
    closeRefund() {
      if (this.tabBtnLoading) return;
      this.refundRequest = null;
      this.refundShow = false;
    },
    refund(transaction) {
      if (this.tabBtnLoading) return;
      this.refundFormData.id = transaction.id;
      this.diff_amount = transaction.diff_amount;
      if (transaction.id) {
        this.refundShow = true;
        this.refundFormData.amount = transaction.diff_amount;
      } else {
        this.walletRequest = null;
        this.refundDelShow = true;
      }
    },
    showPayModal(type) {
      this.walletRequest = null;
      this.payText = type;
      this.payShow = true;
      this.addPayAmount = type === '信用额' ? this.billInfo.sub : undefined;
    }
  };
}
