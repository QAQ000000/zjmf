        async addBillHandleClick() {
          const {data} = await Object(l.c)({uid: this.id});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          setTimeout(() => {
            this.$router.push({
              path: "/bill-detail",
              query: {id: data.invoice_id, uid: this.id}
            });
          }, 500);
        },
        async creatBillHandleClick() {
          const {data} = await Object(l.b)({
            uid: Number(this.id),
            amount: this.rechargeAmount
          });
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.dialogVisible = false;
          this.$router.push({
            path: "/customer-view/bill",
            query: {id: this.id}
          });
        },
