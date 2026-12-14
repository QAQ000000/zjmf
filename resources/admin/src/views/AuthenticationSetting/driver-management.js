        getData: async function () {
          this.tableLoading = true;
          const {data} = await Object(m["a"])(this.moduleName);
          if (data.status === 200) this.tableData = data.data;
          else this.$message.error(data.msg);
          this.tableLoading = false;
        },
        plInstallHandleClick: function (name) {
          this.$confirm(this.$lang.sure_install_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(m["c"])({name, module: "certification"});
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
          }).catch(function () {});
        },
        applyApi: function (t) {
          window.open(t.help_url);
        },
        plUnInstallHandleClick: function (t) {
          this.uninstallDialogVisible = !0, this.plid = t, this.pltitle = this.$lang.uninstall;
        },
        plUnInstallApi: async function () {
          this.btnLoading = true;
          const {data} = await Object(m["h"])({
            id: this.plid,
            default: this.plModel.newGatewayId
          });
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
          } else {
            this.$message.warning(data.msg);
          }
          this.btnLoading = false;
        },
        plToggleHandleClick: async function (id, action) {
          this.toggleparam.id = id;
          this.toggleparam.disable = undefined;
          this.toggleparam.enable = undefined;
          this.toggleparam[action] = action;
          const {data} = await Object(m["g"])(this.toggleparam);
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
          } else {
            this.$message.warning(data.msg);
          }
        },
        plToggleApi: async function () {
          this.btnLoading = true;
          this.toggleparam.default = this.plModel.newGatewayId;
          const {data} = await Object(m["g"])(this.toggleparam);
          if (data.status === 200) {
            this.getData();
            this.$message.success(data.msg);
            this.uninstallDialogVisible = false;
          } else {
            this.$message.warning(data.msg);
          }
          this.btnLoading = false;
        },
        plSettingHandleClick: async function (id) {
          const {data} = await Object(m["e"])(id);
          if (data.status === 200) this.plInfo = data.data.data;
          else this.$message.error(data.msg);
          this.dialogVisible = true;
        },
        plCopyHandleClick: async function (driver) {
          const {data} = await Object(m["b"])({name: driver.name});
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.getData();
          } else {
            this.$message.error(data.msg);
          }
        },
        saveHandleClick: async function () {
          const payload = {
            id: this.plInfo.id,
            module: "certification",
            config: []
          };
          for (const key in this.plInfo.config) {
            payload.config[key] = this.plInfo.config[key].value;
          }
          this.btnLoading = true;
          const {data} = await Object(m["d"])(this.$qs.stringify(payload));
          if (data.status === 200) {
            this.$message.success(data.msg);
            this.dialogVisible = false;
            this.getData();
          } else {
            this.$message.error(data.msg);
          }
          this.btnLoading = false;
        },
        getGetways: async function () {
          const {data} = await Object(b["d"])();
          if (data.status !== 200) return false;
          this.gateway = data.gateway;
        },
        sure: function () {
          this.plUnInstallApi();
        },
        plDialogClose: function () {},
        rowDrag: function () {
          const tbody = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(() => {
            g["a"].create(tbody, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: async ({oldIndex, newIndex}) => {
                const row = this.tableData[oldIndex];
                let previous = this.tableData[newIndex];
                if (newIndex === oldIndex) return false;
                if (newIndex > oldIndex) previous = this.tableData[newIndex];
                if (newIndex < oldIndex) previous = newIndex === 0 ? {id: 0} : this.tableData[newIndex - 1];
                const {data} = await Object(m["f"])({
                  id: row.id,
                  moduleName: row.module,
                  pre_id: previous.id
                });
                if (data.status === 200) {
                  this.$message.success(data.msg);
                  this.getData();
                } else {
                  this.$message.error(data.msg);
                }
              }
            });
          }, 500);
        }
