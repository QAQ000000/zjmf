        async getGroupDialogData() {
          if (!this.addGroupForm.id) {
            const { data } = await Object(c["w"])();
            if (data.status !== 200) return false;
            this.firstGroups = data.data.firstGroups;
            this.addGroupForm.gid = data.data.firstGroups.length ? data.data.firstGroups[0].id : undefined;
            this.cart_themes = data.data.cart_themes;
          } else if (this.createType == "1") {
            const { data } = await Object(c["w"])(this.addGroupForm.id);
            if (data.status !== 200) return false;
            this.addGroupForm = data.data.productgroup;
            this.customfields = data.data.productgroup.customfields;
            this.firstGroups = data.data.firstGroups;
            this.cart_themes = data.data.cart_themes;
          } else {
            const { data } = await Object(c["o"])({ id: this.addGroupForm.id });
            if (data.status !== 200) return false;
            const group = data.data.productfirstgroup;
            this.addGroupForm.name = group.name;
            this.addGroupForm.hidden = group.hidden;
            this.addGroupForm.is_upstream = group.is_upstream;
            this.addGroupForm.zjmf_api_id = group.zjmf_api_id;
            this.customfields = group.customfields || [];
          }
        },
        editGroupSubmit() {
          this.$refs.addGroupFormRef.validate(async valid => {
            if (!valid) return false;
            const isProductGroup = this.createType == "1";
            if (isProductGroup && this.addGroupForm.tpl_type === "default") {
              this.addGroupForm.order_frm_tpl = "default";
            }
            const payload = Object(o["a"])({}, this.addGroupForm, { customfields: this.customfields });
            this.btnLoading = true;
            const save = isProductGroup ? c["p"] : c["B"];
            const { data } = await save(payload);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.getData();
              this.$message.success(data.msg);
              this.addGroupVis = false;
            }
            this.btnLoading = false;
          });
        },
        groupDialogCancel: function () {
          this.addGroupVis = !1;
        },
        addGroupClose: function (e) {
          this.addGroupForm.publication = undefined;
          this.addGroupForm.headline = void 0, this.addGroupForm.tagline = void 0, this.addGroupForm.alias = void 0, this.seniorFlag = !1, this.addGroupForm.alias = "", this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.id = void 0, this.customfields = [], this.addGroupForm.name = "", this.$refs["addGroupFormRef"].resetFields(), this.$refs.addGroupFormRef.clearValidate(), this.addGroupForm.is_upstream = "", this.addGroupForm.zjmf_api_id = "";
        },
