        goToEditProduct(product) {
          this.$router.push({
            path: "/edit-product",
            query: { id: product.id, prePage: product.type }
          });
        },
        deleteProduct(id) {
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await Object(c["m"])(id);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getData();
            }
          }).catch(() => {});
        },
        goToAddGroup() {
          this.originUrl = window.location.origin + "/buy/";
          this.addGroupVis = true;
        },
        async showAddProduct(group) {
          if (group) this.formData.gid = group.id;
          const { data } = await Object(c["s"])({ type: 1 });
          if (data.status !== 200) return false;

          this.gidOptions = data.data.groupdata;
          this.typeOptions = [];
          for (const type in data.data.type) {
            this.typeOptions.push({ value: type, label: data.data.type[type] });
            this.pTypeOptions = data.data.ptype;
          }
          this.addProductDialog = true;
        },
        submitForm() {
          this.$refs.addProductRef.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await Object(c["c"])(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.productId = data.id;
              this.$message({ type: "success", message: this.$lang.successfully_added });
              this.addProductDialog = false;
              this.$refs.addProductRef.resetFields();
              this.$router.push({ path: "/edit-product", query: { id: this.productId } });
            }
            this.btnLoading = false;
          });
        },
        cancelAdd() {
          this.addProductDialog = false;
          this.$refs.addProductRef.resetFields();
        },
        async showCopyProduct() {
          this.copyProductDialog = true;
          const { data } = await Object(u["f"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.existingproductOptions = data.client_groups;
          }
        },
        cancelCopy() {
          this.copyProductDialog = false;
          this.$refs.copyProductFormRef.resetFields();
        },
        copyProduct() {
          this.$refs.copyProductFormRef.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await Object(c["h"])(this.copyProductFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.pid = data.pid;
              this.$message({ type: "success", message: data.msg });
              this.copyProductDialog = false;
              this.$refs.copyProductFormRef.resetFields();
              this.$router.push({ path: "/edit-product", query: { id: this.pid } });
            }
            this.btnLoading = false;
          });
        },
        closeCopy() {
          this.$refs.copyProductFormRef.resetFields();
        },
        closeAdd() {
          this.$refs.addProductRef.resetFields();
        },
