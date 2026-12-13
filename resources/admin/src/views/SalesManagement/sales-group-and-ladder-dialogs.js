        async editRow(row) {
          this.isEdit = true;
          this.isAdd = false;
          this.dialogVis = true;
          const { data } = await o(row.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          this.pidsOptions = data.data.group;
          this.formData = data.data.spg;
        },
        deleteRow: function (e) {
          var t = this;
          this.$confirm(this.$lang.group_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            g(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.group_deleted), t.getData());
            });
          }).catch(function () {});
        },
        async editRow02(row) {
          this.isLadderEdit = true;
          this.isAdd = false;
          this.ladderVis = true;
          const { data } = await b(row.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.ladderFormData = data.data.ladder;
        },
        deleteRow02: function (e) {
          var t = this;
          this.$confirm(this.$lang.ladder_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            m(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        onOpen: function () {
          this.isAdd && (this.$refs.elForm.resetFields(), this.formData.renew_bates = void 0, this.formData.upgrade_bates = void 0);
        },
        onClose: function () {
          this.$refs.elForm.clearValidate(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.clearValidate(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        async addGroup() {
          this.isAdd = true;
          this.pidsOptions = [];
          this.dialogVis = true;
          const { data } = await c();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.pidsOptions = data.data.group;
        },
        async addLadder() {
          this.isLadderAdd = true;
          this.ladderVis = true;
        },
        handelConfirm: function () {
          const isEdit = this.isEdit;
          if (!isEdit && !this.isAdd) return;
          this.$refs.elForm.validate(async valid => {
            if (!valid) return;
            this.btnLoading = true;
            if (isEdit) {
              if (!this.formData.is_renew) this.formData.renew_bates = "";
              if (!this.formData.updategrade) this.formData.upgrade_bates = "";
            }
            const { data } = await (isEdit ? u : d)(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.getData();
              this.getLadder();
              this.$message.success(data.msg);
              this.onClose();
            }
            this.btnLoading = false;
          });
        },
        handelLadderConfirm: function () {
          const isAdd = this.isLadderAdd;
          if (!isAdd && !this.isLadderEdit) return;
          this.$refs.elLadderForm.validate(async valid => {
            if (!valid) return;
            this.btnLoading = true;
            const { data } = await (isAdd ? _ : f)(this.ladderFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getLadder();
              this.onLadderClose();
            }
            this.btnLoading = false;
          });
        },
