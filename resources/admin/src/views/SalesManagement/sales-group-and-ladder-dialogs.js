        editRow: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isEdit = !0, t.isAdd = !1, t.dialogVis = !0, a.next = 5, o(e.id);
                case 5:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return", !1);
                case 10:
                  t.pidsOptions = s.data.group, t.formData = s.data.spg;
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deleteRow: function (e) {
          var t = this;
          this.$confirm(this.$lang.group_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            g(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.group_deleted), t.getData());
            });
          }).catch(function () {});
        },
        editRow02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isLadderEdit = !0, t.isAdd = !1, t.ladderVis = !0, a.next = 5, b(e.id);
                case 5:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 10:
                  t.ladderFormData = s.data.ladder;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deleteRow02: function (e) {
          var t = this;
          this.$confirm(this.$lang.ladder_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            m(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        onOpen: function () {
          this.isAdd && (this.$refs.elForm.resetFields(), this.formData.renew_bates = void 0, this.formData.upgrade_bates = void 0);
        },
        onClose: function () {
          this.$refs.elForm.clearValidate(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.clearValidate(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addGroup: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.isAdd = !0, e.pidsOptions = [], e.dialogVis = !0, t.next = 5, c();
                case 5:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 10;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 10:
                  e.pidsOptions = r.data.group;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.isLadderAdd = !0, e.ladderVis = !0;
                case 2:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelConfirm: function () {
          var e = this;
          this.isEdit ? this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, e.formData.is_renew || (e.formData.renew_bates = ""), e.formData.updategrade || (e.formData.upgrade_bates = ""), t.next = 7, u(e.formData);
                  case 7:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.getData(), e.getLadder(), e.$message.success(s.msg), e.onClose()), e.btnLoading = !1;
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isAdd && this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, d(e.formData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.getData(), e.getLadder(), e.$message.success(s.msg), e.onClose()), e.btnLoading = !1;
                  case 9:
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
        handelLadderConfirm: function () {
          var e = this;
          this.isLadderAdd ? this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, _(e.ladderFormData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getLadder(), e.onLadderClose()), e.btnLoading = !1;
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isLadderEdit && this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, f(e.ladderFormData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getLadder(), e.onLadderClose()), e.btnLoading = !1;
                  case 9:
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
