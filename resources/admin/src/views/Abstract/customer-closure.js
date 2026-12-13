        closeCustomer: function (enabled) {
          const open = enabled === true;
          this.$confirm(open ? this.$lang.open_account : this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(l["i"])(Number(this.id), {type: open ? "open" : "close"});
            if (data.status !== 200) return false;
            this.$message({
              type: "success",
              message: open ? this.$lang.open_success : this.$lang.close_success
            });
            this.statusSwitch = open;
          }).catch(() => {
            this.$message({
              type: "info",
              message: this.$lang.cancel_operation
            });
          });
        },
        deleteCustomer: function () {
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const {data} = await Object(l["m"])(this.id);
            if (data.status !== 200) return false;
            this.$message({type: "success", message: this.$lang.delete_success});
            this.$router.push({name: "customerList"});
          }).catch(() => {
            this.$message({type: "info", message: this.$lang.cancel_operation});
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass,
            n = "".concat(this.$lang.is_change_state, ":").concat(e);
          this.$confirm(n, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(u["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail(), setTimeout(function () {
                t.isShowCompanySureSelect = !1;
              }, 500));
            });
          }).catch(function () {});
        }
