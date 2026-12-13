        closeCustomer: function (t) {
          var e = this;
          !0 === t ? this.$confirm(this.$lang.open_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function t() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    type: "open"
                  }, t.next = 3, Object(l["i"])(Number(e.id), n);
                case 3:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  e.$message({
                    type: "success",
                    message: e.$lang.open_success
                  }), e.statusSwitch = !0;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {
            e.$message({
              type: "info",
              message: e.$lang.cancel_operation
            });
          }) : this.$confirm(this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function t() {
            var n, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    type: "close"
                  }, t.next = 3, Object(l["i"])(Number(e.id), n);
                case 3:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  e.$message({
                    type: "success",
                    message: e.$lang.close_success
                  }), e.statusSwitch = !1;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {
            e.$message({
              type: "info",
              message: e.$lang.cancel_operation
            });
          });
        },
        deleteCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(a["a"])(regeneratorRuntime.mark(function e() {
            var n, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["m"])(t.id);
                case 2:
                  if (n = e.sent, i = n.data, 200 === i.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), t.$router.push({
                    name: "customerList"
                  });
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.cancel_operation
            });
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass,
            n = "".concat(this.$lang.is_change_state, ":").concat(e);
          this.$confirm(n, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(u["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail(), setTimeout(function () {
                t.isShowCompanySureSelect = !1;
              }, 500));
            });
          }).catch(function () {});
        }
