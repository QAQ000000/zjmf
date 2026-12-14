        showAddClass: function () {
          this.addClassDialog = !0;
        },
        addClass: async function () {
          this.$refs.addClassFormRef.validate(async valid => {
            if (!valid) {
              return false;
            }
            const { data } = await createDownloadCategory(this.addClassFormData);
            if (200 !== data.status) {
              return false;
            }
            this.$message({
              type: "success",
              message: this.$lang.successfully_added
            });
            this.addClassDialog = false;
            this.$refs.addClassFormRef.resetFields();
            this.getData();
          });
        },
        addCancel: function () {
          this.addClassDialog = !1, this.$refs.addClassFormRef.resetFields();
        },
        addClassClose: function () {
          this.$refs.addClassFormRef.resetFields();
        },
        showUpload: function () {
          this.uploadDialog = !0;
        },
        addUpload: function () {
          this.$refs.uploadFormRef.validate(async valid => {
            if (!valid) {
              return false;
            }
            this.$message({
              type: "success",
              message: this.$lang.successfully_added
            });
            this.uploadDialog = false;
            this.$refs.uploadFormRef.resetFields();
            this.getData();
          });
        },
        uploadCancel: function () {
          this.uploadDialog = !1, this.$refs.uploadFormRef.resetFields();
        },
        uploadClose: function () {
          this.$refs.uploadFormRef.resetFields();
        },
        deleteCustom: function (id) {
          this.$confirm(this.$lang.will_delete_custom_field, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await deleteProductCustomField({ id });
            if (200 !== data.status) {
              return false;
            }
            this.$message({
              type: "success",
              message: this.$lang.successfully_delete
            });
            this.getData();
          }).catch(function () {});
        },
