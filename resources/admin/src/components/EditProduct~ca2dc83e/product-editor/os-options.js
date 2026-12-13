        showAddClass: function () {
          this.addClassDialog = !0;
        },
        addClass: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.$refs.addClassFormRef.validate(function () {
                    var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
                      var c, a;
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (!r) {
                              t.next = 13;
                              break;
                            }
                            return t.next = 3, Object(o["a"])(e.addClassFormData);
                          case 3:
                            if (c = t.sent, a = c.data, 200 === a.status) {
                              t.next = 7;
                              break;
                            }
                            return t.abrupt("return", !1);
                          case 7:
                            e.$message({
                              type: "success",
                              message: e.$lang.successfully_added
                            }), e.addClassDialog = !1, e.$refs.addClassFormRef.resetFields(), e.getData(), t.next = 14;
                            break;
                          case 13:
                            return t.abrupt("return", !1);
                          case 14:
                          case "end":
                            return t.stop();
                        }
                      }, t);
                    }));
                    return function (e) {
                      return t.apply(this, arguments);
                    };
                  }());
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
          var e = this;
          this.$refs.uploadFormRef.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 7;
                      break;
                    }
                    e.$message({
                      type: "success",
                      message: e.$lang.successfully_added
                    }), e.uploadDialog = !1, e.$refs.uploadFormRef.resetFields(), e.getData(), t.next = 8;
                    break;
                  case 7:
                    return t.abrupt("return", !1);
                  case 8:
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
        uploadCancel: function () {
          this.uploadDialog = !1, this.$refs.uploadFormRef.resetFields();
        },
        uploadClose: function () {
          this.$refs.uploadFormRef.resetFields();
        },
        deleteCustom: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_custom_field, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(n["a"])(regeneratorRuntime.mark(function r() {
            var c, a;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(o["k"])({
                    id: e
                  });
                case 2:
                  if (c = r.sent, a = c.data, 200 === a.status) {
                    r.next = 6;
                    break;
                  }
                  return r.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.successfully_delete
                  }), t.getData();
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
