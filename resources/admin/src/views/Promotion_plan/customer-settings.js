        editRow02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isLadderEdit = !0, t.isAdd = !1, t.ladderVis = !0, a.next = 5, Object(i["d"])(e.id);
                case 5:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : t.ladderFormData = n.data.ladder;
                case 8:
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
            Object(i["b"])(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        submitUseraffi: function () {
          var e = this;
          this.$refs.tab1elForm.validate(function () {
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
                    return e.btnLoading = !0, t.next = 5, Object(l["j"])(e.dataFormData);
                  case 5:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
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
        editMoney: function () {
          var e = this;
          this.$refs.tab1elForm2.validate(function () {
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
                    return t.next = 4, Object(l["i"])(e.dataUserFormData);
                  case 4:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
                  case 7:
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
