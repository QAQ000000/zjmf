      async productCancelTask() {
        this.$confirm(this.$lang.will_cancel_operation, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(() => {
          this.$message.success(this.$lang.wait_cancell_request);
          Object(c["z"])({id: this.pageData.host_data.upper_reaches_res}).then(({data}) => {
            if (data.status !== 200) {
              this.$message.error(data.msg);
              return;
            }
            this.$message.success(data.msg);
            this.reinstallProgress = false;
            this.getData();
          });
        }).catch(() => {});
      },
      async distributionSuccess(success) {
        if (!success) return;

        this.distributionVis = false;
        Object.assign(this.$refs.distributionDia, this.$refs.distributionDia.$options.data());
        await this.getData();
        this.getProductsList();
        this.getPromo();
        this.getGetways();
      },
      openDistribution: function () {
        this.$eventBus.$emit("busManualInfo", this.manualInfo), this.distributionVis = !0;
      },
      clearUid: function () {
        this.diaformData.transfer_uid = "";
      },
      handleSelect: function (e) {
        "notFound" !== e.type && (this.diaformData.username = e.username, this.diaformData.transfer_uid = e.id);
      },
      async querySearchAsync(query, callback) {
        const {data} = await Object(d["f"])(query);
        if (data.status !== 200) {
          this.$message.error(data.msg);
          return;
        }
        callback(data.data.length ? data.data : [{
          username: this.$lang.no_relevant_data_could_be_found,
          type: "notFound"
        }]);
      },
      searchFlow() {
        this.$store.commit("setFlow", {});
        return this.$router.push({
          name: "transactions",
          query: {id: this.$route.query.id, hid: this.hid}
        });
      },
      searchBill() {
        this.$store.commit("setBill", {});
        return this.$router.push({
          name: "bill",
          query: {id: this.$route.query.id, hid: this.hid}
        });
      },
      searchWork() {
        this.$store.commit("setWorkOrder", {});
        return this.$router.push({
          name: "tickets",
          query: {id: this.$route.query.id, hostid: this.hid}
        });
      },
