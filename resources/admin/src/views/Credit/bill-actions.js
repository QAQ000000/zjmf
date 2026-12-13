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
            this.paidLoading = true;
            const { data } = await (0, u.p)({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.paidLoading = false;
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
            const { data } = await (0, u.q)({ ids: this.selectedTableDataIds });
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
            this.cancelLoading = true;
            const { data } = await (0, u.o)({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.cancelLoading = false;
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
            this.copyLoading = true;
            const { data } = await (0, u.l)({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.copyLoading = false;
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
            this.deleteLoading = true;
            const { data } = await (0, u.j)({ ids: this.selectedTableDataIds });
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.deleteLoading = false;
          }).catch(() => {});
        },
