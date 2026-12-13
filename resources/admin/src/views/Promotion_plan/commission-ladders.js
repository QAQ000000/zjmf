        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addLadder: async function () {
          this.ladderFormData = {turnover: undefined, bates: undefined};
          this.isLadderAdd = true;
          this.ladderVis = true;
        },
        handelLadderConfirm: function () {
          const action = this.isLadderAdd ? "a" : this.isLadderEdit ? "c" : null;
          if (action === null) return;
          this.$refs.elLadderForm.validate(async valid => {
            if (!valid) return;
            this.btnLoading = true;
            try {
              const {data} = await (0, i[action])(this.ladderFormData);
              this.btnLoading = false;
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return;
              }
              this.$message.success(data.msg);
              this.getLadder();
              this.onLadderClose();
            } catch {
              this.btnLoading = false;
            }
          });
        },
