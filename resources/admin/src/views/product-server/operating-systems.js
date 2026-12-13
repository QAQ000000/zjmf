        getOsList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.asyncOsTableLoading = !0, t.next = 3, Object(c["f"])();
                case 3:
                  r = t.sent, a = r.data, e.asyncOsTableLoading = !1, 200 !== a.status ? e.$message.error(a.msg) : ((a.products || []).forEach(function (e) {
                    e.loading = !1, e.status = 200, e.msg = "";
                  }), e.asyncOsTableData = a.products);
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSelectionChange: function (e) {
          this.asyncSelectedData = e;
        },
        asyncOsPost: function () {
          var e = this;
          (this.asyncSelectedData || []).forEach(function (t) {
            e.OsPostApi(t);
          });
        },
        OsPostApi: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.btnLoading = !0, e.loading = !0, r.next = 4, Object(c["g"])(e.pid);
                case 4:
                  a = r.sent, n = a.data, t.btnLoading = !1, e.loading = !1, e.msg = n.msg, e.status = n.status;
                case 10:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
