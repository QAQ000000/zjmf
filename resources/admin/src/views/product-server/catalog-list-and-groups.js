        getData: function (e) {
          if (this.batchSaving) return Promise.resolve();
          this.clearBatchSelection();
          this.batchDialogVisible = false;
          var requestId = ++this.batchListRequest;
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableLoading = !0, r.next = 4, Object(c["x"])({
                    keywords: t.search.keywords
                  });
                case 4:
                  a = r.sent, n = a.data;
                  if (requestId !== t.batchListRequest) return r.abrupt("return", !1);
                  if (t.tableLoading = !1, 200 === n.status) {
                    r.next = 9;
                    break;
                  }
                  return r.abrupt("return", !1);
                case 9:
                  t.expandRows = [], (n.data || []).forEach(function (r) {
                    r.children = r.groups, r.guid = Object(d["a"])(), t.expandRows.push(r.guid), (r.groups || []).forEach(function (a) {
                      a.children = a.products, a.guid = Object(d["a"])(), (r.groups.length <= 15 || a.id === e) && t.expandRows.push(a.guid), (a.products || []).forEach(function (e) {
                        e.guid = Object(d["a"])(), e.newQty = e.qty, e.editStock = !1, e.loading = !1;
                      });
                    });
                  }), t.tableData = n.data;
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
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
        deleteGroup: function (e) {
          var t = this;
          e.groups ? this.$confirm(this.$lang.forever_del_one_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["i"])({
                    id: e.id
                  });
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {}) : this.$confirm(this.$lang.delete_item_group_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["l"])(e.id);
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
