      rescueCloudSubmit: async function () {
        this.$refs.rescueCloudRef.validate(async valid => {
          if (!valid) return;

          this.submitLoading = true;
          const form = JSON.parse(JSON.stringify(this.rescueCloudForm));
          form.id = this.pageData.hostid;
          const { data } = await Object(m["b"])(form);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.submitLoading = false;
            return;
          }

          this.submitLoading = false;
          this.$message.success(data.msg);
          this.getData();
          this.getDcimProgress();
          this.loopStatus();
        });
      }
    }, Object(n["a"])(r, "moduleButtonClick", async function (button) {
      if (this.productType === "dcimcloud" && button.func === "rescue_system") {
        this.rescueCloudForm.system = this.pageData.host_data.os_url === "Windows" ? 1 : 2;
        this.rescueCloudVisible = true;
        this.creatCode(12);
        this.rescueCloudForm.agree = "";
        if (this.$refs.rescueCloudRef) this.$refs.rescueCloudRef.resetFields();
        return;
      }

      if (this.pageData.host_data.upper_reaches_control_mode === "dcim_client" &&
          (button.func === "reinstall" || button.func === "crack_pass")) {
        this.distributionDcimFunc(button);
        return;
      }

      if (button.type === "default") {
        if (button.func === "reinstall" || button.func === "crack_pass" || button.func === "suspend") {
          if (button.func === "reinstall") this.reinstallDialog = true;
          else if (button.func === "crack_pass") this.crackDialog = true;
          else if (button.func === "suspend") this.suspendDialog = true;
        } else if (button.func === "vnc" || button.func === "panel") {
          button.loading = true;
          this.$forceUpdate();
          const { data } = await Object(l["i"])({ id: this.hid, func: button.func });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg || this.$lang.operate_success);
            this.getData();
            window.open(data.data.url);
          }
          button.loading = false;
          this.$forceUpdate();
        } else if (button.func === "pushHostInfo") {
          this.pushMsgDialogVisible = true;
        } else {
          this.$confirm(this.$lang.sure_perform + button.name + this.$lang.operation + "?", this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            button.loading = true;
            this.$forceUpdate();
            const { data } = await Object(l["i"])({ id: this.hid, func: button.func });
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg || this.$lang.operate_success);
              this.getData();
              if (button.func !== "terminate" && this.pageData.module_power_status) {
                this.scheduleHostAction(() => this.getPowerStatusCycle(), 2e3);
              }
            }
            button.loading = false;
            this.$forceUpdate();
          }).catch(() => {});
        }
      } else if (button.type === "custom") {
        button.loading = true;
        this.$forceUpdate();
        const { data } = await Object(l["e"])({ id: this.hid, func: button.func });
        if (data.status !== 200) this.$message.error(data.msg);
        else this.$message.success(data.msg || this.$lang.operate_success);
        button.loading = false;
        this.$forceUpdate();
      }
