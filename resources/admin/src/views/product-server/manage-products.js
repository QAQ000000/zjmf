        goToEditProduct: function (e) {
          this.$router.push({
            path: "/edit-product",
            query: {
              id: e.id,
              prePage: e.type
            }
          });
        },
        deleteProduct: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["m"])(e);
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        goToAddGroup: function () {
          this.originUrl = window.location.origin + "/buy/", this.addGroupVis = !0;
        },
        showAddProduct: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e && (t.formData.gid = e.id), r.next = 3, Object(c["s"])({
                    type: 1
                  });
                case 3:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 7;
                    break;
                  }
                  return r.abrupt("return", !1);
                case 7:
                  for (o in t.gidOptions = n.data.groupdata, t.typeOptions = [], n.data.type) t.typeOptions.push({
                    value: o,
                    label: n.data.type[o]
                  }), t.pTypeOptions = n.data.ptype;
                  t.addProductDialog = !0;
                case 11:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.addProductRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(c["c"])(e.formData);
                  case 4:
                    a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.productId = n.id, e.$message({
                      type: "success",
                      message: e.$lang.successfully_added
                    }), e.addProductDialog = !1, e.$refs.addProductRef.resetFields(), e.$router.push({
                      path: "/edit-product",
                      query: {
                        id: e.productId
                      }
                    })), e.btnLoading = !1, t.next = 11;
                    break;
                  case 10:
                    return t.abrupt("return", !1);
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        cancelAdd: function () {
          this.addProductDialog = !1, this.$refs.addProductRef.resetFields();
        },
        showCopyProduct: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.copyProductDialog = !0, t.next = 3, Object(u["f"])();
                case 3:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 8:
                  e.existingproductOptions = a.client_groups;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        cancelCopy: function () {
          this.copyProductDialog = !1, this.$refs.copyProductFormRef.resetFields();
        },
        copyProduct: function () {
          var e = this;
          this.$refs.copyProductFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(c["h"])(e.copyProductFormData);
                  case 4:
                    a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.pid = n.pid, e.$message({
                      type: "success",
                      message: n.msg
                    }), e.copyProductDialog = !1, e.$refs.copyProductFormRef.resetFields(), e.$router.push({
                      path: "/edit-product",
                      query: {
                        id: e.pid
                      }
                    })), e.btnLoading = !1, t.next = 11;
                    break;
                  case 10:
                    return t.abrupt("return", !1);
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        closeCopy: function () {
          this.$refs.copyProductFormRef.resetFields();
        },
        closeAdd: function () {
          this.$refs.addProductRef.resetFields();
        },
