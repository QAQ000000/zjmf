        reinstallDcim: async function (id) {
          this.$eventBus.$emit("reinstall", id);
          this.reinstallVis = true;
        },
        reinstallDcimSuc: function (e) {
          e && (this.reinstallVis = !1, this.getData());
        },
        crackpassDcimSuc: function (e) {
          e && (this.crackPassVis = !1, this.getData());
        },
        crackPassDcim: function (e) {
          this.$eventBus.$emit("crackPass", e), this.crackPassVis = !0;
        },
        refreshStatus: function (e) {
          "dcim_client" === e.control_mode ? this.dcimRefreshRow(e) : "ipmi" === e.control_mode && this.refreshRow(e);
        },
        refreshRow: async function (row) {
          row.loading = true;
          const { data } = await Object(c["A"])(row.id);
          if (data.status !== 200) this.$message.error(data.msg);
          row.power_status = data.power_status ? data.power_status : "";
          row.loading = false;
        },
        dcimRefreshRow: async function (row) {
          row.loading = true;
          const { data } = await Object(c["i"])(row.id);
          if (data.status !== 200) this.$message.error(data.msg);
          row.power_status = data.power_status ? data.power_status : "";
          row.loading = false;
        },
        onCopy: Object(o["b"])(function (e) {
          this.$message({
            message: this.$lang.copy_IP_success,
            type: "success"
          });
        }),
        onError: Object(o["b"])(function () {
          this.$message({
            message: this.$lang.copy_IP_fail,
            type: "error"
          });
        }),
