        getData: async function () {
          this.$urlUpdate(this.search, location.href, this.$route.query);
          this.tableLoading = true;
          const search = this.search;
          if (this.$route.query.id) search.api_id = this.$route.query.id;
          const { data } = await Object(c["r"])(search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          for (let index = 0; index < data.data.length; index++) {
            const row = data.data[index];
            row.loading = false;
            row.timer = null;
            row.result = null;
            const days = Math.abs(this.$moment(1000 * row.nextduedate).diff(this.$moment(1000 * row.paid_time), "days") || 0);
            row.nextColor = days > 10 ? "red" : "";
            if (row.button.includes("reinstall") || row.button.includes("crackPass")) row.reinstallObj = {};
          }
          this.typeSelectOption = data.apis;
          this.tableData = data.data;
          this.pageInfo.total = data.total;
          this.tableLoading = false;
          if (this.$route.params.id) {
            const { type, id } = this.$route.params;
            let row = {};
            for (let index = 0; index < data.data.length; index++) {
              const candidate = data.data[index];
              if (candidate.id === id) row = candidate;
            }
            if (type === "ipmi") this.refreshRow(row);
            else if (type === "dcim_client") this.dcimRefreshRow(row);
          }
        },
        getData2: async function (keepType) {
          if (!keepType) this.search2.type = "all";
          const { data } = await Object(c["s"])(this.search2);
          if (data.status !== 200) {
            if (data.msg) this.$message.error(data.msg);
            return;
          }
          if (!keepType) this.typeSelectOption = data.data;
          this.tableData02 = data.data;
          this.pageInfo2.total02 = data.total;
        },
        handleSizeChange: async function (limit) {
          this.search.limit = limit;
          this.getData(this.search);
        },
        handleSizeChange02: async function (limit) {
          this.search2.limit = limit;
          this.getData2();
        },
        currentChange: async function (page) {
          this.search.page = page;
          this.getData(this.search);
        },
        currentChange02: async function (page) {
          this.search2.page = page;
          this.getData2();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.withdrawDepositVis = !1, this.withdrawDepositData = {
            id: void 0,
            status: void 0,
            type: void 0,
            payment: void 0,
            trans_id: void 0,
            reason: void 0
          };
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.withdrawDepositVis = !1, this.isReject = !1, this.isPass = !1;
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        sortChange: function (e, t, r) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData(this.search);
        },
        sortChange2: function (e, t, r) {
          this.search2.order = e.prop, "ascending" === e.order ? this.search2.sort = "asc" : this.search2.sort = "desc", this.getData2(this.search2);
        }
      },
