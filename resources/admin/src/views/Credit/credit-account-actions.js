        showDialogOrderVisible: async function (invoiceId) {
          this.orderDetail = "";
          this.orderDetailLoading = true;
          this.dialogOrderVisible = true;
          this.invoicedetail.invoice_id = invoiceId;
          const createTime = this.invoicedetail.create_time ? this.invoicedetail.create_time.map(time => time / 1e3) : [];
          const dueTime = this.invoicedetail.due_time ? this.invoicedetail.due_time.map(time => time / 1e3) : [];
          const {data} = await Object(l["h"])({
            invoice_id: this.invoicedetail.invoice_id,
            page: this.orderpage,
            limit: this.ordersize,
            sort: this.invoicedetail.sort,
            order: this.invoicedetail.order,
            payment: this.invoicedetail.payment,
            status: this.invoicedetail.status,
            create_time: createTime,
            due_time: dueTime
          });
          if (data.invoices.length <= 0) this.orderDetailLoading = false;
          data.invoices.map(invoice => {
            invoice.create_time = this.formatDate(1e3 * invoice.create_time);
          });
          this.orderDetail = data;
        },
        creditLimitLog: async function (e, t) {
          this.limitLogLoading = true;
          const {data} = await Object(l["d"])({
            uid: this.$parent.uid,
            page: this.logpage,
            size: this.logsize,
            type: [this.logSearch.type],
            keywords: this.logSearch.keywords,
            start_time: this.logSearch.start_time ? this.logSearch.start_time : "",
            end_time: this.logSearch.end_time ? this.logSearch.end_time : ""
          });
          this.limitLogLoading = data.status === 200;
          if (data.data.length <= 1) this.limitLogLoading = false;
          data.data.map(entry => {
            entry.create_time = this.formatDate(1e3 * entry.create_time);
          });
          this.limitLogData = data;
          this.$emit("childClik");
        },
        putCreditLimit: async function (action) {
          this.dialogFormVisible = false;
          this.dialogTime = false;
          const params = action === "time" ? {
            uid: this.$parent.uid,
            bill_generation_date: this.creditForm.bill_generation_date,
            bill_repayment_period: this.creditForm.bill_repayment_period
          } : {
            uid: this.$parent.uid,
            credit_limit: this.creditForm.credit_limit
          };
          const {data} = await Object(l["f"])(params);
          const type = data.status === 200 ? "success" : "error";
          this.$message({message: data.msg, type});
          this.creditLimitLog(1, 10);
        },
        deleteCreditLimit: async function () {
          const {data} = await Object(l["e"])(this.$parent.uid);
          if (data.status === 200) {
            this.$message({message: data.msg, type: "success"});
          } else {
            this.$message.error(data.msg);
          }
          this.$emit("childClik");
        },
