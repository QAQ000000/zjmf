export default function (module, exports, requireModule) {
  const api = requireModule('8879');

  function reportFailure(page, error) {
    if (!error?.__CANCEL__) page.$message.error(page.$lang.request_failed);
  }

  async function refresh(page, ...methods) {
    await Promise.allSettled(methods.map(async name => page[name]()));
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
      this.sendLoading = true;
      try {
        const {data} = await api.y({invoice_id: Number(this.id), email_id: this.emailId});
        this.sendEmail = false;
        if (data.status !== 200) return this.$message.warning(data.msg);
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.sendLoading = false;
      }
    },
    markCancelledHandleClick() { return changeStatus(this, api.o, {ids: [this.id]}); },
    markUnpaidHandleClick() { return changeStatus(this, api.q, {ids: [this.id]}); },
    markPaidHandleClick() { return changeStatus(this, api.p, {ids: [this.id]}); },
    async newPayHandleClick() {
      if (this.tabBtnLoading) return;
      this.tabBtnLoading = true;
      try {
        if (!await this.$refs.newPayForm.validate().catch(() => false)) return;
        const {data} = await api.c({...this.newPayFormData});
        if (data.status !== 200) return this.$message.error(data.msg);
        this.manualPosting = false;
        this.$refs.newPayForm.resetFields();
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData', 'getBilldSummary');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.tabBtnLoading = false;
      }
    },
    async saveChangesHandleClick() {
      if (this.tabBtnLoading) return;
      this.tabBtnLoading = true;
      try {
        if (!await this.$refs.optionsForm.validate().catch(() => false)) return;
        const form = this.optionsFormData;
        const {data} = await api.s({...form, gateway: form.payment,
          create_time: new Date(form.create_time).getTime(), due_time: new Date(form.due_time).getTime()});
        this.updateInfo = true;
        if (data.status !== 200) return this.$message.error(data.msg);
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData', 'getBilldSummary', 'optionPage');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.tabBtnLoading = false;
      }
    },
    async addPayInvoice(type) {
      if (this.tabBtnLoading) return;
      this.tabBtnLoading = true;
      try {
        const submit = type === '余额' ? api.b : api.a;
        const {data} = await submit({id: this.id, amount: this.addPayAmount});
        this.payShow = false;
        if (data.status !== 200) return this.$message.error(data.msg);
        this.addPayAmount = undefined;
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData', 'balancePage', 'getBilldSummary');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.tabBtnLoading = false;
      }
    },
    async deletePay() {
      if (this.tabBtnLoading) return;
      this.tabBtnLoading = true;
      try {
        const {data} = await api.k({id: this.id, amount: this.deletePayAmount});
        this.refundDelShow = false;
        if (data.status !== 200) return this.$message.error(data.msg);
        this.deletePayAmount = undefined;
        this.$message.success(data.msg);
        await refresh(this, 'optionPage', 'getLogListData', 'balancePage', 'getBilldSummary');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.tabBtnLoading = false;
      }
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
        const {data} = await api.u(payload);
        if (data.status !== 200) return this.$message.error(data.msg);
        this.refundRequest = null;
        this.refundShow = false;
        this.$refs.refundForm.resetFields();
        this.$message.success(data.msg);
      } catch (error) {
        reportFailure(this, error);
      } finally {
        await refresh(this, 'getBilldSummary', 'getLogListData', 'optionPage');
        this.tabBtnLoading = false;
      }
    },
    async remarksSave() {
      if (this.tabBtnLoading) return;
      this.tabBtnLoading = true;
      try {
        const {data} = await api.w({id: this.id, notes: this.remarks});
        if (data.status !== 200) return this.$message.error(data.msg);
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData', 'remarkPage');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.tabBtnLoading = false;
      }
    },
    async deleteBillItemHandleClick(id) {
      if (await confirmDeletion(this)) await changeStatus(this, api.i, {id});
    },
    async billEditSaveHandleClick() {
      if (this.billEditLoading) return;
      this.billEditLoading = true;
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
        const {data} = await api.m(this.$qs.stringify(payload));
        if (data.status !== 200) return this.$message.error(data.msg);
        this.isSplit = false;
        this.$message.success(data.msg);
        await refresh(this, 'getLogListData', 'getBilldSummary');
      } catch (error) {
        reportFailure(this, error);
      } finally {
        this.billEditLoading = false;
      }
    },
    async deleteTransactionDetailsHandleClick(id) {
      if (await confirmDeletion(this)) await changeStatus(this, api.h, id || 0);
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
      } else this.refundDelShow = true;
    },
    showPayModal(type) {
      this.payText = type;
      this.payShow = true;
      this.addPayAmount = type === '信用额' ? this.billInfo.sub : undefined;
    }
  };
}
