      transferTop: function () {
        if (!this.diaformData.username) {
          this.$message.error(this.$lang.select_client);
          return;
        }
        if (this.diaformData.username && !this.diaformData.transfer_uid) {
          this.$message.error(this.$lang.select_user_by_click);
          return;
        }
        this.$refs.diaForm.validate(async valid => {
          if (!valid) return false;

          this.diaVisible = false;
          this.$confirm(this.$lang.transferr_product_del_product, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            this.submitLoading = true;
            Object(m["i"])(this.diaformData).then(({data}) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
              } else {
                this.$message.success(data.msg);
                this.diaVisible = false;
                this.$router.push({name: "abstract", query: {id: this.id}});
              }
              this.submitLoading = false;
            });
          }).catch(() => {});
        });
      },
      onOpen: function () {
        this.diaformData.transfer_uid = "", this.diaformData.username = "";
      },
      onClose: function () {},
      close: function () {
        this.$emit("update:visible", !1), this.diaVisible = !1;
      },
      async getClientList() {
        const result = await Object(p["b"])();
        if (result.status !== 200) this.$message.error(result.msg);
        else this.uidOptions = result.data.data.clients;
      },
      async del() {
        if (!this.$route.query.hid) {
          this.$message.error(this.$lang.host_ID_not_obtain);
          return;
        }
        this.$confirm(this.$lang.only_delete_product_record, this.$lang.hint, {
          confirmButtonText: this.$lang.confirm,
          cancelButtonText: this.$lang.cancel,
          type: "warning"
        }).then(() => {
          this.delLoading = true;
          Object(m["c"])(this.$route.query.hid).then(result => {
            this.delLoading = false;
            if (result.data.status !== 200) {
              this.$message.error(result.data.msg);
              return;
            }
            this.$message.success(result.data.msg);
            this.$router.push({path: "product-list", query: {id: this.id}});
            sessionStorage.setItem("navIndex", "productList");
          });
        }).catch(() => {});
      },
