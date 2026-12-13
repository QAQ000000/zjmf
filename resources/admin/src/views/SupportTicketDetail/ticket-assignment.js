        ticketReceive: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.receiveLoading = !0, a = {
                    id: t.$route.query.id
                  }, e.next = 4, Object(l["s"])(a);
                case 4:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.receiveLoading = !1, e.abrupt("return");
                case 10:
                  t.$message.success(n.msg), t.receiveLoading = !1, t.getTicketDetail();
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          var t = this;
          this.$nextTick(function () {
            t.$refs.transferForm.resetFields(), t.transferVis = !1;
          });
        },
        handelConfirm: function () {
          var t = this;
          this.$refs.transferForm.validate(function () {
            var e = Object(i["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return");
                  case 2:
                    return t.trDiaLoading = !0, e.next = 5, Object(l["u"])(t.transferFormData);
                  case 5:
                    if (r = e.sent, n = r.data, 200 === n.status) {
                      e.next = 11;
                      break;
                    }
                    return t.$message.error(n.msg), t.trDiaLoading = !1, e.abrupt("return");
                  case 11:
                    t.$message.success(n.msg), t.trDiaLoading = !1, t.onClose(), t.getTicketDetail();
                  case 15:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        clearUid: function () {
          this.formData.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.formData.username = t.username, this.formData.uid = t.id);
        },
        handoverItem: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.handoverItemLoading = !0, a = {
                    id: t.$route.query.id
                  }, e.next = 4, Object(l["t"])(a);
                case 4:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 10;
                    break;
                  }
                  return t.$message.error(n.msg), t.handoverItemLoading = !1, e.abrupt("return");
                case 10:
                  t.handleOptions = n.data.admins, t.trDptidOptions = n.data.departments, t.transferVis = !0, t.handoverItemLoading = !1;
                case 14:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        querySearchAsync: function (t, e) {
          var a = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var n, s, i;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(g["f"])(t);
                case 2:
                  if (n = r.sent, s = n.data, 200 === s.status) {
                    r.next = 7;
                    break;
                  }
                  return a.$message.error(s.msg), r.abrupt("return");
                case 7:
                  s.data.length ? e(s.data) : (i = [{
                    username: a.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], e(i));
                case 8:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
