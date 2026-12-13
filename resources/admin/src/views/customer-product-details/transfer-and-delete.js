      transferTop: function () {
        var e = this;
        this.diaformData.username ? !this.diaformData.username || this.diaformData.transfer_uid ? this.$refs.diaForm.validate(function () {
          var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (a) {
                    t.next = 2;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 2:
                  e.diaVisible = !1, e.$confirm(e.$lang.transferr_product_del_product, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    e.submitLoading = !0, Object(m["i"])(e.diaformData).then(function (t) {
                      200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.diaVisible = !1, e.$router.push({
                        name: "abstract",
                        query: {
                          id: e.id
                        }
                      })), e.submitLoading = !1;
                    });
                  }).catch(function () {});
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }));
          return function (e) {
            return t.apply(this, arguments);
          };
        }()) : this.$message.error(this.$lang.select_user_by_click) : this.$message.error(this.$lang.select_client);
      },
      onOpen: function () {
        this.diaformData.transfer_uid = "", this.diaformData.username = "";
      },
      onClose: function () {},
      close: function () {
        this.$emit("update:visible", !1), this.diaVisible = !1;
      },
      getClientList: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, Object(p["b"])();
              case 2:
                a = t.sent, 200 !== a.status ? e.$message.error(a.msg) : e.uidOptions = a.data.data.clients;
              case 4:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      del: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.$route.query.hid ? e.$confirm(e.$lang.only_delete_product_record, e.$lang.hint, {
                  confirmButtonText: e.$lang.confirm,
                  cancelButtonText: e.$lang.cancel,
                  type: "warning"
                }).then(function () {
                  e.delLoading = !0, Object(m["c"])(e.$route.query.hid).then(function (t) {
                    e.delLoading = !1, 200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.$router.push({
                      path: "product-list",
                      query: {
                        id: e.id
                      }
                    }), sessionStorage.setItem("navIndex", "productList"));
                  });
                }).catch(function () {}) : e.$message.error(e.$lang.host_ID_not_obtain);
              case 1:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
