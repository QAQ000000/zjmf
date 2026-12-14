        getData(expandedGroupId) {
          if (this.batchSaving) return Promise.resolve();
          this.clearBatchSelection();
          this.batchDialogVisible = false;
          this.$urlUpdate(this.search, location.href, this.$route.query);
          return runLatestQuery(this, "productList", signal => Object(c["x"])({ keywords: this.search.keywords }, { signal }), {
            loading: loading => { this.tableLoading = loading; },
            error: error => {
              this.$message.error(error.response?.data?.msg || error.message);
              return false;
            },
            success: ({ data }) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return false;
              }
              this.expandRows = [];
              (data.data || []).forEach(firstGroup => {
                firstGroup.children = firstGroup.groups;
                firstGroup.guid = Object(d["a"])();
                this.expandRows.push(firstGroup.guid);
                (firstGroup.groups || []).forEach(group => {
                  group.children = group.products;
                  group.guid = Object(d["a"])();
                  if (firstGroup.groups.length <= 15 || group.id === expandedGroupId) {
                    this.expandRows.push(group.guid);
                  }
                  (group.products || []).forEach(product => {
                    product.guid = Object(d["a"])();
                    product.newQty = product.qty;
                    product.editStock = false;
                    product.loading = false;
                  });
                });
              });
              this.tableData = data.data;
            }
          });
        },
        tableRowClassName: function (e) {
          var t = e.row;
          e.rowIndex;
          if (!t.groups) return "not_first_group";
        },
        headerRowClassName: function () {
          return "hearder_row_class";
        },
        editGroup: function (e) {
          this.originUrl = window.location.origin + "/buy/", this.createType = e.groups ? "2" : "1", this.addGroupForm.id = e.id, this.addGroupForm.gid = e.gid || void 0, this.addGroupVis = !0;
        },
        deleteGroup(group) {
          const isFirstGroup = Boolean(group.groups);
          const message = isFirstGroup ? this.$lang.forever_del_one_group : this.$lang.delete_item_group_confirm;
          this.$confirm(message, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await (isFirstGroup ? Object(c["i"])({ id: group.id }) : Object(c["l"])(group.id));
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getData();
            }
          }).catch(() => {});
        },
