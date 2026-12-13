        async getOsList() {
          this.asyncOsTableLoading = true;
          const { data } = await Object(c["f"])();
          this.asyncOsTableLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            (data.products || []).forEach(product => {
              product.loading = false;
              product.status = 200;
              product.msg = "";
            });
            this.asyncOsTableData = data.products;
          }
        },
        handleSelectionChange(selection) {
          this.asyncSelectedData = selection;
        },
        asyncOsPost() {
          (this.asyncSelectedData || []).forEach(product => {
            this.OsPostApi(product);
          });
        },
        async OsPostApi(product) {
          this.btnLoading = true;
          product.loading = true;
          const { data } = await Object(c["g"])(product.pid);
          this.btnLoading = false;
          product.loading = false;
          product.msg = data.msg;
          product.status = data.status;
        },
