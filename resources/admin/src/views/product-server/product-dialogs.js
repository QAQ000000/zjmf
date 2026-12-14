  function productDialogMethods({ createProduct, duplicateProduct, fetchCopySourceProducts, addedMessageSuffix = "" }) {
    function resetForm(page, formRef) {
      page.$refs[formRef].resetFields();
    }

    function closeDialog(page, visibility, formRef) {
      page[visibility] = false;
      resetForm(page, formRef);
    }

    function submitForm(page, formRef, request, onSuccess) {
      page.$refs[formRef].validate(async valid => {
        if (!valid) return false;
        page.btnLoading = true;
        const { data } = await request();
        if (data.status !== 200) {
          page.$message.error(data.msg);
        } else {
          onSuccess(data);
        }
        page.btnLoading = false;
      });
    }

    return {
      submitForm() {
        submitForm(this, "addProductRef", () => createProduct(this.formData), data => {
          this.productId = data.id;
          const addedMessage = this.$lang.successfully_added;
          this.$message({ type: "success", message: addedMessageSuffix ? addedMessage + addedMessageSuffix : addedMessage });
          this.cancelAdd();
          this.$router.push({ path: "/edit-product", query: { id: this.productId } });
        });
      },
      cancelAdd() {
        closeDialog(this, "addProductDialog", "addProductRef");
      },
      closeAdd() {
        resetForm(this, "addProductRef");
      },
      async showCopyProduct() {
        this.copyProductDialog = true;
        const { data } = await fetchCopySourceProducts();
        if (data.status !== 200) {
          this.$message.error(data.msg);
          return;
        }
        this.existingproductOptions = data.client_groups;
      },
      copyProduct() {
        submitForm(this, "copyProductFormRef", () => duplicateProduct(this.copyProductFormData), data => {
          this.pid = data.pid;
          this.$message({ type: "success", message: data.msg });
          this.cancelCopy();
          this.$router.push({ path: "/edit-product", query: { id: this.pid } });
        });
      },
      cancelCopy() {
        closeDialog(this, "copyProductDialog", "copyProductFormRef");
      },
      closeCopy() {
        resetForm(this, "copyProductFormRef");
      }
    };
  }
