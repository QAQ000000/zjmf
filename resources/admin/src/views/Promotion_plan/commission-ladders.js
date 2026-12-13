        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addLadder: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.ladderFormData = {
                    turnover: void 0,
                    bates: void 0
                  }, e.isLadderAdd = !0, e.ladderVis = !0;
                case 3:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelLadderConfirm: function () {
          var e = this;
          this.isLadderAdd ? this.$refs.elLadderForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(i["a"])(e.ladderFormData);
                  case 6:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isLadderEdit && this.$refs.elLadderForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(i["c"])(e.ladderFormData);
                  case 6:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
