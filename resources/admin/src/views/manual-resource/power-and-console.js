        onIpmi: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_turn_on, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["w"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        onDcim: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_turn_on, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["g"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        offIpmi: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_turn_off, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["v"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        offDcim: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_turn_off, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["f"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        rebootIpmi: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_want_restart, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["x"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        rebootDcim: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_want_restart, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["h"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          t.$message.success(n.msg), t.getData();
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        vncIpmi: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_want_open_VNC, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["y"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          open(n.vnc_url);
                        case 8:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        vncDcim: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.$confirm(t.$lang.sure_want_open_VNC, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
                    var a, n, s;
                    return regeneratorRuntime.wrap(function (r) {
                      while (1) switch (r.prev = r.next) {
                        case 0:
                          return r.next = 2, Object(c["j"])(e);
                        case 2:
                          if (a = r.sent, n = a.data, 200 === n.status) {
                            r.next = 7;
                            break;
                          }
                          return t.$message.error(n.msg), r.abrupt("return");
                        case 7:
                          s = {
                            password: n.data.password,
                            url: n.data.url
                          }, t.vncDcim02(s);
                        case 9:
                        case "end":
                          return r.stop();
                      }
                    }, r);
                  })));
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        vncDcim02: function (e) {
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  open("upper/dcim_client/vnc?password=".concat(e.password, "&url=").concat(e.url));
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
