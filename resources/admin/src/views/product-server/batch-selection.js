        batchBusy: function () {
          return this.batchSaving || this.tableLoading;
        },
        batchProductIds: function () {
          return this.batchLeafIds(this.tableData);
        },
        batchAllSelected: function () {
          return this.batchProductIds.length > 0 && this.batchProductIds.every(function (id) { return this.batchSelectedIds.indexOf(id) !== -1; }, this);
        },
        batchPartSelected: function () {
          return this.batchSelectedIds.length > 0 && !this.batchAllSelected;
        },
        batchCanSubmit: function () {
          var fields = this.batchFields.filter(function (field) { return this.batchEnabled[field.key]; }, this);
          return !this.batchBusy && this.batchSelectedIds.length > 0 && fields.length > 0 && fields.every(function (field) {
            var value = this.batchValues[field.key];
            return field.key === "clientscount" ? Number.isInteger(value) && value >= 0 && value <= 2147483647 : value === 0 || value === 1;
          }, this);
        },
