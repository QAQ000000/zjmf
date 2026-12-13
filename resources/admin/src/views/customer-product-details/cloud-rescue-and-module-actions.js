      rescueCloudSubmit: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                e.$refs.rescueCloudRef.validate(function () {
                  var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
                    var r, n, s;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          if (a) {
                            t.next = 2;
                            break;
                          }
                          return t.abrupt("return");
                        case 2:
                          return e.submitLoading = !0, r = JSON.parse(JSON.stringify(e.rescueCloudForm)), r.id = e.pageData.hostid, t.next = 7, Object(m["b"])(r);
                        case 7:
                          if (n = t.sent, s = n.data, 200 === s.status) {
                            t.next = 13;
                            break;
                          }
                          return e.$message.error(s.msg), e.submitLoading = !1, t.abrupt("return");
                        case 13:
                          e.submitLoading = !1, e.$message.success(s.msg), e.getData(), e.getDcimProgress(), e.loopStatus();
                        case 18:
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
      }
    }, Object(n["a"])(r, "rescueCloudSubmit", function () {
      var e = this;
      return Object(s["a"])(regeneratorRuntime.mark(function t() {
        return regeneratorRuntime.wrap(function (t) {
          while (1) switch (t.prev = t.next) {
            case 0:
              e.$refs.rescueCloudRef.validate(function () {
                var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
                  var r, n, s;
                  return regeneratorRuntime.wrap(function (t) {
                    while (1) switch (t.prev = t.next) {
                      case 0:
                        if (a) {
                          t.next = 2;
                          break;
                        }
                        return t.abrupt("return");
                      case 2:
                        return e.submitLoading = !0, r = JSON.parse(JSON.stringify(e.rescueCloudForm)), r.id = e.pageData.hostid, t.next = 7, Object(m["b"])(r);
                      case 7:
                        if (n = t.sent, s = n.data, 200 === s.status) {
                          t.next = 13;
                          break;
                        }
                        return e.$message.error(s.msg), e.submitLoading = !1, t.abrupt("return");
                      case 13:
                        e.submitLoading = !1, e.$message.success(s.msg), e.getData(), e.getDcimProgress(), e.loopStatus();
                      case 18:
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
    }), Object(n["a"])(r, "moduleButtonClick", function (e) {
      var t = this;
      return Object(s["a"])(regeneratorRuntime.mark(function a() {
        var r, n, i, o;
        return regeneratorRuntime.wrap(function (a) {
          while (1) switch (a.prev = a.next) {
            case 0:
              if ("dcimcloud" !== t.productType || "rescue_system" !== e.func) {
                a.next = 7;
                break;
              }
              return t.rescueCloudForm.system = "Windows" === t.pageData.host_data.os_url ? 1 : 2, t.rescueCloudVisible = !0, t.creatCode(12), t.rescueCloudForm.agree = "", t.$refs.rescueCloudRef && t.$refs.rescueCloudRef.resetFields(), a.abrupt("return");
            case 7:
              if ("dcim_client" !== t.pageData.host_data.upper_reaches_control_mode || "reinstall" !== e.func && "crack_pass" !== e.func) {
                a.next = 10;
                break;
              }
              return t.distributionDcimFunc(e), a.abrupt("return");
            case 10:
              if ("default" !== e.type) {
                a.next = 30;
                break;
              }
              if ("reinstall" === e.func || "crack_pass" === e.func || "suspend" === e.func) {
                a.next = 27;
                break;
              }
              if ("vnc" !== e.func && "panel" !== e.func) {
                a.next = 24;
                break;
              }
              return e.loading = !0, t.$forceUpdate(), a.next = 17, Object(l["i"])({
                id: t.hid,
                func: e.func
              });
            case 17:
              r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg || t.$lang.operate_success), t.getData(), window.open(n.data.url)), e.loading = !1, t.$forceUpdate(), a.next = 25;
              break;
            case 24:
              "pushHostInfo" === e.func ? t.pushMsgDialogVisible = !0 : t.$confirm(t.$lang.sure_perform + e.name + t.$lang.operation + "?", t.$lang.hint, {
                confirmButtonText: t.$lang.confirm,
                cancelButtonText: t.$lang.cancel,
                type: "warning"
              }).then(Object(s["a"])(regeneratorRuntime.mark(function a() {
                var r, n;
                return regeneratorRuntime.wrap(function (a) {
                  while (1) switch (a.prev = a.next) {
                    case 0:
                      return e.loading = !0, t.$forceUpdate(), a.next = 4, Object(l["i"])({
                        id: t.hid,
                        func: e.func
                      });
                    case 4:
                      r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg || t.$lang.operate_success), t.getData(), "terminate" !== e.func && t.pageData.module_power_status && t.scheduleHostAction(function () {
                        t.getPowerStatusCycle();
                      }, 2e3)), e.loading = !1, t.$forceUpdate();
                    case 9:
                    case "end":
                      return a.stop();
                  }
                }, a);
              }))).catch(function () {});
            case 25:
              a.next = 28;
              break;
            case 27:
              "reinstall" === e.func ? t.reinstallDialog = !0 : "crack_pass" === e.func ? t.crackDialog = !0 : "suspend" === e.func && (t.suspendDialog = !0);
            case 28:
              a.next = 43;
              break;
            case 30:
              if ("custom" !== e.type) {
                a.next = 42;
                break;
              }
              return e.loading = !0, t.$forceUpdate(), a.next = 35, Object(l["e"])({
                id: t.hid,
                func: e.func
              });
            case 35:
              i = a.sent, o = i.data, 200 !== o.status ? t.$message.error(o.msg) : t.$message.success(o.msg || t.$lang.operate_success), e.loading = !1, t.$forceUpdate(), a.next = 43;
              break;
            case 42:
              e.type;
            case 43:
            case "end":
              return a.stop();
          }
        }, a);
      }))();
