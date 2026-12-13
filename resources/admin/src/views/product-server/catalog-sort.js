        rowDrag: function () {
          var e = this,
            t = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            l["a"].create(t, {
              animation: 500,
              handle: ".el-icon-rank",
              onStart: function () { e.clearBatchSelection(); },
              onMove: function () { return !e.batchBusy; },
              onEnd: function () {
                var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
                  var a, n, o, i, s, c, u;
                  return regeneratorRuntime.wrap(function (t) {
                    while (1) switch (t.prev = t.next) {
                      case 0:
                        if (a = [], (e.tableData || []).forEach(function (e) {
                          a.push(e), (e.children || []).forEach(function (e) {
                            a.push(e), (e.children || []).forEach(function (e) {
                              a.push(e);
                            });
                          });
                        }), n = a[r.oldIndex], o = a[r.newIndex], r.newIndex !== r.oldIndex) {
                          t.next = 6;
                          break;
                        }
                        return t.abrupt("return", !1);
                      case 6:
                        if (!(r.newIndex > r.oldIndex)) {
                          t.next = 52;
                          break;
                        }
                        if (o = a[r.newIndex], !n.groups) {
                          t.next = 28;
                          break;
                        }
                        if (!o.groups) {
                          t.next = 13;
                          break;
                        }
                        e.firstGroupSortApi(n.id, o.id), t.next = 26;
                        break;
                      case 13:
                        if (!o.products) {
                          t.next = 20;
                          break;
                        }
                        if (n.id !== o.gid) {
                          t.next = 17;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 17:
                        e.firstGroupSortApi(n.id, o.gid), t.next = 26;
                        break;
                      case 20:
                        if (i = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (i = e.gid);
                          });
                        }), n.id !== i) {
                          t.next = 25;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 25:
                        e.firstGroupSortApi(n.id, i);
                      case 26:
                        t.next = 52;
                        break;
                      case 28:
                        if (!n.products) {
                          t.next = 45;
                          break;
                        }
                        if (!o.groups) {
                          t.next = 33;
                          break;
                        }
                        e.proGroupSortApi(n.id, n.gid, 0, o.id), t.next = 43;
                        break;
                      case 33:
                        if (!o.products) {
                          t.next = 37;
                          break;
                        }
                        e.proGroupSortApi(n.id, n.gid, o.id, o.gid), t.next = 43;
                        break;
                      case 37:
                        if (n.id !== o.gid) {
                          t.next = 40;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 40:
                        s = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (s = e.gid);
                          });
                        }), e.proGroupSortApi(n.id, n.gid, o.gid, s);
                      case 43:
                        t.next = 52;
                        break;
                      case 45:
                        if (!o.groups) {
                          t.next = 51;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 51:
                        o.products ? e.proSortApi(n.id, n.gid, 0, o.id) : e.proSortApi(n.id, n.gid, o.id, o.gid);
                      case 52:
                        if (!(r.newIndex < r.oldIndex)) {
                          t.next = 86;
                          break;
                        }
                        if (0 !== r.newIndex) {
                          t.next = 70;
                          break;
                        }
                        if (o = {
                          id: 0,
                          gid: 0
                        }, !n.groups) {
                          t.next = 59;
                          break;
                        }
                        e.firstGroupSortApi(n.id, o.id), t.next = 68;
                        break;
                      case 59:
                        if (!n.products) {
                          t.next = 65;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 65:
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 68:
                        t.next = 86;
                        break;
                      case 70:
                        if (o = a[r.newIndex - 1], !n.groups) {
                          t.next = 75;
                          break;
                        }
                        o.groups ? e.firstGroupSortApi(n.id, o.id) : o.products ? e.firstGroupSortApi(n.id, o.gid) : (c = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (c = e.gid);
                          });
                        }), e.firstGroupSortApi(n.id, c)), t.next = 86;
                        break;
                      case 75:
                        if (!n.products) {
                          t.next = 79;
                          break;
                        }
                        o.groups ? e.proGroupSortApi(n.id, n.gid, 0, o.id) : o.products ? e.proGroupSortApi(n.id, n.gid, o.id, o.gid) : (u = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (u = e.gid);
                          });
                        }), e.proGroupSortApi(n.id, n.gid, o.gid, u)), t.next = 86;
                        break;
                      case 79:
                        if (!o.groups) {
                          t.next = 85;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 85:
                        o.products ? e.proSortApi(n.id, n.gid, 0, o.id) : e.proSortApi(n.id, n.gid, o.id, o.gid);
                      case 86:
                      case "end":
                        return t.stop();
                    }
                  }, t);
                }));
                function r(e) {
                  return t.apply(this, arguments);
                }
                return r;
              }()
            });
          }, 500);
        },
        proSortApi: function (e, t, r, a) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function o() {
            var i, s, u;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return i = {
                    pid: e,
                    gid: t,
                    pre_pid: r,
                    current_gid: a
                  }, o.next = 3, Object(c["F"])(i);
                case 3:
                  s = o.sent, u = s.data, 200 !== u.status ? n.$message.error(u.msg) : (n.$message.success(u.msg), n.getData(t));
                case 6:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        proGroupSortApi: function (e, t, r, a) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function o() {
            var i, s, u;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return i = {
                    pid: e,
                    gid: t,
                    pre_pid: r,
                    current_gid: a
                  }, o.next = 3, Object(c["E"])(i);
                case 3:
                  s = o.sent, u = s.data, 200 !== u.status ? n.$message.error(u.msg) : (n.$message.success(u.msg), n.getData());
                case 6:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        firstGroupSortApi: function (e, t) {
          var r = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, o, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    gid: e,
                    pre_gid: t
                  }, a.next = 3, Object(c["D"])(n);
                case 3:
                  o = a.sent, i = o.data, 200 !== i.status ? r.$message.error(i.msg) : (r.$message.success(i.msg), r.getData());
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
