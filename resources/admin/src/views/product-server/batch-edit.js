        batchLeafIds: function (rows) {
          var ids = [];
          function visit(row) {
            var children = row.groups || row.products || row.children;
            if (Array.isArray(children)) {
              children.forEach(visit);
            } else {
              var id = Number(row.id);
              if (Number.isInteger(id) && id > 0 && ids.indexOf(id) === -1) ids.push(id);
            }
          }
          (rows || []).forEach(visit);
          return ids;
        },
        batchRowKey: function (row) {
          return (row.groups ? "first-" : row.products ? "group-" : "product-") + row.id;
        },
        batchRowState: function (row) {
          var selected = this.batchSelectedIds;
          var ids = this.batchLeafIds([row]);
          var count = ids.filter(function (id) { return selected.indexOf(id) !== -1; }).length;
          return {checked: ids.length > 0 && count === ids.length, indeterminate: count > 0 && count < ids.length, empty: ids.length === 0};
        },
        clearBatchSelection: function () {
          if (!this.batchSaving) this.batchSelectedIds = [];
        },
        batchSelectAll: function () {
          if (!this.batchBusy) this.batchSelectedIds = this.batchProductIds.slice();
        },
        batchToggleAll: function (checked) {
          if (this.batchBusy) return;
          this.batchSelectedIds = checked ? this.batchProductIds.slice() : [];
        },
        batchInvert: function () {
          if (this.batchBusy) return;
          var selected = this.batchSelectedIds;
          this.batchSelectedIds = this.batchProductIds.filter(function (id) { return selected.indexOf(id) === -1; });
        },
        batchToggleRow: function (row, checked) {
          if (this.batchBusy) return;
          var ids = this.batchLeafIds([row]);
          var selected = this.batchSelectedIds.filter(function (id) { return ids.indexOf(id) === -1; });
          this.batchSelectedIds = checked ? selected.concat(ids) : selected;
        },
        openBatchEdit: function () {
          if (this.batchBusy || !this.batchSelectedIds.length) return;
          var enabled = {}, values = {};
          this.batchFields.forEach(function (field) { enabled[field.key] = false; values[field.key] = field.defaultValue === undefined ? 0 : field.defaultValue; });
          this.batchEnabled = enabled;
          this.batchValues = values;
          this.batchErrors = [];
          this.batchErrorMessage = "";
          this.batchDialogVisible = true;
        },
        batchBeforeClose: function (done) {
          if (!this.batchSaving) done();
        },
        submitBatchEdit: async function () {
          if (!this.batchCanSubmit) return;
          var changes = {}, self = this;
          this.batchFields.forEach(function (field) {
            if (self.batchEnabled[field.key]) changes[field.key] = self.batchValues[field.key];
          });
          var payload = {ids: this.batchSelectedIds.slice().sort(function (a, b) { return a - b; }), changes: changes};
          this.batchSaving = true;
          this.batchErrors = [];
          this.batchErrorMessage = "";
          try {
            var response = await Object(batchClient["a"])({url: "batch_edit_product", method: "post", data: payload, localStatuses: [401, 406]});
            var data = response.data;
            if (data.status !== 200) {
              this.batchErrorMessage = data.msg || "批量修改失败，请检查后重试";
              this.batchErrors = Array.isArray(data.data && data.data.invalid_products) ? data.data.invalid_products : [];
              return;
            }
            this.batchSaving = false;
            this.batchDialogVisible = false;
            this.clearBatchSelection();
            this.$message.success("已修改 " + Number(data.data.updated_count) + " 个商品");
            await this.getData();
          } catch (error) {
            this.batchErrorMessage = error.response && error.response.data && error.response.data.msg || "请求失败，请稍后重试";
          } finally {
            this.batchSaving = false;
          }
        },
