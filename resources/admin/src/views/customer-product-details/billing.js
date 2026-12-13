      showOrderDetail: function () {
        this.$router.push({
          path: "/order-detail",
          query: {
            id: this.formData.orderid
          }
        });
      },
      async renewHandleClick() {
        this.renewDialogVis = true;
      },
      renewSubmit() {
        if (this.btnLoading) return;
        if (this.renewUseCredit === 1 && parseFloat(this.pageData.credit) < parseFloat(this.pageData.host_data.amount)) {
          this.$confirm(this.$lang.balance_less_than_total_amount, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.createBill();
          }).catch(function () {});
        } else {
          this.createBill();
        }
      },
      async createBill() {
        this.btnLoading = true;
        const {data} = await Object(m.f)({
          hostid: this.hid,
          billingcycles: this.formData.billingcycle
        });
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.renewDialogVis = false;
          if (this.renewUseCredit === 1) {
            this.useCredit(data.data.invoice_id);
            if (parseFloat(this.pageData.credit) < parseFloat(this.pageData.host_data.amount)) {
              this.markPaid(data.data.invoice_id);
            }
          } else if (this.renewUseCredit === 2) {
            this.markPaid(data.data.invoice_id);
          } else {
            this.getData();
          }
        }
        this.scheduleHostAction(() => {
          this.btnLoading = false;
        }, 500);
      },
      async useCredit(invoiceId) {
        const {data} = await Object(g.e)({invoiceid: invoiceId, uid: this.id});
        if (data.status !== 200 && data.status !== 1001) {
          this.$message.error(data.msg);
          return;
        }
        this.$message.success(data.msg);
        this.getData();
      },
      async markPaid(invoiceId) {
        const {data} = await Object(g.x)({ids: invoiceId});
        if (data.status !== 200) {
          this.$message.error(data.msg);
          return;
        }
        this.$message.success(data.msg);
        this.getData();
      },
      cycleChange: function (e) {
        "onetime" == e || "free" == e ? (this.formData.initiative_renew = !1, this.autoXfDis = !0) : this.autoXfDis = !1, "ontrial" === this.cycleInit ? this.renewShow = "ontrial" !== e : this.renewShow = "ontrial" !== e && "onetime" !== e && "free" !== e;
      },
      async defaultHandleClick(action) {
        if (action === "create") this.createLoading = true;
        else if (action === "unsuspend") this.unsuspendLoading = true;
        else if (action === "terminate") this.terminateLoading = true;

        const {data} = await Object(l.i)({id: this.hid, func: action});
        if (data.status !== 200) {
          this.$message.error(data.msg);
        } else {
          this.$message.success(data.msg);
          this.getData();
        }
        this.createLoading = false;
        this.unsuspendLoading = false;
        this.terminateLoading = false;
      },
