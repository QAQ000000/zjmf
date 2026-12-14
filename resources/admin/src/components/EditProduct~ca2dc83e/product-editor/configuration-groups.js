        groupSelectChange: function (groups, deleteEmptyGroup) {
          this.defaultTableData = [];
          this.globalConfig = [];
          this.globalPid = [];
          this.globalGroup = [];
          this.globalTableData = [];
          (groups || []).forEach(async groupId => {
            this.tableLoading = true;
            const { data } = await fetchConfigurationGroup(groupId, 1);
            if (200 === data.status) {
              this.edition = data.edition;
              if (data.group.global) {
                this.globalPid = data.pid;
                this.globalGroup.push(data.group);
                this.globalTableData = [].concat(toArray(data.options), toArray(this.globalTableData));
                this.globalConfig.push({
                  group: data.group,
                  pid: data.pid,
                  data: data.options
                });
              } else {
                this.defaultPid = data.pid;
                this.defaultGroup = data.group;
                this.defaultTableData = [].concat(toArray(data.options), toArray(this.defaultTableData));
                this.hasDefault = Boolean(this.defaultTableData.length);
                if (!this.defaultTableData.length && deleteEmptyGroup) {
                  this.deleteDefaultGroup();
                }
              }
            } else {
              this.$message.error(data.msg);
            }
            this.tableLoading = false;
          });
        },
        confirmHandleClick: function () {
          this.$refs.groupForm.validate(async valid => {
            if (!valid) {
              return false;
            }
            this.btnLoading = true;
            const { data } = await createConfigurationGroup(this.groupFormData);
            if (200 === data.status) {
              this.$message.success(data.msg);
              this.getData();
              this.groupDialog = false;
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        cancelHandleClick: function () {
          this.groupDialog = !1;
        },
        groupDialogClose: function () {
          this.$refs.groupForm.resetFields(), this.$refs.groupForm.clearValidate();
        },
        addOptionHandlePre: async function () {
          if (this.defaultTableData.length) {
            this.addOptionHandleClick(this.defaultGroup.id);
            return;
          }
          this.btnLoading = true;
          this.groupFormData.name = this.editProductFormData.name;
          this.groupFormData.description = this.editProductFormData.name;
          const { data } = await createConfigurationGroup(this.groupFormData);
          if (200 === data.status) {
            this.$message.success(data.msg);
            this.getData();
            this.addOptionHandleClick(data.groupid);
          } else {
            this.$message.error(data.msg);
          }
          this.btnLoading = false;
        },
        toSenior: function () {
          var e = this,
            t = this.$baseUrl + "/#/senior-config?id=" + this.productId;
          this.preWindow = window.open(t, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var r = setInterval(function () {
            e.preWindow.closed && (clearInterval(r), e.activeName = "configuration");
          }, 500);
        },
        addOptionHandleClick: function (e) {
          var t = this,
            r = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + e + "&pid=" + this.productId + "&optType=" + this.optType;
          this.preWindow = window.open(r, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var c = setInterval(function () {
            t.preWindow.closed && (clearInterval(c), t.groupSelectChange(t.editProductFormData.configoptionlinks), t.activeName = "configuration");
          }, 500);
        },
        editOptionHanleClick: function (e) {
          var t = this,
            r = this.$baseUrl + "/#/edit-configurable-option1?groupId=" + e.gid + "&optionId=" + e.id + "&pid=" + this.productId + "&optType=" + this.optType + "&prePage=" + this.prePage + "&optionType=" + e.option_type;
          this.preWindow && this.preWindow.close(), this.preWindow = window.open(r, "newwindow", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=no, status=no");
          var c = setInterval(function () {
            t.preWindow.closed && (clearInterval(c), t.groupSelectChange(t.editProductFormData.configoptionlinks), t.activeName = "configuration");
          }, 500);
        },
        deleteOptionHandleClick: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            deleteConfigurationOption(e).then(function (e) {
              200 === e.data.status ? (t.$message.success(e.data.msg), t.groupSelectChange(t.editProductFormData.configoptionlinks, "delete")) : t.$message.error(e.data.msg);
            });
          }).catch(function () {});
        },
        deleteDefaultGroup: async function () {
          const { data } = await deleteConfigurationGroup(this.defaultGroup.id);
          if (200 === data.status) {
            this.getData();
          } else {
            this.$message.error(data.msg);
          }
        },
        saveConfig: async function (group, products, options, configurations) {
          if (Array.isArray(group)) {
            (configurations || []).forEach(configuration => {
              this.saveConfigAPi(configuration.group, configuration.pid, configuration.data);
            });
          } else {
            this.saveConfigAPi(group, products, options);
          }
        },
        saveConfigAPi: async function (group, products, options) {
          const payload = {
            gid: group.id,
            name: group.name,
            description: group.description,
            productlinks: []
          };
          (products || []).forEach(product => {
            payload.productlinks.push(product.pid);
          });
          payload.order = [];
          payload.hidden = [];
          payload.upgrade = [];
          payload.is_discount = [];
          payload.is_rebate = [];
          (options || []).forEach(option => {
            payload.order[option.id] = option.order;
            payload.hidden[option.id] = option.hidden;
            payload.upgrade[option.id] = option.upgrade;
            payload.is_discount[option.id] = option.is_discount;
            payload.is_rebate[option.id] = option.is_rebate;
          });
          const { data } = await saveConfigurationGroup(this.$qs.stringify(payload));
          if (200 === data.status) {
            this.$message.success(data.msg);
            this.groupSelectChange(this.editProductFormData.configoptionlinks);
          } else {
            this.$message.error(data.msg);
          }
        },
